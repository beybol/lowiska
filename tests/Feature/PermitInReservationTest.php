<?php

namespace Tests\Feature;

use App\Enums\BookingProblem;
use App\Enums\CancellationReason;
use App\Enums\HolderPriceMode;
use App\Enums\PaymentStatus;
use App\Enums\PermitPurchaseStatus;
use App\Enums\PositionStatus;
use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Enums\SaleUnavailabilityReason;
use App\Enums\ServiceScope;
use App\Enums\TermsExceptionKind;
use App\Filament\Resources\FisheryResource\Pages\ManageReservations;
use App\Filament\Resources\FisheryResource\Pages\ManageToContact;
use App\Filament\Resources\ReservationResource\ReservationFormQuote;
use App\Models\AdditionalService;
use App\Models\Fishery;
use App\Models\FisheryAngler;
use App\Models\LongTermPermit;
use App\Models\PermitPurchase;
use App\Models\Position;
use App\Models\SalePeriod;
use App\Services\AdditionalServiceSync;
use App\Services\AnglerDetails;
use App\Services\Booking\CancellationRequest;
use App\Services\Booking\ReservationBooking;
use App\Services\Permits\PermitSale;
use App\Services\Permits\PermitSaleRequest;
use App\Services\PositionPermitRequirement;
use App\Services\ReservationCalendarBar;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\ReservationFixtures;
use Tests\Support\StayFixtures;

/**
 * Pozwolenie w rezerwacji operatora (zadanie 064): status posiadacza, wymóg pozwolenia stanowiska, dobór pozwolenia
 * i limity rodzaju, usługi z wymogiem, wyjątki operatora, zamrożone warunki i panel.
 */
beforeEach(function () {
    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:00', 'Europe/Warsaw'));
    Filament::setCurrentPanel('owner');
    Mail::fake();
});

afterEach(function () {
    Date::setTestNow();
});

/**
 * Łowisko (doba 15:00, sezon 2026, 70 zł za łowiącego) z ceną posiadacza „opłata zniesiona" i rodzajem pozwolenia
 * maj–grudzień 2026 obejmującym to łowisko.
 *
 * @param  array<string, mixed>  $kind
 * @return array{0: Fishery, 1: Position, 2: LongTermPermit}
 */
function holderFishery(array $kind = []): array
{
    [$fishery, $position] = ReservationFixtures::bookableFishery(['holder_price_mode' => HolderPriceMode::Waived->value]);

    return [$fishery, $position, holderKind($fishery, $kind)];
}

/**
 * @param  array<string, mixed>  $attributes
 */
function holderKind(Fishery $fishery, array $attributes = []): LongTermPermit
{
    return LongTermPermit::factory()->forFishery($fishery)->create(array_merge([
        'name' => 'Roczne 2026',
        'is_active' => true,
        'valid_from' => '2026-05-01',
        'valid_to' => '2026-12-31',
        'price' => 450,
        'sales_limit' => null,
        'is_for_child' => false,
        'max_active_reservations' => null,
        'max_nights_per_month' => null,
    ], $attributes))->fresh();
}

/** Pozwolenie Jana Kowalskiego (jan@example.com) — wpis operatora, od razu aktywne i opłacone (uprawnia, 087). */
function holderPermit(Fishery $fishery, LongTermPermit $kind, string $email = 'jan@example.com'): PermitPurchase
{
    $outcome = (new PermitSale)->sell(new PermitSaleRequest(
        fishery: $fishery,
        permit: $kind,
        angler: new AnglerDetails('Jan Kowalski', $email, '+48500100200'),
        source: ReservationSource::Operator,
        paymentStatus: PaymentStatus::Paid,
    ));
    expect($outcome->succeeded)->toBeTrue($outcome->message() ?? '');

    return $outcome->purchase->fresh();
}

function requireHolderPermit(Position $position, LongTermPermit ...$kinds): Position
{
    PositionPermitRequirement::sync($position, array_map(fn (LongTermPermit $kind): int => $kind->id, $kinds));

    return $position->fresh();
}

