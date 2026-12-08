<?php

namespace Tests\Feature;

use App\Enums\HolderPriceMode;
use App\Enums\PermitHolding;
use App\Enums\PositionStatus;
use App\Enums\SaleUnavailabilityReason;
use App\Filament\Resources\FisheryResource\Pages\ManageCalendar;
use App\Filament\Resources\FisheryResource\Pages\ManagePricing;
use App\Models\Fishery;
use App\Models\LongTermPermit;
use App\Models\Position;
use App\Models\ReservationTerms;
use App\Models\User;
use App\Services\Booking\ReservationBooking;
use App\Services\PortalFisheries;
use App\Services\PortalPriceList;
use App\Services\StayOffer;
use App\Services\StayPriceExplanation;
use App\Services\StayPricing;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\ReservationFixtures;
use Tests\Support\StayFixtures;

/**
 * Opłata rezerwacyjna i cena posiadacza pozwolenia — zadanie 060 (ADR-032, opcja A).
 *
 * Kalendarz odniesienia: 10.06.2026 śr, 11.06 czw, 12.06 pt; „dziś" = 04.05.2026.
 */
beforeEach(function () {
    Date::setTestNow(CarbonImmutable::parse('2026-05-04 09:00', 'Europe/Warsaw'));
});

afterEach(function () {
    Date::setTestNow();
});

/**
 * Łowisko ze stawką 100 zł i podanymi ustawieniami opłat.
 *
 * @param  array<string, mixed>  $settings
 * @return array{0: Fishery, 1: Position, 2: User}
 */
function feeFishery(array $settings = [], float $rate = 100.00): array
{
    [$fishery, $position, $owner] = StayFixtures::fisheryWithPosition($settings);
    StayFixtures::rate($fishery, $rate);

    return [$fishery, $position, $owner];
}

function holderPricing(Position $position, bool $forHolder = true): StayPricing
{
    return new StayPricing($position->fresh(), null, $forHolder);
}

function requirePermit(Fishery $fishery, Position $position): LongTermPermit
{
    $permit = LongTermPermit::factory()->forFishery($fishery)->create([
        'name' => '2 jeziora',
        'valid_from' => '2026-01-01',
        'valid_to' => '2026-12-31',
        'is_active' => true,
    ]);
    // Wprost w tabelę — zapis przez `PositionPermitRequirement` sprawdza uprawnienia zalogowanego (058).
    $position->requiredPermits()->attach($permit->id);

    return $permit;
}

test('a fishery without the new settings prices exactly as before, for a holder too', function () {
    [, $position] = feeFishery(rate: 70.00);

    $standard = StayFixtures::pricing($position)->breakdown('2026-06-10', 2);
    $holder = holderPricing($position)->breakdown('2026-06-10', 2);

    expect($standard->totalInCents())->toBe(14000)
        ->and($holder->totalInCents())->toBe(14000)
        ->and($standard->reservationFeeInCents())->toBe(0)
        ->and($holder->holderDiscountInCents())->toBe(0)
        ->and($standard->holderMode)->toBeNull()
        ->and($holder->holderMode)->toBe(HolderPriceMode::Full)
        ->and(StayPriceExplanation::of($standard)->stayLines)->toHaveCount(1);
});

test('the example from the assumptions: 20 + 100 over three nights is 360 without a permit and 60 for a holder', function () {
    [, $position] = feeFishery(['reservation_fee' => 20.00, 'holder_price_mode' => HolderPriceMode::Waived->value]);

    $standard = StayFixtures::pricing($position)->breakdown('2026-06-10', 3);
    $holder = holderPricing($position)->breakdown('2026-06-10', 3);

    expect($standard->totalInCents())->toBe(36000)
        ->and($standard->reservationFeeInCents())->toBe(6000)
        ->and($standard->holderDiscountInCents())->toBe(0)
        ->and($holder->totalInCents())->toBe(6000)
        ->and($holder->subtotalInCents())->toBe(30000)
        ->and($holder->holderDiscountInCents())->toBe(30000)
        ->and($holder->nights[0]->totalInCents())->toBe(2000);

    // Rozbicie: opłata rezerwacyjna pierwsza, pełna opłata stanowiskowa, zniżka osobną pozycją (R4).
    app()->setLocale('pl');
    $lines = StayPriceExplanation::of($holder)->stayLines;

    expect($lines)->toHaveCount(3)
        ->and($lines[0])->toBe(['label' => 'Opłata rezerwacyjna × 3 doby', 'cents' => 6000])
        ->and($lines[1]['cents'])->toBe(30000)
        ->and($lines[2])->toBe(['label' => 'Posiadacz pozwolenia — opłata stanowiskowa zniesiona', 'cents' => -30000])
        ->and(StayPriceExplanation::of($holder)->totalInCents())->toBe(6000);
});

