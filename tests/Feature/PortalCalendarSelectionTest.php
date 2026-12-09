<?php

namespace Tests\Feature;

use App\Enums\PositionStatus;
use App\Models\Company;
use App\Models\Fishery;
use App\Models\Position;
use App\Models\PositionGroup;
use App\Models\PriceRule;
use App\Models\State;
use App\Services\AnglerDetails;
use App\Services\FisheryReadCache;
use App\Services\Orders\StayPurchaseState;
use App\Services\PortalCalendar;
use App\Services\PortalFisheryPage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Tests\Support\ReservationFixtures;
use Tests\Support\StayFixtures;

/**
 * Zaznaczanie pobytu w kalendarzu portalu (zadanie 080): rozpoznanie stanu z adresu, stan po kliknięciu komórki,
 * pasek w modelu połówek i panel zaznaczenia. Regułę kliku (wspólną z panelem właściciela) testuje
 * `StayRangeSelectionTest`; tu — to, co w portalu inne, i to, co stan z adresu znaczy dla sprzedaży.
 *
 * „Dziś" = pon 04.05.2026 09:00; tydzień odniesienia 11–17.05.2026; doba 15:00 → 15:00; stawka 100 zł.
 */
beforeEach(function () {
    Date::setTestNow(CarbonImmutable::parse('2026-05-04 09:00', 'Europe/Warsaw'));
});

afterEach(function () {
    Date::setTestNow();
});

/**
 * @param  array<string, mixed>  $attributes
 * @return array{0: Fishery, 1: Position, 2: Position}
 */
function selectionFishery(array $attributes = []): array
{
    [$fishery, $first] = ReservationFixtures::bookableFishery(array_merge([
        'name' => 'Zalew Zaznaczeń',
        'state_id' => State::factory()->create(['name' => 'Mazowsze'])->id,
        'company_id' => Company::factory()->create()->id,
        'published_at' => now(),
        'public_availability_enabled' => true,
    ], $attributes), 100.00);
    $first->update(['name' => 'A', 'max_anglers' => 2]);
    $second = Position::factory()->create([
        'fishery_id' => $fishery->id,
        'name' => 'B',
        'max_anglers' => 2,
        'status' => PositionStatus::Available,
    ]);

    return [$fishery->fresh(), $first->fresh(), $second];
}

/**
 * @param  array<string, string|int>  $query  parametry adresu pod nazwami PL; tydzień domyślnie 11–17.05.2026
 */
function selectionCalendar(Fishery $fishery, array $query = []): PortalCalendar
{
    app()->setLocale('pl');

    return new PortalCalendar(
        PortalFisheryPage::load($fishery->fresh()),
        array_map(strval(...), $query + ['tydzien' => '2026-05-11']),
        'pl',
    );
}

function day080(string $date): CarbonImmutable
{
    return CarbonImmutable::parse($date, 'Europe/Warsaw')->startOfDay();
}

// ---------------------------------------------------------------------------------------------------------------
// Pierwszy klik (R283)
// ---------------------------------------------------------------------------------------------------------------

test('the first click selects the shortest stay from that night — the address carries the position and the night only', function () {
    [$fishery, $a] = selectionFishery(['min_nights' => 2]);
    $calendar = selectionCalendar($fishery);

    $click = $calendar->selection()->click($a->id, day080('2026-05-13'));

    // Adres pierwszego kliku nie niesie liczby dób — długość dobiera warstwa oferty po wejściu pod adres.
    expect($click['state'])->toBe(['position' => (string) $a->id, 'from' => '2026-05-13', 'nights' => null, 'ticket' => null])
        // Ślad kliku: śr + czw + połowa pt (dzień wyjazdu).
        ->and($click['pending'])->toBe(['column' => 2, 'span' => 3, 'starts_before' => false, 'ends_after' => false])
        ->and($calendar->url($click['state']))->toContain('st='.$a->id.'&od=2026-05-13')
        ->and($calendar->url($click['state']))->not->toContain('doby=');

    $entered = $calendar->with($click['state']);

    expect($entered->selection()->current()?->nights())->toBe(2)
        ->and($entered->state())->toMatchArray(['position' => (string) $a->id, 'from' => '2026-05-13', 'nights' => '2'])
        ->and($entered->url())->toContain('doby=2');
});

