<?php

namespace Tests\Feature;

use App\Enums\BookingProblem;
use App\Enums\CancellationReason;
use App\Enums\DayHolderEffect;
use App\Enums\PaymentStatus;
use App\Enums\ReservationKind;
use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Enums\SaleUnavailabilityReason;
use App\Enums\SlotType;
use App\Enums\TermsExceptionKind;
use App\Models\Fishery;
use App\Models\LongTermPermit;
use App\Models\PermitPurchase;
use App\Models\ReservationTerms;
use App\Services\AnglerDetails;
use App\Services\Booking\BookingChange;
use App\Services\Booking\CancellationRequest;
use App\Services\Booking\ReservationBooking;
use App\Services\DayPassCounter;
use App\Services\Permits\MostFavourablePermit;
use App\Services\Permits\PermitEntitlements;
use App\Services\Permits\PermitSale;
use App\Services\Permits\PermitSaleRequest;
use App\Services\PositionPermitRequirement;
use App\Services\StayDescription;
use App\Services\StayOffer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use Tests\Support\ReservationFixtures;

/**
 * Ścieżka zapisu dnia (zadanie 084): dniówka i wejściówka przez `ReservationBooking::bookDay()`, kolizje z dobami
 * w obie strony (ADR-025 pkt 3, luki akceptowane), pojemność, wymóg pozwolenia i najkorzystniejsze pozwolenie (084-R6),
 * limity pozwolenia tylko dla dób (084-R9), zamrożone warunki w wersji 4 i licznik wejściówek (084-R8).
 *
 * „Teraz" = śr 1.04.2026 12:00 w Warszawie; łowisko z `ReservationFixtures::dayFishery()` — doba 15:00 → 15:00,
 * dzień 5:00–22:00, dniówka 50 zł + 20 zł towarzysząca + 10 zł opłaty, wejściówka 30 zł.
 *
 * ⚠️ Pomocnicze funkcje mają przedrostek `dayBooking…` — globalne funkcje Pesta są wspólne dla plików.
 */
beforeEach(function () {
    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:00', 'Europe/Warsaw'));
    Mail::fake();
});

afterEach(function () {
    Date::setTestNow();
});

function dayBookingKind(Fishery $fishery, DayHolderEffect $effect, array $attributes = []): LongTermPermit
{
    return LongTermPermit::factory()->forFishery($fishery)->create(array_merge([
        'name' => 'Roczne '.$effect->value,
        'is_active' => true,
        'valid_from' => '2026-01-01',
        'valid_to' => '2026-12-31',
        'price' => 100,
        'sales_limit' => null,
        'is_for_child' => false,
        'max_active_reservations' => null,
        'max_nights_per_month' => null,
        'day_sale_holder_effect' => $effect->value,
    ], $attributes))->fresh();
}

/** Pozwolenie Jana Kowalskiego (jan@example.com) — wpis operatora, od razu aktywne i opłacone (uprawnia, 087). */
function dayBookingPermit(Fishery $fishery, LongTermPermit $kind): PermitPurchase
{
    $outcome = (new PermitSale)->sell(new PermitSaleRequest(
        fishery: $fishery,
        permit: $kind,
        angler: new AnglerDetails('Jan Kowalski', 'jan@example.com', '+48500100200'),
        source: ReservationSource::Operator,
        paymentStatus: PaymentStatus::Paid,
    ));
    expect($outcome->succeeded)->toBeTrue($outcome->message() ?? '');

    return $outcome->purchase->fresh();
}