test('the percentage discount covers the rate and the surcharges of the whole night', function () {
    [$fishery, $position] = feeFishery([
        'reservation_fee' => 20.00,
        'holder_price_mode' => HolderPriceMode::Percent->value,
        'holder_discount' => 50.00,
    ]);
    StayFixtures::surcharge($fishery, 20.00, 'Weekend');

    $night = holderPricing($position)->breakdown('2026-06-10', 1)->nights[0];

    // Opłata stanowiskowa 120 → −60; plus 20 rezerwacyjnej.
    expect($night->subtotalInCents())->toBe(12000)
        ->and($night->holderDiscountInCents)->toBe(6000)
        ->and($night->totalInCents())->toBe(8000);

    app()->setLocale('pl');
    expect(StayPriceExplanation::of(holderPricing($position)->breakdown('2026-06-10', 1))->stayLines[3]['label'])
        ->toBe('Posiadacz pozwolenia — opłata stanowiskowa obniżona');
});

test('the amount discount is per night off the whole position fee and never goes below zero', function () {
    [, $position] = feeFishery([
        'reservation_fee' => 20.00,
        'holder_price_mode' => HolderPriceMode::Amount->value,
        'holder_discount' => 30.00,
    ]);

    // Dwóch łowiących: opłata stanowiskowa 200, zniżka 30 od całości (nie od osoby).
    $two = holderPricing($position)->breakdown('2026-06-10', 2, anglers: 2);

    expect($two->nights[0]->holderDiscountInCents)->toBe(3000)
        ->and($two->totalInCents())->toBe(2 * (20000 - 3000 + 2000));

    $position->fishery->update(['holder_discount' => 150.00]);

    $capped = holderPricing($position)->breakdown('2026-06-10', 1);

    expect($capped->nights[0]->holderDiscountInCents)->toBe(10000)
        ->and($capped->totalInCents())->toBe(2000);
});

test('the holder discount is computed in one place, rounding a percentage once with halves up', function () {
    expect(StayPricing::holderDiscountInCents(HolderPriceMode::Full, 12345, '50'))->toBe(0)
        ->and(StayPricing::holderDiscountInCents(HolderPriceMode::Waived, 12345, ''))->toBe(12345)
        ->and(StayPricing::holderDiscountInCents(HolderPriceMode::Percent, 12345, '10.00'))->toBe(1235)
        ->and(StayPricing::holderDiscountInCents(HolderPriceMode::Percent, 12345, '100.00'))->toBe(12345)
        ->and(StayPricing::holderDiscountInCents(HolderPriceMode::Amount, 12345, '0.45'))->toBe(45)
        ->and(StayPricing::holderDiscountInCents(HolderPriceMode::Amount, 100, '5.00'))->toBe(100);
});

test('the reservation fee does not depend on the number of anglers or companions', function () {
    [, $position] = feeFishery(['reservation_fee' => 20.00]);

    $alone = StayFixtures::pricing($position)->breakdown('2026-06-10', 2);
    $party = StayFixtures::pricing($position)->breakdown('2026-06-10', 2, anglers: 3, companions: 2);

    expect($alone->reservationFeeInCents())->toBe(4000)
        ->and($party->reservationFeeInCents())->toBe(4000)
        // Trzech łowiących po 100 zł (osoba towarzysząca bezpłatna) + 20 zł opłaty za dobę.
        ->and($party->totalInCents())->toBe(2 * (30000 + 2000));
});

test('the presale discount leaves the reservation fee alone and comes after the holder discount', function () {
    Date::setTestNow(CarbonImmutable::parse('2026-01-10 09:00', 'Europe/Warsaw'));

    [$fishery, $position] = feeFishery([
        'reservation_fee' => 20.00,
        'holder_price_mode' => HolderPriceMode::Percent->value,
        'holder_discount' => 50.00,
    ]);
    $fishery->salePeriods()->update([
        'presale_opens_on' => '2026-01-01',
        'presale_closes_on' => '2026-01-31',
        'presale_discount_percent' => 10.00,
    ]);

    $standard = StayFixtures::pricing($position)->breakdown('2026-06-10', 1);
    $holder = holderPricing($position)->breakdown('2026-06-10', 1);

    // Bez pozwolenia: 100 − 10% = 90, plus 20. Posiadacz: 100 − 50 = 50, − 10% = 45, plus 20.
    expect($standard->discountInCents())->toBe(1000)
        ->and($standard->totalInCents())->toBe(11000)
        ->and($holder->discountInCents())->toBe(500)
        ->and($holder->totalInCents())->toBe(6500);
});

