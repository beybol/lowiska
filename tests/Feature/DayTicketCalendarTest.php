<?php

namespace Tests\Feature;

use App\Enums\ReservationKind;
use App\Filament\Resources\FisheryResource\Pages\ManageCalendar;
use App\Models\Reservation;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\Support\ReservationFixtures;

/**
 * Dniówka w kalendarzu panelu — reguła kliku, prostokąt, popover dnia (zadanie 085).
 *
 * „Dziś" = środa 13.05.2026, 12:00; okno dwóch tygodni zaczyna się w poniedziałek 11.05.
 */
beforeEach(function () {
    Date::setTestNow(CarbonImmutable::parse('2026-05-13 12:00', 'Europe/Warsaw'));
    Filament::setCurrentPanel('owner');
    Mail::fake();
});

afterEach(function () {
    Date::setTestNow();
});

test('in a fishery selling day tickets the first click selects the whole day, a later day switches to halves', function () {
    [$fishery, $position, $owner] = ReservationFixtures::dayFishery();
    $this->actingAs($owner);

    Livewire::test(ManageCalendar::class, ['record' => $fishery->getKey()])
        ->call('selectCell', $position->id, '2026-05-14')
        ->assertSet('selDay', true)
        ->assertSet('selStart', '2026-05-14')
        ->assertSet('selEnd', '2026-05-14')
        ->assertSee('data-selection-day-ticket', false)
        ->assertSee(__('+ Day ticket…'))
        ->assertSee(trans_choice('+ :count night…|+ :count nights…', 1, ['count' => 1]))
        ->tap(fn ($page) => expect($page->instance()->selection())->toMatchArray(['day' => true, 'stay_nights' => 1]))
        // Klik w późniejszy dzień — pobyt w połówkach: wyjazd 16.05 = 2 doby.
        ->call('selectCell', $position->id, '2026-05-16')
        ->assertSet('selDay', false)
        ->assertSet('selEnd', '2026-05-15')
        ->assertDontSee('data-selection-day-ticket', false);
});

test('a fishery without day tickets keeps the half-day click rule', function () {
    [$fishery, $position, $owner] = ReservationFixtures::dayFishery(['day_ticket_sale_enabled' => false]);
    $this->actingAs($owner);

    Livewire::test(ManageCalendar::class, ['record' => $fishery->getKey()])
        ->call('selectCell', $position->id, '2026-05-14')
        ->assertSet('selDay', false)
        ->assertDontSee('data-selection-day-ticket', false)
        ->assertDontSee('data-day-ticket-legend', false);
});

test('when one night is not sellable the day popover offers the shortest sellable stay (R1)', function () {
    [$fishery, $position, $owner] = ReservationFixtures::dayFishery(['min_nights' => 2]);
    $this->actingAs($owner);

    $page = Livewire::test(ManageCalendar::class, ['record' => $fishery->getKey()])
        ->call('selectCell', $position->id, '2026-05-14')
        ->assertSee(trans_choice('+ :count night…|+ :count nights…', 2, ['count' => 2]));

    expect($page->instance()->selection()['stay_nights'])->toBe(2);
});

test('the day popover buttons are translated', function () {
    [$fishery, $position, $owner] = ReservationFixtures::dayFishery();
    $owner->update(['locale' => 'pl']);
    $this->actingAs($owner);

    Livewire::test(ManageCalendar::class, ['record' => $fishery->getKey()])
        ->call('selectCell', $position->id, '2026-05-14')
        ->assertSee('+ Dniówka…')
        ->assertSee('+ 1 doba…');
});

test('a day ticket is a rectangle over one cell and its day refuses another day ticket', function () {
    [$fishery, $position, $owner] = ReservationFixtures::dayFishery();
    $reservation = ReservationFixtures::bookDay($fishery, $position, '2026-05-14');
    $this->actingAs($owner);

    $page = Livewire::test(ManageCalendar::class, ['record' => $fishery->getKey()])
        ->assertSee('data-reservation-bar="'.$reservation->id.'"', false)
        ->assertSee('data-day-ticket-bar', false)
        ->assertSee('data-day-ticket-legend', false);

    $bar = $page->instance()->getReservationGrid()->row($position->id)->barOn(CarbonImmutable::parse('2026-05-14', 'Europe/Warsaw'));

    expect($bar?->day)->toBeTrue()
        ->and($bar->span)->toBe(1)
        ->and($bar->coversNight(3))->toBeFalse();
});