test('a day ticket is saved with a day slot, the day in the term columns and frozen day terms', function () {
    [$fishery, $position] = ReservationFixtures::dayFishery();

    $reservation = ReservationFixtures::bookDay($fishery, $position, '2026-04-03', ['anglers' => 2, 'companions' => 1]);

    expect($reservation->kind)->toBe(ReservationKind::DayTicket)
        ->and($reservation->position_id)->toBe($position->id)
        ->and($reservation->first_night_on->toDateString())->toBe('2026-04-03')
        ->and($reservation->nights)->toBe(1)
        ->and($reservation->local($reservation->starts_at)->format('Y-m-d H:i'))->toBe('2026-04-03 05:00')
        ->and($reservation->local($reservation->ends_at)->format('Y-m-d H:i'))->toBe('2026-04-03 22:00')
        ->and($reservation->status)->toBe(ReservationStatus::Confirmed);

    $slots = $reservation->slots()->get();

    expect($slots)->toHaveCount(1)
        ->and($slots[0]->slot_type)->toBe(SlotType::DayTicket)
        ->and($slots[0]->starts_at->equalTo($reservation->starts_at))->toBeTrue()
        ->and($slots[0]->ends_at->equalTo($reservation->ends_at))->toBeTrue();

    $terms = $reservation->terms;

    expect($terms->schema_version)->toBe(ReservationTerms::SCHEMA_VERSION)
        ->and(ReservationTerms::SCHEMA_VERSION)->toBe(4)
        // Kolumna JSON w MySQL-u porządkuje klucze po swojemu — porównanie zawartości, nie kolejności.
        ->and($terms->day)->toHaveCount(4)->toMatchArray([
            'kind' => 'day_ticket',
            'date' => '2026-04-03',
            'starts_at' => '2026-04-03T05:00:00+02:00',
            'ends_at' => '2026-04-03T22:00:00+02:00',
        ])
        ->and($terms->total_cents)->toBe(13000)
        ->and($terms->price_breakdown)->toMatchArray([
            'kind' => 'day_ticket',
            'subtotal_cents' => 12000,
            'reservation_fee_cents' => 1000,
            'holder_effect' => null,
            'holder_discount_cents' => 0,
            'total_cents' => 13000,
        ])
        ->and($terms->position_snapshot['position_id'])->toBe($position->id)
        ->and($terms->services)->toBe([])
        // Polityki zwrotu dni jeszcze nie ma (086) — pusta = bez zwrotu przy rezygnacji wędkarza.
        ->and($terms->refund_policy)->toBe([]);
});

test('a day pass has no position and no slot, and occupies nothing', function () {
    [$fishery, $position] = ReservationFixtures::dayFishery();

    $pass = ReservationFixtures::bookDay($fishery, null, '2026-04-03', ['companions' => 2]);

    expect($pass->kind)->toBe(ReservationKind::DayPass)
        ->and($pass->position_id)->toBeNull()
        ->and($pass->position)->toBeNull()
        ->and($pass->slots()->count())->toBe(0)
        ->and($pass->terms->position_snapshot)->toBeNull()
        ->and($pass->terms->total_cents)->toBe(3000)
        ->and($pass->stayLabel())->toContain('22:00');

    // Wejściówka nie zajmuje stanowiska — doba i dniówka tego dnia nadal wolne.
    expect(ReservationFixtures::attemptDay($fishery, $position, '2026-04-03')->succeeded)->toBeTrue();
});

test('a day ticket collides with the night ending and the night starting that day — both ways', function () {
    [$fishery, $position] = ReservationFixtures::dayFishery();

    // Doba 2.04 15:00 → 3.04 15:00 kończy się w dniu 3.04 — dniówki 3.04 nie ma.
    ReservationFixtures::book($position, '2026-04-02');
    $refused = ReservationFixtures::attemptDay($fishery, $position, '2026-04-03');

    expect($refused->succeeded)->toBeFalse()
        ->and($refused->reason)->toBe(SaleUnavailabilityReason::Occupied);

    // Dniówka 5.04 wyklucza dobę kończącą się 5.04 (4.04 → 5.04) i zaczynającą 5.04 (5.04 → 6.04).
    ReservationFixtures::bookDay($fishery, $position, '2026-04-05');

    expect(ReservationFixtures::attempt($position, '2026-04-04')->reason)->toBe(SaleUnavailabilityReason::Occupied)
        ->and(ReservationFixtures::attempt($position, '2026-04-05')->reason)->toBe(SaleUnavailabilityReason::Occupied)
        ->and((new StayOffer($position->fresh()))->offer('2026-04-05', 1)->reason)->toBe(SaleUnavailabilityReason::Occupied)
        // Doby dalej — wolne; luka od 22:00 do 15:00 dnia następnego zostaje (ustalenie 19a).
        ->and(ReservationFixtures::attempt($position, '2026-04-06')->succeeded)->toBeTrue()
        // Druga dniówka tego samego dnia — zajęte, także wyjątkiem operatora.
        ->and(ReservationFixtures::attemptDay($fishery, $position, '2026-04-05', ['exceptionReason' => 'Znajomy'])->reason)->toBe(SaleUnavailabilityReason::Occupied);
});

