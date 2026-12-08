<?php

namespace Tests\Feature;

use App\Filament\Resources\FisheryResource\Pages\ManagePricing;
use App\Models\Company;
use App\Models\Fishery;
use App\Models\State;
use App\Services\AmountFormatter;
use App\Services\DayRates;
use App\Services\PortalFisheryPage;
use App\Services\PortalPriceList;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\StayFixtures;

/**
 * Stawki dzienne łowiska — dniówka i wejściówka, za osobę za dzień (zadanie 083, 083-R1…R4).
 *
 * Ekran „Cennik" zapisuje cztery kwoty kolumnami `fisheries`, `DayRates` jest jedynym ich odczytem (puste pole
 * łowiącego = brak ceny, puste pole osoby towarzyszącej = 0 zł), a zakładka „Cennik" portalu pokazuje wyłącznie
 * produkty, które łowisko sprzedaje i ma dla nich stawkę łowiącego. Cenę dnia liczy dopiero zadanie 084.
 *
 * ⚠️ Pomocnicze funkcje mają przedrostek `dayRates…` — globalne funkcje Pesta są wspólne dla plików.
 */
beforeEach(function () {
    Filament::setCurrentPanel('owner');
});

/**
 * Łowisko ze stanowiskiem w sprzedaży i zalogowanym właścicielem; `$published` — adres `/pl/wielkopolskie/klasztorne`.
 *
 * ⚠️ Opublikowane dostaje firmę z fabryki (cudzą organizację), więc właściciel nie wejdzie z nim na ekran panelu —
 * formularze testuj na łowisku nieopublikowanym, portal na opublikowanym.
 */
function dayRatesFishery(array $attributes = [], bool $published = false): Fishery
{
    $portal = $published ? [
        'name' => 'Klasztorne',
        'state_id' => State::factory()->create(['name' => 'Greater Poland'])->id,
        'company_id' => Company::factory()->create()->id,
        'published_at' => now(),
    ] : [];

    [$fishery, , $owner] = StayFixtures::fisheryWithPosition([...$portal, ...$attributes]);

    test()->actingAs($owner);

    return $fishery->fresh();
}

/**
 * Wartość kolumny prosto z bazy — przez `DB::table`, nie przez akcesor ani cast.
 */
function dayRatesColumn(Fishery $fishery, string $column): mixed
{
    return DB::table('fisheries')->where('id', $fishery->id)->value($column);
}

function dayRatesPriceList(Fishery $fishery): ?array
{
    return (new PortalPriceList($fishery->fresh()))->dayRates();
}

/**
 * Sam panel zakładki „Cennik" — ramka obok strony ma własny napis „Cennik w przygotowaniu", gdy łowisko nie ma
 * ceny doby (cena od liczy tylko doby), więc asercje o pustym cenniku muszą patrzeć na panel, nie na całą stronę.
 */
function dayRatesTab(string $html): string
{
    preg_match('/<section id="cennik".*?<\/section>/s', $html, $matches);

    return $matches[0] ?? '';
}

function dayRatesAmount(int $cents, Fishery $fishery): string
{
    return AmountFormatter::forVisitor($cents, $fishery->currency?->name);
}

// ---------------------------------------------------------------------------------------------------------------
// Ekran „Cennik"
// ---------------------------------------------------------------------------------------------------------------

test('the pricing page has four day rates, all empty, even when the fishery sells no days', function () {
    $fishery = dayRatesFishery();

    expect($fishery->day_ticket_sale_enabled)->toBeFalse()
        ->and($fishery->day_pass_sale_enabled)->toBeFalse();

    Livewire::test(ManagePricing::class, ['record' => $fishery->getRouteKey()])
        ->assertFormFieldExists('day_ticket_angler_price')
        ->assertFormFieldExists('day_ticket_companion_price')
        ->assertFormFieldExists('day_pass_angler_price')
        ->assertFormFieldExists('day_pass_companion_price')
        ->assertFormSet([
            'day_ticket_angler_price' => null,
            'day_ticket_companion_price' => null,
            'day_pass_angler_price' => null,
            'day_pass_companion_price' => null,
        ]);
});