test('the offer layer asks the permit requirement only of an angler without a permit', function () {
    [$fishery, $position] = feeFishery(['reservation_fee' => 20.00, 'holder_price_mode' => HolderPriceMode::Waived->value]);
    requirePermit($fishery, $position);

    $none = (new StayOffer($position->fresh(), null, true, PermitHolding::None))->offer('2026-06-10', 1);
    $holder = (new StayOffer($position->fresh(), null, true, PermitHolding::Holder))->offer('2026-06-10', 1);
    $unverified = StayFixtures::offer($position)->offer('2026-06-10', 1);

    expect($none->available)->toBeFalse()
        ->and($none->reason)->toBe(SaleUnavailabilityReason::PermitHoldersOnly)
        ->and($holder->available)->toBeTrue()
        ->and($holder->breakdown->totalInCents())->toBe(2000)
        // Kanały bez posiadacza (portal, zapis rezerwacji) — jak przed 060, wymóg sprawdza dopiero 4.2.
        ->and($unverified->available)->toBeTrue()
        ->and($unverified->breakdown->totalInCents())->toBe(12000)
        ->and(PermitHolding::fromView('holder'))->toBe(PermitHolding::Holder)
        ->and(PermitHolding::fromView('anything'))->toBe(PermitHolding::None);
});

/**
 * Wymóg pozwolenia to reguła o KUPUJĄCYM, nie o dobie (zadanie 080, R282): zaznaczenie przechodzi przez dobę
 * stanowiska „dla posiadaczy", ale zatrzymuje się na dobie, której sprzedać nie wolno nikomu.
 */
test('the permit requirement does not decide whether a night can join a selected stay', function () {
    [$fishery, $position] = feeFishery();
    requirePermit($fishery, $position);
    StayFixtures::blockSale($fishery, $position, '2026-06-12', '2026-06-12');

    $offer = new StayOffer($position->fresh(), null, true, PermitHolding::None);

    expect($offer->offer('2026-06-10', 1)->reason)->toBe(SaleUnavailabilityReason::PermitHoldersOnly)
        ->and($offer->nightCanJoinStay('2026-06-10'))->toBeTrue()
        // Zablokowana doba: pobyt jednodobowy nadal mówi „dla posiadaczy", sama doba — nie należy.
        ->and($offer->offer('2026-06-12', 1)->reason)->toBe(SaleUnavailabilityReason::PermitHoldersOnly)
        ->and($offer->nightCanJoinStay('2026-06-12'))->toBeFalse();
});

test('the calendar shows the switch only when the groups differ and prices each view with the fee', function () {
    Filament::setCurrentPanel('owner');
    app()->setLocale('pl');
    [$fishery, $position, $owner] = feeFishery(['reservation_fee' => 20.00]);
    $this->actingAs($owner);

    Livewire::withQueryParams(['layer' => 'offer'])->test(ManageCalendar::class, ['record' => $fishery->getRouteKey()])
        ->assertSuccessful()
        ->assertSee('120,00')
        ->assertDontSeeHtml('data-audience-toggle');

    $fishery->update(['holder_price_mode' => HolderPriceMode::Waived->value]);
    $other = Position::factory()->create(['fishery_id' => $fishery->id, 'name' => 'ZZ wymaga', 'status' => PositionStatus::Available]);
    requirePermit($fishery, $other);

    Livewire::withQueryParams(['layer' => 'offer'])->test(ManageCalendar::class, ['record' => $fishery->getRouteKey()])
        ->assertSuccessful()
        ->assertSeeHtml('data-audience-toggle')
        ->assertSee('120,00')
        ->assertSee('dla posiadaczy')
        ->assertDontSee('20,00 ');

    Livewire::withQueryParams(['layer' => 'offer', 'audience' => 'holder'])->test(ManageCalendar::class, ['record' => $fishery->getRouteKey()])
        ->assertSuccessful()
        ->assertSee('20,00')
        ->assertDontSee('120,00')
        ->assertDontSee('dla posiadaczy');
});

test('a new reservation freezes the reservation fee under the new terms schema', function () {
    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:00', 'Europe/Warsaw'));
    [, $position] = ReservationFixtures::bookableFishery(['reservation_fee' => 20.00]);

    $terms = ReservationFixtures::book($position, '2026-05-13', 2)->terms;

    expect(ReservationTerms::SCHEMA_VERSION)->toBe(4)
        ->and($terms->schema_version)->toBe(4)
        ->and($terms->total_cents)->toBe(18000)
        ->and($terms->stay_total_cents)->toBe(18000)
        ->and($terms->price_breakdown['reservation_fee_cents'])->toBe(4000)
        ->and($terms->price_breakdown['holder_discount_cents'])->toBe(0)
        ->and($terms->price_breakdown['holder_price_mode'])->toBeNull()
        ->and($terms->price_breakdown['subtotal_cents'])->toBe(14000)
        ->and($terms->price_breakdown['nights'][0]['reservation_fee_cents'])->toBe(2000)
        ->and($terms->price_breakdown['nights'][0]['total_cents'])->toBe(9000);
});