test('quick booking a day ticket from the day popover saves a day ticket', function () {
    [$fishery, $position, $owner] = ReservationFixtures::dayFishery();
    $this->actingAs($owner);

    Livewire::test(ManageCalendar::class, ['record' => $fishery->getKey()])
        ->call('selectCell', $position->id, '2026-05-14')
        ->callAction(
            TestAction::make('quickBook')->arguments(['kind' => 'day_ticket', 'position' => $position->id, 'date' => '2026-05-14']),
            data: ['angler_name' => 'Telefoniczny Klient', 'angler_phone' => '+48600', 'anglers' => 1, 'companions' => 1],
        )
        ->assertHasNoActionErrors();

    $reservation = Reservation::query()->sole();

    expect($reservation->kind)->toBe(ReservationKind::DayTicket)
        ->and($reservation->position_id)->toBe($position->id)
        // 50 zł łowiący + 20 zł towarzyszący + 10 zł opłaty rezerwacyjnej.
        ->and($reservation->terms->total_cents)->toBe(8000);
});

test('the full form link from the day popover carries the reservation type', function () {
    [$fishery, $position, $owner] = ReservationFixtures::dayFishery();
    $this->actingAs($owner);

    $page = Livewire::test(ManageCalendar::class, ['record' => $fishery->getKey()])
        ->call('selectCell', $position->id, '2026-05-14');

    $url = $page->instance()->fullFormUrl($position->id, '2026-05-14', 1, 'day_ticket');

    expect($url)->toContain('kind=day_ticket')
        ->and($page->instance()->fullFormUrl($position->id, '2026-05-14', 1))->not->toContain('kind=');
    $page->assertSee(e($url), false);
});

test('the day ticket quick form ignores a day sale horizon in the panel', function () {
    [$fishery, $position, $owner] = ReservationFixtures::dayFishery(['day_sale_horizon_hours' => 24]);
    $this->actingAs($owner);

    Livewire::test(ManageCalendar::class, ['record' => $fishery->getKey()])
        ->call('selectCell', $position->id, '2026-05-20')
        ->assertDontSee('data-selection-day-ticket-refusal', false)
        ->callAction(
            TestAction::make('quickBook')->arguments(['kind' => 'day_ticket', 'position' => $position->id, 'date' => '2026-05-20']),
            data: ['angler_name' => 'Daleki Termin', 'anglers' => 1, 'companions' => 0],
        )
        ->assertHasNoActionErrors();

    expect(Reservation::query()->sole()->kind)->toBe(ReservationKind::DayTicket);
});

test('a day whose night is taken by the next day ticket is still selectable for a day ticket (kalendarz_03)', function () {
    [$fishery, $position, $owner] = ReservationFixtures::dayFishery();
    // Dniówka 15.05 (05:00–22:00) zajmuje dobę 14.05 (15:00–15:00), ale nie dzień 14.05.
    ReservationFixtures::bookDay($fishery, $position, '2026-05-15');
    $this->actingAs($owner);

    $page = Livewire::test(ManageCalendar::class, ['record' => $fishery->getKey()]);
    $cell = $page->instance()->getReservationGrid()->row($position->id)->cellOn(CarbonImmutable::parse('2026-05-14', 'Europe/Warsaw'));

    expect($cell->isSelectable())->toBeFalse()
        ->and($cell->isDaySelectable())->toBeTrue()
        ->and($cell->isClickable())->toBeTrue();

    $page->call('selectCell', $position->id, '2026-05-14')
        ->assertSet('selDay', true)
        ->assertSet('selStart', '2026-05-14')
        ->assertSee(__('+ Day ticket…'))
        ->assertSee('data-selection-day-stay-taken', false)
        ->assertDontSee(trans_choice('+ :count night…|+ :count nights…', 1, ['count' => 1]))
        // Bez wolnej doby zaznaczony dzień nie rośnie w połówki — klik obok zaczyna od nowa.
        ->call('selectCell', $position->id, '2026-05-16')
        ->assertSet('selDay', true)
        ->assertSet('selStart', '2026-05-16')
        ->call('selectCell', $position->id, '2026-05-14')
        ->callAction(
            TestAction::make('quickBook')->arguments(['kind' => 'day_ticket', 'position' => $position->id, 'date' => '2026-05-14']),
            data: ['angler_name' => 'Dzien Przed', 'anglers' => 1, 'companions' => 0],
        )
        ->assertHasNoActionErrors();

    expect(Reservation::query()->where('first_night_on', '2026-05-14')->sole()->kind)->toBe(ReservationKind::DayTicket);
});

