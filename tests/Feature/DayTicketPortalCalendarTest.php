<?php

namespace Tests\Feature;

use App\Livewire\Portal\DayPassPicker;
use App\Models\Company;
use App\Models\Fishery;
use App\Models\Position;
use App\Models\State;
use App\Services\AmountFormatter;
use App\Services\AnglerDetails;
use App\Services\PortalCalendar;
use App\Services\PortalFisheryPage;
use App\Services\PortalRoutes;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\Support\ReservationFixtures;

/**
 * Dniówki i wejściówki w kalendarzu portalu (zadanie 086, część A): pierwszy klik zaznacza cały dzień (085-R9), okno dnia
 * z „Kup dniówkę" i „Zarezerwuj dobę" (R1, R2), drugi klik przechodzi w połówki, cena dnia w komórce (R12), dniówka jako
 * prostokąt na całą komórkę bez danych rezerwacji, doba zajęta tylko dniówką to luka bez ceny (R11), przycisk i licznik
 * wejściówek nad siatką (086-R2, R9) i mały komponent „Kup wejściówkę" (R4, R13).
 *
 * „Dziś" = pon 04.05.2026 09:00 (Warszawa); tydzień 11–17.05.2026; doba 15:00 → 15:00, stawka 70 zł; dzień 5:00–22:00,
 * dniówka 50 zł + 10 zł opłaty (60 zł dla jednego łowiącego), wejściówka 30 zł za łowiącego.
 *
 * ⚠️ Pomocnicze funkcje mają przyrostek `086` — globalne funkcje Pesta są wspólne dla plików.
 */
beforeEach(function () {
    Date::setTestNow(CarbonImmutable::parse('2026-05-04 09:00', 'Europe/Warsaw'));
    Mail::fake();
});

afterEach(function () {
    Date::setTestNow();
});

/**
 * @param  array<string, mixed>  $attributes
 * @return array{0: Fishery, 1: Position}
 */
function calendarFishery086(array $attributes = []): array
{
    [$fishery, $position] = ReservationFixtures::dayFishery(array_merge([
        'name' => 'Zalew Dniówek',
        'state_id' => State::factory()->create(['name' => 'Mazowsze'])->id,
        'company_id' => Company::factory()->create()->id,
        'published_at' => now(),
        'public_availability_enabled' => true,
    ], $attributes));
    $position->update(['name' => 'A', 'max_anglers' => 2]);

    return [$fishery->fresh(), $position->fresh()];
}

/**
 * @param  array<string, string|int>  $query  parametry adresu pod nazwami PL; tydzień domyślnie 11–17.05.2026
 */
function calendar086(Fishery $fishery, array $query = []): PortalCalendar
{
    app()->setLocale('pl');

    return new PortalCalendar(PortalFisheryPage::load($fishery->fresh()), array_map(strval(...), $query + ['tydzien' => '2026-05-11']), 'pl');
}

function day086(string $date): CarbonImmutable
{
    return CarbonImmutable::parse($date, 'Europe/Warsaw')->startOfDay();
}

function price086(Fishery $fishery, int $cents): string
{
    return AmountFormatter::forVisitor($cents, $fishery->currency?->name);
}

/**
 * @return array<string, mixed>
 */
function row086(PortalCalendar $calendar, Position $position): array
{
    return collect($calendar->rows())->first(fn (array $row): bool => (int) $row['position']->id === (int) $position->id);
}

test('the first click selects the whole day; the day window offers the day ticket and a stay, each with a price', function () {
    [$fishery, $a] = calendarFishery086();
    $calendar = calendar086($fishery);

    $click = $calendar->selection()->click($a->id, day086('2026-05-13'));

    expect($click['state'])->toBe(['position' => (string) $a->id, 'from' => '2026-05-13', 'nights' => null, 'ticket' => '1'])
        // Ślad kliku: prostokąt jednej komórki (środa), bez ukosów.
        ->and($click['pending'])->toBe(['column' => 2, 'span' => 1, 'starts_before' => true, 'ends_after' => true])
        ->and($calendar->url($click['state']))->toContain('dniowka=1');

    $entered = $calendar->with($click['state']);
    $panel = $entered->selection()->dayPanel();

    expect($entered->selection()->current()?->day)->toBeTrue()
        ->and($entered->selection()->panel())->toBeNull()
        ->and($entered->selection()->bar($a->id))->toBe(['column' => 2, 'span' => 1, 'starts_before' => true, 'ends_after' => true])
        ->and($panel?->ticketPrice)->toBe(price086($fishery, 6000))
        ->and($panel?->ticketRefusal)->toBeNull()
        ->and($panel?->ticketUrl)->toContain('/pl/dniowka/'.$fishery->slug)->toContain('dzien=2026-05-13')
        ->and($panel?->stayPrice)->toBe(price086($fishery, 7000))
        ->and($panel?->stayUrl)->toContain('od=2026-05-13');
});