test('a cancelled day ticket frees the day', function () {
    [$fishery, $position] = ReservationFixtures::dayFishery();
    $ticket = ReservationFixtures::bookDay($fishery, $position, '2026-04-03');

    (new ReservationBooking)->cancel($ticket, new CancellationRequest(CancellationReason::FisheryDecision, message: 'Awaria'));

    expect($ticket->slots()->count())->toBe(0)
        ->and(ReservationFixtures::attempt($position, '2026-04-02')->succeeded)->toBeTrue();
});

test('the write path refuses a day ticket over the capacity of the position — also for the operator', function () {
    [$fishery, $position] = ReservationFixtures::dayFishery();
    $position->update(['max_anglers' => 1, 'max_people' => 2]);

    $anglers = ReservationFixtures::attemptDay($fishery, $position, '2026-04-03', ['anglers' => 2, 'exceptionReason' => 'Proszę']);
    $people = ReservationFixtures::attemptDay($fishery, $position, '2026-04-03', ['companions' => 2]);

    expect($anglers->problem)->toBe(BookingProblem::CapacityExceeded)
        ->and($people->problem)->toBe(BookingProblem::CapacityExceeded)
        // Wejściówka nie ma stanowiska, więc i pojemności.
        ->and(ReservationFixtures::attemptDay($fishery, null, '2026-04-03', ['anglers' => 3])->succeeded)->toBeTrue();
});

test('a sale rule refuses the angler channel; the operator books it as an exception with a reason', function () {
    // Teraz 01.04 12:00 — godzina graniczna 11:00 zamknęła sprzedaż dnia bieżącego.
    [$fishery, $position] = ReservationFixtures::dayFishery(['day_sale_cutoff_time' => '11:00:00']);

    $online = ReservationFixtures::attemptDay($fishery, $position, '2026-04-01', ['source' => ReservationSource::Online]);
    $noReason = ReservationFixtures::attemptDay($fishery, $position, '2026-04-01');
    $booked = ReservationFixtures::bookDay($fishery, $position, '2026-04-01', ['exceptionReason' => 'Stały klient']);

    expect($online->reason)->toBe(SaleUnavailabilityReason::DaySaleClosed)
        ->and($noReason->problem)->toBe(BookingProblem::ExceptionReasonRequired)
        ->and($booked->terms->exceptionsOf(TermsExceptionKind::SaleRule)[0])->toMatchArray([
            'rule' => SaleUnavailabilityReason::DaySaleClosed->value,
            'reason' => 'Stały klient',
        ])
        ->and($booked->terms->total_cents)->toBe(6000);
});

test('the day sale horizon binds only the angler channel — the operator books further without a reason', function () {
    [$fishery, $position] = ReservationFixtures::dayFishery(['day_sale_horizon_hours' => 24]);

    $online = ReservationFixtures::attemptDay($fishery, $position, '2026-04-10', ['source' => ReservationSource::Online]);
    $booked = ReservationFixtures::bookDay($fishery, $position, '2026-04-10');
    $pass = ReservationFixtures::bookDay($fishery, null, '2026-04-10');

    expect($online->reason)->toBe(SaleUnavailabilityReason::BeyondSaleHorizon)
        ->and($booked->terms->exceptionsOf(TermsExceptionKind::SaleRule))->toBe([])
        ->and($pass->terms->exceptionsOf(TermsExceptionKind::SaleRule))->toBe([]);
});

