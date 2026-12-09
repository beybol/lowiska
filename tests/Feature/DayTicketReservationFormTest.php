<?php

namespace Tests\Feature;

use App\Enums\ReservationKind;
use App\Filament\Resources\FisheryResource\Pages\ManageReservations;
use App\Filament\Resources\ReservationResource;
use App\Filament\Resources\ReservationResource\Pages\CreateReservation;
use App\Filament\Resources\ReservationResource\Pages\ViewReservation;
use App\Mail\ReservationMailDetails;
use App\Models\Reservation;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\Support\ReservationFixtures;

/**
 * Dniówka i wejściówka w pełnym formularzu, na liście, w szczegółach i w mailach (zadanie 085, R2, R5–R7).
 */
beforeEach(function () {
    Date::setTestNow(CarbonImmutable::parse('2026-05-13 12:00', 'Europe/Warsaw'));
    Filament::setCurrentPanel('owner');
    Mail::fake();
});

afterEach(function () {
    Date::setTestNow();
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function dayTicketFormData(array $overrides = []): array
{
    return array_merge([
        'angler_name' => 'Jan Kowalski',
        'angler_phone' => '+48500100200',
        'angler_email' => 'jan@example.com',
        'starts_on' => '2026-05-14',
        'anglers' => 1,
        'companions' => 0,
    ], $overrides);
}

test('the full form books a day ticket on a position and a day pass without one', function () {
    [$fishery, $position, $owner] = ReservationFixtures::dayFishery();
    $this->actingAs($owner);

    Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test(CreateReservation::class)
        ->assertFormFieldVisible('kind')
        ->fillForm(dayTicketFormData(['kind' => 'day_ticket', 'position_id' => $position->id, 'companions' => 1]))
        ->call('create')
        ->assertHasNoFormErrors();

    Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test(CreateReservation::class)
        ->fillForm(dayTicketFormData(['kind' => 'day_pass', 'anglers' => 2]))
        ->assertFormFieldHidden('position_id')
        ->assertFormFieldHidden('nights')
        ->call('create')
        ->assertHasNoFormErrors();

    [$ticket, $pass] = Reservation::query()->orderBy('id')->get()->all();

    expect($ticket->kind)->toBe(ReservationKind::DayTicket)
        ->and($ticket->position_id)->toBe($position->id)
        ->and($ticket->terms->total_cents)->toBe(8000)
        ->and($pass->kind)->toBe(ReservationKind::DayPass)
        ->and($pass->position_id)->toBeNull()
        ->and($pass->terms->total_cents)->toBe(6000);
});

test('a fishery without day sales shows no type field and refuses a forged day kind', function () {
    [$fishery, $position, $owner] = ReservationFixtures::bookableFishery();
    $this->actingAs($owner);

    Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test(CreateReservation::class)
        ->assertFormFieldHidden('kind')
        ->fillForm(dayTicketFormData(['kind' => 'day_ticket', 'position_id' => $position->id]))
        ->call('create');

    expect(Reservation::query()->count())->toBe(0);
});

test('the type comes from the address only when the fishery sells it', function () {
    [$fishery, $position, $owner] = ReservationFixtures::dayFishery(['day_pass_sale_enabled' => false]);
    $this->actingAs($owner);

    Livewire::withQueryParams(['fishery' => $fishery->id, 'position' => $position->id, 'from' => '2026-05-14', 'kind' => 'day_ticket'])
        ->test(CreateReservation::class)
        ->assertSchemaStateSet(['kind' => 'day_ticket', 'position_id' => $position->id, 'starts_on' => '2026-05-14']);

    Livewire::withQueryParams(['fishery' => $fishery->id, 'kind' => 'day_pass'])
        ->test(CreateReservation::class)
        ->assertSchemaStateSet(['kind' => 'stay']);
});

test('the full form books a day beyond the day sale horizon without a reason or a message', function () {
    [$fishery, $position, $owner] = ReservationFixtures::dayFishery(['day_sale_horizon_hours' => 24]);
    $this->actingAs($owner);

    Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test(CreateReservation::class)
        ->fillForm(dayTicketFormData(['kind' => 'day_ticket', 'position_id' => $position->id, 'starts_on' => '2026-05-25']))
        ->assertFormFieldHidden('exception_reason')
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Reservation::query()->sole()->terms->exceptions ?? [])->toBe([]);
});

test('the list shows the type, filters by it and shows a dash for a day pass position', function () {
    [$fishery, $position, $owner] = ReservationFixtures::dayFishery();
    $stay = ReservationFixtures::book($position, '2026-05-20');
    $ticket = ReservationFixtures::bookDay($fishery, $position, '2026-05-14');
    $pass = ReservationFixtures::bookDay($fishery, null, '2026-05-14');
    $this->actingAs($owner);

    Livewire::test(ManageReservations::class, ['record' => $fishery->getKey()])
        ->assertCanSeeTableRecords([$stay, $ticket, $pass])
        ->assertTableColumnFormattedStateSet('kind', ReservationKind::DayPass->label(), $pass)
        ->assertTableColumnFormattedStateSet('kind', ReservationKind::Stay->label(), $stay)
        ->filterTable('kind', 'day_ticket')
        ->assertCanSeeTableRecords([$ticket])
        ->assertCanNotSeeTableRecords([$stay, $pass]);
});

test('a day reservation can only get an internal note — no full edit, no term change', function () {
    [$fishery, $position, $owner] = ReservationFixtures::dayFishery();
    $ticket = ReservationFixtures::bookDay($fishery, $position, '2026-05-14');
    $this->actingAs($owner);

    Livewire::test(ViewReservation::class, ['record' => $ticket->getKey()])
        ->assertActionHidden('fullEditReservation')
        ->assertActionVisible('quickEditReservation')
        ->callAction('quickEditReservation', ['internal_note' => 'Przyjedzie o świcie'])
        ->assertHasNoActionErrors();

    expect($ticket->fresh()->internal_note)->toBe('Przyjedzie o świcie')
        ->and($ticket->fresh()->first_night_on->toDateString())->toBe('2026-05-14');

    $this->get(ReservationResource::getUrl('edit', ['record' => $ticket], panel: 'owner'))->assertNotFound();
});

test('mail details name the day type, the day term and skip the position of a day pass', function () {
    [$fishery, $position] = ReservationFixtures::dayFishery();
    $ticket = ReservationFixtures::bookDay($fishery, $position, '2026-05-14');
    $pass = ReservationFixtures::bookDay($fishery, null, '2026-05-14');
    $stay = ReservationFixtures::book($position, '2026-05-20');

    $ticketRows = ReservationMailDetails::rows($ticket);
    $passRows = ReservationMailDetails::rows($pass);
    $stayRows = ReservationMailDetails::rows($stay);

    expect(array_key_first(array_filter($ticketRows, 'filled')))->toBe(__('Type'))
        ->and($ticketRows[__('Type')])->toBe(ReservationKind::DayTicket->label())
        ->and($ticketRows[__('Term')])->toBe($ticket->stayLabel())
        ->and($ticketRows[__('Position')])->toBe($position->name)
        ->and($passRows[__('Type')])->toBe(ReservationKind::DayPass->label())
        ->and($passRows[__('Position')])->toBeNull()
        ->and($stayRows[__('Type')])->toBeNull()
        ->and($stayRows)->toHaveKey(__('Stay'));
});