test('a day overlapped by a stay ending that day is not free for a day ticket', function () {
    [$fishery, $position, $owner] = ReservationFixtures::dayFishery();
    // Doba 13.05 kończy się 14.05 o 15:00 — przecina dzień 14.05 (05:00–22:00).
    ReservationFixtures::book($position, '2026-05-13');
    $this->actingAs($owner);

    $page = Livewire::test(ManageCalendar::class, ['record' => $fishery->getKey()]);
    $cell = $page->instance()->getReservationGrid()->row($position->id)->cellOn(CarbonImmutable::parse('2026-05-14', 'Europe/Warsaw'));

    expect($cell->isDaySelectable())->toBeFalse()
        ->and($cell->isSelectable())->toBeTrue();

    $page->call('selectCell', $position->id, '2026-05-14')
        ->assertSet('selDay', true)
        ->assertSee('data-selection-day-ticket-refusal', false);
});

test('the panel cell shows the day ticket price like the portal — only on days selling a day ticket, beyond the horizon too', function () {
    [$fishery, $position, $owner] = ReservationFixtures::dayFishery(['day_sale_horizon_hours' => 24]);
    ReservationFixtures::bookDay($fishery, $position, '2026-05-15');
    $this->actingAs($owner);

    $html = Livewire::test(ManageCalendar::class, ['record' => $fishery->getKey()])->html();
    // Treść przycisku komórki: od jej `data-cell` do następnej komórki.
    $cell = function (string $date) use ($html, $position): string {
        $start = strpos($html, 'data-cell="'.$position->id.'-'.$date.'"');
        expect($start)->not->toBeFalse();

        return substr($html, $start, (strpos($html, 'data-cell=', $start + 10) ?: strlen($html)) - $start);
    };

    expect($cell('2026-05-14'))->toContain('data-cell-day-price')
        // Wyprzedzenie sprzedaży dnia wiąże tylko wędkarzy — panel pokazuje cenę także dalej.
        ->and($cell('2026-05-20'))->toContain('data-cell-day-price')
        // Dzień sprzedanej dniówki i dzień miniony — bez ceny dnia.
        ->and($cell('2026-05-15'))->not->toContain('data-cell-day-price')
        ->and($cell('2026-05-12'))->not->toContain('data-cell-day-price')
        ->and($html)->toContain('data-day-price-legend');

    // Łowisko bez dniówek — bez ceny dnia i bez pozycji legendy.
    $fishery->update(['day_ticket_sale_enabled' => false]);

    expect(Livewire::test(ManageCalendar::class, ['record' => $fishery->getKey()])->html())
        ->not->toContain('data-cell-day-price')
        ->not->toContain('data-day-price-legend');
});

test('a quick day ticket with an unreadable date is refused, not booked for today (review 081–087)', function () {
    [$fishery, $position, $owner] = ReservationFixtures::dayFishery();
    $this->actingAs($owner);

    Livewire::test(ManageCalendar::class, ['record' => $fishery->getKey()])
        ->call('selectCell', $position->id, '2026-05-14')
        ->callAction(
            TestAction::make('quickBook')->arguments(['kind' => 'day_ticket', 'position' => $position->id, 'date' => 'not-a-date']),
            data: ['angler_name' => 'Telefoniczny Klient', 'angler_phone' => '+48600', 'anglers' => 1, 'companions' => 0],
        )
        ->assertStatus(404);

    expect(Reservation::query()->count())->toBe(0);
});