test('the first click inside a bundle selects the whole bundle from its first night — also when it starts before the visible week', function () {
    [$fishery, $a] = selectionFishery();
    // Sob 16.05 na 4 doby: sob, nd | pon, wt — pakiet przechodzi przez granicę tygodnia.
    StayFixtures::wholeTerm($fishery, '2026-05-16', 4);

    $inWeek = selectionCalendar($fishery, ['st' => $a->id, 'od' => '2026-05-17']);

    expect($inWeek->gridCell($a->id, day080('2026-05-17'))?->startsEarlierElsewhere())->toBeTrue()
        ->and($inWeek->selection()->current()?->first->toDateString())->toBe('2026-05-16')
        ->and($inWeek->selection()->current()?->nights())->toBe(4);

    // Klik w środek pakietu w NASTĘPNYM tygodniu: pierwsza doba pakietu leży poza widoczną siatką.
    $nextWeek = selectionCalendar($fishery, ['tydzien' => '2026-05-18', 'st' => $a->id, 'od' => '2026-05-19']);

    expect($nextWeek->selection()->current()?->first->toDateString())->toBe('2026-05-16')
        ->and($nextWeek->selection()->current()?->nights())->toBe(4)
        ->and($nextWeek->selection()->bar($a->id))->toBe(['column' => 0, 'span' => 3, 'starts_before' => true, 'ends_after' => false])
        ->and($nextWeek->state())->toMatchArray(['from' => '2026-05-16', 'nights' => '4']);
});

test('a night that cannot start a stay does not react to the first click', function () {
    [$fishery, $a] = selectionFishery();
    ReservationFixtures::book($a, '2026-05-13', 1, ['angler' => new AnglerDetails('Jan', 'jan@example.com')]);
    $selection = selectionCalendar($fishery)->selection();

    expect($selection->click($a->id, day080('2026-05-13')))->toBeNull()
        ->and($selection->click($a->id, day080('2026-05-12')))->not->toBeNull()
        // Doba spoza widocznego tygodnia i nieznane stanowisko nie mają komórki.
        ->and($selection->click($a->id, day080('2026-05-20')))->toBeNull()
        ->and($selection->click(999999, day080('2026-05-12')))->toBeNull();
});

test('past days of the current week are dimmed and cannot be clicked or entered through the address', function () {
    Date::setTestNow(CarbonImmutable::parse('2026-05-13 09:00', 'Europe/Warsaw'));
    [$fishery, $a] = selectionFishery();
    $calendar = selectionCalendar($fishery);

    expect(collect($calendar->rows()[0]['cells'])->pluck('past')->all())->toBe([true, true, false, false, false, false, false])
        ->and($calendar->selection()->click($a->id, day080('2026-05-12')))->toBeNull()
        ->and($calendar->selection()->click($a->id, day080('2026-05-13')))->not->toBeNull()
        ->and(selectionCalendar($fishery, ['st' => $a->id, 'od' => '2026-05-12', 'doby' => 2])->selection()->current())->toBeNull();
});

// ---------------------------------------------------------------------------------------------------------------
// Zmiana zakresu (R281, R282)
// ---------------------------------------------------------------------------------------------------------------

test('a later day sets the departure, an earlier day the arrival, the arrival day clears — the position stays viewed', function () {
    [$fishery, $a] = selectionFishery();
    ReservationFixtures::book($a, '2026-05-16', 1, ['angler' => new AnglerDetails('Jan', 'jan@example.com')]);
    $calendar = selectionCalendar($fishery, ['st' => $a->id, 'od' => '2026-05-13', 'doby' => 1]);
    $selection = $calendar->selection();

    // Klik w pt = wyjazd w pt: doby śr i czw.
    expect($selection->click($a->id, day080('2026-05-15'))['state'])
        ->toBe(['position' => (string) $a->id, 'from' => '2026-05-13', 'nights' => '2', 'ticket' => null])
        ->and($selection->click($a->id, day080('2026-05-11'))['state'])
        ->toBe(['position' => (string) $a->id, 'from' => '2026-05-11', 'nights' => '3', 'ticket' => null])
        ->and($selection->click($a->id, day080('2026-05-13'))['state'])
        ->toBe(['position' => (string) $a->id, 'from' => null, 'nights' => null, 'ticket' => null])
        // Klik w bieżący dzień wyjazdu przedłuża pobyt o dobę.
        ->and($selection->click($a->id, day080('2026-05-14'))['state'])
        ->toBe(['position' => (string) $a->id, 'from' => '2026-05-13', 'nights' => '2', 'ticket' => null]);

    // Klik, który niczego by nie zmienił, nie jest linkiem: pobyt śr–sob rano kończy się przed zajętą sobotą.
    $full = selectionCalendar($fishery, ['st' => $a->id, 'od' => '2026-05-13', 'doby' => 3])->selection();

    expect($full->click($a->id, day080('2026-05-16')))->toBeNull()
        ->and($full->click($a->id, day080('2026-05-17')))->toBeNull()
        ->and($full->click($a->id, day080('2026-05-15')))->not->toBeNull();
});

