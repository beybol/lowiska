<?php

namespace Tests\Feature;

use App\Filament\Resources\FisheryResource\Pages\ManageCalendar;
use App\Filament\Resources\FisheryResource\Pages\ManageLongTermPermits;
use App\Filament\Resources\FisheryResource\Pages\ManagePositions;
use App\Filament\Resources\LongTermPermitResource\Pages\CreateLongTermPermit;
use App\Filament\Resources\LongTermPermitResource\Pages\EditLongTermPermit;
use App\Filament\Resources\PositionResource\Pages\CreatePosition;
use App\Filament\Resources\PositionResource\Pages\EditPosition;
use App\Models\Fishery;
use App\Models\LongTermPermit;
use App\Models\Position;
use App\Models\User;
use App\Rules\PermitsRequirableOnPosition;
use App\Services\OwnerRoleProvisioner;
use App\Services\PositionPermitRequirement;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\StayFixtures;

/**
 * Wymóg pozwolenia na stanowisku i limity rezerwacji pozwolenia (zadanie 058).
 *
 * ⚠️ „Dziś" zamrożone na 15.06.2027 — lista opcji (R3/R4) zależy od sezonu względem dzisiejszej daty.
 */
beforeEach(function () {
    Filament::setCurrentPanel('owner');
    $this->travelTo(CarbonImmutable::parse('2027-06-15 12:00:00', 'Europe/Warsaw'));
});

/**
 * @return array{0: User, 1: Fishery, 2: Position}
 */
function requirementOwner(): array
{
    $owner = User::factory()->create(['name' => 'Wlasciciel Wymogu']);
    OwnerRoleProvisioner::addOwnerRole($owner);
    $fishery = Fishery::factory()->forUser($owner)->create();
    $position = Position::factory()->create(['fishery_id' => $fishery->id, 'name' => 'Stanowisko 1', 'max_anglers' => 2]);

    test()->actingAs($owner);

    return [$owner, $fishery, $position];
}

function seasonPermit(Fishery $fishery, string $name, string $from, string $to, bool $active = true): LongTermPermit
{
    return LongTermPermit::factory()->forFishery($fishery)->create([
        'name' => $name,
        'valid_from' => $from,
        'valid_to' => $to,
        'is_active' => $active,
    ]);
}

/**
 * @return array<string, mixed>
 */
function requirementForm(Fishery $fishery, array $permits, string $name = 'Stanowisko 1'): array
{
    return [
        'fishery_id' => $fishery->id,
        'name' => $name,
        'max_anglers' => 2,
        PositionPermitRequirement::FIELD => $permits,
    ];
}

test('the options follow the season: current active plainly, future marked, past and current inactive hidden', function () {
    [, $fishery] = requirementOwner();
    $current = seasonPermit($fishery, 'Roczne 2027', '2027-01-01', '2027-12-31');
    $future = seasonPermit($fishery, 'Roczne 2028', '2028-01-01', '2028-12-31', active: false);
    $past = seasonPermit($fishery, 'Roczne 2026', '2026-01-01', '2026-12-31');
    $disabled = seasonPermit($fishery, 'Wylaczone 2027', '2027-01-01', '2027-12-31', active: false);
    $open = seasonPermit($fishery, 'Bez dat', '2027-01-01', '2027-12-31');
    $open->forceFill(['valid_from' => null, 'valid_to' => null])->saveQuietly();

    $options = PositionPermitRequirement::options($fishery);

    expect($options)->toHaveKeys([$current->id, $future->id, $open->id])
        ->not->toHaveKey($past->id)
        ->not->toHaveKey($disabled->id)
        ->and($options[$current->id])->toBe('Roczne 2027')
        ->and($options[$open->id])->toBe('Bez dat')
        ->and($options[$future->id])->toBe('Roczne 2028 · '.__('next season :from – :to', ['from' => '01.01.2028', 'to' => '31.12.2028']));

    // R4: ukryte, ale przypisane — zostają z dopiskiem.
    $withAssigned = PositionPermitRequirement::options($fishery, [$past->id, $disabled->id]);

    expect($withAssigned[$past->id])->toBe('Roczne 2026 ('.__('season ended').')')
        ->and($withAssigned[$disabled->id])->toBe('Wylaczone 2027 ('.__('permit inactive').')');
});

