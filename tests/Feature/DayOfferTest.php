<?php

namespace Tests\Feature;

use App\Enums\DayHolderEffect;
use App\Enums\PermitHolding;
use App\Enums\PositionStatus;
use App\Enums\ReservationKind;
use App\Enums\SaleUnavailabilityReason;
use App\Models\Fishery;
use App\Models\LongTermPermit;
use App\Models\Position;
use App\Services\DayOffer;
use App\Services\DayPricing;
use App\Services\DaySellability;
use App\Services\FishingDayCalendar;
use App\Services\PositionPermitRequirement;
use App\Services\SaleOfferVerdict;
use App\Services\StayDescription;
use App\Services\StayOffer;
use App\Services\StayPriceExplanation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Tests\Support\ReservationFixtures;

/**
 * Warstwa oferty dnia (zadanie 084, ADR-040): sprzedawalność dniówki i wejściówki, wycena za osobę z ulgą posiadacza,
 * dzień łowiska w `FishingDayCalendar` i opis terminu. Zapis i kolizje — `DayBookingTest`.
 *
 * „Teraz" = śr 1.04.2026 12:00 w Warszawie; łowisko z `ReservationFixtures::dayFishery()` (dzień 5:00–22:00).
 *
 * ⚠️ Pomocnicze funkcje mają przedrostek `dayOffer…` — globalne funkcje Pesta są wspólne dla plików.
 */
beforeEach(function () {
    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:00', 'Europe/Warsaw'));
});

afterEach(function () {
    Date::setTestNow();
});

function dayOfferRefusal(Fishery $fishery, ?Position $position, string $date, ReservationKind $kind = ReservationKind::DayTicket): ?SaleUnavailabilityReason
{
    return (new DaySellability($fishery->fresh(), $position?->fresh()))->verdict($kind, $date)->reason;
}

function dayOfferKind(Fishery $fishery, DayHolderEffect $effect): LongTermPermit
{
    return LongTermPermit::factory()->forFishery($fishery)->create([
        'is_active' => true,
        'valid_from' => '2026-01-01',
        'valid_to' => '2026-12-31',
        'is_for_child' => false,
        'day_sale_holder_effect' => $effect->value,
    ])->fresh();
}

test('the day of a fishery is the day hours on that date, in the fishery timezone', function () {
    [$fishery] = ReservationFixtures::dayFishery();

    $window = (new FishingDayCalendar($fishery))->daySaleWindowOn('2026-04-03');

    expect($window->startsAt->toIso8601String())->toBe('2026-04-03T05:00:00+02:00')
        ->and($window->endsAt->toIso8601String())->toBe('2026-04-03T22:00:00+02:00')
        ->and($window->date->toDateString())->toBe('2026-04-03');

    $fishery->update(['day_sale_start_time' => null]);

    expect((new FishingDayCalendar($fishery->fresh()))->daySaleWindowOn('2026-04-03'))->toBeNull();
});

test('a day is sold only when the fishery sells the product and has day hours', function () {
    [$fishery, $position] = ReservationFixtures::dayFishery(['day_ticket_sale_enabled' => false]);

    expect(dayOfferRefusal($fishery, $position, '2026-04-03'))->toBe(SaleUnavailabilityReason::DaySaleDisabled)
        ->and(dayOfferRefusal($fishery, null, '2026-04-03', ReservationKind::DayPass))->toBeNull();

    $fishery->update(['day_ticket_sale_enabled' => true, 'day_sale_end_time' => null]);

    expect(dayOfferRefusal($fishery, $position, '2026-04-03'))->toBe(SaleUnavailabilityReason::DaySaleHoursNotConfigured);
});

test('a day sells within the sale periods of the nights', function () {
    [$fishery, $position] = ReservationFixtures::dayFishery();

    expect(dayOfferRefusal($fishery, $position, '2026-12-31'))->toBeNull()
        ->and(dayOfferRefusal($fishery, $position, '2027-01-01'))->toBe(SaleUnavailabilityReason::OutsideSalePeriod);
});

