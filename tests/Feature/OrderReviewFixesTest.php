<?php

namespace Tests\Feature;

use App\Enums\AnglerLinkStatus;
use App\Enums\OrderProblem;
use App\Enums\OrderStatus;
use App\Enums\PaymentState;
use App\Enums\ReservationSource;
use App\Events\OrderPaid;
use App\Models\FisheryAngler;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationServiceItem;
use App\Models\ReservationSlot;
use App\Services\AnglerDetails;
use App\Services\Orders\OrderFulfilment;
use App\Services\Orders\OrderLifecycle;
use App\Services\Orders\OrderPermitRequest;
use App\Services\Payments\PaymentCheckout;
use App\Services\Permits\PermitSale;
use App\Services\Permits\PermitSaleRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Support\OrderFixtures;
use Tests\Support\ReservationFixtures;

/**
 * Poprawki po przeglądzie serii 065–078 — rdzeń zamówień i płatności (074/075): utracona blokada przy realizacji
 * i przy rozpoczęciu płatności, kolejność blokad wierszy przy ponownym zamówieniu i przy pozycji „dla dziecka",
 * brak drugiej płatności obok opłaconej.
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
 * Zapytania SQL wykonane przez `$action`, małymi literami — do sprawdzania KOLEJNOŚCI blokad wierszy.
 *
 * @return list<string>
 */
function reviewQueriesOf(callable $action): array
{
    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = strtolower($query->sql);
    });

    $action();

    return $queries;
}

/**
 * @param  list<string>  $queries
 */
function reviewQueryIndex(array $queries, callable $matches): int|false
{
    return collect($queries)->search($matches);
}

test('a reservation item whose hold rows are gone is refused and the paid order fails as a whole', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $order = OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position));

    // Blokadę usunął inny zapis (wygasła tuż przed realizacją), a zamówienie nadal „trzyma" według swojego terminu.
    ReservationSlot::query()->where('order_item_id', $order->items[0]->id)->delete();

    $outcome = app(OrderFulfilment::class)->fulfil($order);

    expect($outcome->succeeded)->toBeFalse()
        ->and($outcome->problem)->toBe(OrderProblem::FulfilmentRefused)
        ->and($order->fresh()->status)->toBe(OrderStatus::Failed)
        ->and($order->fresh()->failure_reason)->toContain('hold of the stay was lost')
        ->and(Reservation::query()->count())->toBe(0)
        ->and(ReservationSlot::query()->count())->toBe(0);
});

test('a reservation item that kept only a part of its slots is refused too', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $order = OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position));

    ReservationSlot::query()->where('order_item_id', $order->items[0]->id)->orderBy('id')->first()->delete();

    expect(app(OrderFulfilment::class)->fulfil($order)->problem)->toBe(OrderProblem::FulfilmentRefused)
        ->and($order->fresh()->status)->toBe(OrderStatus::Failed)
        ->and(Reservation::query()->count())->toBe(0);
});

test('the payment does not start for an order with a stay whose hold rows are gone', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $service = ReservationFixtures::service($fishery, $position, ['available_count' => 1]);
    $order = OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position, services: [$service->id => 1]));
    $deadline = $order->hold_expires_at->toIso8601String();

    ReservationSlot::query()->where('order_item_id', $order->items[0]->id)->delete();

    $outcome = app(OrderLifecycle::class)->beginPayment($order, ['regulations' => 7]);

    expect($outcome->succeeded)->toBeFalse()
        ->and($outcome->problem)->toBe(OrderProblem::HoldExpired)
        ->and($order->fresh()->hold_expires_at->toIso8601String())->toBe($deadline)
        ->and($order->fresh()->hold_extended_at)->toBeNull()
        ->and($order->fresh()->documents)->toBeNull()
        // Egzemplarze usług nie dostają terminu dłuższego niż zamówienie.
        ->and(ReservationServiceItem::query()->sole()->hold_expires_at->toIso8601String())->toBe($deadline)
        ->and(app(PaymentCheckout::class)->begin($order)->problem)->toBe(OrderProblem::HoldExpired)
        ->and(Payment::query()->count())->toBe(0);
});

test('an order with permits only starts the payment although it holds no slots', function () {
    [$fishery] = OrderFixtures::shop();
    $order = OrderFixtures::place(OrderFixtures::angler(), $fishery, permits: [OrderFixtures::permit($fishery)]);

    expect(app(OrderLifecycle::class)->beginPayment($order)->succeeded)->toBeTrue()
        ->and($order->fresh()->hold_extended_at)->not->toBeNull();
});

test('starting the payment locks the order row and then the position row before it moves the hold', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $order = OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position));

    $queries = reviewQueriesOf(fn () => app(OrderLifecycle::class)->beginPayment($order));

    $orderLock = reviewQueryIndex($queries, fn (string $sql): bool => str_contains($sql, 'from `orders`') && str_contains($sql, 'for update'));
    $positionLock = reviewQueryIndex($queries, fn (string $sql): bool => str_contains($sql, 'from `positions`') && str_contains($sql, 'for update'));
    $slotWrite = reviewQueryIndex($queries, fn (string $sql): bool => str_starts_with($sql, 'update `reservation_slots`'));

    expect($orderLock)->not->toBeFalse()
        ->and($positionLock)->not->toBeFalse()
        ->and($orderLock)->toBeLessThan($positionLock)
        ->and($positionLock)->toBeLessThan($slotWrite);
});

