<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\ReservationKind;
use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Enums\SlotType;
use App\Models\Fishery;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Position;
use App\Models\Reservation;
use App\Models\ReservationSlot;
use App\Models\User;
use App\Services\AmountFormatter;
use App\Services\DayPassCounter;
use App\Services\Orders\DayPurchaseState;
use App\Services\Orders\OrderDayRequest;
use App\Services\Orders\OrderFulfilment;
use App\Services\Orders\OrderPlacement;
use App\Services\Orders\OrderRequest;
use App\Services\Orders\OrderSummary;
use App\Services\PortalRoutes;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Support\OrderFixtures;

/**
 * Zakup online dniówki i wejściówki (zadanie 086, część B): konfigurator dnia (086-R5), trasy PL/EN, pozycja zamówienia
 * dnia w wersji migawki 2 (086-R9) — dniówka blokuje stanowisko slotem dnia, wejściówka niczego nie blokuje —
 * realizacja przez `ReservationBooking::fulfil()`, licznik wejściówek dopiero po zapłacie (R7), „Moje rezerwacje".
 *
 * „Dziś" = śr 01.04.2026 12:00 (Warszawa); łowisko z `OrderFixtures::shop()` z dniówkami: dzień 5:00–22:00, dniówka
 * 50 zł za łowiącego + 20 zł za towarzyszącą + 10 zł opłaty, wejściówka 30 zł za łowiącego; dzień wzorcowy śr 13.05.2026.
 *
 * ⚠️ Pomocnicze funkcje mają przyrostek `086` — globalne funkcje Pesta są wspólne dla plików.
 */
beforeEach(function () {
    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:00', 'Europe/Warsaw'));
    config(['orders.hold_minutes' => 15, 'orders.payment_extension_minutes' => 15]);
    Mail::fake();
});

afterEach(function () {
    Date::setTestNow();
});

/**
 * @param  array<string, mixed>  $attributes
 * @return array{0: Fishery, 1: Position, 2: User}
 */
function dayShop086(array $attributes = []): array
{
    return OrderFixtures::shop(array_merge([
        'day_ticket_sale_enabled' => true,
        'day_pass_sale_enabled' => true,
        'day_sale_start_time' => '05:00:00',
        'day_sale_end_time' => '22:00:00',
        'day_ticket_angler_price' => 50,
        'day_ticket_companion_price' => 20,
        'day_ticket_reservation_fee' => 10,
        'day_pass_angler_price' => 30,
    ], $attributes));
}

function dayUrl086(Fishery $fishery, ReservationKind $kind, ?Position $position, string $date = '2026-05-13', int $anglers = 1, int $companions = 0, string $locale = 'pl'): string
{
    return PortalRoutes::dayPurchaseUrl($fishery, new DayPurchaseState($kind, $position?->getKey(), $date, $anglers, $companions), $locale);
}

/**
 * „Dalej — podsumowanie" — POST zalogowanego konta.
 *
 * @param  array<string, mixed>  $fields
 */
function dayStore086(User $angler, Fishery $fishery, ReservationKind $kind, array $fields): TestResponse
{
    return test()->actingAs($angler)->post(
        route(PortalRoutes::dayPurchaseRouteName($kind, 'pl').'.store', ['fishery' => $fishery->slug]),
        $fields,
    );
}

function orderPage086(string $page, Order $order): string
{
    return PortalRoutes::orderUrl($page, $order->routeNumber(), 'pl');
}

function payDemo086(User $angler, Order $order): void
{
    test()->actingAs($angler)->post(orderPage086('payment', $order), ['consents' => []])
        ->assertRedirect(orderPage086('demo-payment', $order));
    test()->actingAs($angler)->post(route(PortalRoutes::orderRouteName('demo-payment', 'pl').'.pay', ['order' => $order->routeNumber()]))
        ->assertRedirect(orderPage086('status', $order));
}

function money086(Fishery $fishery, int $cents): string
{
    return AmountFormatter::forVisitor($cents, $fishery->currency?->name);
}