test('the season is counted in the fishery time zone', function () {
    [, $fishery] = requirementOwner();
    $permit = seasonPermit($fishery, 'Do konca maja', '2027-01-01', '2027-05-31');

    // 31.05 22:30 UTC = 01.06 00:30 w Warszawie — sezon już się skończył.
    $lateUtc = CarbonImmutable::parse('2027-05-31 22:30:00', 'UTC');

    expect(PositionPermitRequirement::options($fishery, [], $lateUtc))->not->toHaveKey($permit->id)
        ->and(PositionPermitRequirement::options($fishery, [], $lateUtc->subHour()))->toHaveKey($permit->id);
});

test('an owner sets the requirement on a new position and on edit, with a log entry only on change', function () {
    [, $fishery] = requirementOwner();
    $first = seasonPermit($fishery, 'Roczne 2027', '2027-01-01', '2027-12-31');
    $second = seasonPermit($fishery, 'Open RC', '2027-01-01', '2027-12-31');

    Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test(CreatePosition::class)
        ->fillForm(requirementForm($fishery, [$first->id], 'Nowe stanowisko'))
        ->call('create')
        ->assertHasNoFormErrors();

    $created = Position::query()->where('fishery_id', $fishery->id)->latest('id')->first();
    expect(PositionPermitRequirement::requiredIds($created))->toBe([$first->id]);

    $position = $created;
    $logged = fn (): int => Activity::query()
        ->where('subject_type', $position->getMorphClass())
        ->where('subject_id', $position->id)
        ->get()
        ->filter(fn (Activity $activity): bool => $activity->attribute_changes?->has('attributes')
            && array_key_exists(PositionPermitRequirement::FIELD, $activity->attribute_changes['attributes']))
        ->count();
    $before = $logged();

    Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test(EditPosition::class, ['record' => $position->getKey()])
        ->assertFormSet([PositionPermitRequirement::FIELD => [$first->id]])
        ->fillForm(requirementForm($fishery, [$first->id, $second->id], 'Nowe stanowisko'))
        ->call('save')
        ->assertHasNoFormErrors();

    expect(PositionPermitRequirement::requiredIds($position))->toBe([$first->id, $second->id])
        ->and($logged())->toBe($before + 1);

    $entry = Activity::query()->where('subject_id', $position->id)->where('subject_type', $position->getMorphClass())->latest('id')->first();
    expect($entry->attribute_changes['old'][PositionPermitRequirement::FIELD])->toBe([$first->id])
        ->and($entry->attribute_changes['attributes'][PositionPermitRequirement::FIELD])->toBe([$first->id, $second->id]);

    // Zapis bez zmiany wymogu — bez nowego wpisu.
    Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test(EditPosition::class, ['record' => $position->getKey()])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($logged())->toBe($before + 1);
});

test('the value rule rejects a permit of another fishery and a hidden one, also with tampered state', function () {
    [, $fishery, $position] = requirementOwner();
    $foreignOwner = User::factory()->create();
    OwnerRoleProvisioner::addOwnerRole($foreignOwner);
    $foreignFishery = Fishery::factory()->forUser($foreignOwner)->create();
    $foreign = seasonPermit($foreignFishery, 'Cudze', '2027-01-01', '2027-12-31');
    $past = seasonPermit($fishery, 'Roczne 2026', '2026-01-01', '2026-12-31');

    foreach ([$foreign, $past] as $permit) {
        Livewire::withQueryParams(['fishery' => $fishery->id])
            ->test(EditPosition::class, ['record' => $position->getKey()])
            ->set('data.'.PositionPermitRequirement::FIELD, [$permit->id])
            ->call('save')
            ->assertHasFormErrors([PositionPermitRequirement::FIELD]);
    }

    expect(DB::table('long_term_permit_position')->count())->toBe(0);

    // Reguła sama, poza formularzem: cudze łowisko nie ma opcji.
    $rule = new PermitsRequirableOnPosition($foreignFishery->id, null);
    expect(Validator::make(['p' => [$foreign->id]], ['p' => [$rule]])->fails())->toBeTrue()
        ->and(Validator::make(['p' => []], ['p' => [new PermitsRequirableOnPosition($fishery->id, null)]])->fails())->toBeFalse();
});