test('a holder books a position that requires the permit: the permit and holder price are frozen with it', function () {
    [$fishery, $position, $kind] = holderFishery();
    $permit = holderPermit($fishery, $kind);
    $position = requireHolderPermit($position, $kind);

    $reservation = ReservationFixtures::book($position, '2026-05-13', 2);

    expect($reservation->permit_purchase_id)->toBe($permit->id)
        ->and($reservation->terms->permit)->toMatchArray([
            'purchase_id' => $permit->id,
            'permit_id' => $kind->id,
            'name' => 'Roczne 2026',
            'number' => $permit->number,
            'valid_from' => '2026-05-01',
            'valid_to' => '2026-12-31',
        ])
        ->and($reservation->terms->price_breakdown['holder_price_mode'])->toBe(HolderPriceMode::Waived->value)
        ->and($reservation->terms->stay_total_cents)->toBe(0)
        ->and($reservation->terms->exceptions)->toBe([]);
});

test('without the required permit the reservation is refused, and the operator can book it only with a reason', function () {
    [$fishery, $position, $kind] = holderFishery();
    $other = holderKind($fishery, ['name' => 'Open RC']);
    holderPermit($fishery, $other);
    $position = requireHolderPermit($position, $kind);

    $online = ReservationFixtures::attempt($position, '2026-05-13', 1, ['source' => ReservationSource::Online]);
    $noReason = ReservationFixtures::attempt($position, '2026-05-13');
    $stranger = ReservationFixtures::attempt($position, '2026-05-13', 1, ['angler' => new AnglerDetails('Obcy', 'obcy@example.com'), 'source' => ReservationSource::Online]);

    expect($online->succeeded)->toBeFalse()
        ->and($online->reason)->toBe(SaleUnavailabilityReason::PermitHoldersOnly)
        ->and($stranger->reason)->toBe(SaleUnavailabilityReason::PermitHoldersOnly)
        ->and($noReason->problem)->toBe(BookingProblem::ExceptionReasonRequired)
        ->and($noReason->reason)->toBe(SaleUnavailabilityReason::PermitHoldersOnly);

    $booked = ReservationFixtures::book($position, '2026-05-13', 1, ['exceptionReason' => 'Zawodnik']);

    expect($booked->permit_purchase_id)->toBeNull()
        ->and($booked->terms->permit)->toBeNull()
        // Bez pozwolenia — cena bez zniżki.
        ->and($booked->terms->stay_total_cents)->toBe(7000)
        ->and($booked->terms->exceptionsOf(TermsExceptionKind::Permit))->toHaveCount(1)
        ->and($booked->terms->exceptionsOf(TermsExceptionKind::Permit)[0])->toMatchArray([
            'rule' => SaleUnavailabilityReason::PermitHoldersOnly->value,
            'reason' => 'Zawodnik',
        ]);
});

test('a stay partly outside the permit season is refused on a required position and priced as a holder elsewhere (R1)', function () {
    [$fishery, $position, $kind] = holderFishery(['valid_to' => '2026-06-30']);
    $permit = holderPermit($fishery, $kind);
    $free = Position::factory()->create(['fishery_id' => $fishery->id, 'status' => PositionStatus::Available]);
    $required = requireHolderPermit($position, $kind);

    $refused = ReservationFixtures::attempt($required, '2026-06-29', 3, ['source' => ReservationSource::Online]);
    $inside = ReservationFixtures::book($required, '2026-06-27', 2);
    $partly = ReservationFixtures::book($free->fresh(), '2026-06-29', 3);

    expect($refused->reason)->toBe(SaleUnavailabilityReason::PermitNotCoveringStay)
        ->and($inside->permit_purchase_id)->toBe($permit->id)
        // Na stanowisku bez wymogu jedna doba w sezonie wystarcza — cena posiadacza na całym pobycie.
        ->and($partly->permit_purchase_id)->toBe($permit->id)
        ->and($partly->terms->stay_total_cents)->toBe(0)
        ->and($partly->terms->price_breakdown['holder_price_mode'])->toBe(HolderPriceMode::Waived->value);
});

