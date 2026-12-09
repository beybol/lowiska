<?php

namespace Tests\Feature;

use App\Enums\PositionStatus;
use App\Livewire\Portal\FisheryCalendar;
use App\Models\Company;
use App\Models\Fishery;
use App\Models\Position;
use App\Models\State;
use App\Services\AnglerDetails;
use App\Services\PortalFisheryPage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\ReservationFixtures;

/**
 * Kalendarz portalu jako komponent Livewire (zadanie 080, ADR-038): stan w adresie pod nazwami zależnymi od języka,
 * właściwości jako dane od klienta, łowisko pobierane od nowa przy każdym żądaniu, język po akcji, linki z `href`.
 * Rozpoznanie stanu i reguły zaznaczania mają własne testy (`PortalCalendarTest`, `PortalCalendarSelectionTest`).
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
function componentFishery(array $attributes = []): array
{
    [$fishery, $first] = ReservationFixtures::bookableFishery(array_merge([
        'name' => 'Zalew Komponentu',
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
 * @param  array<string, string|int>  $query  parametry adresu pod nazwami języka
 */
function calendarComponent(Fishery $fishery, array $query = ['tydzien' => '2026-05-11'], string $locale = 'pl'): Testable
{
    app()->setLocale($locale);

    return Livewire::withQueryParams($query)->test(FisheryCalendar::class, ['fishery' => PortalFisheryPage::load($fishery->fresh())]);
}

/**
 * Stan komponentu z migawki w HTML strony — to, co przeglądarka odeśle przy następnej akcji.
 *
 * @return array{snapshot: string, data: array<string, mixed>}
 */
function calendarSnapshot(TestResponse $response): array
{
    preg_match('/wire:snapshot="([^"]+)"/', (string) $response->getContent(), $match);
    $snapshot = html_entity_decode($match[1] ?? '', ENT_QUOTES);

    return ['snapshot' => $snapshot, 'data' => json_decode($snapshot, true)['data'] ?? []];
}

// ---------------------------------------------------------------------------------------------------------------
// Stan w adresie (R276, R279)
// ---------------------------------------------------------------------------------------------------------------

test('the state comes from the address under the names of the page language', function () {
    [$fishery, $a] = componentFishery();

    calendarComponent($fishery, ['tydzien' => '2026-05-11', 'lowiacych' => '2', 'st' => $a->id, 'od' => '2026-05-13', 'doby' => '2'])
        ->assertSet('week', '2026-05-11')
        ->assertSet('anglers', '2')
        ->assertSet('position', (string) $a->id)
        ->assertSet('from', '2026-05-13')
        ->assertSet('nights', '2')
        ->assertSeeHtml('data-selection-panel');

    calendarComponent($fishery, ['week' => '2026-05-11', 'anglers' => '2', 'pos' => $a->id, 'from' => '2026-05-13', 'nights' => '2'], 'en')
        ->assertSet('week', '2026-05-11')
        ->assertSet('anglers', '2')
        ->assertSet('from', '2026-05-13')
        ->assertSee('Dates and prices');

    // Nazwy drugiego języka nie są stanem tej strony.
    calendarComponent($fishery, ['week' => '2026-05-11', 'pos' => $a->id, 'from' => '2026-05-13'])
        ->assertSet('week', '')
        ->assertSet('position', '')
        ->assertDontSeeHtml('data-selection-panel');
});

test('the component carries the recognised state: defaults are empty and invalid values disappear', function () {
    [$fishery] = componentFishery();

    calendarComponent($fishery, ['tydzien' => '2026-13-45', 'lowiacych' => '99', 'grupa' => '<script>', 'st' => '999999', 'od' => 'jutro', 'doby' => '-1'])
        ->assertSet('week', '')
        ->assertSet('anglers', '')
        ->assertSet('group', '')
        ->assertSet('position', '')
        ->assertSet('from', '')
        ->assertSet('nights', '')
        ->assertDontSee('<script>', false);
});

test('the first click address without the number of nights resolves to the shortest stay', function () {
    [$fishery, $a] = componentFishery(['min_nights' => 2]);

    calendarComponent($fishery, ['tydzien' => '2026-05-11', 'st' => $a->id, 'od' => '2026-05-13'])
        ->assertSet('nights', '2')
        ->assertSeeHtml('data-selection-total');
});

// ---------------------------------------------------------------------------------------------------------------
// Akcje
// ---------------------------------------------------------------------------------------------------------------

