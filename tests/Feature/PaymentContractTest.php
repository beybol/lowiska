<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentCancellation;
use App\Enums\PaymentEventKind;
use App\Enums\PaymentState;
use App\Events\OrderPaid;
use App\Filament\Resources\OrderResource\Pages\ListOrders;
use App\Filament\Resources\OrderResource\Pages\ViewOrder;
use App\Models\Currency;
use App\Models\Fishery;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Services\AmountFormatter;
use App\Services\Payments\FakePaymentDriver;
use App\Services\Payments\InvalidPaymentNotification;
use App\Services\Payments\PaymentAmountMismatch;
use App\Services\Payments\PaymentCheckout;
use App\Services\Payments\PaymentDriver;
use App\Services\Payments\PaymentDrivers;
use App\Services\Payments\PaymentNotifications;
use App\Services\PortalRoutes;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\Support\OrderFixtures;
use Tests\Support\ReportedArguments;
use Tests\Support\SignedPaymentDriver;

/**
 * Kontrakt płatności pod prawdziwego operatora (zadanie 088, ADR-037): podpis z surowej treści, porównanie kwoty
 * i waluty, dziennik bez danych płacącego, anulowanie i trwałość zapisów płatności.
 */
beforeEach(function () {
    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:00', 'Europe/Warsaw'));
    config(['orders.hold_minutes' => 15, 'orders.payment_extension_minutes' => 15]);
});

afterEach(function () {
    Date::setTestNow();
});

/**
 * Zamówienie w PLN z rozpoczętą płatnością (140 zł) u operatora z podpisem.
 *
 * @return array{0: Order, 1: Payment}
 */
function signedPayment(): array
{
    [$fishery, $position] = OrderFixtures::shop(['currency_id' => Currency::query()->firstOrCreate(['name' => 'PLN'])->getKey()]);
    $order = OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position, '2026-05-13', 2));
    $payment = app(PaymentCheckout::class)->begin($order)->payment;
    $payment->forceFill(['driver' => SignedPaymentDriver::NAME])->save();

    return [$order, $payment->fresh()];
}

function journaledNotification(): PaymentEvent
{
    return PaymentEvent::query()->where('kind', PaymentEventKind::Notification->value)->sole();
}

test('the signature covers the raw body: the untouched body pays, one changed character is rejected', function () {
    [$order, $payment] = signedPayment();
    $calls = [];
    OrderFixtures::stubFulfillers($calls);
    $body = SignedPaymentDriver::body($payment);
    $headers = SignedPaymentDriver::sign($body);
    $notifications = app(PaymentNotifications::class);

    expect(fn () => $notifications->handle(new SignedPaymentDriver, str_replace('140.00', '140.01', $body), $headers))
        ->toThrow(InvalidPaymentNotification::class)
        ->and($payment->fresh()->status)->toBe(PaymentState::Started)
        ->and(PaymentEvent::query()->where('kind', PaymentEventKind::Notification->value)->count())->toBe(0);

    expect($notifications->handle(new SignedPaymentDriver, $body, $headers)->applied)->toBeTrue()
        ->and($payment->fresh()->status)->toBe(PaymentState::Paid)
        ->and($order->fresh()->status)->toBe(OrderStatus::Paid);
});

test('a payment reported with another amount or currency pays nothing, stays in the journal and is reported', function (array $fields, int $cents, string $currency) {
    [$order, $payment] = signedPayment();
    $calls = [];
    OrderFixtures::stubFulfillers($calls);
    Event::fake([OrderPaid::class]);
    Exceptions::fake();
    $body = SignedPaymentDriver::body($payment, $fields);

    $result = app(PaymentNotifications::class)->handle(new SignedPaymentDriver, $body, SignedPaymentDriver::sign($body));
    $event = journaledNotification();

    expect($result->applied)->toBeFalse()
        ->and($result->fulfilment)->toBeNull()
        ->and($payment->fresh()->status)->toBe(PaymentState::Started)
        ->and($payment->fresh()->paid_at)->toBeNull()
        ->and($order->fresh()->status)->toBe(OrderStatus::AwaitingPayment)
        ->and($calls)->toBe([])
        ->and($event->applied)->toBeFalse()
        ->and($event->reported_status)->toBe(PaymentState::Paid)
        ->and($event->amount_cents)->toBe($cents)
        ->and($event->currency)->toBe($currency);

    Event::assertNotDispatched(OrderPaid::class);
    Exceptions::assertReported(fn (PaymentAmountMismatch $e): bool => ! str_contains($e->getMessage(), 'platnik@example.com'));

    // W panelu to nie jest „powtórzone": widać zgłoszoną kwotę.
    Filament::setCurrentPanel('admin');
    $this->actingAs($this->createSuperAdmin());
    Livewire::test(ViewOrder::class, ['record' => $order->getKey()])
        ->assertSuccessful()
        ->assertSee(__('wrong amount: :amount — not accepted', ['amount' => AmountFormatter::cents($cents, $currency)]))
        ->assertDontSee(__('repeated — no effect'));
})->with([
    'too little' => [['amount' => '139.99'], 13999, 'PLN'],
    'too much' => [['amount' => '140.01'], 14001, 'PLN'],
    'other currency' => [['currency' => 'EUR'], 14000, 'EUR'],
]);