test('a click in another row starts a new selection there', function () {
    [$fishery, $a, $b] = selectionFishery();
    $selection = selectionCalendar($fishery, ['st' => $a->id, 'od' => '2026-05-13', 'doby' => 2])->selection();

    expect($selection->click($b->id, day080('2026-05-12'))['state'])
        ->toBe(['position' => (string) $b->id, 'from' => '2026-05-12', 'nights' => null, 'ticket' => null]);
});

/**
 * R282: „czy doba może należeć do pobytu" to pytanie o TĘ dobę, nie o najkrótszy pobyt od niej. Przy minimum 2 dób
 * komórka wt (przed zajętą śr) pokazuje odmowę — od wtorku nie da się zacząć — ale pobyt pon–śr rano ją zawiera.
 */
test('a night next to a booked one can still join a longer stay, and the booked night cannot', function () {
    [$fishery, $a] = selectionFishery(['min_nights' => 2]);
    ReservationFixtures::book($a, '2026-05-13', 2, ['angler' => new AnglerDetails('Jan', 'jan@example.com')]);
    $calendar = selectionCalendar($fishery, ['tydzien' => '2026-05-11', 'st' => $a->id, 'od' => '2026-05-11', 'doby' => 1]);
    $selection = $calendar->selection();

    expect($calendar->gridCell($a->id, day080('2026-05-12'))?->sellable)->toBeFalse()
        // Klik w śr = wyjazd w środę: ostatnia doba to wt, która do pobytu należeć może.
        ->and($selection->click($a->id, day080('2026-05-13'))['state'])
        ->toBe(['position' => (string) $a->id, 'from' => '2026-05-11', 'nights' => '2', 'ticket' => null])
        // Klik w czw = ostatnią dobą byłaby zajęta śr — zakres zatrzymuje się przed nią, na tym samym wyjeździe w środę.
        ->and($selection->click($a->id, day080('2026-05-14'))['state'])
        ->toBe(['position' => (string) $a->id, 'from' => '2026-05-11', 'nights' => '2', 'ticket' => null]);
});

/**
 * ⚠️ Przy minimum dwóch dób pobyt jednodobowy odpada jako „za krótki", zanim oferta dojdzie do horyzontu i ceny —
 * pytanie o samą dobę (`StayOffer::nightCanJoinStay()`) nie może brać tej odmowy za zgodę (R282).
 */
test('a selection stops before a night beyond the sale horizon or without a price, whatever the minimum stay', function () {
    // „Dziś" pon 04.05 + 10 dni = czw 14.05 — ostatnia doba horyzontu.
    [$fishery, $a] = selectionFishery(['min_nights' => 2, 'sale_horizon_days' => 10]);
    $beyondHorizon = selectionCalendar($fishery, ['st' => $a->id, 'od' => '2026-05-12', 'doby' => 2]);

    // Klik w nd 17.05: doby pt i sob leżą poza horyzontem — zakres kończy się na czw (wyjazd w piątek).
    expect($beyondHorizon->selection()->click($a->id, day080('2026-05-17'))['state'])
        ->toBe(['position' => (string) $a->id, 'from' => '2026-05-12', 'nights' => '3', 'ticket' => null]);

    // Drugie łowisko bez horyzontu, za to z cennikiem do czw 14.05 — ten sam skutek z powodu braku ceny.
    [$other, $b] = selectionFishery(['name' => 'Zalew Bez Ceny', 'min_nights' => 2]);
    PriceRule::query()->where('fishery_id', $other->id)->update(['last_day_on' => '2026-05-14']);
    // Masowy zapis omija zdarzenia modeli — magazyn odczytów czyści się jawnie (ADR-029, reguła 4).
    FisheryReadCache::instance()->forget($other);
    $unpriced = selectionCalendar($other, ['st' => $b->id, 'od' => '2026-05-12', 'doby' => 2]);

    expect($unpriced->selection()->click($b->id, day080('2026-05-17'))['state'])
        ->toBe(['position' => (string) $b->id, 'from' => '2026-05-12', 'nights' => '3', 'ticket' => null]);
});

