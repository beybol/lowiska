<?php

namespace Tests\Feature;

use App\Enums\PositionStatus;
use App\Livewire\Portal\StayPurchase;
use App\Models\Fishery;
use App\Models\Order;
use App\Models\Position;
use App\Models\User;
use App\Services\AmountFormatter;
use App\Services\AnglerDetails;
use App\Services\Orders\OnlineSale;
use App\Services\Orders\StayConfigurator;
use App\Services\Orders\StayPurchaseState;
use App\Services\PortalCalendar;
use App\Services\PortalFisheryPage;
use App\Services\PortalRoutes;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\OrderFixtures;
use Tests\Support\ReservationFixtures;

/**
 * Konfigurator rezerwacji jako komponent Livewire (zadanie 080, wymaganie C, ADR-038): termin datami i w wierszu
 * kalendarza stanowiska, przeliczanie na żywo, formularz GET bez skryptu, „Zmień termin" ze stanem. Ścieżkę zakupu
 * od końca do końca (zamówienie, płatność, rezerwacja) i reguły pozwoleń testuje `StayOnlinePurchaseTest`.
 *
 * „Teraz" = śr 01.04.2026 12:00; pobyt odniesienia śr 13.05 → pt 15.05.2026 (2 doby); doba 15:00; stawka 70 zł.
 */
beforeEach(function () {
    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:00', 'Europe/Warsaw'));
});

afterEach(function () {
    Date::setTestNow();
});

/**
 * @param  array<string, mixed>  $overrides  pola `StayPurchaseState`
 */
function purchaseState(Position $position, array $overrides = []): StayPurchaseState
{
    return new StayPurchaseState(...array_merge([
        'position' => (int) $position->getKey(),
        'from' => '2026-05-13',
        'nights' => 2,
    ], $overrides));
}

/**
 * Komponent tak, jak osadza go strona: łowisko z wyszukiwania zakupu online i podgląd policzony dla adresu.
 *
 * @param  array<string, mixed>  $overrides
 * @param  array<string, string>  $query  dodatkowe parametry adresu (np. tydzień wiersza)
 */
function purchaseComponent(Fishery $fishery, Position $position, array $overrides = [], ?User $user = null, array $query = []): Testable
{
    app()->setLocale('pl');
    $record = OnlineSale::fisheryBySlug($fishery->slug);
    $state = purchaseState($position, $overrides);
    $livewire = $user === null ? Livewire::withQueryParams($state->toQuery('pl') + $query) : Livewire::actingAs($user)->withQueryParams($state->toQuery('pl') + $query);

    return $livewire->test(StayPurchase::class, [
        'fishery' => $record,
        'configuration' => StayConfigurator::configure($record, $state, $user),
    ]);
}

function purchaseUrl(Fishery $fishery, Position $position, array $overrides = [], string $locale = 'pl'): string
{
    return PortalRoutes::stayPurchaseUrl($fishery, purchaseState($position, $overrides), $locale);
}

/** @return array{snapshot: string, data: array<string, mixed>} */
function purchaseSnapshot(TestResponse $response): array
{
    preg_match('/wire:snapshot="([^"]+)"/', (string) $response->getContent(), $match);
    $snapshot = html_entity_decode($match[1] ?? '', ENT_QUOTES);

    return ['snapshot' => $snapshot, 'data' => json_decode($snapshot, true)['data'] ?? []];
}

function zl(Fishery $fishery, int $cents): string
{
    return AmountFormatter::forVisitor($cents, $fishery->currency?->name);
}

// ---------------------------------------------------------------------------------------------------------------
// Strona: daty zamiast pola „Doby", godziny doby, wiersz kalendarza
// ---------------------------------------------------------------------------------------------------------------

