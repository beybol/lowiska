<?php

namespace Tests\Feature;

use App\Enums\CompanyAccountStatus;
use App\Enums\OrderItemKind;
use App\Enums\OrderProblem;
use App\Enums\OrderStatus;
use App\Enums\PaymentEventKind;
use App\Enums\PaymentState;
use App\Events\OrderPaid;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\User;
use App\Services\Orders\AnglerOrders;
use App\Services\Orders\OnlineSale;
use App\Services\Payments\FakePaymentDriver;
use App\Services\Payments\InvalidPaymentNotification;
use App\Services\Payments\PaymentCheckout;
use App\Services\Payments\PaymentDrivers;
use App\Services\Payments\PaymentNotifications;
use App\Services\Payments\PaymentRequest;
use App\Services\PortalRoutes;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use Tests\Support\OrderFixtures;
use Tests\Support\TpayAccountsFake;

/**
 * Płatność zamówienia i atrapa (zadanie 075, ADR-037): rozpoczęcie płatności, strona atrapy, obsługa powiadomienia
 * (jedyne źródło prawdy o opłaceniu, idempotentna), powrót klienta (tylko odczyt) i tryb pracy środowiska (R65).
 * Realizatory pozycji to zaślepki — prawdziwe dostarczają zadania 076 i 077.
 *
 * „Dziś" = 01.04.2026 12:00 (Warszawa); blokada 15 + 15 minut.
 */
beforeEach(function () {
    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:00', 'Europe/Warsaw'));
    config(['orders.hold_minutes' => 15, 'orders.payment_extension_minutes' => 15]);
});

afterEach(function () {
    Date::setTestNow();
});

/**
 * Zamówienie wędkarza (pobyt 2 doby × 70 zł) czekające na płatność.
 *
 * @return array{0: Order, 1: User}
 */
function awaitingOrder(): array
{
    [$fishery, $position] = OrderFixtures::shop();
    $angler = OrderFixtures::angler();

    return [OrderFixtures::place($angler, $fishery, OrderFixtures::stay($position, '2026-05-13', 2)), $angler];
}

function orderUrl(string $page, Order $order, string $locale = 'pl'): string
{
    return PortalRoutes::orderUrl($page, $order->routeNumber(), $locale);
}

function payUrl(Order $order): string
{
    return route(PortalRoutes::orderRouteName('demo-payment', 'pl').'.pay', ['order' => $order->routeNumber()]);
}

test('an environment without payment configuration runs in demo mode and sells online', function () {
    [$fishery] = OrderFixtures::shop();

    expect(config('payments.driver'))->toBeNull()
        ->and(PaymentDrivers::enabled())->toBeTrue()
        ->and(PaymentDrivers::isDemo())->toBeTrue()
        ->and(PaymentDrivers::active())->toBeInstanceOf(FakePaymentDriver::class)
        ->and(OnlineSale::availableIn($fishery))->toBeTrue();
});

test('production without payment configuration has payments disabled: no online purchase, no payment, no demo page', function () {
    [$order, $angler] = awaitingOrder();

    app()->detectEnvironment(fn (): string => 'production');

    expect(PaymentDrivers::enabled())->toBeFalse()
        ->and(PaymentDrivers::isDemo())->toBeFalse()
        ->and(PaymentDrivers::active())->toBeNull()
        ->and(OnlineSale::availableIn($order->fishery))->toBeFalse();

    $outcome = app(PaymentCheckout::class)->begin($order);

    expect($outcome->succeeded)->toBeFalse()
        ->and($outcome->problem)->toBe(OrderProblem::OnlineSaleUnavailable)
        ->and(Payment::query()->count())->toBe(0)
        // Odmowa nie przedłuża blokady.
        ->and($order->fresh()->hold_extended_at)->toBeNull();

    // (POST w środowisku „production" zatrzymałby się w teście na CSRF — bramkę strony atrapy pokazuje GET.)
    $this->actingAs($angler)->get(orderUrl('demo-payment', $order))->assertNotFound();

    expect($order->fresh()->status)->toBe(OrderStatus::AwaitingPayment);
});