test('a selection never grows beyond the longest stay the configurator takes', function () {
    [$fishery, $a] = selectionFishery();
    $max = StayPurchaseState::MAX_NIGHTS;
    // Zaznaczenie z poprzedniego miesiąca nie istnieje („dziś" 04.05) — bierzemy pobyt od 11.05 i tydzień 60 dni dalej.
    $far = selectionCalendar($fishery, ['tydzien' => '2026-07-06', 'st' => $a->id, 'od' => '2026-05-11', 'doby' => 2]);

    // Wyjazd 10.07 = ostatnia doba 09.07 = 60. doba od 11.05 — jeszcze w granicy; klik dalej zatrzymuje się na niej.
    expect($far->selection()->click($a->id, day080('2026-07-10'))['state']['nights'])->toBe((string) $max)
        ->and($far->selection()->click($a->id, day080('2026-07-12'))['state']['nights'])->toBe((string) $max)
        ->and(selectionCalendar($fishery, ['st' => $a->id, 'od' => '2026-05-11', 'doby' => $max + 1])->selection()->current())->toBeNull();
});

// ---------------------------------------------------------------------------------------------------------------
// Stan z adresu to dane od klienta (R279, R288)
// ---------------------------------------------------------------------------------------------------------------

test('a selection is recognised only for a position among the visible rows of this fishery', function () {
    [$fishery, $a, $b] = selectionFishery();
    [, $foreign] = selectionFishery(['name' => 'Inne Łowisko']);
    $withdrawn = Position::factory()->create(['fishery_id' => $fishery->id, 'name' => 'C', 'status' => PositionStatus::Withdrawn]);
    $group = PositionGroup::factory()->create(['fishery_id' => $fishery->id, 'name' => 'Brzeg']);
    $b->groups()->attach($group);

    $current = fn (array $query) => selectionCalendar($fishery, $query + ['od' => '2026-05-13', 'doby' => 2])->selection()->current();

    expect($current(['st' => $a->id]))->not->toBeNull()
        ->and($current(['st' => $foreign->id]))->toBeNull()
        ->and($current(['st' => $withdrawn->id]))->toBeNull()
        ->and($current(['st' => 'abc']))->toBeNull()
        // Stanowisko ukryte filtrem grupy nie ma wiersza — zaznaczenie znika razem z nim (R288).
        ->and($current(['st' => $a->id, 'grupa' => 'brzeg']))->toBeNull()
        ->and($current(['st' => $b->id, 'grupa' => 'brzeg']))->not->toBeNull();

    // Adres składany z rozpoznanego stanu nie przepisuje odrzuconych wartości.
    expect(selectionCalendar($fishery, ['st' => $foreign->id, 'od' => '2026-05-13', 'doby' => 2])->url())
        ->not->toContain('st=')
        ->not->toContain('od=')
        ->not->toContain('doby=');
});

test('malformed dates and night counts mean no selection, never an error', function (array $query) {
    [$fishery, $a] = selectionFishery();
    $calendar = selectionCalendar($fishery, ['st' => $a->id] + $query);

    expect($calendar->selection()->current())->toBeNull()
        ->and($calendar->selection()->panel())->toBeNull()
        // Samo stanowisko zostaje: to karta stanowiska na telefonie, bez zaznaczenia.
        ->and($calendar->state())->toMatchArray(['position' => (string) $a->id])
        ->and($calendar->state())->not->toHaveKey('from');
})->with([
    'no date' => [['doby' => '2']],
    'bad date' => [['od' => '2026-02-31', 'doby' => '2']],
    'not a date' => [['od' => '<script>', 'doby' => '2']],
    'zero nights' => [['od' => '2026-05-13', 'doby' => '0']],
    'negative nights' => [['od' => '2026-05-13', 'doby' => '-3']],
    'text nights' => [['od' => '2026-05-13', 'doby' => 'dwie']],
    'huge nights' => [['od' => '2026-05-13', 'doby' => '99999999999999999999']],
]);

// ---------------------------------------------------------------------------------------------------------------
// Pasek i zmiana tygodnia
// ---------------------------------------------------------------------------------------------------------------