test('the configurator shows arrival and departure dates with the hours of the fishing day and the week row', function () {
    [$fishery, $position] = OrderFixtures::shop();

    $html = (string) $this->get(purchaseUrl($fishery, $position))->assertOk()
        ->assertSee('śr 13.05.2026 od 15:00 → pt 15.05.2026 do 15:00 · 2 doby')
        ->assertSee('data-week-row', false)
        ->assertSee('data-selection-bar', false)
        ->assertSee(zl($fishery, 14000))
        ->getContent();

    // „Przyjazd" i „Wyjazd" to daty; „Wyjazd" ma `min` (dzień po przyjeździe) i NIE ma `max` (R291).
    expect($html)->toMatch('/<input type="date" name="od" value="2026-05-13" min="2026-04-01" required/')
        ->toMatch('/<input type="date" name="do" value="2026-05-15" min="2026-05-14" required\s+wire:model\.live\.debounce\.500ms="departure"/')
        ->not->toMatch('/name="do"[^>]*\smax=/')
        // Pola liczby dób już nie ma — zostaje wartość zapasowa formularza bez skryptu.
        ->not->toMatch('/<input type="number" name="doby"/')
        ->toContain('<input type="hidden" name="doby" value="2">');
});

test('without a script the configurator is still a GET form with "Update the price"', function () {
    [$fishery, $position] = OrderFixtures::shop();

    $html = (string) $this->get(purchaseUrl($fishery, $position))->assertOk()->getContent();

    expect($html)->toMatch('/<form method="GET" action="[^"]*\/pl\/rezerwuj\/'.preg_quote($fishery->slug, '/').'"/')
        ->toMatch('/<noscript>\s*<button type="submit"[^>]*data-stay-update>Przelicz cenę<\/button>\s*<\/noscript>/')
        ->toContain('<input type="hidden" name="st" value="'.$position->id.'">');
});

// ---------------------------------------------------------------------------------------------------------------
// Dzień wyjazdu to parametr wejściowy (R279)
// ---------------------------------------------------------------------------------------------------------------

test('an address with the departure day gives the same number of nights and returns to the canonical address', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $base = route(PortalRoutes::stayPurchaseRouteName('pl'), ['fishery' => $fishery->slug]);

    $this->get($base.'?st='.$position->id.'&od=2026-05-13&do=2026-05-16&lowiacych=2')
        ->assertRedirect(purchaseUrl($fishery, $position, ['nights' => 3, 'anglers' => 2]));

    // Wyjazd wygrywa z wartością zapasową `doby`; wyjazd nie po przyjeździe jej ustępuje.
    $this->get($base.'?st='.$position->id.'&od=2026-05-13&do=2026-05-16&doby=1')
        ->assertRedirect(purchaseUrl($fishery, $position, ['nights' => 3]));
    $this->get($base.'?st='.$position->id.'&od=2026-05-13&do=2026-05-13&doby=4')
        ->assertRedirect(purchaseUrl($fishery, $position, ['nights' => 4]));

    $en = route(PortalRoutes::stayPurchaseRouteName('en'), ['fishery' => $fishery->slug]);

    $this->get($en.'?pos='.$position->id.'&from=2026-05-13&to=2026-05-14')
        ->assertRedirect(purchaseUrl($fishery, $position, ['nights' => 1], 'en'));

    // Stary adres z samą liczbą dób działa bez przekierowania (R231).
    $this->get(purchaseUrl($fishery, $position, ['nights' => 3]))->assertOk();
});

test('the state turns the departure day into nights and never puts it back into the address', function () {
    $state = fn (array $input): StayPurchaseState => StayPurchaseState::fromInput(['position' => 7] + $input);

    expect($state(['from' => '2026-05-13', 'to' => '2026-05-16'])->nights)->toBe(3)
        ->and($state(['from' => '2026-05-13', 'to' => '2026-05-16', 'nights' => '9'])->nights)->toBe(3)
        ->and($state(['from' => '2026-05-13', 'to' => '2026-05-13', 'nights' => '4'])->nights)->toBe(4)
        ->and($state(['from' => '2026-05-13', 'to' => '2026-05-10'])->nights)->toBe(1)
        ->and($state(['from' => '2026-05-13', 'to' => '2026-02-31', 'nights' => '2'])->nights)->toBe(2)
        ->and($state(['from' => '2026-05-13', 'to' => ['2026-05-16']])->nights)->toBe(1)
        // Ponad granicę kształtu — granica, jak dla `doby=999`.
        ->and($state(['from' => '2026-05-13', 'to' => '2027-05-13'])->nights)->toBe(StayPurchaseState::MAX_NIGHTS)
        // Zmiana czasu (29.03.2026) nie zmienia liczby dób.
        ->and($state(['from' => '2026-03-28', 'to' => '2026-03-30'])->nights)->toBe(2)
        ->and(StayPurchaseState::nightsUntil('2026-05-13', null))->toBeNull()
        ->and(StayPurchaseState::nightsUntil(null, '2026-05-16'))->toBeNull();

    foreach (['pl', 'en'] as $locale) {
        $query = $state(['from' => '2026-05-13', 'to' => '2026-05-16'])->toQuery($locale);

        expect($query)->not->toHaveKey(PortalRoutes::STAY_PURCHASE_PARAMS['to'][$locale])
            ->and($query[PortalRoutes::STAY_PURCHASE_PARAMS['nights'][$locale]])->toBe(3);
    }

    expect(StayPurchaseState::fromQuery(['st' => '7', 'od' => '2026-05-13', 'do' => '2026-05-15'], 'pl')->nights)->toBe(2)
        ->and(StayPurchaseState::fromQuery(['pos' => '7', 'from' => '2026-05-13', 'to' => '2026-05-15'], 'en')->nights)->toBe(2);
});