test('the day rates save as amounts, with a comma or a dot, and reload', function () {
    $fishery = dayRatesFishery();

    Livewire::test(ManagePricing::class, ['record' => $fishery->getRouteKey()])
        ->fillForm([
            'day_ticket_angler_price' => '60,00',
            'day_ticket_companion_price' => '20',
            'day_pass_angler_price' => '40.50',
            'day_pass_companion_price' => '15,5',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect((float) dayRatesColumn($fishery, 'day_ticket_angler_price'))->toBe(60.0)
        ->and((float) dayRatesColumn($fishery, 'day_ticket_companion_price'))->toBe(20.0)
        ->and((float) dayRatesColumn($fishery, 'day_pass_angler_price'))->toBe(40.5)
        ->and((float) dayRatesColumn($fishery, 'day_pass_companion_price'))->toBe(15.5);

    Livewire::test(ManagePricing::class, ['record' => $fishery->getRouteKey()])
        ->assertFormSet([
            'day_ticket_angler_price' => '60.00',
            'day_pass_angler_price' => '40.50',
        ]);
});

/**
 * ⚠️ 083-R3: formularz nie wymusza kwot. Zero jest dozwolone (darmowa wejściówka), puste pole osoby
 * towarzyszącej nie wymaga wypełnienia łowiącego i odwrotnie — „dziura" jest odmową po stronie oferty (084),
 * nie błędem zapisu.
 */
test('zero is a valid day rate and no amount is required', function () {
    $fishery = dayRatesFishery();

    Livewire::test(ManagePricing::class, ['record' => $fishery->getRouteKey()])
        ->fillForm([
            'day_pass_angler_price' => '0',
            'day_ticket_companion_price' => '10',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect((float) dayRatesColumn($fishery, 'day_pass_angler_price'))->toBe(0.0)
        ->and(dayRatesColumn($fishery, 'day_pass_angler_price'))->not->toBeNull()
        // Łowiący dniówki zostaje pusty, choć towarzyszący ma kwotę — zapis się nie rozsypuje.
        ->and(dayRatesColumn($fishery, 'day_ticket_angler_price'))->toBeNull()
        ->and((float) dayRatesColumn($fishery, 'day_ticket_companion_price'))->toBe(10.0)
        ->and(dayRatesColumn($fishery, 'day_pass_companion_price'))->toBeNull();

    // Wyczyszczenie pola wraca do „brak ceny" (NULL), nie do zera.
    Livewire::test(ManagePricing::class, ['record' => $fishery->getRouteKey()])
        ->fillForm(['day_pass_angler_price' => ''])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(dayRatesColumn($fishery, 'day_pass_angler_price'))->toBeNull();
});

test('a malformed or negative day rate is rejected in every field', function (string $field, string $value) {
    $fishery = dayRatesFishery();

    Livewire::test(ManagePricing::class, ['record' => $fishery->getRouteKey()])
        ->fillForm([$field => $value])
        ->call('save')
        ->assertHasFormErrors([$field]);

    expect(dayRatesColumn($fishery, $field))->toBeNull();
})->with([
    'negative ticket angler' => ['day_ticket_angler_price', '-5'],
    'text in ticket companion' => ['day_ticket_companion_price', 'abc'],
    'three decimals in pass angler' => ['day_pass_angler_price', '10.999'],
    'negative pass companion' => ['day_pass_companion_price', '-0,01'],
]);

test('the day rates leave the night prices and fees alone', function () {
    $fishery = dayRatesFishery(['reservation_fee' => 25, 'day_ticket_reservation_fee' => 10]);

    Livewire::test(ManagePricing::class, ['record' => $fishery->getRouteKey()])
        ->fillForm(['day_ticket_angler_price' => '60'])
        ->call('save')
        ->assertHasNoFormErrors();

    $fishery->refresh();

    expect((float) $fishery->reservation_fee)->toBe(25.0)
        ->and((float) $fishery->day_ticket_reservation_fee)->toBe(10.0)
        ->and((float) $fishery->day_ticket_angler_price)->toBe(60.0);
});

test('a change of a day rate lands in the fishery log with the old and the new amount', function () {
    $fishery = dayRatesFishery(['day_pass_angler_price' => 30]);

    Livewire::test(ManagePricing::class, ['record' => $fishery->getRouteKey()])
        ->fillForm(['day_pass_angler_price' => '45'])
        ->call('save')
        ->assertHasNoFormErrors();

    $entry = Activity::query()
        ->where('subject_type', $fishery->getMorphClass())
        ->where('subject_id', $fishery->id)
        ->where('event', 'updated')
        ->latest('id')
        ->first();

    expect((float) $entry->attribute_changes['old']['day_pass_angler_price'])->toBe(30.0)
        ->and((float) $entry->attribute_changes['attributes']['day_pass_angler_price'])->toBe(45.0);
});

// ---------------------------------------------------------------------------------------------------------------
// DayRates — jedyny odczyt kolumn (083-R3)
// ---------------------------------------------------------------------------------------------------------------

test('an empty angler rate is no price and zero is a free product', function () {
    $fishery = dayRatesFishery(['day_ticket_angler_price' => null, 'day_pass_angler_price' => 0]);

    $rates = new DayRates($fishery->fresh());

    expect($rates->ticketAngler())->toBeNull()
        ->and($rates->passAngler())->toBe(0);
});

test('an empty companion rate is zero, not a missing price', function () {
    $fishery = dayRatesFishery(['day_ticket_companion_price' => null, 'day_pass_companion_price' => 15.5]);

    $rates = new DayRates($fishery->fresh());

    expect($rates->ticketCompanion())->toBe(0)
        ->and($rates->passCompanion())->toBe(1550);
});

test('the rates convert to cents without a floating point drift', function () {
    $fishery = dayRatesFishery([
        'day_ticket_angler_price' => 0.29,
        'day_ticket_companion_price' => 1.15,
        'day_pass_angler_price' => 60,
        'day_ticket_reservation_fee' => 10.5,
    ]);

    $rates = new DayRates($fishery->fresh());

    expect($rates->ticketAngler())->toBe(29)
        ->and($rates->ticketCompanion())->toBe(115)
        ->and($rates->passAngler())->toBe(6000)
        ->and($rates->ticketReservationFee())->toBe(1050);

    // Wejściówka opłaty rezerwacyjnej nie ma — nie ma też takiego odczytu; pusta opłata dniówki to 0.
    $fishery->update(['day_ticket_reservation_fee' => null]);

    expect((new DayRates($fishery->fresh()))->ticketReservationFee())->toBe(0);
});

// ---------------------------------------------------------------------------------------------------------------
// Cennik w portalu (083-R4)
// ---------------------------------------------------------------------------------------------------------------

test('a product that is not sold has no row, whatever its rates', function () {
    $fishery = dayRatesFishery([
        'day_ticket_sale_enabled' => false,
        'day_pass_sale_enabled' => false,
        'day_ticket_angler_price' => 60,
        'day_pass_angler_price' => 40,
    ]);

    expect(dayRatesPriceList($fishery))->toBeNull();
});

test('a product sold without an angler rate has no row and a free one does', function () {
    $fishery = dayRatesFishery([
        'day_ticket_sale_enabled' => true,
        'day_pass_sale_enabled' => true,
        'day_ticket_angler_price' => null,
        'day_ticket_companion_price' => 20,
        'day_pass_angler_price' => 0,
    ]);

    $list = dayRatesPriceList($fishery);

    expect($list['rows'])->toHaveCount(1)
        ->and($list['rows'][0]['product'])->toBe(__('Day pass'))
        // Zero zł to darmowa wejściówka — pokazuje się; towarzyszący z pustym polem to też „bezpłatna".
        ->and($list['rows'][0]['angler'])->toBe(__('free'))
        ->and($list['rows'][0]['companion'])->toBe(__('free'));
});

test('both products show a row each with the rates of the visitor currency format', function () {
    app()->setLocale('pl');

    $fishery = dayRatesFishery([
        'day_ticket_sale_enabled' => true,
        'day_pass_sale_enabled' => true,
        'day_ticket_angler_price' => 60,
        'day_ticket_companion_price' => 20.5,
        'day_pass_angler_price' => 40,
        'day_pass_companion_price' => 15,
    ]);

    $rows = dayRatesPriceList($fishery)['rows'];

    expect(array_column($rows, 'product'))->toBe([__('Day ticket'), __('Day pass')])
        ->and($rows[0]['angler'])->toBe(dayRatesAmount(6000, $fishery))
        ->and($rows[0]['companion'])->toBe(dayRatesAmount(2050, $fishery))
        ->and($rows[1]['angler'])->toBe(dayRatesAmount(4000, $fishery))
        ->and($rows[1]['companion'])->toBe(dayRatesAmount(1500, $fishery));
});

test('the reservation fee of the day ticket is in its note and the day pass has none', function () {
    app()->setLocale('pl');

    $fishery = dayRatesFishery([
        'day_ticket_sale_enabled' => true,
        'day_pass_sale_enabled' => true,
        'day_ticket_angler_price' => 60,
        'day_pass_angler_price' => 40,
        'day_ticket_reservation_fee' => 10,
    ]);

    $rows = dayRatesPriceList($fishery)['rows'];

    expect($rows[0]['note'])->toContain(__('reservation fee :price', ['price' => dayRatesAmount(1000, $fishery)]))
        ->and($rows[1]['note'])->not->toContain(__('reservation fee :price', ['price' => dayRatesAmount(1000, $fishery)]))
        ->and($rows[1]['note'])->toBe(__('without a position — it does not guarantee a place'));

    // Bez opłaty (puste albo 0) notatka dniówki mówi tylko o stanowisku.
    foreach ([null, 0] as $none) {
        $fishery->update(['day_ticket_reservation_fee' => $none]);

        expect(dayRatesPriceList($fishery)['rows'][0]['note'])->toBe(__('at a position'));
    }
});

test('the day hours come from the day settings, not from the night', function () {
    $fishery = dayRatesFishery([
        'day_ticket_sale_enabled' => true,
        'day_ticket_angler_price' => 60,
        'day_sale_start_time' => '05:00:00',
        'day_sale_end_time' => '22:00:00',
    ]);

    // Godziny doby łowiska (15:00 → 15:00) są czym innym niż godziny dnia.
    expect(dayRatesPriceList($fishery)['hours'])->toBe('05:00–22:00');

    $fishery->update(['day_sale_start_time' => null, 'day_sale_end_time' => null]);

    expect(dayRatesPriceList($fishery)['hours'])->toBeNull();
});

test('the price list tab shows the day section between the night prices and the services', function () {
    app()->setLocale('pl');

    $fishery = dayRatesFishery([
        'day_ticket_sale_enabled' => true,
        'day_pass_sale_enabled' => true,
        'day_ticket_angler_price' => 60,
        'day_ticket_companion_price' => 20,
        'day_pass_angler_price' => 40,
        'day_sale_start_time' => '05:00:00',
        'day_sale_end_time' => '22:00:00',
        'day_ticket_reservation_fee' => 10,
    ], published: true);
    StayFixtures::rate($fishery, 100.00);

    $html = test()->get('/pl/wielkopolskie/klasztorne')->assertOk()->getContent();

    $tab = dayRatesTab($html);

    expect($tab)->toContain('data-day-rates')
        ->toContain('Dniówki i wejściówki')
        ->toContain(dayRatesAmount(6000, $fishery))
        ->toContain(dayRatesAmount(4000, $fishery))
        ->toContain('05:00–22:00')
        // Po stawkach dób, przed usługami — kolejność z 083-R4.
        ->and(strpos($tab, 'data-day-rates'))->toBeGreaterThan(strpos($tab, 'Stawka za łowiącego'));
});

test('a fishery with only day rates is not an empty price list', function () {
    app()->setLocale('pl');

    $fishery = dayRatesFishery([
        'day_pass_sale_enabled' => true,
        'day_pass_angler_price' => 40,
    ], published: true);

    $tab = dayRatesTab(test()->get('/pl/wielkopolskie/klasztorne')->assertOk()->getContent());

    // Ramka obok („cena od" liczy tylko doby) może mówić „w przygotowaniu" — o cenniku decyduje dane panelu.
    expect($tab)->toContain('data-day-rates')
        ->and((new PortalFisheryPage($fishery->fresh()))->pricing()['empty'])->toBeFalse();
});

test('the price list tab has no day section when nothing is sold or priced', function () {
    $fishery = dayRatesFishery([
        'day_ticket_sale_enabled' => true,
        'day_ticket_angler_price' => null,
        'day_pass_sale_enabled' => false,
        'day_pass_angler_price' => 40,
    ], published: true);

    $tab = dayRatesTab(test()->get('/pl/wielkopolskie/klasztorne')->assertOk()->getContent());

    expect($tab)->not->toContain('data-day-rates')
        // Nic do pokazania w cenniku, więc panel mówi, że jest w przygotowaniu.
        ->and((new PortalFisheryPage($fishery->fresh()))->pricing()['empty'])->toBeTrue();
});