test('the horizon counts hours to the START of the day, closed boundary (082 R300)', function () {
    // 1.04 12:00 + 41 h = 3.04 05:00 — dzień 3.04 zaczyna się dokładnie na granicy.
    [$fishery, $position] = ReservationFixtures::dayFishery(['day_sale_horizon_hours' => 41]);

    expect(dayOfferRefusal($fishery, $position, '2026-04-03'))->toBeNull()
        ->and(dayOfferRefusal($fishery, $position, '2026-04-04'))->toBe(SaleUnavailabilityReason::BeyondSaleHorizon);

    $fishery->update(['day_sale_horizon_hours' => 40]);

    expect(dayOfferRefusal($fishery, $position, '2026-04-03'))->toBe(SaleUnavailabilityReason::BeyondSaleHorizon)
        // Dzień już rozpoczęty mieści się zawsze.
        ->and(dayOfferRefusal($fishery, $position, '2026-04-01'))->toBeNull();
});

test('the cut-off hour closes only the current day, and a finished day is never sold (082 R301)', function () {
    [$fishery, $position] = ReservationFixtures::dayFishery(['day_sale_cutoff_time' => '12:00:00']);

    // Granica domknięta: 12:00 to jeszcze można.
    expect(dayOfferRefusal($fishery, $position, '2026-04-01'))->toBeNull();

    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:01', 'Europe/Warsaw'));

    expect(dayOfferRefusal($fishery, $position, '2026-04-01'))->toBe(SaleUnavailabilityReason::DaySaleClosed)
        ->and(dayOfferRefusal($fishery, null, '2026-04-01', ReservationKind::DayPass))->toBe(SaleUnavailabilityReason::DaySaleClosed)
        ->and(dayOfferRefusal($fishery, $position, '2026-04-02'))->toBeNull();

    $fishery->update(['day_sale_cutoff_time' => null]);

    expect(dayOfferRefusal($fishery, $position, '2026-04-01'))->toBeNull()
        ->and(dayOfferRefusal($fishery, $position, '2026-03-31'))->toBe(SaleUnavailabilityReason::DaySaleClosed);
});

test('a day ticket needs a position in sale and, with designated positions only, a designated one', function () {
    [$fishery, $position] = ReservationFixtures::dayFishery(['day_ticket_selected_positions_only' => true]);

    expect(dayOfferRefusal($fishery, $position, '2026-04-03'))->toBe(SaleUnavailabilityReason::DayTicketNotOnPosition)
        // Wejściówka nie ma stanowiska — wyznaczanie jej nie dotyczy.
        ->and(dayOfferRefusal($fishery, null, '2026-04-03', ReservationKind::DayPass))->toBeNull();

    $position->update(['sells_day_tickets' => true]);

    expect(dayOfferRefusal($fishery, $position, '2026-04-03'))->toBeNull();

    $position->update(['status' => PositionStatus::Withdrawn]);

    expect(dayOfferRefusal($fishery, $position, '2026-04-03'))->toBe(SaleUnavailabilityReason::PositionWithdrawn);
});

test('a position for permit holders only is for them also as a day ticket', function () {
    [$fishery, $position] = ReservationFixtures::dayFishery();
    PositionPermitRequirement::sync($position, [dayOfferKind($fishery, DayHolderEffect::None)->id]);

    $offer = fn (PermitHolding $holding) => (new DayOffer($fishery->fresh(), $position->fresh(), holding: $holding))
        ->offer(ReservationKind::DayTicket, '2026-04-03');

    expect($offer(PermitHolding::None)->reason)->toBe(SaleUnavailabilityReason::PermitHoldersOnly)
        ->and($offer(PermitHolding::Holder)->available)->toBeTrue()
        // Wejściówka nie ma stanowiska, więc i wymogu.
        ->and((new DayOffer($fishery->fresh(), holding: PermitHolding::None))->offer(ReservationKind::DayPass, '2026-04-03')->available)->toBeTrue();
});

test('a day ticket is priced per person with the reservation fee; a day pass has no fee', function () {
    [$fishery] = ReservationFixtures::dayFishery();
    $pricing = new DayPricing($fishery);

    $ticket = $pricing->breakdown(ReservationKind::DayTicket, 2, 1);
    $pass = $pricing->breakdown(ReservationKind::DayPass, 1, 2);

    expect($ticket->subtotalInCents())->toBe(2 * 5000 + 2000)
        ->and($ticket->reservationFeeInCents)->toBe(1000)
        ->and($ticket->totalInCents())->toBe(13000)
        // Pusta stawka osoby towarzyszącej to 0 zł, nie brak ceny (083-R3).
        ->and($pass->totalInCents())->toBe(3000)
        ->and($pass->reservationFeeInCents)->toBe(0);
});