// ---------------------------------------------------------------------------------------------------------------
// Przeliczanie na żywo
// ---------------------------------------------------------------------------------------------------------------

test('changing the departure date changes the nights and the price without a button', function () {
    [$fishery, $position] = OrderFixtures::shop();

    purchaseComponent($fishery, $position)
        ->assertSet('from', '2026-05-13')
        ->assertSet('nights', '2')
        ->assertSet('arrival', '2026-05-13')
        ->assertSet('departure', '2026-05-15')
        ->assertSee(zl($fishery, 14000))
        ->set('departure', '2026-05-17')
        ->assertSet('nights', '4')
        ->assertSee(zl($fishery, 28000))
        ->assertSee('śr 13.05.2026 od 15:00 → ndz 17.05.2026 do 15:00 · 4 doby')
        // Wyjazd nie po przyjeździe niczego nie zmienia, a pole wraca do rozpoznanego dnia.
        ->set('departure', '2026-05-13')
        ->assertSet('nights', '4')
        ->assertSet('departure', '2026-05-17');
});

test('changing the arrival date moves the stay and keeps the number of nights', function () {
    [$fishery, $position] = OrderFixtures::shop();

    purchaseComponent($fishery, $position, query: ['tydzien' => '2026-05-18'])
        ->assertSet('week', '2026-05-18')
        ->set('arrival', '2026-05-20')
        ->assertSet('from', '2026-05-20')
        ->assertSet('nights', '2')
        ->assertSet('departure', '2026-05-22')
        // Wiersz kalendarza idzie za pobytem.
        ->assertSet('week', '')
        ->assertSee(zl($fishery, 14000));
});

/**
 * Jedno żądanie może nieść zmianę obu pól (druga zmiana w trakcie pierwszego żądania). Livewire przypisuje je po
 * kolei, więc wynik liczony w hakach `updated*` zależałby od kolejności — pobyt ustala się raz, po obu.
 */
test('both dates changed in one request give the stay exactly as typed, whatever the order of the updates', function () {
    [$fishery, $position] = OrderFixtures::shop();

    foreach ([
        ['arrival' => '2026-05-20', 'departure' => '2026-05-25'],
        ['departure' => '2026-05-25', 'arrival' => '2026-05-20'],
    ] as $updates) {
        // `update()` wysyła obie właściwości JEDNYM żądaniem, w tej kolejności (`set([...])` wysłałoby dwa).
        purchaseComponent($fishery, $position)
            ->update(updates: $updates)
            ->assertSet('from', '2026-05-20')
            ->assertSet('nights', '5')
            ->assertSet('arrival', '2026-05-20')
            ->assertSet('departure', '2026-05-25')
            ->assertSee(zl($fishery, 35000));
    }
});