test('the actions lead to the same state as the links: week, anglers, selection and clearing', function () {
    [$fishery, $a, $b] = componentFishery();

    calendarComponent($fishery)
        ->call('showWeek', '2026-05-18')
        ->assertSet('week', '2026-05-18')
        ->call('showWeek', '2026-05-11')
        ->call('setAnglers', 2)
        ->assertSet('anglers', '2')
        ->call('selectCell', $a->id, '2026-05-13')
        ->assertSet('position', (string) $a->id)
        ->assertSet('from', '2026-05-13')
        ->assertSet('nights', '1')
        ->assertSeeHtml(['data-selection-bar', 'data-selection-panel'])
        // Klik w pt = wyjazd w piątek: dwie doby, 2 łowiących × 100 zł.
        ->call('selectCell', $a->id, '2026-05-15')
        ->assertSet('nights', '2')
        ->assertSee('śr 13.05.2026 od 15:00')
        ->assertSee('pt 15.05.2026 do 15:00')
        ->assertSee('400')
        // Zaznaczenie przeżywa zmianę tygodnia (R281).
        ->call('showWeek', '2026-05-18')
        ->assertSet('from', '2026-05-13')
        ->assertSeeHtml('data-selection-panel')
        ->assertDontSeeHtml('data-selection-bar')
        ->call('selectCell', $b->id, '2026-05-20')
        ->assertSet('position', (string) $b->id)
        ->assertSet('from', '2026-05-20')
        ->call('clearSelection')
        ->assertSet('position', '')
        ->assertSet('from', '')
        ->assertSet('nights', '')
        ->assertDontSeeHtml('data-selection-panel');
});

test('action arguments are client data: unknown positions, dates and counts change nothing', function () {
    [$fishery, $a] = componentFishery();
    [, $foreign] = componentFishery(['name' => 'Obce Łowisko']);

    calendarComponent($fishery)
        ->call('selectCell', $foreign->id, '2026-05-13')
        ->call('selectCell', 999999, '2026-05-13')
        ->call('selectCell', $a->id, 'jutro')
        ->call('selectCell', $a->id, '2026-05-25')
        ->call('openPosition', $foreign->id)
        ->call('showWeek', 'kiedyś')
        ->call('showDay', '<script>')
        ->call('setAnglers', 99)
        ->call('toggleGroup', 'nie-ma-takiej')
        ->call('toggleFeature', 'nie-ma-takiej')
        ->assertSet('week', '2026-05-11')
        ->assertSet('anglers', '')
        ->assertSet('group', '')
        ->assertSet('features', '')
        ->assertSet('day', '')
        ->assertSet('position', '')
        ->assertSet('from', '')
        ->assertDontSeeHtml('data-selection-panel')
        // Tydzień spoza okna sprzedaży to — jak w adresie — tydzień domyślny.
        ->call('showWeek', '1999-01-04')
        ->assertSet('week', '');
});

test('a property set by the client is recognised like the address — and goes back normalised', function () {
    [$fishery, $a] = componentFishery();
    [, $foreign] = componentFishery(['name' => 'Obce Łowisko']);

    calendarComponent($fishery)
        ->set('week', 'cokolwiek')
        ->assertSet('week', '')
        ->set('anglers', '99')
        ->assertSet('anglers', '')
        ->set(['position' => (string) $foreign->id, 'from' => '2026-05-13', 'nights' => '2'])
        ->assertSet('position', '')
        ->assertSet('from', '')
        ->assertDontSeeHtml('data-selection-panel')
        ->set(['week' => '2026-05-11', 'position' => (string) $a->id, 'from' => '2026-05-13', 'nights' => '2'])
        ->assertSet('nights', '2')
        ->assertSeeHtml('data-selection-panel');
});

// ---------------------------------------------------------------------------------------------------------------
// Łowisko: zablokowany identyfikator i zakres widoczności (R278)
// ---------------------------------------------------------------------------------------------------------------

test('the fishery cannot be swapped by the client', function () {
    [$fishery] = componentFishery();
    [$other] = componentFishery(['name' => 'Obce Łowisko']);

    expect(fn () => calendarComponent($fishery)->set('fisheryId', $other->id))
        ->toThrow(CannotUpdateLockedPropertyException::class);
});

test('a fishery unpublished between requests answers 404 — the record is fetched again from the published ones', function () {
    [$fishery, $a] = componentFishery();
    $component = calendarComponent($fishery);

    $component->call('selectCell', $a->id, '2026-05-13')->assertOk();

    $fishery->update(['published_at' => null]);

    $component->call('showWeek', '2026-05-18')->assertStatus(404);
});