test('a change that keeps the price drivers keeps the old breakdown together with its schema version', function () {
    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:00', 'Europe/Warsaw'));
    [$fishery, $position] = ReservationFixtures::bookableFishery();
    $reservation = ReservationFixtures::book($position, '2026-05-13', 2);

    // Rezerwacja sprzed 060: wersja 1, rozbicie bez opłaty rezerwacyjnej.
    DB::table('reservation_terms')->where('id', $reservation->terms->id)->update(['schema_version' => 1]);
    $fishery->update(['reservation_fee' => 20.00]);

    $outcome = (new ReservationBooking)->rebook(
        $reservation->fresh(),
        ReservationFixtures::request($position, '2026-05-13', 2, ['angler' => $reservation->angler]),
        'Zmiana kontaktu',
    );

    $terms = $outcome->reservation->fresh()->terms;

    expect($outcome->succeeded)->toBeTrue()
        ->and($terms->schema_version)->toBe(1)
        ->and($terms->total_cents)->toBe(14000);
});

test('the pricing screen saves the fee and the holder price and clears an unused discount', function () {
    Filament::setCurrentPanel('owner');
    [$fishery, , $owner] = feeFishery();
    $this->actingAs($owner);

    Livewire::test(ManagePricing::class, ['record' => $fishery->getRouteKey()])
        ->fillForm([
            'reservation_fee' => '20,00',
            'holder_price_mode' => HolderPriceMode::Percent->value,
            'holder_discount' => '150',
        ])
        ->call('save')
        ->assertHasFormErrors(['holder_discount']);

    Livewire::test(ManagePricing::class, ['record' => $fishery->getRouteKey()])
        ->fillForm([
            'reservation_fee' => '20,00',
            'holder_price_mode' => HolderPriceMode::Percent->value,
            'holder_discount' => '25,5',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $row = DB::table('fisheries')->where('id', $fishery->id)->first();

    expect((float) $row->reservation_fee)->toBe(20.0)
        ->and($row->holder_price_mode)->toBe('percent')
        ->and((float) $row->holder_discount)->toBe(25.5);

    Livewire::test(ManagePricing::class, ['record' => $fishery->getRouteKey()])
        ->fillForm(['reservation_fee' => '', 'holder_price_mode' => HolderPriceMode::Waived->value])
        ->call('save')
        ->assertHasNoFormErrors();

    $row = DB::table('fisheries')->where('id', $fishery->id)->first();

    expect($row->reservation_fee)->toBeNull()
        ->and($row->holder_price_mode)->toBe('waived')
        ->and($row->holder_discount)->toBeNull();
});

test('the portal shows the fee on its own line and describes the holder price', function () {
    app()->setLocale('pl');
    [$fishery] = feeFishery();
    $fishery = $fishery->fresh();

    expect(PortalFisheries::reservationFee($fishery))->toBeNull()
        ->and((new PortalPriceList($fishery))->reservationFee())->toBeNull()
        ->and((new PortalPriceList($fishery))->holderPrice())->toBeNull();

    $fishery->update(['reservation_fee' => 20.00, 'holder_price_mode' => HolderPriceMode::Waived->value]);
    $list = new PortalPriceList($fishery->fresh());

    expect(PortalFisheries::reservationFee($fishery->fresh()))->toContain('20')
        ->and($list->reservationFee())->toContain('20')->toContain('/ doba')
        ->and($list->holderPrice())->toBe('tylko opłata rezerwacyjna')
        ->and(PortalFisheries::card($fishery->fresh())['reservation_fee'])->toContain('20');

    $fishery->update(['reservation_fee' => null]);
    expect((new PortalPriceList($fishery->fresh()))->holderPrice())->toBe('bez opłaty stanowiskowej');

    $fishery->update(['holder_price_mode' => HolderPriceMode::Percent->value, 'holder_discount' => 50.00]);
    expect((new PortalPriceList($fishery->fresh()))->holderPrice())->toBe('opłata stanowiskowa obniżona o 50%');

    $fishery->update(['holder_price_mode' => HolderPriceMode::Amount->value, 'holder_discount' => 15.00]);
    expect((new PortalPriceList($fishery->fresh()))->holderPrice())->toContain('opłata stanowiskowa obniżona o')->toContain('15');
});