test('a date change sent together with an action is applied first, then the action', function () {
    [$fishery, $position] = OrderFixtures::shop();

    // Jedno żądanie: przyjazd wraca do tygodnia pobytu, a akcja — wykonana po aktualizacjach — pokazuje wybrany tydzień.
    purchaseComponent($fishery, $position)
        ->update(
            calls: [['method' => 'showWeek', 'params' => ['2026-06-08'], 'path' => '']],
            updates: ['arrival' => '2026-05-27'],
        )
        ->assertSet('from', '2026-05-27')
        ->assertSet('nights', '2')
        ->assertSet('week', '2026-06-08');

    // Klik w dzień wiersza razem ze zmianą daty liczy się od pobytu PO zmianie: pt 29.05 na 2 doby wyjeżdża w ndz 31.05,
    // a klik w bieżący dzień wyjazdu przedłuża pobyt o dobę. Przed zmianą 31.05 nie leżał nawet w wierszu (11–17.05).
    purchaseComponent($fishery, $position)
        ->update(
            calls: [['method' => 'selectDay', 'params' => ['2026-05-31'], 'path' => '']],
            updates: ['arrival' => '2026-05-29'],
        )
        ->assertSet('from', '2026-05-29')
        ->assertSet('nights', '3');
});

/**
 * Pole „Wyjazd" nie ma `max` (R291), a stan przyjmuje najwyżej `MAX_NIGHTS` dób. Wyjazd dalszy niż to daje najdłuższy
 * pobyt — i komunikat, bo samo przeskoczenie daty w polu wyglądałoby na błąd formularza.
 */
test('a departure beyond the longest stay gives the longest stay and says the day was moved', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $max = StayPurchaseState::MAX_NIGHTS;

    // 13.05 + 60 dób = 12.07 — dokładnie najdłuższy pobyt: nic nie zostało skrócone.
    purchaseComponent($fishery, $position)
        ->assertDontSeeHtml('data-stay-shortened')
        ->set('departure', '2026-07-12')
        ->assertSet('nights', (string) $max)
        ->assertDontSeeHtml('data-stay-shortened')
        ->set('departure', '2026-07-13')
        ->assertSet('nights', (string) $max)
        ->assertSet('departure', '2026-07-12')
        ->assertSeeHtml('data-stay-shortened')
        ->assertSee('Na tej stronie można wybrać najwyżej '.$max.' dób — przesunęliśmy dzień wyjazdu.')
        // Komunikat dotyczy tej jednej zmiany — po następnej znika.
        ->set('departure', '2026-05-16')
        ->assertSet('nights', '3')
        ->assertDontSeeHtml('data-stay-shortened');

    // Bez skryptu ten sam dzień przychodzi adresem (`do`) — komunikat jedzie z przekierowaniem na adres kanoniczny.
    $base = route(PortalRoutes::stayPurchaseRouteName('pl'), ['fishery' => $fishery->slug]).'?st='.$position->id.'&od=2026-05-13&do=';

    $this->get($base.'2026-07-13')
        ->assertRedirect(purchaseUrl($fishery, $position, ['nights' => $max]))
        ->assertSessionHas('order_notice', 'Na tej stronie można wybrać najwyżej '.$max.' dób — przesunęliśmy dzień wyjazdu.');
    $this->get($base.'2026-07-12')
        ->assertRedirect(purchaseUrl($fishery, $position, ['nights' => $max]))
        ->assertSessionMissing('order_notice');

    expect(StayPurchaseState::exceedsLongestStay('2026-05-13', '2026-07-12'))->toBeFalse()
        ->and(StayPurchaseState::exceedsLongestStay('2026-05-13', '2026-07-13'))->toBeTrue()
        ->and(StayPurchaseState::exceedsLongestStay('2026-05-13', '2026-05-13'))->toBeFalse()
        ->and(StayPurchaseState::exceedsLongestStay('2026-05-13', 'kiedyś'))->toBeFalse()
        ->and(StayPurchaseState::exceedsLongestStay(null, '2026-09-01'))->toBeFalse();
});

test('an unfinished or past arrival date changes nothing and the field is left as typed', function () {
    [$fishery, $position] = OrderFixtures::shop();

    purchaseComponent($fishery, $position)
        ->set('arrival', '')
        ->assertSet('from', '2026-05-13')
        ->assertSet('arrival', '')
        ->set('arrival', '0002-05-13')
        ->assertSet('from', '2026-05-13')
        ->assertSet('nights', '2')
        ->set('arrival', '2026-03-31')
        ->assertSet('from', '2026-05-13')
        // Poprawna data w polu, która nie stała się pobytem, wraca do rozpoznanego dnia.
        ->assertSet('arrival', '2026-05-13')
        ->assertSee(zl($fishery, 14000));
});