test('only an active permit gives the holder status (R4), and a child permit is not the guardian\'s', function () {
    [$fishery, $position, $kind] = holderFishery();
    $permit = holderPermit($fishery, $kind);
    $child = holderKind($fishery, ['name' => 'Dziecięce', 'is_for_child' => true]);
    // Pozwolenie dziecka wymaga ważnego pozwolenia opiekuna (062) — sprzedaż, zanim stan opiekuna się zmieni.
    $sold = (new PermitSale)->sell(new PermitSaleRequest(
        fishery: $fishery,
        permit: $child,
        angler: new AnglerDetails('Jan Kowalski', 'jan@example.com'),
        source: ReservationSource::Operator,
        childName: 'Staś Kowalski',
    ));
    expect($sold->succeeded)->toBeTrue($sold->message() ?? '');

    $permit->update(['status' => PermitPurchaseStatus::Pending]);
    $pending = ReservationFixtures::book($position, '2026-05-13');

    expect($pending->permit_purchase_id)->toBeNull()
        ->and($pending->terms->stay_total_cents)->toBe(7000);

    $permit->update(['status' => PermitPurchaseStatus::Cancelled]);

    expect(ReservationFixtures::book($position, '2026-05-20')->permit_purchase_id)->toBeNull();
});

test('the reservation limit of the kind refuses the next reservation on a required position, unless the operator gives a reason', function () {
    [$fishery, $position, $kind] = holderFishery(['max_active_reservations' => 1]);
    $permit = holderPermit($fishery, $kind);
    $free = Position::factory()->create(['fishery_id' => $fishery->id, 'status' => PositionStatus::Available])->fresh();
    $position = requireHolderPermit($position, $kind);

    ReservationFixtures::book($position, '2026-05-13');
    $refused = ReservationFixtures::attempt($position, '2026-06-13', 1, ['source' => ReservationSource::Online]);
    // Stanowisko bez wymogu: limit wyczerpany = rezerwacja bez pozwolenia, po cenie bez zniżki.
    $elsewhere = ReservationFixtures::book($free, '2026-06-20');
    $overLimit = ReservationFixtures::book($position, '2026-07-13', 1, ['exceptionReason' => 'Stały bywalec']);

    expect($refused->reason)->toBe(SaleUnavailabilityReason::PermitLimitReached)
        ->and($elsewhere->permit_purchase_id)->toBeNull()
        ->and($elsewhere->terms->stay_total_cents)->toBe(7000)
        // Ponad limit wyjątkiem — na tym pozwoleniu, z ceną posiadacza.
        ->and($overLimit->permit_purchase_id)->toBe($permit->id)
        ->and($overLimit->terms->stay_total_cents)->toBe(0)
        ->and($overLimit->terms->exceptionsOf(TermsExceptionKind::Permit)[0]['rule'])->toBe(SaleUnavailabilityReason::PermitLimitReached->value);
});

test('a finished or cancelled reservation frees the limit at a time', function () {
    [$fishery, $position, $kind] = holderFishery(['max_active_reservations' => 1]);
    holderPermit($fishery, $kind);
    $position = requireHolderPermit($position, $kind);

    $first = ReservationFixtures::book($position, '2026-05-13');
    (new ReservationBooking)->cancel($first, new CancellationRequest(reason: CancellationReason::FisheryDecision));

    $second = ReservationFixtures::book($position, '2026-05-20');
    Date::setTestNow(CarbonImmutable::parse('2026-05-22 12:00', 'Europe/Warsaw'));

    expect($second->permit_purchase_id)->not->toBeNull()
        ->and(ReservationFixtures::book($position, '2026-06-01')->permit_purchase_id)->not->toBeNull();
});

test('the nights a month limit counts every night in the month it starts, across months', function () {
    [$fishery, $position, $kind] = holderFishery(['max_nights_per_month' => 3]);
    holderPermit($fishery, $kind);
    $position = requireHolderPermit($position, $kind);

    ReservationFixtures::book($position, '2026-06-29', 3); // 29.06, 30.06 → czerwiec 2, 01.07 → lipiec 1

    expect(ReservationFixtures::attempt($position, '2026-06-10', 2, ['source' => ReservationSource::Online])->reason)
        ->toBe(SaleUnavailabilityReason::PermitLimitReached)
        ->and(ReservationFixtures::attempt($position, '2026-06-10', 1)->succeeded)->toBeTrue()
        ->and(ReservationFixtures::attempt($position, '2026-07-10', 2)->succeeded)->toBeTrue();
});

