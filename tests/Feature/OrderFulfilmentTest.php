<?php

namespace Tests\Feature;

use App\Enums\AnglerLinkStatus;
use App\Enums\OrderItemKind;
use App\Enums\OrderProblem;
use App\Enums\OrderStatus;
use App\Enums\PositionStatus;
use App\Enums\ReservationSource;
use App\Models\FisheryAngler;
use App\Models\Order;
use App\Models\Position;
use App\Models\ReservationSlot;
use App\Services\AnglerDetails;
use App\Services\Booking\StayHold;
use App\Services\Orders\Fulfilment\OrderItemFulfillers;
use App\Services\Orders\OrderFulfilment;
use App\Services\Orders\OrderPermitRequest;
use App\Services\Permits\PermitSale;
use App\Services\Permits\PermitSaleRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use LogicException;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\OrderFixtures;
use Tests\Support\ReservationFixtures;

/**
 * Realizacja opłaconego zamówienia (zadanie 074, ADR-036 R1) — kontrakt realizacji pozycji na zaślepkach:
 * realizatory rezerwacji i pozwolenia dostarczają zadania 076 i 077.
 */
beforeEach(function () {
    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:00', 'Europe/Warsaw'));
    config(['orders.hold_minutes' => 15, 'orders.payment_extension_minutes' => 15]);
});

afterEach(function () {
    Date::setTestNow();
});

test('a paid order fulfils every item from one place: own permits, child permits, then the reservation', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $angler = OrderFixtures::angler();

    // Opiekun ma już własne pozwolenie (relacja połączona z kontem) — bez niego pozwolenie dziecka nie przejdzie.
    $guardianPermit = OrderFixtures::permit($fishery, ['name' => 'Opiekun 2026']);
    $sold = (new PermitSale)->sell(new PermitSaleRequest($fishery, $guardianPermit, new AnglerDetails($angler->name, $angler->email), ReservationSource::Operator));
    FisheryAngler::query()->whereKey($sold->purchase->fishery_angler_id)->update(['user_id' => $angler->id, 'status' => AnglerLinkStatus::Linked->value]);

    $child = OrderFixtures::permit($fishery, ['name' => 'Dziecko 2026', 'is_for_child' => true, 'price' => 100]);
    $own = OrderFixtures::permit($fishery, ['name' => 'Nocne 2026', 'price' => 200]);
    $order = OrderFixtures::place($angler, $fishery, OrderFixtures::stay($position), [new OrderPermitRequest($child, 'Staś Wędkarz'), $own]);
    $items = $order->items->keyBy(fn ($item) => $item->kind->value.($item->child_name === null ? '' : '-child'));
    $calls = [];
    OrderFixtures::stubFulfillers($calls);

    $outcome = app(OrderFulfilment::class)->fulfil($order);

    expect($outcome->succeeded)->toBeTrue()
        ->and($calls)->toBe(['permit:'.$items['permit']->id, 'permit:'.$items['permit-child']->id, 'reservation:'.$items['reservation']->id])
        ->and($order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and($order->fresh()->paid_at)->not->toBeNull()
        ->and(ReservationSlot::query()->whereNotNull('order_item_id')->count())->toBe(0);

    // Powtórzone powiadomienie o płatności niczego nie realizuje drugi raz.
    $again = app(OrderFulfilment::class)->fulfil($order);

    expect($again->succeeded)->toBeTrue()
        ->and($calls)->toHaveCount(3);
});

test('a refusal of one item rolls back every item and the order fails (all or nothing)', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $permit = OrderFixtures::permit($fishery);
    $order = OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position), [$permit]);
    $calls = [];
    OrderFixtures::stubFulfillers($calls, refuse: OrderItemKind::Reservation);

    $outcome = app(OrderFulfilment::class)->fulfil($order);
    $failed = $order->fresh();

    expect($outcome->succeeded)->toBeFalse()
        ->and($outcome->problem)->toBe(OrderProblem::FulfilmentRefused)
        ->and($outcome->order?->status)->toBe(OrderStatus::Failed)
        // Pozwolenie zostało „zapisane" przed odmową rezerwacji — i wycofane razem z nią.
        ->and($calls)->toHaveCount(2)
        ->and($failed->documents)->toBeNull()
        ->and($failed->status)->toBe(OrderStatus::Failed)
        ->and($failed->failed_at)->not->toBeNull()
        ->and($failed->paid_at)->toBeNull()
        ->and($failed->failure_reason)->toContain('fulfilment_refused')
        ->and(ReservationSlot::query()->count())->toBe(0);

    $entry = Activity::query()->where('log_name', Order::LOG_NAME)->where('subject_id', $order->id)->where('subject_type', Order::class)->latest('id')->first();

    expect($entry->attribute_changes['attributes']['status'])->toBe(OrderStatus::Failed->value)
        ->and($entry->attribute_changes['attributes']['failure_reason'])->toContain('refused by the stub');

    // Nieudane zamówienie nie realizuje się przy kolejnym powiadomieniu.
    expect(app(OrderFulfilment::class)->fulfil($order)->problem)->toBe(OrderProblem::NotAwaitingPayment)
        ->and($calls)->toHaveCount(2);
});

