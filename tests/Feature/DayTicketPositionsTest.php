<?php

namespace Tests\Feature;

use App\Enums\PositionStatus;
use App\Filament\Resources\FisheryResource\Pages\ManagePositions;
use App\Filament\Resources\PositionResource\Pages\CreatePosition;
use App\Filament\Resources\PositionResource\Pages\EditPosition;
use App\Models\Fishery;
use App\Models\Position;
use App\Models\User;
use App\Services\DayTicketPositions;
use App\Services\OrganizationProvisioner;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/**
 * Wyznaczanie stanowisk do sprzedaży dniówek (zadanie 082, R296, R297): flaga `positions.sells_day_tickets`, trzy
 * wejścia i jeden kod zapisu. Wybór z chipów na „Sprzedaży i sezonach" testuje `DaySaleSettingsTest`.
 */
beforeEach(function () {
    Filament::setCurrentPanel('owner');
});

/**
 * @return array{0: User, 1: Fishery, 2: array<int, Position>}
 */
function dayTicketOwner(int $positions = 3): array
{
    $owner = User::factory()->create(['name' => 'Wlasciciel Dniowek']);
    OrganizationProvisioner::forOwner($owner);
    $fishery = Fishery::factory()->forUser($owner)->create();
    $created = [];

    foreach (range(1, $positions) as $number) {
        $created[] = Position::factory()->create([
            'fishery_id' => $fishery->id,
            'name' => 'Stanowisko '.$number,
            'max_anglers' => 2,
            // Fabryka tworzy stanowiska WYCOFANE — tu mają być w sprzedaży.
            'status' => PositionStatus::Available->value,
        ]);
    }

    test()->actingAs($owner);

    return [$owner, $fishery, $created];
}

function dayTicketLogEntries(Position $position): int
{
    return Activity::query()
        ->where('subject_type', $position->getMorphClass())
        ->where('subject_id', $position->id)
        ->where('event', 'updated')
        ->get()
        ->filter(fn (Activity $activity): bool => $activity->attribute_changes?->has('attributes')
            && array_key_exists('sells_day_tickets', $activity->attribute_changes['attributes']))
        ->count();
}

test('a new position is not designated for day tickets', function () {
    [, , [$position]] = dayTicketOwner(1);

    expect($position->sells_day_tickets)->toBeFalse()
        ->and($position->refresh()->sells_day_tickets)->toBeFalse();
});