test('a click on another day of the row turns the day into a stay in halves', function () {
    [$fishery, $a] = calendarFishery086();
    $day = calendar086($fishery, ['st' => $a->id, 'od' => '2026-05-13', 'dniowka' => '1']);

    expect($day->selection()->click($a->id, day086('2026-05-15'))['state'])
        ->toBe(['position' => (string) $a->id, 'from' => '2026-05-13', 'nights' => '2', 'ticket' => null])
        // Klik w ten sam dzień zdejmuje zaznaczenie.
        ->and($day->selection()->click($a->id, day086('2026-05-13'))['state'])
        ->toBe(['position' => (string) $a->id, 'from' => null, 'nights' => null, 'ticket' => null]);
});

test('without day ticket sale the click selects a stay and the day flag in the address is ignored', function () {
    [$fishery, $a] = calendarFishery086(['day_ticket_sale_enabled' => false]);
    $calendar = calendar086($fishery);

    expect($calendar->selection()->click($a->id, day086('2026-05-13'))['state'])
        ->toBe(['position' => (string) $a->id, 'from' => '2026-05-13', 'nights' => null, 'ticket' => null])
        ->and(calendar086($fishery, ['st' => $a->id, 'od' => '2026-05-13', 'dniowka' => '1'])->selection()->current())->toBeNull()
        ->and(collect(row086($calendar, $a)['cells'])->pluck('day_price')->filter()->all())->toBe([]);
});

test('a sold day ticket is a full-cell rectangle; the nights it touches are a gap without price and without a booked bar', function () {
    [$fishery, $a] = calendarFishery086();
    ReservationFixtures::bookDay($fishery, $a, '2026-05-14');
    $calendar = calendar086($fishery);
    $row = row086($calendar, $a);
    $dayPrice = __('day :price', ['price' => price086($fishery, 6000)]);

    expect(collect($row['bars'])->where('day', true)->values()->all())->toBe([
        ['kind' => 'booked', 'column' => 3, 'span' => 1, 'starts_before' => true, 'ends_after' => true, 'text' => '', 'title' => __('Booked'), 'day' => true],
    ])
        // Doby śr i czw dotyka wyłącznie dniówka — to luka, nie pasek „Zajęte".
        ->and(collect($row['bars'])->reject(fn (array $bar): bool => $bar['day'] ?? false)->all())->toBe([])
        ->and($row['cells'][2]['state'])->toBe('day_taken')
        ->and($row['cells'][3]['state'])->toBe('day_taken')
        // Cena dnia tam, gdzie dniówkę da się kupić: śr i pt tak, czw (sprzedana) nie.
        ->and($row['cells'][2]['day_price'])->toBe($dayPrice)
        ->and($row['cells'][3]['day_price'])->toBeNull()
        ->and($row['cells'][4]['day_price'])->toBe($dayPrice);

    // Dzień obok sprzedanej dniówki: dniówka tak, pobytu od niego nie da się zacząć.
    $panel = $calendar->with(['position' => (string) $a->id, 'from' => '2026-05-13', 'ticket' => '1'])->selection()->dayPanel();

    expect($panel?->ticketPrice)->toBe(price086($fishery, 6000))
        ->and($panel?->stayPrice)->toBeNull()
        ->and($panel?->stayUrl)->toBeNull();

    // Dzień sprzedanej dniówki z adresu: „Kup dniówkę" wyłączona z powodem (R2); klikiem się go nie zaznaczy.
    $taken = $calendar->with(['position' => (string) $a->id, 'from' => '2026-05-14', 'ticket' => '1'])->selection()->dayPanel();

    expect($taken?->ticketPrice)->toBeNull()
        ->and($taken?->ticketUrl)->toBeNull()
        ->and($taken?->ticketRefusal)->not->toBeNull()
        ->and($calendar->selection()->click($a->id, day086('2026-05-14')))->toBeNull();
});