test('the limit of a permit for two fisheries counts reservations of both', function () {
    [$fishery, $position, $kind] = holderFishery(['max_active_reservations' => 1]);
    [$sister, $sisterPosition] = sisterFisheryOf($fishery);
    $kind->fisheries()->attach($sister);
    $permit = holderPermit($fishery, $kind);
    $sisterPosition = requireHolderPermit($sisterPosition, $kind);

    $here = ReservationFixtures::book($position, '2026-05-13');
    // Wędkarz wybrany z listy organizacji (063) — po samym adresie łowiska się nie łączą (ADR-034).
    $there = ReservationFixtures::attempt($sisterPosition, '2026-05-20', 1, ['angler' => $here->angler, 'source' => ReservationSource::Online]);

    expect($here->permit_purchase_id)->toBe($permit->id)
        ->and($there->reason)->toBe(SaleUnavailabilityReason::PermitLimitReached);
});

test('the permit is chosen by the rule: the first with a free limit, and the earlier end among equals', function () {
    [$fishery, $position, $short] = holderFishery(['name' => 'Krótkie', 'valid_to' => '2026-08-31', 'max_active_reservations' => 1]);
    $long = holderKind($fishery, ['name' => 'Długie']);
    $shortPermit = holderPermit($fishery, $short);
    $longPermit = holderPermit($fishery, $long);
    $position = requireHolderPermit($position, $short, $long);

    $first = ReservationFixtures::book($position, '2026-05-13');
    $second = ReservationFixtures::book($position, '2026-05-20');

    expect($first->permit_purchase_id)->toBe($shortPermit->id)
        ->and($second->permit_purchase_id)->toBe($longPermit->id);
});

test('changing a reservation does not count it against its own limit, and keeps the permit when the price stays', function () {
    [$fishery, $position, $kind] = holderFishery(['max_active_reservations' => 1]);
    $permit = holderPermit($fishery, $kind);
    $position = requireHolderPermit($position, $kind);
    $reservation = ReservationFixtures::book($position, '2026-05-13');

    $moved = (new ReservationBooking)->rebook($reservation, ReservationFixtures::request($position, '2026-05-20', 2, ['angler' => $reservation->angler]), 'Zmiana terminu');

    expect($moved->succeeded)->toBeTrue($moved->message() ?? '')
        ->and($moved->reservation->permit_purchase_id)->toBe($permit->id)
        ->and($moved->reservation->terms->permit['purchase_id'])->toBe($permit->id);
});

test('changing only the agreed price keeps the frozen permit and price, even after the permit was cancelled', function () {
    [$fishery, $position, $kind] = holderFishery();
    $permit = holderPermit($fishery, $kind);
    $position = requireHolderPermit($position, $kind);
    $reservation = ReservationFixtures::book($position, '2026-05-13');
    expect((new PermitSale)->cancel($permit, CancellationReason::FisheryDecision)->succeeded)->toBeTrue();
    $lastLog = (int) Activity::query()->max('id');

    $changed = (new ReservationBooking)->rebook($reservation, ReservationFixtures::request($position, '2026-05-13', 1, [
        'angler' => $reservation->angler,
        'agreedTotalCents' => 5000,
        'agreedPriceReason' => 'Stały klient',
    ]), 'Rabat');

    $terms = $changed->reservation?->terms;
    expect($changed->succeeded)->toBeTrue($changed->message() ?? '')
        ->and($changed->reservation->permit_purchase_id)->toBe($permit->id)
        ->and($terms->permit['purchase_id'])->toBe($permit->id)
        ->and($terms->hasException(TermsExceptionKind::Permit))->toBeFalse()
        ->and($terms->total_cents)->toBe(5000)
        ->and(Activity::query()->where('id', '>', $lastLog)->get()
            ->filter(fn (Activity $entry): bool => array_key_exists('permit_purchase_id', $entry->properties['attributes'] ?? [])))
        ->toBeEmpty();
});