test('a rejected payment closes the payment without comparing the amount', function () {
    [$order, $payment] = signedPayment();
    Exceptions::fake();
    $body = SignedPaymentDriver::body($payment, ['status' => 'failed', 'amount' => '0.00']);

    $result = app(PaymentNotifications::class)->handle(new SignedPaymentDriver, $body, SignedPaymentDriver::sign($body));

    expect($result->applied)->toBeTrue()
        ->and($payment->fresh()->status)->toBe(PaymentState::Failed)
        ->and($order->fresh()->status)->toBe(OrderStatus::AwaitingPayment);
    Exceptions::assertNothingReported();
});

test('a paid notification without an amount is unreadable', function () {
    [, $payment] = signedPayment();
    $body = SignedPaymentDriver::body($payment, ['amount' => null]);

    app(PaymentNotifications::class)->handle(new SignedPaymentDriver, $body, SignedPaymentDriver::sign($body));
})->throws(InvalidPaymentNotification::class);

test('the journal keeps only the allowed, flat fields of a notification', function () {
    [, $payment] = signedPayment();
    $calls = [];
    OrderFixtures::stubFulfillers($calls);
    $body = SignedPaymentDriver::body($payment);

    app(PaymentNotifications::class)->handle(new SignedPaymentDriver, $body, SignedPaymentDriver::sign($body));

    expect(journaledNotification()->payload)->toEqual([
        'id' => $payment->provider_reference,
        'status' => 'paid',
        'amount' => '140.00',
        'currency' => 'PLN',
    ]);
});

test('a fishery without a currency still sells in the demo mode', function () {
    [$fishery, $position] = OrderFixtures::shop(['currency_id' => null]);
    $order = OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position, '2026-05-13', 2));
    $calls = [];
    OrderFixtures::stubFulfillers($calls);
    $payment = app(PaymentCheckout::class)->begin($order)->payment;
    $driver = app(FakePaymentDriver::class);

    expect($payment->currency)->toBeNull()
        ->and(app(PaymentNotifications::class)->handle($driver, $driver->paidNotification($payment))->applied)->toBeTrue()
        ->and($order->fresh()->status)->toBe(OrderStatus::Paid);
});

test('the fake driver cancels a started payment, tells a paid one apart and writes nothing', function () {
    [, $payment] = signedPayment();
    $driver = app(FakePaymentDriver::class);
    $before = $payment->fresh()->getAttributes();

    expect($driver->cancel($payment))->toBe(PaymentCancellation::Cancelled)
        ->and($payment->fresh()->getAttributes())->toBe($before);

    $payment->forceFill(['status' => PaymentState::Paid])->save();

    expect($driver->cancel($payment))->toBe(PaymentCancellation::AlreadyPaid);
});

test('the start request carries the payer, the language and the address after an error', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $angler = OrderFixtures::angler();
    $order = OrderFixtures::place($angler, $fishery, OrderFixtures::stay($position, '2026-05-13', 2));
    $payment = app(PaymentCheckout::class)->begin($order)->payment;
    app()->setLocale('en');

    // Sterownika testowego nie ma w rejestrze (088-R7), więc żądanie budujemy tą samą metodą, której używa `begin()`.
    $request = (fn () => $this->requestFor($payment))->call(app(PaymentCheckout::class));

    expect($request->payerEmail)->toBe($angler->email)
        ->and($request->payerName)->toBe(trim($angler->name.' '.$angler->surname))
        ->and($request->locale)->toBe('en')
        ->and($request->errorUrl)->toBe(PortalRoutes::orderUrl('status', $order->routeNumber()));
});

test('the database refuses to permanently delete a fishery with an order, an order with a payment and a payment with events', function () {
    [$order, $payment] = signedPayment();
    $fishery = Fishery::query()->findOrFail($order->fishery_id);

    foreach ([fn () => $fishery->forceDelete(), fn () => $order->delete(), fn () => $payment->delete()] as $delete) {
        expect($delete)->toThrow(QueryException::class);
    }

    expect(Fishery::query()->whereKey($fishery->id)->exists())->toBeTrue()
        ->and(Order::query()->count())->toBe(1)
        ->and(Payment::query()->count())->toBe(1)
        ->and(PaymentEvent::query()->count())->toBe(1);
});

test('a fishery without orders can still be permanently deleted', function () {
    $fishery = Fishery::factory()->create();
    $fishery->forceDelete();

    expect(Fishery::withTrashed()->whereKey($fishery->id)->exists())->toBeFalse();
});