test('the crew and the services are recalculated live and stay when the dates change', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $position->update(['max_anglers' => 2, 'max_people' => 3]);
    $wood = ReservationFixtures::service($fishery, $position, ['name' => 'Drewno', 'price' => '20.00']);

    purchaseComponent($fishery, $position)
        ->set('anglers', 2)
        ->assertSet('anglers', '2')
        ->assertSee(zl($fishery, 28000))
        // Obsada ponad pojemność stanowiska spada do pojemności — pole dostaje wartość rozpoznaną.
        ->set('anglers', '9')
        ->assertSet('anglers', '2')
        ->set('companions', '9')
        ->assertSet('companions', '1')
        ->set('services.'.$wood->id, 2)
        ->assertSet('services', [$wood->id => 2])
        ->assertSeeHtml('data-stay-service-line')
        // Zmiana terminu w miejscu: obsada i usługi zostają.
        ->set('departure', '2026-05-16')
        ->assertSet('nights', '3')
        ->assertSet('anglers', '2')
        ->assertSet('companions', '1')
        ->assertSet('services', [$wood->id => 2])
        ->call('selectDay', '2026-05-15')
        ->assertSet('nights', '2')
        ->assertSet('anglers', '2')
        ->assertSet('services', [$wood->id => 2])
        // Zero i śmieci znikają ze stanu.
        ->set('services.'.$wood->id, 0)
        ->assertSet('services', [])
        ->set('services', ['x' => 3, 999999 => 2])
        ->assertSet('services', [])
        ->assertDontSeeHtml('data-stay-service-line');
});

// ---------------------------------------------------------------------------------------------------------------
// Wiersz kalendarza stanowiska
// ---------------------------------------------------------------------------------------------------------------

test('the week row changes the stay with the same click rule as the fishery calendar', function () {
    [$fishery, $position] = OrderFixtures::shop();
    ReservationFixtures::book($position, '2026-05-16', 1, ['angler' => new AnglerDetails('Zbigniew Tajemniczy', 'tajny@example.com')]);

    purchaseComponent($fishery, $position)
        // Późniejszy dzień = wyjazd; zajęta sobota zatrzymuje zakres na wyjeździe w sobotę.
        ->call('selectDay', '2026-05-17')
        ->assertSet('from', '2026-05-13')
        ->assertSet('nights', '3')
        ->assertSet('departure', '2026-05-16')
        // Wcześniejszy dzień = przyjazd.
        ->call('selectDay', '2026-05-11')
        ->assertSet('from', '2026-05-11')
        ->assertSet('nights', '5')
        ->assertSet('arrival', '2026-05-11')
        // Dzień przyjazdu nie zdejmuje pobytu — konfigurator zawsze ma termin.
        ->call('selectDay', '2026-05-11')
        ->assertSet('from', '2026-05-11')
        ->assertSet('nights', '5')
        // Dzień spoza wiersza i śmieci niczego nie zmieniają.
        ->call('selectDay', '2026-06-20')
        ->call('selectDay', 'jutro')
        ->assertSet('from', '2026-05-11')
        ->assertSet('nights', '5')
        // Prywatność (046): pasek „Zajęte" bez danych rezerwacji.
        ->assertSeeHtml('data-occupied')
        ->assertDontSee('Tajemniczy');
});

test('the row can show another week and the stay can end there', function () {
    [$fishery, $position] = OrderFixtures::shop();

    purchaseComponent($fishery, $position)
        ->assertSet('week', '')
        ->assertSee('11 maj')
        ->call('showWeek', '2026-05-18')
        ->assertSet('week', '2026-05-18')
        ->assertSee('18 maj')
        // Pobyt śr 13.05 → wt 19.05 przez granicę tygodnia.
        ->call('selectDay', '2026-05-19')
        ->assertSet('from', '2026-05-13')
        ->assertSet('nights', '6')
        ->assertSet('week', '2026-05-18')
        // Nieczytelny tydzień i tydzień spoza okna sprzedaży to tydzień pobytu.
        ->call('showWeek', 'kiedyś')
        ->assertSet('week', '')
        ->call('showWeek', '1999-01-04')
        ->assertSet('week', '');
});