test('the holder discount follows the effect of the permit kind — none, reservation fee only, waived', function () {
    [$fishery] = ReservationFixtures::dayFishery();
    $pricing = new DayPricing($fishery);
    $total = fn (ReservationKind $kind, ?DayHolderEffect $effect): int => $pricing->breakdown($kind, 2, 1, $effect)->totalInCents();

    // Dniówka 2 łowiących + 1 towarzysząca: 100 + 20 + 10 opłaty = 130 zł.
    expect($total(ReservationKind::DayTicket, null))->toBe(13000)
        ->and($total(ReservationKind::DayTicket, DayHolderEffect::None))->toBe(13000)
        // Znika stawka łowiącego posiadacza — opłata rezerwacyjna i pozostałe osoby zostają.
        ->and($total(ReservationKind::DayTicket, DayHolderEffect::ReservationFeeOnly))->toBe(8000)
        // Znika stawka posiadacza i opłata rezerwacyjna.
        ->and($total(ReservationKind::DayTicket, DayHolderEffect::Waived))->toBe(7000)
        // Wejściówka bez opłaty rezerwacyjnej: „tylko opłata" daje posiadaczowi 0 zł.
        ->and($pricing->breakdown(ReservationKind::DayPass, 1, 0, DayHolderEffect::ReservationFeeOnly)->totalInCents())->toBe(0);
});

test('without the angler rate the day is not priced; the offer refuses it after the sale rules', function () {
    [$fishery, $position] = ReservationFixtures::dayFishery(['day_ticket_angler_price' => null]);

    $verdict = (new DayOffer($fishery, $position))->offer(ReservationKind::DayTicket, '2026-04-03');
    $notSold = (new DayOffer($fishery, $position))->offer(ReservationKind::DayTicket, '2027-01-01');

    expect($verdict->available)->toBeFalse()
        ->and($verdict->reason)->toBe(SaleUnavailabilityReason::NoDayPrice)
        ->and($verdict->isUnpriced())->toBeTrue()
        ->and($notSold->reason)->toBe(SaleUnavailabilityReason::OutsideSalePeriod);
});

test('the day and the stay verdicts answer through one interface', function () {
    [$fishery, $position] = ReservationFixtures::dayFishery();

    $day = (new DayOffer($fishery, $position))->offer(ReservationKind::DayTicket, '2026-04-03', 2);
    $stay = ReservationFixtures::bookableFishery()[1];
    $stayVerdict = (new StayOffer($stay))->offer('2026-04-03', 1);

    expect($day)->toBeInstanceOf(SaleOfferVerdict::class)
        ->and($stayVerdict)->toBeInstanceOf(SaleOfferVerdict::class)
        ->and($day->isAvailable())->toBeTrue()
        ->and($day->totalInCents())->toBe(11000)
        ->and($day->priceExplanation()?->totalInCents())->toBe(11000)
        ->and($stayVerdict->totalInCents())->toBe(7000)
        ->and($stayVerdict->priceExplanation()?->totalInCents())->toBe(7000);
});

test('the price explanation of a day lists the fee, the people and the holder discount', function () {
    [$fishery] = ReservationFixtures::dayFishery();
    $breakdown = (new DayPricing($fishery))->breakdown(ReservationKind::DayTicket, 2, 1, DayHolderEffect::ReservationFeeOnly);

    $explanation = StayPriceExplanation::ofDay($breakdown, 'Roczne');

    expect($explanation->stayLines)->toBe([
        ['label' => __('Reservation fee'), 'cents' => 1000],
        ['label' => __('Angler').' × 2', 'cents' => 10000],
        ['label' => __('Companion'), 'cents' => 2000],
        ['label' => __('Permit holder — angler price waived').' (Roczne)', 'cents' => -5000],
    ])->and($explanation->totalInCents())->toBe(8000)
        ->and($explanation->serviceLines)->toBe([]);
});

test('a day is described with the day hours, not with nights', function () {
    [$fishery] = ReservationFixtures::dayFishery();

    $description = StayDescription::forDay($fishery, '2026-04-03', ReservationKind::DayTicket);

    expect($description->range('pl'))->toBe(__(':day from :start until :end', ['day' => 'pt 3.04.2026', 'start' => '5:00', 'end' => '22:00']))
        ->and($description->nightsLabel())->toBe(__('Day ticket'))
        ->and($description->line('pl'))->toEndWith(' · '.__('Day ticket'));
});
