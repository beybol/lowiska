<?php

namespace Tests\Feature;

use App\Enums\ReservationKind;
use App\Filament\Resources\FisheryResource\Pages\ManageCalendar;
use App\Models\Reservation;
use App\Services\AnglerDetails;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\Support\ReservationFixtures;

/**
 * Wejściówki w kalendarzu panelu — wiersz liczników, lista dnia, „+ Wejściówka" (zadanie 085, R3, R16).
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

test('the day passes row counts people per day and opens the list of that day', function () {
    [$fishery, , $owner] = ReservationFixtures::dayFishery();
    ReservationFixtures::bookDay($fishery, null, '2026-05-14', ['anglers' => 2, 'companions' => 1]);
    ReservationFixtures::bookDay($fishery, null, '2026-05-14', [
        'angler' => new AnglerDetails('Anna Nowak', 'anna@example.com', '+48500100300'),
    ]);
    ReservationFixtures::bookDay($fishery, null, '2026-05-15');
    [$other] = ReservationFixtures::dayFishery();
    ReservationFixtures::bookDay($other, null, '2026-05-14', [
        'angler' => new AnglerDetails('Obcy Wedkarz', 'obcy@example.com', '+48500100400'),
    ]);
    $this->actingAs($owner);

    Livewire::test(ManageCalendar::class, ['record' => $fishery->getKey()])
        ->assertSee('data-day-pass-row', false)
        ->assertSeeHtml('data-day-pass-count="2026-05-14" class="w-full py-1 text-xs font-semibold text-sky-800 hover:underline dark:text-sky-200" title="'.e(__('Day passes')).'">4</button>')
        ->assertSeeHtml('data-day-pass-count="2026-05-15"')
        ->mountAction(TestAction::make('dayPasses')->arguments(['date' => '2026-05-14']))
        // Tylko wejściówki TEGO łowiska i TEGO dnia.
        ->assertMountedActionModalSee(['Anna Nowak', 'Jan Kowalski'])
        ->assertMountedActionModalDontSee('Obcy Wedkarz');
});

test('the day passes row hides when the sale is off and no day pass is in the window', function () {
    [$fishery, , $owner] = ReservationFixtures::dayFishery(['day_pass_sale_enabled' => false]);
    $this->actingAs($owner);

    Livewire::test(ManageCalendar::class, ['record' => $fishery->getKey()])
        ->assertDontSee('data-day-pass-row', false)
        ->assertDontSee('data-new-day-pass', false);
});

test('a day pass sold earlier keeps the row visible after the sale is turned off, without the add button', function () {
    [$fishery, , $owner] = ReservationFixtures::dayFishery();
    ReservationFixtures::bookDay($fishery, null, '2026-05-14');
    $fishery->update(['day_pass_sale_enabled' => false]);
    $this->actingAs($owner);

    Livewire::test(ManageCalendar::class, ['record' => $fishery->getKey()])
        ->assertSee('data-day-pass-row', false)
        ->assertDontSee('data-new-day-pass', false);
});

test('"+ Day pass" saves a day pass for the chosen day, today by default', function () {
    [$fishery, , $owner] = ReservationFixtures::dayFishery();
    $this->actingAs($owner);

    Livewire::test(ManageCalendar::class, ['record' => $fishery->getKey()])
        ->assertSee('data-new-day-pass', false)
        ->mountAction(TestAction::make('quickBook')->arguments(['kind' => 'day_pass']))
        ->assertSchemaStateSet(['kind' => 'day_pass', 'starts_on' => '2026-05-13'])
        ->setActionData(['angler_name' => 'Przy Bramie', 'starts_on' => '2026-05-15', 'anglers' => 2, 'companions' => 0])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    $reservation = Reservation::query()->sole();

    expect($reservation->kind)->toBe(ReservationKind::DayPass)
        ->and($reservation->position_id)->toBeNull()
        ->and($reservation->first_night_on->toDateString())->toBe('2026-05-15')
        ->and($reservation->terms->total_cents)->toBe(6000);
});

test('the day pass list shows nothing for a malformed date', function () {
    [$fishery, , $owner] = ReservationFixtures::dayFishery();
    ReservationFixtures::bookDay($fishery, null, '2026-05-14');
    $this->actingAs($owner);

    Livewire::test(ManageCalendar::class, ['record' => $fishery->getKey()])
        ->mountAction(TestAction::make('dayPasses')->arguments(['date' => '2026-05-14 OR 1=1']))
        ->assertMountedActionModalSee(__('No day passes on this day.'));
});

test('the list of day passes needs access to reservations, not only to the fishery (review 081–087)', function () {
    [$fishery, , $owner] = ReservationFixtures::dayFishery();
    ReservationFixtures::bookDay($fishery, null, '2026-05-14', [
        'angler' => new AnglerDetails('Anna Nowak', 'anna@example.com', '+48500100300'),
    ]);
    $this->actingAs($owner);
    // Rola z wglądem w łowisko, ale bez listy rezerwacji — polityka rezerwacji odmawia.
    Gate::before(fn ($user, string $ability, array $arguments) => $ability === 'viewAny' && ($arguments[0] ?? null) === Reservation::class ? false : null);

    $page = Livewire::test(ManageCalendar::class, ['record' => $fishery->getKey()])
        ->assertActionHidden(TestAction::make('dayPasses')->arguments(['date' => '2026-05-14']))
        // Liczba zostaje, ale bez kliknięcia otwierającego listę.
        ->assertSeeHtml('data-day-pass-count="2026-05-14"')
        ->assertDontSeeHtml("mountAction('dayPasses'");

    // Wywołanie z pominięciem przycisku nie otwiera okna z listą.
    $page->mountAction(TestAction::make('dayPasses')->arguments(['date' => '2026-05-14']))
        ->assertActionNotMounted(TestAction::make('dayPasses'));
    expect($page->instance()->canListDayPasses())->toBeFalse();
});