test('every clickable day of the row is a real link to the configurator with the stay after the click', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $position->update(['max_anglers' => 2]);

    $html = (string) $this->get(purchaseUrl($fishery, $position, ['anglers' => 2]))->assertOk()->getContent();

    // Pt 15.05 to bieżący dzień wyjazdu — klik wydłuża pobyt o dobę; adres niesie resztę wyboru.
    expect($html)->toContain(e(purchaseUrl($fishery, $position, ['nights' => 3, 'anglers' => 2])).'" rel="nofollow" data-calendar-link data-calendar-cell wire:click.prevent="selectDay(&#039;2026-05-15&#039;)"')
        // Dzień przyjazdu nie jest linkiem.
        ->not->toContain('selectDay(&#039;2026-05-13&#039;)');

    // ‹ › tygodnia to też linki — z tygodniem wiersza w adresie.
    expect($html)->toContain(e(PortalRoutes::stayPurchaseUrl($fishery, purchaseState($position, ['anglers' => 2]), 'pl', '2026-05-18')).'" rel="nofollow" data-calendar-link wire:click.prevent="showWeek(&#039;2026-05-18&#039;)"');

    $this->get(PortalRoutes::stayPurchaseUrl($fishery, purchaseState($position), 'pl', '2026-05-18'))->assertOk()->assertSee('18 maj');
});

/**
 * Klik z Ctrl / Cmd / Shift albo środkowym przyciskiem ma otworzyć `href` w nowej karcie, a nie wywołać akcję
 * komponentu. Zachowanie jest w przeglądarce, więc test pilnuje, że oba korzenie niosą TE SAME atrybuty.
 */
test('a modified click on a day of the row is left to the browser, exactly as in the fishery calendar', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $guard = trim(preg_replace('/\{\{--.*?--\}\}/s', '', (string) file_get_contents(resource_path('views/portal/partials/calendar-link-guard.blade.php'))));

    expect($guard)->toContain('x-on:click.capture=')->toContain('a[data-calendar-link]');

    foreach ([purchaseUrl($fishery, $position), (string) PortalRoutes::fisheryUrl($fishery, 'pl')] as $url) {
        $html = (string) $this->get($url)->assertOk()->getContent();

        expect(preg_replace('/\s+/', ' ', $html))->toContain(preg_replace('/\s+/', ' ', $guard));
    }
});

/**
 * Kalendarz rozpoznaje liczbę łowiących w zakresie swojego przełącznika (stanowisko bez limitu łowiących daje 1–2),
 * a konfigurator — w pojemności stanowiska. Wiersz nie może przez to zniknąć ani zgubić obsady: linki dni niosą stan
 * konfiguratora. (Wybieralność dób liczy się dla liczby łowiących kalendarza — tu cennik nie ma warunku obsady;
 * rozjazd przy cenniku z takim warunkiem to znane ograniczenie, `TODO.md`.)
 */
test('the row stays and keeps the crew when it is larger than the anglers switch of the calendar', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $position->update(['max_anglers' => null, 'max_people' => 6]);

    $html = (string) $this->get(purchaseUrl($fishery, $position, ['anglers' => 4]))->assertOk()->getContent();

    expect($html)->toContain('data-stay-calendar')
        ->toContain(e(purchaseUrl($fishery, $position, ['nights' => 3, 'anglers' => 4])).'" rel="nofollow" data-calendar-link data-calendar-cell');

    purchaseComponent($fishery, $position, ['anglers' => 4])
        ->call('selectDay', '2026-05-16')
        ->assertSet('nights', '3')
        ->assertSet('anglers', '4')
        ->assertSee(zl($fishery, 3 * 4 * 7000));
});

// ---------------------------------------------------------------------------------------------------------------
// „Zmień termin" (R293)
// ---------------------------------------------------------------------------------------------------------------