test('an assigned past permit stays on save and can be removed on purpose', function () {
    [, $fishery, $position] = requirementOwner();
    $past = seasonPermit($fishery, 'Roczne 2026', '2026-01-01', '2026-12-31');
    $position->requiredPermits()->attach($past->id);

    $page = Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test(EditPosition::class, ['record' => $position->getKey()])
        ->assertFormSet([PositionPermitRequirement::FIELD => [$past->id]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(PositionPermitRequirement::requiredIds($position))->toBe([$past->id]);

    $page->fillForm(requirementForm($fishery, []))->call('save')->assertHasNoFormErrors();

    expect(PositionPermitRequirement::requiredIds($position))->toBe([]);
});

test('a permit that no longer covers the fishery stops being a requirement and its row survives a save', function () {
    [, $fishery, $position] = requirementOwner();
    $other = Fishery::factory()->create(['organization_id' => $fishery->organization_id]);
    $permit = LongTermPermit::factory()->forFisheries([$fishery, $other])->create([
        'valid_from' => '2027-01-01', 'valid_to' => '2027-12-31', 'is_active' => true,
    ]);
    $position->requiredPermits()->attach($permit->id);

    $permit->fisheries()->detach($fishery->id);

    expect(PositionPermitRequirement::requiredIds($position))->toBe([])
        ->and($position->fresh()->requiredPermits)->toBeEmpty()
        ->and($permit->fresh()->requiringPositions()->count())->toBe(0);

    Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test(EditPosition::class, ['record' => $position->getKey()])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(DB::table('long_term_permit_position')->where('position_id', $position->id)->count())->toBe(1);

    // Pozwolenie znów obejmuje łowisko — wymóg wraca.
    $permit->fisheries()->attach($fishery->id);
    expect(PositionPermitRequirement::requiredIds($position))->toBe([$permit->id]);
});

test('the bulk actions add permits keeping existing ones and remove selected or all', function () {
    [, $fishery, $first] = requirementOwner();
    $second = Position::factory()->create(['fishery_id' => $fishery->id, 'name' => 'Stanowisko 2']);
    $yearly = seasonPermit($fishery, 'Roczne 2027', '2027-01-01', '2027-12-31');
    $openRc = seasonPermit($fishery, 'Open RC', '2027-01-01', '2027-12-31');
    $first->requiredPermits()->attach($openRc->id);
    $positions = Position::query()->where('fishery_id', $fishery->id)->orderBy('id')->get();

    Livewire::test(ManagePositions::class, ['record' => $fishery->getKey()])
        ->callTableBulkAction('requirePermit', $positions, data: ['permits' => [$yearly->id]])
        ->assertHasNoTableBulkActionErrors();

    expect(PositionPermitRequirement::requiredIds($first))->toBe([$yearly->id, $openRc->id])
        ->and(PositionPermitRequirement::requiredIds($second))->toBe([$yearly->id]);

    Livewire::test(ManagePositions::class, ['record' => $fishery->getKey()])
        ->callTableBulkAction('releasePermit', $positions, data: ['all' => false, 'permits' => [$yearly->id]])
        ->assertHasNoTableBulkActionErrors();

    expect(PositionPermitRequirement::requiredIds($first))->toBe([$openRc->id])
        ->and(PositionPermitRequirement::requiredIds($second))->toBe([]);

    Livewire::test(ManagePositions::class, ['record' => $fishery->getKey()])
        ->callTableBulkAction('releasePermit', $positions, data: ['all' => true])
        ->assertHasNoTableBulkActionErrors();

    expect(DB::table('long_term_permit_position')->count())->toBe(0);
});

test('the bulk require skips hidden permits, foreign permits and positions the user may not edit', function () {
    [, $fishery, $position] = requirementOwner();
    $past = seasonPermit($fishery, 'Roczne 2026', '2026-01-01', '2026-12-31');
    $current = seasonPermit($fishery, 'Roczne 2027', '2027-01-01', '2027-12-31');

    $foreignOwner = User::factory()->create();
    OwnerRoleProvisioner::addOwnerRole($foreignOwner);
    $foreignFishery = Fishery::factory()->forUser($foreignOwner)->create();
    $foreignPosition = Position::factory()->create(['fishery_id' => $foreignFishery->id]);
    $foreignPermit = seasonPermit($foreignFishery, 'Cudze', '2027-01-01', '2027-12-31');

    $changed = PositionPermitRequirement::require([$position, $foreignPosition], [$past->id, $foreignPermit->id, $current->id]);

    expect($changed)->toBe(1)
        ->and(PositionPermitRequirement::requiredIds($position))->toBe([$current->id])
        ->and(DB::table('long_term_permit_position')->where('position_id', $foreignPosition->id)->count())->toBe(0)
        ->and(PositionPermitRequirement::release([$foreignPosition], null))->toBe(0);
});

test('the list of positions shows the required permits without N+1', function () {
    [, $fishery, $position] = requirementOwner();
    $permit = seasonPermit($fishery, 'Roczne 2027', '2027-01-01', '2027-12-31');
    $position->requiredPermits()->attach($permit->id);

    $queries = function () use ($fishery): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test(ManagePositions::class, ['record' => $fishery->getKey()])->call('loadTable')->assertSee('Roczne 2027');
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $queries();
    $withOne = $queries();

    foreach (range(2, 5) as $i) {
        Position::factory()->create(['fishery_id' => $fishery->id, 'name' => 'Stanowisko '.$i])->requiredPermits()->attach($permit->id);
    }

    expect($queries())->toBe($withOne);
});

test('the offer calendar marks a position with a requirement in its row header only', function () {
    // Fikstury cennika osadzone w bieżącej dacie; wymóg nie zależy od sezonu pozwolenia.
    $this->travelBack();
    [$fishery, $position, $owner] = StayFixtures::fisheryWithPosition();
    $this->actingAs($owner);
    $permit = seasonPermit($fishery, 'Roczne 2027', '2027-01-01', '2027-12-31');
    StayFixtures::rate($fishery, 70.00);

    Livewire::withQueryParams(['layer' => 'offer'])->test(ManageCalendar::class, ['record' => $fishery->getRouteKey()])
        ->assertDontSee('data-permit-badge', escape: false);

    $position->requiredPermits()->attach($permit->id);

    Livewire::withQueryParams(['layer' => 'offer'])->test(ManageCalendar::class, ['record' => $fishery->getRouteKey()])
        ->assertSee('data-permit-badge', escape: false)
        ->assertSee(__('Requires a permit').': Roczne 2027');
});

test('reservation limits are optional, stored as null when empty and bounded 1–99 and 1–31', function () {
    [, $fishery] = requirementOwner();
    $form = [
        'name' => 'Roczne 2027',
        'valid_from' => '2027-01-01',
        'valid_to' => '2027-12-31',
        'price' => '490,00',
        'sales_limit' => '',
    ];

    Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test(CreateLongTermPermit::class)
        ->fillForm([...$form, 'max_active_reservations' => '0', 'max_nights_per_month' => '32'])
        ->call('create')
        ->assertHasFormErrors(['max_active_reservations', 'max_nights_per_month']);

    Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test(CreateLongTermPermit::class)
        ->fillForm([...$form, 'max_active_reservations' => '100', 'max_nights_per_month' => '0'])
        ->call('create')
        ->assertHasFormErrors(['max_active_reservations', 'max_nights_per_month']);

    Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test(CreateLongTermPermit::class)
        ->fillForm([...$form, 'max_active_reservations' => '', 'max_nights_per_month' => ''])
        ->call('create')
        ->assertHasNoFormErrors();

    $permit = LongTermPermit::query()->sole();
    expect($permit->max_active_reservations)->toBeNull()
        ->and($permit->max_nights_per_month)->toBeNull()
        ->and($permit->reservationLimitsLabel())->toBeNull();

    Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test(EditLongTermPermit::class, ['record' => $permit->getKey()])
        ->fillForm(['max_active_reservations' => '99', 'max_nights_per_month' => '31'])
        ->call('save')
        ->assertHasNoFormErrors();

    $permit->refresh();
    expect($permit->max_active_reservations)->toBe(99)
        ->and($permit->max_nights_per_month)->toBe(31);

    $entry = Activity::query()->where('subject_type', $permit->getMorphClass())->where('subject_id', $permit->id)->latest('id')->first();
    expect($entry->attribute_changes['attributes'])->toMatchArray(['max_active_reservations' => 99, 'max_nights_per_month' => 31]);
});

test('the reservation limit label lists the set limits in both languages', function () {
    $permit = new LongTermPermit(['max_active_reservations' => 2, 'max_nights_per_month' => 8]);
    $onlyNights = new LongTermPermit(['max_nights_per_month' => 1]);

    app()->setLocale('en');
    expect($permit->reservationLimitsLabel())->toBe('2 at a time · 8 nights a month')
        ->and($onlyNights->reservationLimitsLabel())->toBe('1 night a month');

    app()->setLocale('pl');
    expect($permit->reservationLimitsLabel())->toBe('2 naraz · 8 dób w miesiącu')
        ->and($onlyNights->reservationLimitsLabel())->toBe('1 doba w miesiącu');
});

test('the list of permits shows limits and the number of requiring positions without N+1', function () {
    [$owner, $fishery, $position] = requirementOwner();
    $permit = seasonPermit($fishery, 'Roczne 2027', '2027-01-01', '2027-12-31');
    $permit->forceFill(['max_active_reservations' => 3])->save();
    $position->requiredPermits()->attach($permit->id);
    Position::factory()->create(['fishery_id' => $fishery->id])->requiredPermits()->attach($permit->id);

    app()->setLocale('en');

    Livewire::test(ManageLongTermPermits::class, ['record' => $fishery->getKey()])
        ->call('loadTable')
        ->assertTableColumnStateSet('requiring_positions_count', 2, $permit)
        ->assertTableColumnStateSet('reservation_limits', '3 at a time', $permit);

    $queries = function () use ($fishery): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test(ManageLongTermPermits::class, ['record' => $fishery->getKey()])->call('loadTable');
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $queries();
    $withOne = $queries();

    foreach (range(1, 4) as $i) {
        seasonPermit($fishery, 'Kolejne '.$i, '2027-01-01', '2027-12-31');
    }

    expect($queries())->toBe($withOne);
});

test('deleting a position or a permit removes its requirement rows', function () {
    [, $fishery, $position] = requirementOwner();
    $permit = seasonPermit($fishery, 'Roczne 2027', '2027-01-01', '2027-12-31');
    $other = Position::factory()->create(['fishery_id' => $fishery->id]);
    $position->requiredPermits()->attach($permit->id);
    $other->requiredPermits()->attach($permit->id);

    $position->forceDelete();
    expect(DB::table('long_term_permit_position')->count())->toBe(1);

    $permit->forceDelete();
    expect(DB::table('long_term_permit_position')->count())->toBe(0);
});