test('without a day price only the agreed price with a reason books the day', function () {
    [$fishery, $position] = ReservationFixtures::dayFishery(['day_ticket_angler_price' => null]);

    $refused = ReservationFixtures::attemptDay($fishery, $position, '2026-04-03');
    $noReason = ReservationFixtures::attemptDay($fishery, $position, '2026-04-03', ['agreedTotalCents' => 4000]);
    $booked = ReservationFixtures::bookDay($fishery, $position, '2026-04-03', ['agreedTotalCents' => 4000, 'agreedPriceReason' => 'Umowa']);

    expect($refused->reason)->toBe(SaleUnavailabilityReason::NoDayPrice)
        ->and($noReason->problem)->toBe(BookingProblem::AgreedPriceReasonRequired)
        ->and($booked->terms->total_cents)->toBe(4000)
        ->and($booked->terms->price_breakdown)->toBeNull()
        ->and($booked->terms->exceptionsOf(TermsExceptionKind::AgreedPrice))->toHaveCount(1);
});

test('a position for permit holders only: refusal without the permit, exception with a reason, the holder passes', function () {
    [$fishery, $position] = ReservationFixtures::dayFishery();
    $kind = dayBookingKind($fishery, DayHolderEffect::ReservationFeeOnly);
    PositionPermitRequirement::sync($position, [$kind->id]);

    $online = ReservationFixtures::attemptDay($fishery, $position, '2026-04-03', ['source' => ReservationSource::Online]);
    $noReason = ReservationFixtures::attemptDay($fishery, $position, '2026-04-03');
    $waived = ReservationFixtures::bookDay($fishery, $position, '2026-04-03', ['exceptionReason' => 'Zawodnik']);

    expect($online->reason)->toBe(SaleUnavailabilityReason::PermitHoldersOnly)
        ->and($noReason->problem)->toBe(BookingProblem::ExceptionReasonRequired)
        ->and($waived->permit_purchase_id)->toBeNull()
        ->and($waived->terms->exceptionsOf(TermsExceptionKind::Permit))->toHaveCount(1)
        // Bez pozwolenia — pełna cena.
        ->and($waived->terms->total_cents)->toBe(6000);

    $permit = dayBookingPermit($fishery, $kind);
    $holder = ReservationFixtures::bookDay($fishery, $position, '2026-04-04', ['source' => ReservationSource::Online]);

    expect($holder->permit_purchase_id)->toBe($permit->id)
        ->and($holder->terms->permit['purchase_id'])->toBe($permit->id)
        ->and($holder->terms->price_breakdown['holder_effect'])->toBe(DayHolderEffect::ReservationFeeOnly->value)
        // Posiadacz płaci tylko opłatę rezerwacyjną.
        ->and($holder->terms->total_cents)->toBe(1000);
});

test('the most favourable permit is used for a day, whatever its order of validity (084-R6)', function () {
    [$fishery] = ReservationFixtures::dayFishery();
    $none = dayBookingPermit($fishery, dayBookingKind($fishery, DayHolderEffect::None, ['valid_to' => '2026-06-30']));
    $waived = dayBookingPermit($fishery, dayBookingKind($fishery, DayHolderEffect::Waived));
    dayBookingPermit($fishery, dayBookingKind($fishery, DayHolderEffect::ReservationFeeOnly, ['valid_to' => '2026-05-31']));

    $pass = ReservationFixtures::bookDay($fishery, null, '2026-04-03');

    expect($pass->permit_purchase_id)->toBe($waived->id)
        ->and($pass->terms->total_cents)->toBe(0)
        // Przy równej uldze — wcześniejszy koniec ważności, jak dobór z 058.
        ->and(MostFavourablePermit::forDay([$waived->fresh(), $none->fresh()])?->id)->toBe($waived->id)
        ->and(MostFavourablePermit::forDay([])?->id)->toBeNull();
});

test('a day pass holder needs only a permit valid that day covering the fishery (084-R7)', function () {
    [$fishery] = ReservationFixtures::dayFishery();
    dayBookingPermit($fishery, dayBookingKind($fishery, DayHolderEffect::Waived, ['valid_from' => '2026-05-01']));
    $person = $fishery->anglers()->first()?->organization_angler_id;

    expect(PermitEntitlements::forDay($person, $fishery->id, '2026-04-30')->permit)->toBeNull()
        ->and(PermitEntitlements::forDay($person, $fishery->id, '2026-05-01')->permit)->not->toBeNull()
        ->and(PermitEntitlements::forDay($person, $fishery->id, '2026-05-01')->holderEffect())->toBe(DayHolderEffect::Waived);
});