test('"change the dates" returns to the calendar with the week, the position, the anglers and the selection — nothing more', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $position->update(['max_anglers' => 2, 'max_people' => 3]);
    $wood = ReservationFixtures::service($fishery, $position, ['name' => 'Drewno']);

    $html = (string) $this->get(purchaseUrl($fishery, $position, ['anglers' => 2, 'companions' => 1, 'services' => [$wood->id => 1]]))->assertOk()->getContent();

    preg_match('/href="([^"]+)" rel="nofollow"[^>]*data-stay-change-dates/', $html, $match);
    $url = html_entity_decode($match[1] ?? '');

    expect($url)->toBe(PortalRoutes::fisheryUrl($fishery, 'pl').'?tydzien=2026-05-11&lowiacych=2&st='.$position->id.'&od=2026-05-13&doby=2#kalendarz');

    // Kalendarz otwiera się z tym zaznaczeniem i z „Rezerwuj" z powrotem do konfiguratora.
    $this->get($url)->assertOk()
        ->assertSee('data-selection-panel', false)
        ->assertSee('data-calendar-book', false);

    // Adres składa kalendarz (`PortalCalendar::url()`), więc pobyt w jego tygodniu domyślnym nie niesie `tydzien` —
    // ten sam widok ma jeden adres, także gdy prowadzi do niego konfigurator.
    $default = (new PortalCalendar(PortalFisheryPage::load($fishery->fresh()), [], 'pl'))->week();
    $from = $default->addDays(2)->toDateString();
    $html = (string) $this->get(purchaseUrl($fishery, $position, ['from' => $from]))->assertOk()->getContent();

    preg_match('/href="([^"]+)" rel="nofollow"[^>]*data-stay-change-dates/', $html, $match);

    expect(html_entity_decode($match[1] ?? ''))
        ->toBe(PortalRoutes::fisheryUrl($fishery, 'pl').'?st='.$position->id.'&od='.$from.'&doby=2#kalendarz');
});

// ---------------------------------------------------------------------------------------------------------------
// Właściwości to dane od klienta; łowisko i stanowisko zablokowane (R278)
// ---------------------------------------------------------------------------------------------------------------

test('the fishery and the position cannot be swapped by the client', function () {
    [$fishery, $position] = OrderFixtures::shop();
    [$other, $foreign] = OrderFixtures::shop();

    expect(fn () => purchaseComponent($fishery, $position)->set('positionId', $foreign->id))->toThrow(CannotUpdateLockedPropertyException::class)
        ->and(fn () => purchaseComponent($fishery, $position)->set('fisherySlug', $other->slug))->toThrow(CannotUpdateLockedPropertyException::class);
});

test('a fishery unpublished or without online sale between requests answers 404', function () {
    [$fishery, $position] = OrderFixtures::shop();

    $component = purchaseComponent($fishery, $position);
    $component->set('departure', '2026-05-16')->assertOk();

    $fishery->update(['company_id' => null]);
    $component->set('departure', '2026-05-17')->assertStatus(404);

    [$second, $place] = OrderFixtures::shop();
    $other = purchaseComponent($second, $place);
    $second->update(['published_at' => null]);

    $other->call('selectDay', '2026-05-16')->assertStatus(404);
});

test('with public availability off the configurator sells and does not reveal a booked night; with it on it refuses', function () {
    [$fishery, $position] = OrderFixtures::shop();
    ReservationFixtures::book($position, '2026-05-14', 1, ['angler' => new AnglerDetails('Zbigniew Tajemniczy', 'tajny@example.com')]);

    // Przełącznik steruje tylko pokazywaniem zajętości — nie sprzedażą (odwraca 074 R55). Przy wyłączonym zajęta
    // doba nie wraca jako odmowa ani pasek (046); odmówi dopiero zapis zamówienia, neutralnie (R230).
    $fishery->update(['public_availability_enabled' => false]);

    // „Dalej" widzi tylko zalogowany wędkarz z potwierdzonym adresem — gość dostaje zachętę do logowania.
    $this->actingAs(OrderFixtures::angler())->get(purchaseUrl($fishery, $position))->assertOk()
        ->assertSee(['data-stay-price', 'data-stay-next'], false)
        ->assertDontSee(['data-stay-refusal', 'data-occupied'], false)
        ->assertDontSee('Tajemniczy');

    $fishery->update(['public_availability_enabled' => true]);

    $this->get(purchaseUrl($fishery, $position))->assertOk()
        ->assertSee('data-stay-refusal', false)
        ->assertDontSee('Tajemniczy');
});