test('the admin still sees the name and the time zone of a deleted fishery, while the purchase does not see the fishery', function () {
    [$order] = signedPayment();
    $name = $order->fishery->name;
    $created = $order->local($order->created_at->toImmutable())->format('d.m.Y H:i');
    $order->fishery->delete();
    Filament::setCurrentPanel('admin');
    $this->actingAs($this->createSuperAdmin());

    Livewire::test(ListOrders::class)->assertCanSeeTableRecords([$order])->assertSee($name);
    Livewire::test(ListOrders::class)->searchTable($name)->assertCanSeeTableRecords([$order]);
    Livewire::test(ViewOrder::class, ['record' => $order->getKey()])
        ->assertSuccessful()
        ->assertSee($name)
        ->assertSee($created);

    expect($order->fresh()->fishery)->toBeNull();
});

test('every payment driver hides the raw notification from error reports', function () {
    // Rekurencyjnie i razem z rejestrem — sterownik może leżeć w podkatalogu.
    $drivers = collect(File::allFiles(app_path('Services/Payments')))
        ->map(fn (\SplFileInfo $file): string => 'App\\'.str_replace(['/', '.php'], ['\\', ''], substr($file->getPathname(), strlen(app_path()) + 1)))
        ->filter(fn (string $class): bool => is_subclass_of($class, PaymentDriver::class))
        ->merge((new \ReflectionClass(PaymentDrivers::class))->getConstant('DRIVERS'))
        ->push(SignedPaymentDriver::class)
        ->unique()->values();
    expect($drivers->all())->toContain(FakePaymentDriver::class);

    $exposed = $drivers->flatMap(fn (string $class): array => (new \ReflectionMethod($class, 'notification'))->getParameters())
        ->merge(array_slice((new \ReflectionMethod(PaymentNotifications::class, 'handle'))->getParameters(), 1))
        ->reject(fn (\ReflectionParameter $parameter): bool => $parameter->getAttributes(\SensitiveParameter::class) !== [])
        ->map(fn (\ReflectionParameter $parameter): string => $parameter->getDeclaringClass()->getName().'::$'.$parameter->getName());
    expect($exposed->values()->all())->toBe([]);
});

test('an error in a notification does not carry the payer data in the call arguments', function (array $fields, string $expected) {
    [, $payment] = signedPayment();
    Exceptions::fake();
    $body = SignedPaymentDriver::body($payment, $fields);
    $thrown = null;

    try {
        ReportedArguments::recorded(fn () => app(PaymentNotifications::class)->handle(new SignedPaymentDriver, $body, SignedPaymentDriver::sign($body)));
    } catch (InvalidPaymentNotification $exception) {
        $thrown = $exception;
    }

    $thrown ??= Exceptions::reported()[0];
    $arguments = ReportedArguments::of($thrown);

    expect($thrown->getMessage())->toContain($expected)
        // Argumenty naprawdę są w śladzie, a wrażliwe zastąpił znacznik.
        ->and($arguments)->toContain(\SensitiveParameterValue::class);
    foreach (['platnik@example.com', 'Jan Płatnik', 'secret-card-token', $body] as $secret) {
        expect($arguments)->not->toContain($secret);
    }
})->with([
    'wrong amount' => [['amount' => '1.00'], 'the operator reported 100 PLN, expected 14000 PLN'],
    'no amount' => [['amount' => null], 'must carry the amount'],
]);

test('the start of a payment is recorded in the journal and the operator gets the order data', function () {
    [$order, $payment] = signedPayment();

    expect(PaymentEvent::query()->sole())
        ->payment_id->toBe($payment->id)
        ->kind->toBe(PaymentEventKind::Started)
        ->provider_reference->toBe($payment->provider_reference)
        ->reported_status->toBe(PaymentState::Started)
        ->applied->toBeTrue()
        ->payload->toEqualCanonicalizing(['idempotency_key' => $payment->idempotency_key, 'redirect_url' => $payment->redirect_url]);

    $request = (new \ReflectionMethod(PaymentCheckout::class, 'requestFor'))->invoke(app(PaymentCheckout::class), $payment);
    expect($request)
        ->amountCents->toBe(14000)
        ->currency->toBe('PLN')
        ->description->toContain($order->number)
        ->payerEmail->toBe($order->user->email)
        ->payerName->toBe(trim($order->user->getFilamentName()))
        ->and($request->recipient?->is($order->fishery->company))->toBeTrue();
});

test('the fake driver reads the currency and rejects an amount that is not a number', function () {
    $read = fn (array $fields) => (new FakePaymentDriver)->notification(json_encode(['reference' => 'fake_1', 'status' => 'paid', ...$fields]));

    expect($read(['amount_cents' => 100, 'currency' => 'PLN']))->amountCents->toBe(100)->currency->toBe('PLN')
        ->and($read(['amount_cents' => 100, 'currency' => 5]))->currency->toBeNull()
        ->and(fn () => $read(['amount_cents' => '100', 'currency' => 'PLN']))->toThrow(InvalidPaymentNotification::class)
        ->and(fn () => $read(['reference' => '']))->toThrow(InvalidPaymentNotification::class);
});