test('the bar runs from the middle of the arrival day to the middle of the departure day and is clipped to the week', function () {
    [$fishery, $a, $b] = selectionFishery();
    // Sob 16.05 × 3 doby → wyjazd wt 19.05.
    $calendar = selectionCalendar($fishery, ['st' => $a->id, 'od' => '2026-05-16', 'doby' => 3]);

    expect($calendar->selection()->bar($a->id))->toBe(['column' => 5, 'span' => 2, 'starts_before' => false, 'ends_after' => true])
        ->and($calendar->selection()->bar($b->id))->toBeNull()
        ->and($calendar->selection()->anchorColumn())->toBe(5);

    $next = $calendar->with($calendar->weekState(day080('2026-05-18')));

    expect($next->selection()->bar($a->id))->toBe(['column' => 0, 'span' => 2, 'starts_before' => true, 'ends_after' => false])
        ->and($next->selection()->anchorColumn())->toBe(0);
});

test('the selection survives a week change — outside the week it has no bar but keeps its panel', function () {
    [$fishery, $a] = selectionFishery();
    $calendar = selectionCalendar($fishery, ['st' => $a->id, 'od' => '2026-05-13', 'doby' => 2]);

    $later = $calendar->with($calendar->weekState(day080('2026-06-01')));

    expect($later->week()->toDateString())->toBe('2026-06-01')
        ->and($later->state())->toMatchArray(['position' => (string) $a->id, 'from' => '2026-05-13', 'nights' => '2'])
        ->and($later->selection()->bar($a->id))->toBeNull()
        ->and($later->selection()->anchorColumn())->toBeNull()
        ->and($later->selection()->panel()?->total)->toContain('200');
});

test('changing the anglers or a filter keeps the selection while its row is visible and drops it otherwise', function () {
    [$fishery, $a, $b] = selectionFishery();
    $group = PositionGroup::factory()->create(['fishery_id' => $fishery->id, 'name' => 'Brzeg']);
    $b->groups()->attach($group);
    $calendar = selectionCalendar($fishery, ['st' => $a->id, 'od' => '2026-05-13', 'doby' => 2]);

    $two = $calendar->with(['anglers' => 2]);

    expect($two->selection()->current()?->nights())->toBe(2)
        ->and($two->selection()->panel()?->total)->toContain('400');

    $filtered = $calendar->with($calendar->groupState('brzeg'));

    expect($filtered->selection()->current())->toBeNull()
        ->and($filtered->state())->not->toHaveKey('position');
});

// ---------------------------------------------------------------------------------------------------------------
// Panel zaznaczenia (R284, R285, R289)
// ---------------------------------------------------------------------------------------------------------------

test('the panel describes the stay with the hours of the fishing day and prices the whole range', function () {
    [$fishery, $a] = selectionFishery();
    ReservationFixtures::service($fishery, $a, ['name' => 'Drewno', 'price' => '15.00'], required: true);

    $panel = selectionCalendar($fishery->fresh(), ['st' => $a->id, 'od' => '2026-05-13', 'doby' => 2, 'lowiacych' => 2])->selection()->panel();

    expect($panel->position)->toBe('A')
        ->and($panel->stay?->arrivalLabel())->toBe('śr 13.05.2026 od 15:00')
        ->and($panel->stay?->departureLabel())->toBe('pt 15.05.2026 do 15:00')
        ->and($panel->nights)->toBe('2 doby')
        ->and(collect($panel->lines)->pluck('label')->all())->toBe(['Łowiący × 2 × 2 doby'])
        ->and($panel->total)->toContain('400')
        ->and($panel->refusal)->toBeNull()
        // Usługa obowiązkowa stoi obok ceny, nie w sumie.
        ->and($panel->services)->toHaveCount(1)
        ->and($panel->services[0])->toContain('Drewno');
});

test('with public availability on, a stay over a booked night is refused with that night and has no "Book"', function () {
    [$fishery, $a] = selectionFishery();
    ReservationFixtures::book($a, '2026-05-13', 1, ['angler' => new AnglerDetails('Zbigniew Tajemniczy', 'tajny@example.com')]);

    $panel = selectionCalendar($fishery, ['st' => $a->id, 'od' => '2026-05-12', 'doby' => 3])->selection()->panel();

    expect($panel->refusal)->toContain('13.05')
        ->and($panel->refusal)->toContain('zajęta')
        ->and($panel->refusal)->not->toContain('Tajemniczy')
        ->and($panel->total)->toBeNull()
        ->and($panel->lines)->toBe([])
        ->and($panel->bookUrl)->toBeNull();
});