test('the edit form keeps the frozen permit like the write path when the change keeps the price', function () {
    [$fishery, $position, $kind] = holderFishery();
    $permit = holderPermit($fishery, $kind);
    $position = requireHolderPermit($position, $kind);
    $reservation = ReservationFixtures::book($position, '2026-05-13');
    expect((new PermitSale)->cancel($permit, CancellationReason::FisheryDecision)->succeeded)->toBeTrue();
    $state = ['position_id' => $position->id, 'starts_on' => '2026-05-13', 'nights' => 1, 'anglers' => 1, 'companions' => 0, 'services' => []];

    // Ta sama reguła co zapis (`BookingChange::keepsPriceOf()`): bez zmiany stanowiska, terminu, składu i usług.
    $kept = ReservationFormQuote::for($fishery, $state, $reservation->fresh());
    $checked = ReservationFormQuote::for($fishery, ['nights' => 2] + $state, $reservation->fresh());

    expect($kept->refused())->toBeFalse()
        ->and($kept->needsExceptionReason($reservation))->toBeFalse()
        ->and($kept->html()->toHtml())->toContain('data-quote-permit')
        ->and($kept->html()->toHtml())->toContain($permit->number)
        ->and($checked->refused())->toBeTrue()
        ->and($checked->needsExceptionReason($reservation))->toBeTrue()
        ->and($checked->refusalLines)->toContain(SaleUnavailabilityReason::PermitHoldersOnly->label());

    // Usługa obowiązkowa dodana po rezerwacji zmienia wycenę — zapis dobiera pozwolenie od nowa, więc formularz też.
    $service = AdditionalService::factory()->create([
        'fishery_id' => $fishery->id, 'scope' => ServiceScope::SelectedPositions->value, 'is_active' => true,
    ]);
    $position->additionalServices()->attach($service->id, ['is_required' => true]);

    $required = ReservationFormQuote::for($fishery, $state, $reservation->fresh());

    expect($required->refused())->toBeTrue()
        ->and($required->needsExceptionReason($reservation))->toBeTrue();
});

test('changing only the agreed price does not give a permit bought after the reservation', function () {
    [$fishery, $position, $kind] = holderFishery();
    $reservation = ReservationFixtures::book($position, '2026-05-13');
    holderPermit($fishery, $kind);

    $changed = (new ReservationBooking)->rebook($reservation, ReservationFixtures::request($position, '2026-05-13', 1, [
        'angler' => $reservation->angler,
        'agreedTotalCents' => 5000,
        'agreedPriceReason' => 'Stały klient',
    ]), 'Rabat');

    expect($changed->succeeded)->toBeTrue($changed->message() ?? '')
        ->and($changed->reservation->permit_purchase_id)->toBeNull()
        ->and($changed->reservation->terms->permit)->toBeNull();
});

test('a service that requires a permit is available to its holder only', function () {
    [$fishery, $position, $kind] = holderFishery();
    $boat = ReservationFixtures::service($fishery, $position, ['name' => 'Łódka RC']);
    AdditionalServiceSync::syncRequiredPermits($boat, [$kind->id]);
    holderPermit($fishery, $kind);

    $holder = ReservationFixtures::attempt($position, '2026-05-13', 1, ['services' => [$boat->id => 1], 'source' => ReservationSource::Online]);
    $stranger = ReservationFixtures::attempt($position, '2026-05-20', 1, [
        'services' => [$boat->id => 1],
        'angler' => new AnglerDetails('Obcy', 'obcy@example.com'),
    ]);

    expect($holder->succeeded)->toBeTrue($holder->message() ?? '')
        ->and($stranger->problem)->toBe(BookingProblem::ServiceExceptionReasonRequired);
});

test('a fishery without permits books as before: no permit, no exception, the new terms schema', function () {
    [, $position] = ReservationFixtures::bookableFishery();

    $reservation = ReservationFixtures::book($position, '2026-05-13', 2);

    expect($reservation->permit_purchase_id)->toBeNull()
        ->and($reservation->terms->permit)->toBeNull()
        ->and($reservation->terms->schema_version)->toBe(4)
        ->and($reservation->terms->stay_total_cents)->toBe(14000);
});

test('the write path locks the permit rows before counting the limits (R6)', function () {
    [$fishery, $position, $kind] = holderFishery(['max_active_reservations' => 2]);
    holderPermit($fishery, $kind);
    $position = requireHolderPermit($position, $kind);
    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    ReservationFixtures::book($position, '2026-05-13');

    $lock = collect($queries)->search(fn (string $sql): bool => str_contains($sql, 'from `permit_purchases`') && str_contains($sql, 'for update'));
    $count = collect($queries)->search(fn (string $sql): bool => str_contains($sql, 'from `reservations`') && str_contains($sql, '`permit_purchase_id`'));

    expect($lock)->not->toBeFalse()
        ->and($count)->not->toBeFalse()
        ->and($lock)->toBeLessThan($count);
});