test('the snapshot holds identifiers and text only — no model of the fishery', function () {
    [$fishery] = componentFishery();

    $data = calendarSnapshot($this->get('/pl/mazowsze/zalew-komponentu?tydzien=2026-05-11')->assertOk())['data'];

    expect(array_keys($data))->toEqualCanonicalizing(['fisheryId', 'week', 'anglers', 'group', 'features', 'day', 'position', 'from', 'nights', 'ticket'])
        ->and($data['fisheryId'])->toBe($fishery->id)
        ->and($data['week'])->toBe('2026-05-11');
});

// ---------------------------------------------------------------------------------------------------------------
// Język po akcji (R277) — prawdziwe żądanie aktualizacji
// ---------------------------------------------------------------------------------------------------------------

/**
 * ⚠️ `Livewire::test()` nie przechodzi przez middleware trasy, więc byłby tu fałszywie zielony. Żądanie aktualizacji
 * idzie pod adres Livewire bez prefiksu języka — język ustawia `SetPortalLocale` jako middleware trwałe, z trasy
 * strony zapisanej w migawce.
 */
test('after an action the calendar stays in the language of the page — English page, real update request', function () {
    [, $a] = componentFishery();

    $snapshot = calendarSnapshot($this->get('/en/mazowsze/zalew-komponentu?week=2026-05-11')->assertOk()->assertSee('Dates and prices'));

    // Stan aplikacji testu po pierwszym żądaniu zostaje — bez tego asercja nie odróżniłaby middleware od pozostałości.
    app()->setLocale('pl');

    $response = $this->postJson(app('livewire')->getUpdateUri(), [
        'components' => [[
            'snapshot' => $snapshot['snapshot'],
            'updates' => [],
            'calls' => [['path' => '', 'method' => 'selectCell', 'params' => [$a->id, '2026-05-13']]],
        ]],
    ], ['X-Livewire' => '1'])->assertOk();

    $html = $response->json('components.0.effects.html');
    $languageUrls = collect($response->json('components.0.effects.dispatches'))->firstWhere('name', 'portal-language-urls')['params']['urls'] ?? [];

    expect($html)->toContain('Dates and prices')
        ->toContain('Wed 13.05.2026 from 15:00')
        ->toContain('week=2026-05-18')
        ->not->toContain('Terminy i ceny')
        ->not->toContain('tydzien=')
        // Przełącznik języka dostaje adresy z aktualnym stanem — pod nazwami każdego języka.
        ->and($languageUrls['pl'] ?? '')->toContain('/pl/mazowsze/zalew-komponentu?tydzien=2026-05-11')
        ->and($languageUrls['pl'] ?? '')->toContain('st='.$a->id.'&od=2026-05-13&doby=1')
        ->and($languageUrls['en'] ?? '')->toContain('pos='.$a->id.'&from=2026-05-13&nights=1');
});

test('the update endpoint refuses a tampered snapshot', function () {
    componentFishery();
    [$other] = componentFishery(['name' => 'Obce Łowisko']);

    $snapshot = calendarSnapshot($this->get('/pl/mazowsze/zalew-komponentu')->assertOk());
    $forged = json_decode($snapshot['snapshot'], true);
    $forged['data']['fisheryId'] = $other->id;

    $response = $this->postJson(app('livewire')->getUpdateUri(), [
        'components' => [['snapshot' => json_encode($forged), 'updates' => [], 'calls' => []]],
    ], ['X-Livewire' => '1']);

    expect($response->status())->not->toBe(200);
});

test('the language switch gets fresh addresses after an action, not on the first render', function () {
    [$fishery, $a] = componentFishery();

    calendarComponent($fishery)
        ->assertNotDispatched('portal-language-urls')
        ->call('selectCell', $a->id, '2026-05-13')
        ->assertDispatched('portal-language-urls', fn (string $name, array $params): bool => str_contains($params['urls']['en'], 'pos='.$a->id.'&from=2026-05-13')
            && str_contains($params['urls']['pl'], 'st='.$a->id.'&od=2026-05-13'));
});

// ---------------------------------------------------------------------------------------------------------------
// Linki (R287) i prywatność (R289)
// ---------------------------------------------------------------------------------------------------------------

