<?php

namespace Tests\Feature;

use App\Enums\OrderItemKind;
use App\Services\StayDescription;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Tests\Support\OrderFixtures;
use Tests\Support\ReservationFixtures;
use Tests\Support\StayFixtures;

/*
 * Opis pobytu dla człowieka (zadanie 080, R280): przyjazd i wyjazd z godzinami doby, w strefie łowiska.
 *
 * ⚠️ Dwa źródła chwil, jeden format (R281): zakres niezapisany bierze godziny z ustawień łowiska, pobyt zapisany —
 * wyłącznie ze swojego przedziału. Test „po zmianie godzin doby" pilnuje, że zapisany pobyt nie zmienia historii.
 *
 * „Dziś" = pon 04.05.2026; 13.05.2026 to środa, 15.05.2026 — piątek.
 */
beforeEach(function () {
    Date::setTestNow(CarbonImmutable::parse('2026-05-04 12:00', 'Europe/Warsaw'));
    app()->setLocale('pl');
});

test('an unsaved range is described with the fishing day hours of the fishery', function () {
    [$fishery] = StayFixtures::fisheryWithPosition(['day_start_time' => '14:00:00', 'day_end_time' => '11:30:00']);

    $stay = StayDescription::forNights($fishery, '2026-05-13', 2);

    expect($stay->arrivalLabel())->toBe('śr 13.05.2026 od 14:00')
        ->and($stay->departureLabel())->toBe('pt 15.05.2026 do 11:30')
        ->and($stay->nightsLabel())->toBe('2 doby')
        ->and($stay->range())->toBe('śr 13.05.2026 od 14:00 → pt 15.05.2026 do 11:30')
        ->and($stay->line())->toBe('śr 13.05.2026 od 14:00 → pt 15.05.2026 do 11:30 · 2 doby')
        ->and($stay->arrivalTime())->toBe('14:00')
        ->and($stay->departureTime())->toBe('11:30')
        ->and($stay->nights)->toBe(2);
});

test('the description follows the requested language', function () {
    [$fishery] = StayFixtures::fisheryWithPosition();

    app()->setLocale('en');

    expect(StayDescription::forNights($fishery, '2026-05-13', 1)->line())
        ->toBe('Wed 13.05.2026 from 15:00 → Thu 14.05.2026 until 15:00 · 1 night');
});

test('the hours are shown in the fishery time zone, not the application one', function () {
    config(['app.timezone' => 'UTC']);
    [$fishery] = StayFixtures::fisheryWithPosition(['timezone' => 'Pacific/Auckland']);

    $stay = StayDescription::forNights($fishery, CarbonImmutable::parse('2026-05-13', 'UTC'), 1);

    // 15:00 w Auckland to 03:00 UTC — opis pokazuje zegar łowiska i jego dzień.
    expect($stay->range())->toBe('śr 13.05.2026 od 15:00 → czw 14.05.2026 do 15:00')
        ->and($stay->arrival->utc()->toDateTimeString())->toBe('2026-05-13 03:00:00');
});

test('a fishery without fishing day hours has no description of an unsaved range', function () {
    [$fishery] = StayFixtures::fisheryWithPosition();
    $fishery->forceFill(['day_start_time' => null, 'day_end_time' => null]);

    expect(StayDescription::forNights($fishery, '2026-05-13', 2))->toBeNull();
});

test('a range never has fewer than one night', function () {
    [$fishery] = StayFixtures::fisheryWithPosition();

    $stay = StayDescription::forNights($fishery, '2026-05-13', 0);

    expect($stay->nights)->toBe(1)
        ->and($stay->departureLabel())->toBe('czw 14.05.2026 do 15:00');
});

test('a saved reservation keeps its own hours after the fishery changes the fishing day', function () {
    [$fishery, $position] = ReservationFixtures::bookableFishery();
    $reservation = ReservationFixtures::book($position, '2026-05-13', 2);

    $fishery->update(['day_start_time' => '10:00:00', 'day_end_time' => '09:00:00']);

    $saved = StayDescription::ofReservation($reservation->fresh());

    expect($saved->line())->toBe('śr 13.05.2026 od 15:00 → pt 15.05.2026 do 15:00 · 2 doby')
        // Nowy zakres tego samego łowiska mówi już nowymi godzinami — to dwa różne źródła.
        ->and(StayDescription::forNights($fishery->fresh(), '2026-05-13', 2)->line())
        ->toBe('śr 13.05.2026 od 10:00 → pt 15.05.2026 do 09:00 · 2 doby');
});

test('a saved reservation is described in the fishery time zone', function () {
    [, $position] = ReservationFixtures::bookableFishery(['timezone' => 'Pacific/Auckland']);
    $reservation = ReservationFixtures::book($position, '2026-05-13', 1);

    expect(StayDescription::ofReservation($reservation->fresh())->range())
        ->toBe('śr 13.05.2026 od 15:00 → czw 14.05.2026 do 15:00');
});

test('an order item is described from its frozen interval', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $order = OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position, '2026-05-13', 2));

    $fishery->update(['day_start_time' => '10:00:00', 'day_end_time' => '09:00:00']);

    $order = $order->fresh();
    $item = $order->items->firstWhere('kind', OrderItemKind::Reservation);

    expect(StayDescription::ofOrderItem($item, $order)->line())
        ->toBe('śr 13.05.2026 od 15:00 → pt 15.05.2026 do 15:00 · 2 doby');
});

test('an order item without a stay interval has no description', function () {
    [$fishery] = OrderFixtures::shop();
    $order = OrderFixtures::place(OrderFixtures::angler(), $fishery, permits: [OrderFixtures::permit($fishery)]);

    expect(StayDescription::ofOrderItem($order->items->first(), $order))->toBeNull();
});