/**
 * R289: przy wyłączonej publicznej dostępności kalendarz nie wie o zajętości — ani komórka, ani zaznaczenie, ani
 * panel nie mogą jej zdradzić. Zajęta doba jest wybieralna i wyceniana; odmówi dopiero konfigurator przy zapisie.
 */
test('with public availability off, neither the click nor the panel reveals a booked night', function () {
    [$fishery, $a] = selectionFishery(['public_availability_enabled' => false]);
    ReservationFixtures::book($a, '2026-05-13', 1, ['angler' => new AnglerDetails('Zbigniew Tajemniczy', 'tajny@example.com')]);
    $calendar = selectionCalendar($fishery, ['st' => $a->id, 'od' => '2026-05-12', 'doby' => 1]);

    // Klik w czw = wyjazd w czwartek, ostatnia doba to zajęta śr — zaznaczenie rośnie jak przy wolnej.
    expect($calendar->selection()->click($a->id, day080('2026-05-14'))['state']['nights'])->toBe('2')
        ->and($calendar->selection()->click($a->id, day080('2026-05-13')))->not->toBeNull();

    $panel = selectionCalendar($fishery, ['st' => $a->id, 'od' => '2026-05-12', 'doby' => 3])->selection()->panel();

    expect($panel->refusal)->toBeNull()
        ->and($panel->total)->toContain('300');
});

test('a stay the rules do not sell is refused in the words of the offer layer', function () {
    [$fishery, $a] = selectionFishery(['min_nights' => 3]);

    $panel = selectionCalendar($fishery, ['st' => $a->id, 'od' => '2026-05-13', 'doby' => 2])->selection()->panel();

    expect($panel->refusal)->not->toBeNull()
        ->and($panel->refusal)->not->toContain('zajęta')
        ->and($panel->total)->toBeNull()
        ->and($panel->bookUrl)->toBeNull();
});

// ---------------------------------------------------------------------------------------------------------------
// Telefon: dotknięcie stanowiska (R286)
// ---------------------------------------------------------------------------------------------------------------

test('tapping a position on the phone is the first click on the viewed night; a booked night opens the bare card', function () {
    [$fishery, $a, $b] = selectionFishery();
    ReservationFixtures::book($a, '2026-05-13', 1, ['angler' => new AnglerDetails('Jan', 'jan@example.com')]);
    $calendar = selectionCalendar($fishery, ['doba' => '2026-05-13']);

    expect($calendar->selection()->tap($b->id))->toBe(['position' => (string) $b->id, 'from' => '2026-05-13', 'nights' => null, 'ticket' => null])
        ->and($calendar->selection()->tap($a->id))->toBe(['position' => (string) $a->id, 'from' => null, 'nights' => null, 'ticket' => null])
        ->and($calendar->selection()->tap(999999))->toBeNull();

    // Karta bez zaznaczenia zamyka się drugim dotknięciem; z zaznaczeniem dotknięcie nie robi nic (zdejmuje ✕).
    $opened = $calendar->with(['position' => (string) $a->id]);

    expect($opened->selection()->positionId())->toBe($a->id)
        ->and($opened->selection()->tap($a->id))->toBe(PortalCalendar::NO_SELECTION);

    $selected = $calendar->with($calendar->selection()->tap($b->id));

    expect($selected->selection()->current()?->positionId)->toBe($b->id)
        ->and($selected->selection()->tap($b->id))->toBeNull();
});

// ---------------------------------------------------------------------------------------------------------------
// Koszt (R287)
// ---------------------------------------------------------------------------------------------------------------

/**
 * Każda komórka jest linkiem ze stanem po kliknięciu, więc „czy doba może należeć do pobytu" padałoby 7 razy na
 * wiersz i klik — odpowiedź jest pamiętana na render, a pytania dotyczą tylko wiersza zaznaczenia.
 */
test('the selection adds a bounded number of queries, however many positions the fishery has', function () {
    $cost = function (int $positions): int {
        [$fishery, $a] = selectionFishery(['name' => 'Zalew '.$positions]);

        foreach (range(3, max(3, $positions)) as $i) {
            Position::factory()->create(['fishery_id' => $fishery->id, 'name' => 'P'.$i, 'max_anglers' => 2, 'status' => PositionStatus::Available]);
        }

        $calendar = selectionCalendar($fishery, ['st' => $a->id, 'od' => '2026-05-13', 'doby' => 2]);
        $calendar->rows();

        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });
        view('livewire.portal.fishery-calendar', ['calendar' => $calendar])->render();

        return $queries;
    };

    expect($cost(8))->toBe($cost(3));
});