test('a new order locks the positions of the closed order and of the new stay before it frees the old hold', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $angler = OrderFixtures::angler();
    $first = OrderFixtures::place($angler, $fishery, OrderFixtures::stay($position));

    $queries = reviewQueriesOf(fn () => OrderFixtures::place($angler, $fishery, OrderFixtures::stay($position, '2026-05-20')));

    $ordersLock = reviewQueryIndex($queries, fn (string $sql): bool => str_contains($sql, 'from `orders`') && str_contains($sql, 'for update'));
    $positionLock = reviewQueryIndex($queries, fn (string $sql): bool => str_contains($sql, 'from `positions`') && str_contains($sql, 'for update'));
    $release = reviewQueryIndex($queries, fn (string $sql): bool => str_starts_with($sql, 'delete from `reservation_slots`'));

    expect($ordersLock)->not->toBeFalse()
        ->and($ordersLock)->toBeLessThan($positionLock)
        ->and($positionLock)->toBeLessThan($release)
        ->and($first->fresh()->status)->toBe(OrderStatus::Abandoned)
        ->and(ReservationSlot::query()->whereIn('order_item_id', $first->items->modelKeys())->count())->toBe(0);
});

test('an order with a permit for a child locks the guardian permits before the services of the stay', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $service = ReservationFixtures::service($fishery, $position, ['available_count' => 2]);
    $angler = OrderFixtures::angler();

    $guardianPermit = OrderFixtures::permit($fishery, ['name' => 'Opiekun 2026']);
    $sold = (new PermitSale)->sell(new PermitSaleRequest($fishery, $guardianPermit, new AnglerDetails($angler->name, $angler->email), ReservationSource::Operator));
    FisheryAngler::query()->whereKey($sold->purchase->fishery_angler_id)->update(['user_id' => $angler->id, 'status' => AnglerLinkStatus::Linked->value]);
    $child = OrderFixtures::permit($fishery, ['name' => 'Dziecko 2026', 'is_for_child' => true, 'price' => 100]);

    $queries = reviewQueriesOf(fn () => OrderFixtures::place(
        $angler,
        $fishery,
        OrderFixtures::stay($position, services: [$service->id => 1]),
        [new OrderPermitRequest($child, 'Staś Wędkarz')],
    ));

    $kindLock = reviewQueryIndex($queries, fn (string $sql): bool => str_contains($sql, 'from `long_term_permits`') && str_contains($sql, 'for update'));
    $purchaseLock = reviewQueryIndex($queries, fn (string $sql): bool => str_contains($sql, 'from `permit_purchases`') && str_contains($sql, 'for update'));
    $serviceLock = reviewQueryIndex($queries, fn (string $sql): bool => str_contains($sql, 'from `additional_services`') && str_contains($sql, 'for update'));

    expect($kindLock)->not->toBeFalse()
        ->and($serviceLock)->not->toBeFalse()
        ->and($kindLock)->toBeLessThan($purchaseLock)
        ->and($purchaseLock)->toBeLessThan($serviceLock)
        // Blokada z góry bierze wiersze po kluczu (pozwolenia opiekuna razem z kandydatami pobytu), rosnąco po id.
        ->and($queries[$purchaseLock])->toContain('`permit_purchases`.`id` in')
        ->and($queries[$purchaseLock])->toContain('order by `id` asc');
});

test('a paid payment of an order still awaiting gets no second payment — the fulfilment is finished instead', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $angler = OrderFixtures::angler();
    $order = OrderFixtures::place($angler, $fishery, OrderFixtures::stay($position));
    $payment = app(PaymentCheckout::class)->begin($order)->payment;

    // Awaria między zapisem płatności a realizacją: płatność opłacona, zamówienie nadal czeka.
    Payment::query()->whereKey($payment->id)->update(['status' => PaymentState::Paid->value, 'paid_at' => now()]);
    Event::fake([OrderPaid::class]);

    $outcome = app(PaymentCheckout::class)->begin($order);

    expect($outcome->succeeded)->toBeTrue()
        ->and($outcome->redirectUrl)->toBeNull()
        ->and($outcome->payment->id)->toBe($payment->id)
        ->and(Payment::query()->count())->toBe(1)
        ->and($order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and(Reservation::query()->where('fishery_id', $fishery->id)->count())->toBe(1);

    Event::assertDispatchedTimes(OrderPaid::class, 1);

    // Kolejne wejście niczego nie realizuje i nie rozgłasza drugi raz.
    app(PaymentCheckout::class)->begin($order);

    expect(Payment::query()->count())->toBe(1);
    Event::assertDispatchedTimes(OrderPaid::class, 1);
});

test('a paid payment found after the hold expired is finished as a late payment, not paid again', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $order = OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position));
    $payment = app(PaymentCheckout::class)->begin($order)->payment;
    Payment::query()->whereKey($payment->id)->update(['status' => PaymentState::Paid->value, 'paid_at' => now()]);

    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:45', 'Europe/Warsaw'));

    expect(app(PaymentCheckout::class)->begin($order)->succeeded)->toBeTrue()
        ->and(Payment::query()->count())->toBe(1)
        ->and($order->fresh()->status)->toBe(OrderStatus::Paid);
});

test('the payment of a closed order is refused and no payment row is created', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $order = OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position));
    app(OrderLifecycle::class)->abandon($order);

    expect(app(PaymentCheckout::class)->begin($order)->problem)->toBe(OrderProblem::NotAwaitingPayment)
        ->and(Payment::query()->count())->toBe(0)
        ->and(Order::query()->whereKey($order->id)->value('hold_extended_at'))->toBeNull();
});