test('a late payment takes the hold again when the resources are still free', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $permit = OrderFixtures::permit($fishery, ['sales_limit' => 1]);
    $order = OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position), [$permit]);
    $calls = [];
    $held = null;
    OrderFixtures::stubFulfillers($calls);

    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:40', 'Europe/Warsaw'));
    $this->artisan('reservations:expire')->assertSuccessful();

    expect($order->fresh()->status)->toBe(OrderStatus::Expired)
        ->and(ReservationSlot::query()->count())->toBe(0);

    $outcome = app(OrderFulfilment::class)->fulfil($order);

    expect($outcome->succeeded)->toBeTrue()
        ->and($calls)->toHaveCount(2)
        ->and($order->fresh()->status)->toBe(OrderStatus::Paid)
        // Kwota z chwili zamówienia — bez ponownej wyceny (R50, R117).
        ->and($order->fresh()->total_cents)->toBe(14000 + 45000);
});

test('a late payment fails the order when the term was taken in the meantime', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $order = OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position));
    $calls = [];
    OrderFixtures::stubFulfillers($calls);

    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:40', 'Europe/Warsaw'));
    $reservation = ReservationFixtures::book($position, '2026-05-14', 1);

    $outcome = app(OrderFulfilment::class)->fulfil($order);

    expect($outcome->succeeded)->toBeFalse()
        ->and($outcome->problem)->toBe(OrderProblem::ResourcesTaken)
        ->and($calls)->toBe([])
        ->and($order->fresh()->status)->toBe(OrderStatus::Failed)
        ->and($order->fresh()->failure_reason)->toContain('resources_taken')
        // Rezerwacja operatora zostaje nietknięta, a po zamówieniu nie zostaje żaden slot.
        ->and($reservation->slots()->count())->toBe(1)
        ->and(ReservationSlot::query()->count())->toBe(1);
});

test('a late payment fails the order when the service units or the permit limit are gone', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $other = Position::factory()->create(['fishery_id' => $fishery->id, 'status' => PositionStatus::Available]);
    $service = ReservationFixtures::service($fishery, $position, ['available_count' => 1]);
    $other->additionalServices()->attach($service->id, ['is_required' => false]);
    $permit = OrderFixtures::permit($fishery, ['sales_limit' => 1]);
    $withService = OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position, services: [$service->id => 1]));
    $withPermit = OrderFixtures::place(OrderFixtures::angler('inny@example.com'), $fishery, permits: [$permit]);
    $calls = [];
    OrderFixtures::stubFulfillers($calls);

    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:40', 'Europe/Warsaw'));
    ReservationFixtures::book($other, '2026-05-13', 1, ['services' => [$service->id => 1]]);
    (new PermitSale)->sell(new PermitSaleRequest($fishery, $permit->fresh(), new AnglerDetails('Jan Kowalski', 'jan@example.com'), ReservationSource::Operator));

    expect(app(OrderFulfilment::class)->fulfil($withService)->problem)->toBe(OrderProblem::ResourcesTaken)
        ->and(app(OrderFulfilment::class)->fulfil($withPermit)->problem)->toBe(OrderProblem::ResourcesTaken)
        ->and($withService->fresh()->status)->toBe(OrderStatus::Failed)
        ->and($withPermit->fresh()->status)->toBe(OrderStatus::Failed)
        ->and($calls)->toBe([]);
});

test('an item kind without a fulfiller is a configuration error and leaves the order awaiting payment', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $order = OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position));
    app()->forgetInstance(OrderItemFulfillers::class);

    expect(fn () => app(OrderFulfilment::class)->fulfil($order))->toThrow(LogicException::class)
        ->and($order->fresh()->status)->toBe(OrderStatus::AwaitingPayment)
        ->and(ReservationSlot::query()->whereNotNull('order_item_id')->count())->toBe(2);
});

test('the reservation takes over the held slots of its order item', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $service = ReservationFixtures::service($fishery, $position, ['available_count' => 1]);
    $order = OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position, services: [$service->id => 1]));
    // Dowolna rezerwacja tego łowiska jako nowy właściciel wierszy — realizator pozycji rezerwacji przyjdzie w 076.
    $reservation = ReservationFixtures::book($position, '2026-06-10', 1);

    StayHold::transfer($order->items[0], $reservation);

    expect($reservation->slots()->count())->toBe(3)
        ->and($reservation->serviceItems()->count())->toBe(1)
        ->and($reservation->slots()->whereNotNull('hold_expires_at')->count())->toBe(0)
        ->and($order->items[0]->slots()->count())->toBe(0);
});