test('"go to payment" starts one payment for the fishery company, extends the hold once and redirects to the demo page', function () {
    [$order, $angler] = awaitingOrder();
    $company = $order->fishery->company;

    $this->actingAs($angler)
        ->post(orderUrl('payment', $order))
        ->assertRedirect(orderUrl('demo-payment', $order));

    $payment = Payment::query()->sole();
    $fresh = $order->fresh();

    expect($payment->order_id)->toBe($order->id)
        ->and($payment->driver)->toBe('fake')
        ->and($payment->isSimulated())->toBeTrue()
        ->and($payment->status)->toBe(PaymentState::Started)
        ->and($payment->amount_cents)->toBe(14000)
        ->and($payment->currency)->toBe($order->currency)
        // Odbiorcą jest firma łowiska sprzedaży (S1).
        ->and($payment->company_id)->toBe($company->id)
        ->and($payment->recipient_name)->toBe($company->name)
        ->and($payment->provider_reference)->toBe('fake_'.$payment->idempotency_key)
        ->and($payment->redirect_url)->toBe(orderUrl('demo-payment', $order))
        ->and($payment->paid_at)->toBeNull()
        // Rozpoczęcie płatności niczego nie opłaca; blokada 12:15 → 12:30.
        ->and($fresh->status)->toBe(OrderStatus::AwaitingPayment)
        ->and($fresh->local($fresh->hold_expires_at)?->format('H:i'))->toBe('12:30');

    $event = PaymentEvent::query()->sole();

    expect($event->payment_id)->toBe($payment->id)
        ->and($event->kind)->toBe(PaymentEventKind::Started)
        ->and($event->applied)->toBeTrue();

    // Dwuklik albo powrót na podsumowanie: ta sama płatność, bez drugiego przedłużenia (R62).
    $this->actingAs($angler)->post(orderUrl('payment', $order))->assertRedirect(orderUrl('demo-payment', $order));

    expect(Payment::query()->count())->toBe(1)
        ->and(PaymentEvent::query()->count())->toBe(1)
        ->and($order->fresh()->local($order->fresh()->hold_expires_at)?->format('H:i'))->toBe('12:30');
});

test('a payment can not start for an order that is no longer awaiting payment or whose hold expired', function () {
    [$order, $angler] = awaitingOrder();
    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:16', 'Europe/Warsaw'));

    $this->actingAs($angler)
        ->post(orderUrl('payment', $order))
        ->assertRedirect(orderUrl('status', $order))
        ->assertSessionHas('order_notice', OrderProblem::HoldExpired->label());

    expect(Payment::query()->count())->toBe(0)
        ->and(app(PaymentCheckout::class)->begin($order)->problem)->toBe(OrderProblem::HoldExpired);
});

test('the demo page shows the demo mode, the amount, the recipient and the order number', function () {
    [$order, $angler] = awaitingOrder();

    // Przed „Przejdź do płatności" strony atrapy nie ma — powrót na stan zamówienia.
    $this->actingAs($angler)->get(orderUrl('demo-payment', $order))->assertRedirect(orderUrl('status', $order));

    app(PaymentCheckout::class)->begin($order);

    $this->actingAs($angler)->get(orderUrl('demo-payment', $order))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertSeeHtml('data-demo-mode')
        ->assertSee('Tryb demonstracyjny — płatność symulowana')
        ->assertSee($order->fishery->company->name)
        ->assertSee($order->number)
        ->assertSee('140')
        ->assertSee('Zapłać')
        ->assertSee(__('The term is held until :time.', ['time' => '12:30']))
        ->assertDontSeeHtml('data-demo-expired');

    // Wersja angielska pod własnym adresem.
    $this->actingAs($angler)->get(orderUrl('demo-payment', $order, 'en'))
        ->assertOk()
        ->assertSee('Demo mode — simulated payment');
});

