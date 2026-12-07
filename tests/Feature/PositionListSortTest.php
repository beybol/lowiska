<?php

namespace Tests\Feature;

use App\Filament\Resources\FisheryResource\Pages\ManagePositions;
use App\Models\Fishery;
use App\Models\Position;
use App\Models\User;
use App\Services\OrganizationProvisioner;
use Filament\Facades\Filament;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

/*
 * Lista stanowisk jest domyślnie posortowana po nazwie, w porządku zbliżonym do naturalnego (1, 2, 10) —
 * w panelu operatora i admina, bo oba renderują `PositionResource::table()`.
 */
function sortedPositionsFishery(): array
{
    $owner = User::factory()->create();
    OrganizationProvisioner::forOwner($owner);
    $fishery = Fishery::factory()->forUser($owner)->create();

    foreach (['10', 'Stanowisko 10', '2', 'Stanowisko 2', '1'] as $name) {
        Position::factory()->create(['fishery_id' => $fishery->id, 'name' => $name]);
    }

    return [$owner, $fishery, ['1', '2', '10', 'Stanowisko 2', 'Stanowisko 10']];
}

/** @return array<int, string> */
function tablePositionNames(Testable $component): array
{
    return $component->instance()->getTableRecords()->pluck('name')->values()->all();
}

test('the operator sees positions sorted by name by default', function () {
    [$owner, $fishery, $expected] = sortedPositionsFishery();
    $this->actingAs($owner);
    Filament::setCurrentPanel('owner');

    $component = Livewire::test(ManagePositions::class, ['record' => $fishery->getKey()]);

    expect(tablePositionNames($component))->toBe($expected);

    $component->sortTable('name', 'desc');

    expect(tablePositionNames($component))->toBe(array_reverse($expected));
});

test('the admin sees positions sorted by name by default', function () {
    [, $fishery, $expected] = sortedPositionsFishery();
    // `createSuperAdmin()` nie niesie uprawnień do stanowisk — dokładamy wyłącznie odczyt listy.
    $admin = $this->createSuperAdmin();
    $admin->givePermissionTo(Permission::findOrCreate('view_any:position'));
    $this->actingAs($admin);
    Filament::setCurrentPanel('admin');

    $component = Livewire::test(ManagePositions::class, ['record' => $fishery->getKey()]);

    expect(tablePositionNames($component))->toBe($expected);
});