test('a position withdrawn while the configurator is open sends the angler back to the calendar', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $component = purchaseComponent($fishery, $position);

    $position->update(['status' => PositionStatus::Withdrawn]);

    $component->set('departure', '2026-05-16')
        ->assertRedirect(PortalRoutes::fisheryUrl($fishery, 'pl').'#kalendarz')
        ->assertSeeHtml('data-stay-gone');
});

test('a first night forced by the client to garbage ends at the calendar, like a bad address', function () {
    [$fishery, $position] = OrderFixtures::shop();

    purchaseComponent($fishery, $position)
        ->set('from', '<script>')
        ->assertRedirect(PortalRoutes::fisheryUrl($fishery, 'pl').'#kalendarz')
        ->assertDontSee('<script>', false);

    // Liczba dób ze śmieci to wartość domyślna, ponad granicę — granica.
    purchaseComponent($fishery, $position)
        ->set('nights', 'dużo')
        ->assertSet('nights', '1')
        ->set('nights', '999')
        ->assertSet('nights', (string) StayPurchaseState::MAX_NIGHTS);
});

test('the component never creates an order — only the "Next" form does', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $angler = OrderFixtures::angler();

    purchaseComponent($fishery, $position, user: $angler)
        ->assertSeeHtml('data-stay-next')
        ->set('departure', '2026-05-16')
        ->call('selectDay', '2026-05-17')
        // Formularz „Dalej" niesie rozpoznany stan po zmianach.
        ->assertSeeHtml('<input type="hidden" name="nights" value="4">');

    expect(Order::query()->count())->toBe(0);
});

// ---------------------------------------------------------------------------------------------------------------
// Język i bramka 2FA na żądaniu aktualizacji (R277) — prawdziwe żądania
// ---------------------------------------------------------------------------------------------------------------

test('after a change the configurator stays in the language of the page and refreshes the language switch', function () {
    [$fishery, $position] = OrderFixtures::shop();

    $snapshot = purchaseSnapshot($this->get(purchaseUrl($fishery, $position, [], 'en'))->assertOk()->assertSee('Book a position'));
    app()->setLocale('pl');

    $response = $this->postJson(app('livewire')->getUpdateUri(), [
        'components' => [['snapshot' => $snapshot['snapshot'], 'updates' => ['departure' => '2026-05-16'], 'calls' => []]],
    ], ['X-Livewire' => '1'])->assertOk();

    $html = $response->json('components.0.effects.html');
    $urls = collect($response->json('components.0.effects.dispatches'))->firstWhere('name', 'portal-language-urls')['params']['urls'] ?? [];

    expect($html)->toContain('Wed 13.05.2026 from 15:00')
        ->toContain('3 nights')
        ->not->toContain('Zarezerwuj stanowisko')
        ->and($urls['pl'] ?? '')->toBe(purchaseUrl($fishery, $position, ['nights' => 3]))
        ->and($urls['en'] ?? '')->toBe(purchaseUrl($fishery, $position, ['nights' => 3], 'en'));
});

/**
 * Strona konfiguratora stoi za `two_factor`, a żądanie aktualizacji idzie inną trasą: bez odtworzenia bramki sesja
 * z nieprzepisanym kodem czytałaby dane konta (pozwolenie posiadacza) migawką pobraną jako gość.
 */
test('a session with an unconfirmed two-factor code cannot read the configurator through an update request', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $snapshot = purchaseSnapshot($this->get(purchaseUrl($fishery, $position))->assertOk());

    $pending = User::factory()->create(['two_factor_code' => '123456', 'two_factor_expires_at' => now()->addMinutes(10)]);

    $this->actingAs($pending)->postJson(app('livewire')->getUpdateUri(), [
        'components' => [['snapshot' => $snapshot['snapshot'], 'updates' => ['departure' => '2026-05-16'], 'calls' => []]],
    ], ['X-Livewire' => '1'])->assertRedirect(route('verify.index'));
});
