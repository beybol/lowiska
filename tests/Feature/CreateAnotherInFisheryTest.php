<?php

namespace Tests\Feature;

use App\Enums\BlockEffect;
use App\Enums\SelectionKind;
use App\Filament\Resources\AdditionalServiceResource\Pages\CreateAdditionalService;
use App\Filament\Resources\AvailabilityBlockResource\Pages\CreateAvailabilityBlock;
use App\Filament\Resources\PermitPurchaseResource\Pages\CreatePermitPurchase;
use App\Filament\Resources\PositionGroupResource\Pages\CreatePositionGroup;
use App\Filament\Resources\PositionResource\Pages\CreatePosition;
use App\Filament\Resources\ReservationResource\Pages\CreateReservation;
use App\Models\AdditionalService;
use App\Models\AvailabilityBlock;
use App\Models\Fishery;
use App\Models\Position;
use App\Models\PositionGroup;
use App\Models\User;
use App\Services\OrganizationProvisioner;
use Filament\Facades\Filament;
use Livewire\Livewire;

/**
 * „Utwórz i utwórz kolejne" na stronach tworzenia zasobów łowiska (zgłoszenie autora, 07.12.2026).
 *
 * ⚠️ Akcja NIE przeładowuje strony — formularz wypełnia się od nowa w żądaniu Livewire, które nie niesie
 * `?fishery`. Łowisko musi przyjść z `CreatesInFisheryContext::$contextFisheryId`, a nie z parametru adresu:
 * wcześniej drugi rekord nie dawał się zapisać (404), a okruszki gubiły łowisko.
 */
function createAnotherOwner(): array
{
    $owner = User::factory()->create();
    OrganizationProvisioner::forOwner($owner);
    $fishery = Fishery::factory()->forUser($owner)->create(['name' => 'Łowisko Kolejne']);

    test()->actingAs($owner);
    Filament::setCurrentPanel('owner');

    return [$owner, $fishery];
}

test('after "create and create another" the next record keeps the fishery', function (string $page, string $model, array $first, array $second) {
    [, $fishery] = createAnotherOwner();

    $component = Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test($page)
        ->fillForm($first)
        ->call('createAnother')
        ->assertHasNoFormErrors();

    // Żądania po `mount()` nie niosą `?fishery` — tak jak w przeglądarce.
    request()->query->remove('fishery');

    $component
        ->assertSet('data.fishery_id', $fishery->id)
        ->assertSet('data.fishery_name', 'Łowisko Kolejne')
        ->fillForm($second)
        ->call('create')
        ->assertHasNoFormErrors();

    expect($model::query()->where('fishery_id', $fishery->id)->count())->toBe(2)
        // Okruszki: łowisko i jego sekcja, nie sama lista łowisk.
        ->and($component->instance()->getBreadcrumbs())->toContain('Łowisko Kolejne');
})->with([
    'position' => [CreatePosition::class, Position::class, ['name' => 'Pierwsze', 'max_anglers' => 2], ['name' => 'Drugie', 'max_anglers' => 2]],
    'position group' => [CreatePositionGroup::class, PositionGroup::class, ['name' => 'Grupa A'], ['name' => 'Grupa B']],
    'additional service' => [CreateAdditionalService::class, AdditionalService::class, ['name' => 'Usługa A', 'is_active' => true, 'price' => '10'], ['name' => 'Usługa B', 'is_active' => true, 'price' => '12']],
]);

test('after "create and create another" the next availability block keeps the fishery', function () {
    [, $fishery] = createAnotherOwner();
    $position = Position::factory()->create(['fishery_id' => $fishery->id]);
    $block = fn (string $from): array => [
        'effect' => BlockEffect::SaleBlocked->value,
        'starts_on' => $from,
        'reason' => 'Zawody',
        'selection_kind' => SelectionKind::Manual->value,
        'positions' => [$position->id],
    ];

    $component = Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test(CreateAvailabilityBlock::class)
        ->fillForm($block('2026-06-10'))
        ->call('createAnother')
        ->assertHasNoFormErrors();

    request()->query->remove('fishery');

    $component
        ->assertSet('data.fishery_id', $fishery->id)
        ->fillForm($block('2026-07-10'))
        ->call('create')
        ->assertHasNoFormErrors();

    expect(AvailabilityBlock::query()->where('fishery_id', $fishery->id)->count())->toBe(2)
        ->and($component->instance()->getBreadcrumbs())->toContain('Łowisko Kolejne');
});

/*
 * Rezerwacja i pozwolenie nie mają „Utwórz i utwórz kolejne", ale mają pola `live()` — każda ich zmiana to żądanie
 * Livewire bez `?fishery`, a okruszki renderują się przy każdym z nich.
 */
test('breadcrumbs keep the fishery after a live update', function (string $page) {
    [, $fishery] = createAnotherOwner();

    $component = Livewire::withQueryParams(['fishery' => $fishery->id])->test($page);

    request()->query->remove('fishery');

    $component->set('data.angler_name', 'Jan')->assertSee('Łowisko Kolejne');

    expect($component->instance()->getBreadcrumbs())->toContain('Łowisko Kolejne');
})->with([
    'reservation' => [CreateReservation::class],
    'angler permit' => [CreatePermitPurchase::class],
]);