test('cancelling a permit keeps the reservations on it and warns about them (R3)', function () {
    [$fishery, $position, $kind] = holderFishery();
    $permit = holderPermit($fishery, $kind);
    $reservation = ReservationFixtures::book($position, '2026-05-13');

    expect($permit->fresh()->reservationsNotice())->toContain($position->name);

    $outcome = (new PermitSale)->cancel($permit, CancellationReason::Angler, needsContact: true);
    $reservation->refresh();

    expect($outcome->succeeded)->toBeTrue($outcome->message() ?? '')
        ->and($reservation->status)->toBe(ReservationStatus::Confirmed)
        ->and($reservation->permit_purchase_id)->toBe($permit->id)
        ->and($reservation->terms->permit['number'])->toBe($permit->number);

    $this->actingAs($fishery->organization->owner());
    Livewire::test(ManageToContact::class, ['record' => $fishery->getKey()])
        ->assertSee($reservation->stayLabel());
});

test('the reservation form shows the permit the angler will use and the limit left, and asks for a reason without it', function () {
    [$fishery, $position, $kind] = holderFishery(['max_active_reservations' => 3]);
    $permit = holderPermit($fishery, $kind);
    $position = requireHolderPermit($position, $kind);
    $angler = FisheryAngler::query()->where('fishery_id', $fishery->id)->sole();
    $state = ['position_id' => $position->id, 'starts_on' => '2026-05-13', 'nights' => 2, 'anglers' => 1, 'companions' => 0];

    $holder = ReservationFormQuote::for($fishery, $state + ['fishery_angler_id' => $angler->id]);
    $byEmail = ReservationFormQuote::for($fishery, $state + ['angler_email' => 'JAN@example.com']);
    $nobody = ReservationFormQuote::for($fishery, $state + ['angler_email' => 'obcy@example.com']);

    expect($holder->refused())->toBeFalse()
        ->and($holder->html()->toHtml())->toContain('data-quote-permit')
        ->and($holder->html()->toHtml())->toContain($permit->number)
        ->and($holder->totalLabel())->toContain('0,00')
        ->and($byEmail->refused())->toBeFalse()
        ->and($nobody->refused())->toBeTrue()
        ->and($nobody->refusalLines)->toContain(SaleUnavailabilityReason::PermitHoldersOnly->label());
});

test('the reservation list filters permit holders and the calendar bar marks them', function () {
    [$fishery, $position, $kind] = holderFishery();
    holderPermit($fishery, $kind);
    $holder = ReservationFixtures::book($position, '2026-05-13');
    $other = ReservationFixtures::book($position, '2026-05-20', 1, ['angler' => new AnglerDetails('Anna Nowak', 'anna@example.com')]);
    $this->actingAs($fishery->organization->owner());

    Livewire::test(ManageReservations::class, ['record' => $fishery->getKey()])
        ->assertCanSeeTableRecords([$holder, $other])
        ->filterTable('permit_holder', true)
        ->assertCanSeeTableRecords([$holder])
        ->assertCanNotSeeTableRecords([$other]);

    $bar = new ReservationCalendarBar($holder->load('terms'), 0, 2, false, false, 'confirmed');

    expect($bar->permitLabel())->toContain('Roczne 2026')
        ->and((new ReservationCalendarBar($other->load('terms'), 0, 2, false, false, 'confirmed'))->permitLabel())->toBeNull();
});

/**
 * Drugie łowisko tej samej organizacji z sezonem 2026 i stanowiskiem.
 *
 * @return array{0: Fishery, 1: Position}
 */
function sisterFisheryOf(Fishery $fishery): array
{
    $sister = Fishery::factory()->create([
        'company_id' => $fishery->company_id,
        'day_start_time' => '15:00:00',
        'day_end_time' => '15:00:00',
        'timezone' => 'Europe/Warsaw',
    ]);
    SalePeriod::factory()->create(['fishery_id' => $sister->id, 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31']);
    $position = Position::factory()->create(['fishery_id' => $sister->id, 'status' => PositionStatus::Available]);
    StayFixtures::rate($sister);

    return [$sister->fresh(), $position->fresh()];
}