test('the angler buys a day ticket: configurator, order holding a day slot, payment, reservation in the account', function () {
    [$fishery, $position] = dayShop086();
    $angler = OrderFixtures::angler();
    $url = dayUrl086($fishery, ReservationKind::DayTicket, $position);

    expect($url)->toContain('/pl/dniowka/'.$fishery->slug)
        ->and(dayUrl086($fishery, ReservationKind::DayTicket, $position, locale: 'en'))->toContain('/en/day-ticket/'.$fishery->slug);

    $this->get($url)->assertOk()
        ->assertSee('data-day-purchase="day_ticket"', false)
        ->assertSee(money086($fishery, 6000))
        ->assertDontSee('data-day-pass-where', false)
        ->assertSee('data-day-sign-in', false);

    $this->actingAs($angler)->get($url)->assertOk()->assertSee('data-day-next', false);

    dayStore086($angler, $fishery, ReservationKind::DayTicket, ['position' => $position->getKey(), 'date' => '2026-05-13', 'anglers' => 1, 'companions' => 0])
        ->assertRedirect();

    $order = Order::query()->with('items')->sole();
    $item = $order->items->sole();
    $slot = ReservationSlot::query()->sole();

    expect($order->status)->toBe(OrderStatus::AwaitingPayment)
        ->and($order->total_cents)->toBe(6000)
        ->and($item->snapshot['schema_version'])->toBe(OrderItem::SNAPSHOT_VERSION)
        ->and(OrderItem::SNAPSHOT_VERSION)->toBe(2)
        ->and($item->dayKind())->toBe(ReservationKind::DayTicket)
        ->and($item->position_id)->toBe($position->id)
        ->and($item->first_night_on->toDateString())->toBe('2026-05-13')
        ->and($item->snapshot['terms']['day'])->not->toBeNull()
        // Blokada dniówki: slot dnia 5:00–22:00 bez rezerwacji.
        ->and($slot->slot_type)->toBe(SlotType::DayTicket)
        ->and($slot->reservation_id)->toBeNull()
        ->and($slot->starts_at->setTimezone('Europe/Warsaw')->format('Y-m-d H:i'))->toBe('2026-05-13 05:00')
        ->and($slot->ends_at->setTimezone('Europe/Warsaw')->format('Y-m-d H:i'))->toBe('2026-05-13 22:00')
        ->and(OrderSummary::configuratorUrl($order))->toContain('/pl/dniowka/');

    $this->actingAs($angler)->get(orderPage086('summary', $order))->assertOk()->assertSee($position->name)->assertSee(ReservationKind::DayTicket->label());

    payDemo086($angler, $order);

    $reservation = Reservation::query()->with('terms')->sole();

    expect($order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and($reservation->kind)->toBe(ReservationKind::DayTicket)
        ->and($reservation->status)->toBe(ReservationStatus::Confirmed)
        ->and($reservation->source)->toBe(ReservationSource::Online)
        ->and($reservation->position_id)->toBe($position->id)
        ->and($reservation->terms->total_cents)->toBe(6000)
        ->and(ReservationSlot::query()->sole()->reservation_id)->toBe($reservation->id);

    $this->actingAs($angler)->get(PortalRoutes::accountUrl('reservation', 'pl', $reservation->id))
        ->assertOk()
        ->assertSee('data-account-day', false)
        ->assertSee(ReservationKind::DayTicket->label());
});

test('a day ticket held by an unpaid order is taken for the next angler', function () {
    [$fishery, $position] = dayShop086();
    $first = OrderFixtures::angler();
    $second = OrderFixtures::angler('drugi@example.com');

    dayStore086($first, $fishery, ReservationKind::DayTicket, ['position' => $position->getKey(), 'date' => '2026-05-13', 'anglers' => 1, 'companions' => 0]);

    $this->actingAs($second)->get(dayUrl086($fishery, ReservationKind::DayTicket, $position))
        ->assertOk()
        ->assertSee('data-day-refusal', false)
        ->assertDontSee('data-day-next', false);

    // Dzień obok jest wolny — blokada obejmuje wyłącznie godziny dnia.
    $this->actingAs($second)->get(dayUrl086($fishery, ReservationKind::DayTicket, $position, '2026-05-15'))
        ->assertOk()
        ->assertDontSee('data-day-refusal', false);
});

test('a day pass holds nothing, says it guarantees no place, and counts only after payment', function () {
    [$fishery] = dayShop086();
    $angler = OrderFixtures::angler();
    $url = dayUrl086($fishery, ReservationKind::DayPass, null, anglers: 2, companions: 1);

    expect($url)->toContain('/pl/wejsciowka/'.$fishery->slug);

    $this->get($url)->assertOk()
        ->assertSee('data-day-purchase="day_pass"', false)
        ->assertSee('data-day-pass-where', false)
        ->assertSee(money086($fishery, 6000));

    dayStore086($angler, $fishery, ReservationKind::DayPass, ['date' => '2026-05-13', 'anglers' => 2, 'companions' => 1])->assertRedirect();

    $order = Order::query()->with('items')->sole();
    $item = $order->items->sole();

    expect($item->dayKind())->toBe(ReservationKind::DayPass)
        ->and($item->position_id)->toBeNull()
        ->and($item->snapshot['slots'])->toBe([])
        ->and(ReservationSlot::query()->count())->toBe(0)
        // Zamówienie w toku się nie liczy (R7).
        ->and(DayPassCounter::on($fishery, '2026-05-13'))->toBe(0);

    payDemo086($angler, $order);

    $reservation = Reservation::query()->sole();

    expect($reservation->kind)->toBe(ReservationKind::DayPass)
        ->and($reservation->position_id)->toBeNull()
        ->and(DayPassCounter::on($fishery, '2026-05-13'))->toBe(3);

    $this->actingAs($angler)->get(PortalRoutes::accountUrl('reservations', 'pl'))->assertOk()->assertSee(ReservationKind::DayPass->label());
});

test('the order of a day refuses a request carrying both a stay and a day', function () {
    [$fishery, $position] = dayShop086();

    new OrderRequest(
        OrderFixtures::angler(),
        $fishery,
        OrderFixtures::stay($position),
        [],
        null,
        new OrderDayRequest(ReservationKind::DayTicket, $position, '2026-05-13'),
    );
})->throws(\InvalidArgumentException::class);

test('the day ticket frozen in the order item keeps the day refund tiers', function () {
    [$fishery, $position] = dayShop086(['day_sale_refund_policy' => [['days' => 2, 'percent' => 50]]]);
    $angler = OrderFixtures::angler();

    $outcome = app(OrderPlacement::class)->place(new OrderRequest($angler, $fishery, null, [], null, new OrderDayRequest(ReservationKind::DayTicket, $position->fresh(), '2026-05-13')));

    expect($outcome->succeeded)->toBeTrue($outcome->message() ?? '')
        ->and($outcome->order?->items()->sole()->snapshot['terms']['refund_policy'])->toBe([['days' => 2, 'percent' => 50]]);
});

test('a day that cannot be sold online refuses the order and leaves nothing behind', function () {
    [$fishery, $position] = dayShop086(['day_ticket_sale_enabled' => false]);
    $angler = OrderFixtures::angler();

    $this->get(dayUrl086($fishery, ReservationKind::DayTicket, $position))->assertOk()->assertSee('data-day-refusal', false);

    dayStore086($angler, $fishery, ReservationKind::DayTicket, ['position' => $position->getKey(), 'date' => '2026-05-13', 'anglers' => 1, 'companions' => 0])
        ->assertRedirect();

    expect(Order::query()->count())->toBe(0)->and(ReservationSlot::query()->count())->toBe(0);
});

test('a late payment of a day ticket retakes the day when it is still free and fails when someone took it (R117, review 081–087)', function () {
    [$fishery, $position] = dayShop086();
    $first = OrderFixtures::angler();
    $second = OrderFixtures::angler('drugi@example.com');
    $fields = ['position' => $position->getKey(), 'date' => '2026-05-13', 'anglers' => 1, 'companions' => 0];

    // Dzień nadal wolny — spóźniona płatność odzyskuje slot dnia z migawki i kończy się rezerwacją.
    dayStore086($first, $fishery, ReservationKind::DayTicket, $fields);
    $late = Order::query()->sole();
    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:45', 'Europe/Warsaw'));

    expect(app(OrderFulfilment::class)->fulfil($late)->succeeded)->toBeTrue()
        ->and($late->fresh()->status)->toBe(OrderStatus::Paid)
        ->and(Reservation::query()->sole()->kind)->toBe(ReservationKind::DayTicket)
        ->and(ReservationSlot::query()->sole()->slot_type)->toBe(SlotType::DayTicket);

    // Inny dzień: blokada wygasła, a w tym czasie dzień kupił ktoś inny — spóźniona płatność nie dostaje dnia.
    dayStore086($first, $fishery, ReservationKind::DayTicket, ['date' => '2026-05-15'] + $fields);
    $expired = Order::query()->latest('id')->first();
    Date::setTestNow(CarbonImmutable::parse('2026-04-01 13:30', 'Europe/Warsaw'));
    dayStore086($second, $fishery, ReservationKind::DayTicket, ['date' => '2026-05-15'] + $fields)->assertRedirect();

    expect(app(OrderFulfilment::class)->fulfil($expired)->succeeded)->toBeFalse()
        ->and(Reservation::query()->count())->toBe(1)
        ->and(ReservationSlot::query()->whereNull('reservation_id')->sole()->order_item_id)->not->toBe($expired->items()->sole()->id);
});