test('"Pay" sends the notification at once: the payment is paid, the order fulfilled and the customer returns to the order page', function () {
    [$order, $angler] = awaitingOrder();
    $calls = [];
    OrderFixtures::stubFulfillers($calls);
    Event::fake([OrderPaid::class]);
    app(PaymentCheckout::class)->begin($order);

    $this->actingAs($angler)->post(payUrl($order))->assertRedirect(orderUrl('status', $order));

    $payment = Payment::query()->sole();
    $notification = PaymentEvent::query()->where('kind', PaymentEventKind::Notification->value)->sole();

    expect($payment->status)->toBe(PaymentState::Paid)
        ->and($payment->paid_at?->equalTo(CarbonImmutable::now()))->toBeTrue()
        ->and($order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and($calls)->toHaveCount(1)
        ->and($notification->payment_id)->toBe($payment->id)
        ->and($notification->applied)->toBeTrue()
        ->and($notification->reported_status)->toBe(PaymentState::Paid)
        // Kolumna JSON nie zachowuje kolejności kluczy.
        ->and($notification->payload)->toEqual(['reference' => $payment->provider_reference, 'status' => 'paid', 'amount_cents' => 14000, 'currency' => $payment->currency, 'simulated' => true])
        ->and($notification->amount_cents)->toBe(14000);

    Event::assertDispatchedTimes(OrderPaid::class, 1);
    Event::assertDispatched(OrderPaid::class, fn (OrderPaid $event): bool => $event->order->is($order) && $event->payment->is($payment));

    // Ekran powrotu: stan opłacony, bez znacznika trybu demonstracyjnego (R63, R66).
    $this->actingAs($angler)->get(orderUrl('status', $order))
        ->assertOk()
        ->assertSeeHtml('data-order-stage="paid"')
        // Ekran potwierdzenia (078 R156): stanowisko „jest Twoje", kwota i adres maila z potwierdzeniem.
        ->assertSee('jest Twoje')
        ->assertSee('Potwierdzenie wysłaliśmy na '.$angler->email, false)
        ->assertSee($order->number)
        ->assertDontSee('symulowana')
        ->assertDontSee('demonstracyjny')
        ->assertDontSeeHtml('http-equiv="refresh"');

    // Opłaconego zamówienia nie da się „zapłacić" drugi raz ze strony atrapy.
    $this->actingAs($angler)->get(orderUrl('demo-payment', $order))->assertRedirect(orderUrl('status', $order));
    $this->actingAs($angler)->post(payUrl($order))->assertRedirect(orderUrl('status', $order));

    expect(PaymentEvent::query()->count())->toBe(2)
        ->and($calls)->toHaveCount(1);
});

test('a repeated notification is journaled and changes nothing', function () {
    [$order] = awaitingOrder();
    $calls = [];
    OrderFixtures::stubFulfillers($calls);
    Event::fake([OrderPaid::class]);
    $payment = app(PaymentCheckout::class)->begin($order)->payment;
    $driver = app(FakePaymentDriver::class);
    $notifications = app(PaymentNotifications::class);

    $first = $notifications->handle($driver, $driver->paidNotification($payment));
    $paidAt = $payment->fresh()->paid_at;

    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:05', 'Europe/Warsaw'));
    $second = $notifications->handle($driver, $driver->paidNotification($payment));

    expect($first->applied)->toBeTrue()
        ->and($first->fulfilment?->succeeded)->toBeTrue()
        ->and($second->applied)->toBeFalse()
        ->and($second->payment?->is($payment))->toBeTrue()
        // Realizacja jest idempotentna — powtórzenie zwraca sukces bez drugiego zapisu.
        ->and($second->fulfilment?->succeeded)->toBeTrue()
        ->and($calls)->toHaveCount(1)
        ->and($payment->fresh()->status)->toBe(PaymentState::Paid)
        ->and($payment->fresh()->paid_at?->equalTo($paidAt))->toBeTrue()
        ->and($order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and(PaymentEvent::query()->where('kind', PaymentEventKind::Notification->value)->orderBy('id')->pluck('applied')->all())->toBe([true, false]);

    Event::assertDispatchedTimes(OrderPaid::class, 1);
});

test('the customer return only reads the state: nothing is paid until the notification comes', function () {
    [$order, $angler] = awaitingOrder();
    $calls = [];
    OrderFixtures::stubFulfillers($calls);
    app(PaymentCheckout::class)->begin($order);
    $before = [$order->fresh()->getAttributes(), Payment::query()->sole()->getAttributes()];

    // Przed rozpoczęciem płatności byłoby „oczekuje"; po — „płatność w toku", odświeżana bez skryptu (073 R104).
    $this->actingAs($angler)->get(orderUrl('status', $order))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertSeeHtml('data-order-stage="processing"')
        ->assertSeeHtml('<meta http-equiv="refresh" content="5">')
        ->assertSee('Płatność w toku')
        ->assertSeeHtml('data-order-continue');

    // Także z parametrami, które dokleiłby operator.
    $this->actingAs($angler)->get(orderUrl('status', $order).'?status=paid&paid=1')->assertOk()->assertSeeHtml('data-order-stage="processing"');
    $this->actingAs($angler)->get(orderUrl('demo-payment', $order))->assertOk();

    expect([$order->fresh()->getAttributes(), Payment::query()->sole()->getAttributes()])->toBe($before)
        ->and(PaymentEvent::query()->where('kind', PaymentEventKind::Notification->value)->count())->toBe(0)
        ->and($calls)->toBe([])
        ->and(app(FakePaymentDriver::class)->stateOnReturn(Payment::query()->sole(), ['status' => 'paid']))->toBe(PaymentState::Started)
        ->and(app(FakePaymentDriver::class)->status(Payment::query()->sole()))->toBe(PaymentState::Started);
});

test('the order page tells the stages apart', function () {
    [$order, $angler] = awaitingOrder();

    expect(AnglerOrders::stage($order->fresh()))->toBe(AnglerOrders::STAGE_AWAITING);
    $this->actingAs($angler)->get(orderUrl('status', $order))
        ->assertSeeHtml('data-order-stage="awaiting"')
        ->assertDontSeeHtml('http-equiv="refresh"')
        ->assertSee(__('The term is held until :time.', ['time' => '12:15']));

    // O wygaśnięciu rozstrzyga czas, nie stan (R114).
    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:16', 'Europe/Warsaw'));

    expect($order->fresh()->status)->toBe(OrderStatus::AwaitingPayment);
    $this->actingAs($angler)->get(orderUrl('status', $order))
        ->assertSeeHtml('data-order-stage="expired"')
        ->assertSee('Sprawdź termin ponownie');
});

test('after the hold expired the demo page shows a message instead of the button and "Pay" pays nothing', function () {
    [$order, $angler] = awaitingOrder();
    $calls = [];
    OrderFixtures::stubFulfillers($calls);
    app(PaymentCheckout::class)->begin($order);
    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:31', 'Europe/Warsaw'));

    $this->actingAs($angler)->get(orderUrl('demo-payment', $order))
        ->assertOk()
        ->assertSeeHtml('data-demo-expired')
        ->assertSee('Minął czas na płatność.')
        ->assertDontSee('Zapłać');

    $this->actingAs($angler)->post(payUrl($order))->assertRedirect(orderUrl('demo-payment', $order));

    expect(Payment::query()->sole()->status)->toBe(PaymentState::Started)
        ->and($order->fresh()->status)->toBe(OrderStatus::AwaitingPayment)
        ->and($calls)->toBe([]);
});

test('a paid order that can not be fulfilled fails as a whole: the payment stays paid and nobody is told it succeeded', function () {
    [$order, $angler] = awaitingOrder();
    $calls = [];
    OrderFixtures::stubFulfillers($calls, refuse: OrderItemKind::Reservation);
    Event::fake([OrderPaid::class]);
    app(PaymentCheckout::class)->begin($order);

    $this->actingAs($angler)->post(payUrl($order))->assertRedirect(orderUrl('status', $order));

    expect(Payment::query()->sole()->status)->toBe(PaymentState::Paid)
        ->and($order->fresh()->status)->toBe(OrderStatus::Failed);

    Event::assertNotDispatched(OrderPaid::class);

    $this->actingAs($angler)->get(orderUrl('status', $order))
        ->assertSeeHtml('data-order-stage="failed"')
        ->assertSee('Zamówienia nie udało się zrealizować');
});

test('a notification about an unknown payment is journaled without a payment and changes nothing', function () {
    [$order] = awaitingOrder();
    app(PaymentCheckout::class)->begin($order);
    $driver = app(FakePaymentDriver::class);

    $result = app(PaymentNotifications::class)->handle($driver, (string) json_encode(['reference' => 'fake_unknown', 'status' => 'paid', 'amount_cents' => 14000]));
    $event = PaymentEvent::query()->where('kind', PaymentEventKind::Notification->value)->sole();

    expect($result->payment)->toBeNull()
        ->and($result->applied)->toBeFalse()
        ->and($result->fulfilment)->toBeNull()
        ->and($event->payment_id)->toBeNull()
        ->and($event->provider_reference)->toBe('fake_unknown')
        ->and($event->applied)->toBeFalse()
        ->and(Payment::query()->sole()->status)->toBe(PaymentState::Started)
        ->and($order->fresh()->status)->toBe(OrderStatus::AwaitingPayment);
});

test('the fake driver reports paid payments only and derives the reference from the idempotency key', function (array $payload) {
    app(FakePaymentDriver::class)->notification((string) json_encode($payload));
})->with([
    'failed' => [['reference' => 'fake_x', 'status' => 'failed']],
    'abandoned' => [['reference' => 'fake_x', 'status' => 'abandoned']],
    'no status' => [['reference' => 'fake_x']],
    'no reference' => [['status' => 'paid']],
    'empty reference' => [['reference' => '', 'status' => 'paid']],
    'no amount' => [['reference' => 'fake_x', 'status' => 'paid']],
])->throws(InvalidPaymentNotification::class);

test('starting the same fake payment twice gives the same reference and the demo page of the order', function () {
    $request = new PaymentRequest('key-1', 14000, 'PLN', 'Order 2026/K7Q2XM', 'https://example.test/back', '2026/K7Q2XM', null, 'https://example.test/error', 'jan@example.com', 'Jan Kowalski', 'pl');
    $driver = app(FakePaymentDriver::class);

    expect($driver->start($request)->reference)->toBe('fake_key-1')
        ->and($driver->start($request)->reference)->toBe('fake_key-1')
        ->and($driver->start($request)->url)->toBe(PortalRoutes::orderUrl('demo-payment', '2026-K7Q2XM'));
});

test('an invalid notification leaves no trace', function () {
    [$order] = awaitingOrder();
    $payment = app(PaymentCheckout::class)->begin($order)->payment;

    expect(fn () => app(PaymentNotifications::class)->handle(app(FakePaymentDriver::class), (string) json_encode(['reference' => $payment->provider_reference, 'status' => 'failed'])))
        ->toThrow(InvalidPaymentNotification::class);

    expect(PaymentEvent::query()->where('kind', PaymentEventKind::Notification->value)->count())->toBe(0)
        ->and($payment->fresh()->status)->toBe(PaymentState::Started);
});

test('the schema allows one payment per driver and operator reference', function () {
    [$order] = awaitingOrder();
    $payment = app(PaymentCheckout::class)->begin($order)->payment;

    Payment::query()->create([
        'order_id' => $order->id,
        'driver' => $payment->driver,
        'provider_reference' => $payment->provider_reference,
        'status' => PaymentState::Started,
        'amount_cents' => 1,
        'idempotency_key' => 'another-key',
    ]);
})->throws(QueryException::class);

test('the order pages belong to the account that placed the order: others and guests get nothing', function () {
    [$order, $angler] = awaitingOrder();
    app(PaymentCheckout::class)->begin($order);
    $stranger = OrderFixtures::angler('obcy@example.com');
    $before = Payment::query()->sole()->getAttributes();

    foreach (['status', 'demo-payment'] as $page) {
        $this->actingAs($stranger)->get(orderUrl($page, $order))->assertNotFound();
    }

    $this->actingAs($stranger)->post(orderUrl('payment', $order))->assertNotFound();
    $this->actingAs($stranger)->post(payUrl($order))->assertNotFound();

    // Numer nieistniejący i numer spoza alfabetu.
    $this->actingAs($angler)->get('/pl/zamowienie/2026-ZZZZZZ')->assertNotFound();
    $this->actingAs($angler)->get('/pl/zamowienie/2026-000000')->assertNotFound();

    expect(Payment::query()->sole()->getAttributes())->toBe($before)
        ->and($order->fresh()->status)->toBe(OrderStatus::AwaitingPayment);

    auth()->logout();

    $this->get(orderUrl('status', $order))->assertRedirect(route('login'));
    $this->get(orderUrl('demo-payment', $order))->assertRedirect(route('login'));
    $this->post(payUrl($order))->assertRedirect(route('login'));
    $this->post(orderUrl('payment', $order))->assertRedirect(route('login'));

    expect(Payment::query()->sole()->status)->toBe(PaymentState::Started);
});

test('the language switch of the order pages keeps the order number', function () {
    [$order, $angler] = awaitingOrder();
    app(PaymentCheckout::class)->begin($order);

    $this->actingAs($angler)->get(orderUrl('status', $order))->assertSee(orderUrl('status', $order, 'en'), false);
    $this->actingAs($angler)->get(orderUrl('demo-payment', $order, 'en'))->assertSee(orderUrl('demo-payment', $order, 'pl'), false);
});

test('a payment does not start once the company has lost its confirmation', function () {
    [$order] = awaitingOrder();
    TpayAccountsFake::start();
    $company = $order->fishery->company;
    $account = $company->paymentAccounts()->create(['sequence' => 1, 'driver' => 'tpay', 'provider_reference' => 'ACC-1', 'status' => CompanyAccountStatus::Withdrawn, 'tax_id' => $company->tin]);

    $outcome = app(PaymentCheckout::class)->begin($order);

    expect($outcome->succeeded)->toBeFalse()
        ->and($outcome->problem)->toBe(OrderProblem::OnlineSaleUnavailable)
        ->and(Payment::query()->count())->toBe(0)
        ->and($order->fresh()->hold_extended_at)->toBeNull();

    $account->update(['status' => CompanyAccountStatus::Verified]);
    expect(app(PaymentCheckout::class)->begin($order->fresh())->succeeded)->toBeTrue();

    // Wpłata już przyjęta domyka się mimo późniejszego cofnięcia.
    Payment::query()->sole()->update(['status' => PaymentState::Paid, 'paid_at' => now()]);
    $account->update(['status' => CompanyAccountStatus::Withdrawn]);
    app(PaymentCheckout::class)->begin($order->fresh());
    expect(Payment::query()->count())->toBe(1)->and($order->fresh()->status)->not->toBe(OrderStatus::AwaitingPayment);
});