test('the position form sets the flag on create and edit, with a log entry only on change', function () {
    [, $fishery] = dayTicketOwner(0);

    Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test(CreatePosition::class)
        ->fillForm(['fishery_id' => $fishery->id, 'name' => 'Pomost', 'max_anglers' => 2, 'sells_day_tickets' => true])
        ->call('create')
        ->assertHasNoFormErrors();

    $position = Position::query()->where('fishery_id', $fishery->id)->firstOrFail();
    expect($position->sells_day_tickets)->toBeTrue();

    Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test(EditPosition::class, ['record' => $position->getKey()])
        ->assertFormSet(['sells_day_tickets' => true])
        ->fillForm(['sells_day_tickets' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($position->refresh()->sells_day_tickets)->toBeFalse()
        ->and(dayTicketLogEntries($position))->toBe(1);

    // Zapis bez zmiany flagi — bez nowego wpisu o fladze.
    Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test(EditPosition::class, ['record' => $position->getKey()])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(dayTicketLogEntries($position))->toBe(1);
});

test('designate and release change only differing flags, with one log entry per changed position', function () {
    [, , [$first, $second, $third]] = dayTicketOwner();
    $second->update(['sells_day_tickets' => true]);
    $logged = dayTicketLogEntries($second);

    // Zaznaczone: 1 i 2 — drugie już wyznaczone, więc zmienia się tylko pierwsze.
    expect(DayTicketPositions::designate([$first, $second]))->toBe(1)
        ->and($first->refresh()->sells_day_tickets)->toBeTrue()
        ->and($third->refresh()->sells_day_tickets)->toBeFalse()
        ->and(dayTicketLogEntries($first))->toBe(1)
        ->and(dayTicketLogEntries($second))->toBe($logged);

    expect(DayTicketPositions::release([$first, $second, $third]))->toBe(2)
        ->and($first->refresh()->sells_day_tickets)->toBeFalse()
        ->and($second->refresh()->sells_day_tickets)->toBeFalse()
        ->and(dayTicketLogEntries($first))->toBe(2)
        ->and(dayTicketLogEntries($second))->toBe($logged + 1)
        ->and(dayTicketLogEntries($third))->toBe(0);
});

test('the bulk actions skip positions the user may not edit', function () {
    [, , [$position]] = dayTicketOwner(1);
    $foreign = Position::factory()->create([
        'fishery_id' => Fishery::factory()->forUser(User::factory()->create())->create()->id,
    ]);

    expect(DayTicketPositions::designate([$position, $foreign]))->toBe(1)
        ->and($position->refresh()->sells_day_tickets)->toBeTrue()
        ->and($foreign->refresh()->sells_day_tickets)->toBeFalse();

    $foreign->forceFill(['sells_day_tickets' => true])->saveQuietly();

    expect(DayTicketPositions::release([$foreign]))->toBe(0)
        ->and($foreign->refresh()->sells_day_tickets)->toBeTrue()
        // Pozycje, które nie są stanowiskami, zaznaczenie po prostu pomija.
        ->and(DayTicketPositions::designate(['nie stanowisko', null]))->toBe(0);
});

test('sync flags exactly the chosen positions of the fishery and ignores foreign ids', function () {
    [, $fishery, [$first, $second, $third]] = dayTicketOwner();
    $third->update(['sells_day_tickets' => true]);
    $foreign = Position::factory()->create([
        'fishery_id' => Fishery::factory()->forUser(User::factory()->create())->create()->id,
    ]);

    expect(DayTicketPositions::sync($fishery, [(string) $first->id, $second->id, $foreign->id, 'abc', null]))->toBe(3)
        ->and(DayTicketPositions::designatedIds($fishery))->toBe([$first->id, $second->id])
        ->and($third->refresh()->sells_day_tickets)->toBeFalse()
        ->and($foreign->refresh()->sells_day_tickets)->toBeFalse()
        // Ten sam wybór jeszcze raz — nic się nie zmienia.
        ->and(DayTicketPositions::sync($fishery, [$first->id, $second->id]))->toBe(0)
        ->and(DayTicketPositions::sync($fishery, []))->toBe(2)
        ->and(DayTicketPositions::designatedIds($fishery))->toBe([]);
});

test('the bulk actions on the list change the flag and report the count', function () {
    [, $fishery, $positions] = dayTicketOwner();
    $all = Position::query()->where('fishery_id', $fishery->id)->orderBy('id')->get();

    Livewire::test(ManagePositions::class, ['record' => $fishery->getKey()])
        ->callTableBulkAction('designateDayTickets', $all)
        ->assertHasNoTableBulkActionErrors()
        ->assertNotified(trans_choice(
            'The day ticket setting was changed at :count position|The day ticket setting was changed at :count positions',
            3,
            ['count' => 3],
        ));

    expect(DayTicketPositions::designatedIds($fishery))->toBe(array_map(fn (Position $p): int => $p->id, $positions));

    Livewire::test(ManagePositions::class, ['record' => $fishery->getKey()])
        ->callTableBulkAction('releaseDayTickets', $all->take(2))
        ->assertHasNoTableBulkActionErrors();

    expect(DayTicketPositions::designatedIds($fishery))->toBe([$positions[2]->id]);
});

test('the list shows the designation of every position without N+1', function () {
    [, $fishery, [$first]] = dayTicketOwner(1);
    $first->update(['sells_day_tickets' => true]);

    $queries = function () use ($fishery): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test(ManagePositions::class, ['record' => $fishery->getKey()])->call('loadTable')->assertSee(__('Day tickets'));
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $queries();
    $withOne = $queries();

    foreach (range(2, 5) as $number) {
        Position::factory()->create(['fishery_id' => $fishery->id, 'name' => 'Stanowisko '.$number, 'sells_day_tickets' => true]);
    }

    expect($queries())->toBe($withOne);
});

test('day tickets that sell nowhere are reported only when limited to selected positions', function () {
    [, $fishery, [$first, $second]] = dayTicketOwner(2);
    $second->update(['status' => PositionStatus::Withdrawn->value, 'sells_day_tickets' => true]);

    $fishery->update(['day_ticket_sale_enabled' => true, 'day_ticket_selected_positions_only' => true]);
    expect(DayTicketPositions::leavesNoPositionSelling($fishery->refresh()))->toBeTrue();

    // Stanowisko w sprzedaży wyznaczone — dniówki mają gdzie się sprzedawać.
    $first->update(['sells_day_tickets' => true]);
    expect(DayTicketPositions::leavesNoPositionSelling($fishery->refresh()))->toBeFalse();

    $first->update(['sells_day_tickets' => false]);

    // Bez ograniczenia do wyznaczonych albo bez sprzedaży dniówek nie ma czego ostrzegać.
    $fishery->update(['day_ticket_selected_positions_only' => false]);
    expect(DayTicketPositions::leavesNoPositionSelling($fishery->refresh()))->toBeFalse();

    $fishery->update(['day_ticket_selected_positions_only' => true, 'day_ticket_sale_enabled' => false]);
    expect(DayTicketPositions::leavesNoPositionSelling($fishery->refresh()))->toBeFalse();
});