test('without public availability the calendar shows no day ticket rectangle and prices every day', function () {
    [$fishery, $a] = calendarFishery086(['public_availability_enabled' => false]);
    ReservationFixtures::bookDay($fishery, $a, '2026-05-14');
    $row = row086(calendar086($fishery), $a);

    expect(collect($row['bars'])->where('day', true)->all())->toBe([])
        ->and($row['cells'][3]['day_price'])->toBe(__('day :price', ['price' => price086($fishery, 6000)]));
});

test('the fishery page shows the day pass button, the day pass count per day and the day window', function () {
    [$fishery, $a] = calendarFishery086();
    ReservationFixtures::bookDay($fishery, null, '2026-05-13', ['anglers' => 2]);
    $url = PortalRoutes::fisheryUrl($fishery, 'pl');

    $this->get($url.'?tydzien=2026-05-11')->assertOk()
        ->assertSee('data-day-pass-picker', false)
        ->assertSee('data-day-pass-bar', false)
        ->assertSee('data-day-passes="2026-05-13"', false)
        ->assertSee(__('day passes: :count', ['count' => 2]))
        ->assertSee('data-day-price', false);

    $this->get($url.'?tydzien=2026-05-11&st='.$a->id.'&od=2026-05-13&dniowka=1')->assertOk()
        ->assertSee('data-day-selection', false)
        ->assertSee('data-calendar-buy-day-ticket', false)
        ->assertSee('data-calendar-book-stay', false);

    // Bez sprzedaży wejściówek — bez przycisku i bez licznika.
    $fishery->update(['day_pass_sale_enabled' => false]);

    $this->get($url.'?tydzien=2026-05-11')->assertOk()
        ->assertDontSee('data-day-pass-picker', false)
        ->assertDontSee('data-day-passes=', false);
});

test('the day pass window lists only days on sale, takes two people fields and links to the day pass purchase', function () {
    [$fishery] = calendarFishery086(['day_sale_horizon_hours' => 48]);
    app()->setLocale('pl');

    Livewire::test(DayPassPicker::class, ['fisheryId' => $fishery->id])
        ->assertDontSee('data-day-pass-window', false)
        ->call('toggle')
        ->assertSee('data-day-pass-window', false)
        // Wyprzedzenie 48 h: od czwartku 07.05 dzień jest poza sprzedażą (R4).
        ->assertSee('data-day-pass-day="2026-05-06"', false)
        ->assertSee('data-day-pass-day-off="2026-05-07"', false)
        ->assertSet('date', '2026-05-04')
        ->call('pick', '2026-05-07')
        ->assertSet('date', '2026-05-04')
        ->call('pick', '2026-05-05')
        ->assertSet('date', '2026-05-05')
        ->set('anglers', '2')
        ->set('companions', '1')
        ->assertSee(price086($fishery, 6000))
        ->assertSee('/pl/wejsciowka/'.$fishery->slug, false)
        ->assertSee('dzien=2026-05-05', false);
});

test('the day pass window is not served for a fishery that does not sell day passes', function () {
    [$fishery] = calendarFishery086(['day_pass_sale_enabled' => false]);

    Livewire::test(DayPassPicker::class, ['fisheryId' => $fishery->id])->assertStatus(404);
});

test('a day pass booked by the operator for a day is not a reservation of a position', function () {
    [$fishery, $a] = calendarFishery086();
    ReservationFixtures::bookDay($fishery, null, '2026-05-13', ['angler' => new AnglerDetails('Jan', 'jan@example.com')]);
    $row = row086(calendar086($fishery), $a);

    // Wejściówka nie zajmuje stanowiska — żadnego prostokąta, cena dnia bez zmian.
    expect(collect($row['bars'])->all())->toBe([])
        ->and($row['cells'][2]['day_price'])->toBe(__('day :price', ['price' => price086($fishery, 6000)]));
});