test('every switch and clickable cell is a real link: an address with the state, nofollow and a Livewire action', function () {
    [, $a] = componentFishery();

    $html = (string) $this->get('/pl/mazowsze/zalew-komponentu?tydzien=2026-05-11&st='.$a->id.'&od=2026-05-13&doby=1')->assertOk()->getContent();

    preg_match_all('/<a\b[^>]*wire:click[^>]*>/', $html, $links);

    expect(count($links[0]))->toBeGreaterThan(20);

    foreach ($links[0] as $link) {
        expect($link)->toContain('href="http')
            ->toContain('rel="nofollow"')
            ->toContain('data-calendar-link')
            ->toContain('wire:click.prevent=');
    }

    // Komórka wolnej doby w wierszu zaznaczenia: adres stanu PO kliknięciu (wyjazd w pt = 2 doby).
    expect($html)->toContain('st='.$a->id.'&amp;od=2026-05-13&amp;doby=2#kalendarz" rel="nofollow" data-calendar-link data-calendar-cell wire:click.prevent="selectCell('.$a->id.', &#039;2026-05-15&#039;)"');
});

test('the address of a cell link and its action give the same state', function () {
    [$fishery, $a] = componentFishery(['min_nights' => 2]);

    $html = (string) $this->get('/pl/mazowsze/zalew-komponentu?tydzien=2026-05-11&lowiacych=2')->assertOk()->getContent();

    preg_match('/href="([^"]+)" rel="nofollow" data-calendar-link data-calendar-cell wire:click\.prevent="selectCell\('.$a->id.', &\#039;2026-05-13&\#039;\)"/', $html, $match);
    $href = html_entity_decode($match[1] ?? '');

    expect($href)->toContain('od=2026-05-13')->not->toContain('doby=');

    $byLink = calendarSnapshot($this->get($href)->assertOk())['data'];
    $byAction = calendarComponent($fishery, ['tydzien' => '2026-05-11', 'lowiacych' => '2'])->call('selectCell', $a->id, '2026-05-13');

    foreach (['week', 'anglers', 'group', 'features', 'day', 'position', 'from', 'nights'] as $key) {
        expect($byAction->get($key))->toBe($byLink[$key], $key);
    }

    expect($byLink['nights'])->toBe('2');
});

test('with public availability off, a stay over a booked night shows no occupancy and no refusal after an action', function () {
    [$fishery, $a] = componentFishery(['public_availability_enabled' => false]);
    ReservationFixtures::book($a, '2026-05-13', 1, ['angler' => new AnglerDetails('Zbigniew Tajemniczy', 'tajny@example.com')]);

    calendarComponent($fishery)
        ->call('selectCell', $a->id, '2026-05-12')
        ->call('selectCell', $a->id, '2026-05-15')
        ->assertSet('nights', '3')
        // „Rezerwuj" nie zależy od pokazywania zajętości — zależy tylko od tego, czy łowisko może sprzedawać online.
        ->assertSeeHtml(['data-selection-total', 'data-calendar-book'])
        ->assertDontSeeHtml(['data-occupied', 'data-selection-refusal'])
        ->assertDontSee('Tajemniczy');
});

test('with public availability on, the panel refuses a stay over a booked night without saying who booked', function () {
    [$fishery, $a] = componentFishery();
    ReservationFixtures::book($a, '2026-05-13', 1, ['angler' => new AnglerDetails('Zbigniew Tajemniczy', 'tajny@example.com')]);

    calendarComponent($fishery, ['tydzien' => '2026-05-11', 'st' => $a->id, 'od' => '2026-05-12', 'doby' => '3'])
        ->assertSeeHtml(['data-occupied', 'data-selection-refusal'])
        ->assertDontSeeHtml(['data-selection-total', 'data-calendar-book'])
        ->assertDontSee('Tajemniczy');
});

// ---------------------------------------------------------------------------------------------------------------
// Telefon (R286)
// ---------------------------------------------------------------------------------------------------------------

test('on the phone a tapped position opens its card with the week row; a booked night opens the bare card', function () {
    [$fishery, $a, $b] = componentFishery();
    ReservationFixtures::book($a, '2026-05-13', 1, ['angler' => new AnglerDetails('Jan', 'jan@example.com')]);

    calendarComponent($fishery)
        ->assertDontSeeHtml('data-position-card')
        ->call('showDay', '2026-05-13')
        ->assertSet('day', '2026-05-13')
        ->call('openPosition', $a->id)
        ->assertSet('position', (string) $a->id)
        ->assertSet('from', '')
        ->assertSeeHtml(['data-position-card', 'data-week-row'])
        ->assertDontSeeHtml('data-selection-panel')
        // Drugie dotknięcie zamyka kartę.
        ->call('openPosition', $a->id)
        ->assertSet('position', '')
        ->assertDontSeeHtml('data-position-card')
        ->call('openPosition', $b->id)
        ->assertSet('position', (string) $b->id)
        ->assertSet('from', '2026-05-13')
        ->assertSet('nights', '1')
        ->assertSeeHtml(['data-position-card', 'data-selection-panel']);
});