test('day tickets do not use the reservation limits of the permit (084-R9)', function () {
    [$fishery, $position] = ReservationFixtures::dayFishery();
    $kind = dayBookingKind($fishery, DayHolderEffect::None, ['max_active_reservations' => 1, 'max_nights_per_month' => 1]);
    $permit = dayBookingPermit($fishery, $kind);
    $second = ReservationFixtures::bookableFishery()[1];

    $day = ReservationFixtures::bookDay($fishery, $position, '2026-04-03');
    $stay = ReservationFixtures::book($position, '2026-04-10');

    expect($day->permit_purchase_id)->toBe($permit->id)
        // Doba nadal zmieściła się w limicie „1 naraz, 1 doba w miesiącu" — dniówka go nie zużyła.
        ->and($stay->permit_purchase_id)->toBe($permit->id)
        ->and($second)->not->toBeNull();
});

test('a day booked with a confirmation deadline waits for confirmation like a stay and expires the same way', function () {
    [$fishery, $position] = ReservationFixtures::dayFishery();
    $deadline = CarbonImmutable::parse('2026-04-02 12:00', 'Europe/Warsaw');

    $ticket = ReservationFixtures::bookDay($fishery, $position, '2026-04-03', ['confirmBy' => $deadline]);

    expect($ticket->status)->toBe(ReservationStatus::Pending)
        ->and((new ReservationBooking)->expire($ticket, $deadline->addMinute()))->toBeTrue()
        ->and($ticket->fresh()->status)->toBe(ReservationStatus::Expired)
        ->and($ticket->slots()->count())->toBe(0);
});

test('the day pass counter sums the people of live day passes of that day (084-R8)', function () {
    [$fishery, $position] = ReservationFixtures::dayFishery();

    ReservationFixtures::bookDay($fishery, null, '2026-04-03');
    ReservationFixtures::bookDay($fishery, null, '2026-04-03', ['anglers' => 2, 'companions' => 1, 'confirmBy' => CarbonImmutable::parse('2026-04-02 12:00', 'Europe/Warsaw')]);
    $cancelled = ReservationFixtures::bookDay($fishery, null, '2026-04-03', ['anglers' => 5]);
    (new ReservationBooking)->cancel($cancelled, new CancellationRequest(CancellationReason::FisheryDecision, message: 'Pomyłka'));
    ReservationFixtures::bookDay($fishery, null, '2026-04-04', ['anglers' => 2]);
    // Dniówka nie jest wejściówką.
    ReservationFixtures::bookDay($fishery, $position, '2026-04-03', ['anglers' => 2]);

    expect(DayPassCounter::on($fishery, '2026-04-03'))->toBe(4)
        ->and(DayPassCounter::on($fishery, '2026-04-05'))->toBe(0)
        ->and(DayPassCounter::between($fishery, '2026-04-01', '2026-04-30'))->toBe(['2026-04-03' => 4, '2026-04-04' => 2]);
});

test('a saved day is described from its frozen hours', function () {
    [$fishery, $position] = ReservationFixtures::dayFishery();
    $ticket = ReservationFixtures::bookDay($fishery, $position, '2026-04-03');

    $fishery->update(['day_sale_start_time' => '06:00:00']);

    expect(StayDescription::ofReservation($ticket->fresh())->range('pl'))
        ->toBe(__(':day from :start until :end', ['day' => 'pt 3.04.2026', 'start' => '5:00', 'end' => '22:00']));
});

test('the stay write path refuses to change a day reservation', function () {
    [$fishery, $position] = ReservationFixtures::dayFishery();
    $ticket = ReservationFixtures::bookDay($fishery, $position, '2026-04-03');

    expect(fn () => new BookingChange($ticket, 'Zmiana'))->toThrow(InvalidArgumentException::class);
});
