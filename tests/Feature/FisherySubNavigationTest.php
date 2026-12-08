<?php

declare(strict_types=1);

use App\Filament\Resources\FisheryResource;
use App\Filament\Resources\FisheryResource\Pages\ManageCalendar;
use App\Models\AdditionalService;
use App\Models\AvailabilityBlock;
use App\Models\LongTermPermit;
use App\Models\PositionGroup;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Support\StayFixtures;
use Tests\TestCase;

/**
 * Układ sub-nawigacji łowiska (zadanie 079): „Dane łowiska" bez grupy, potem Obsługa → Oferta → Warunki sprzedaży,
 * ten sam w obu panelach; plakietki tylko na pozycjach „wymagających działania".
 */
function expectedFisherySubNavigation(): array
{
    return [
        ['', __('Fishery data')],
        [__('Operations'), __('Calendar')],
        [__('Operations'), __('Reservations')],
        [__('Operations'), __('Angler permits')],
        [__('Operations'), __('To contact')],
        [__('Operations'), __('Fishery anglers')],
        [__('Operations'), __('Availability blocks')],
        [__('Offer'), __('Positions')],
        [__('Offer'), __('Position groups')],
        [__('Offer'), __('Additional services')],
        [__('Offer'), __('Long term permits')],
        [__('Sales terms'), __('Sale and seasons')],
        [__('Sales terms'), __('Sale rules')],
        [__('Sales terms'), __('Pricing')],
        [__('Sales terms'), __('Refund policy')],
        [__('Sales terms'), __('Documents')],
    ];
}

/**
 * Administrator z kompletem uprawnień, jaki daje mu `admins:sync` po wdrożeniu. `createSuperAdmin()` nadaje wyłącznie
 * uprawnienia wybranych zasobów — bez stanowisk, usług i rodzajów pozwoleń, które sub-nawigacja łowiska też pokazuje.
 */
function fullAdmin(TestCase $test): User
{
    $admin = (new ReflectionMethod($test, 'createSuperAdmin'))->invoke($test);

    foreach (['position', 'additional_service', 'long_term_permit'] as $resource) {
        $admin->givePermissionTo(Permission::findOrCreate("view_any:{$resource}"));
    }

    return $admin;
}

/**
 * @return array<int, NavigationItem>
 */
function fisherySubNavigationItems(int $fisheryId): array
{
    $page = Livewire::test(ManageCalendar::class, ['record' => $fisheryId])->instance();

    return FisheryResource::getRecordSubNavigation($page);
}

/**
 * @param  array<int, NavigationItem>  $items
 * @return array<int, array{0: string, 1: string}>
 */
function groupedLabels(array $items): array
{
    return collect($items)
        ->map(fn (NavigationItem $item): array => [(string) $item->getGroup(), (string) $item->getLabel()])
        ->values()
        ->all();
}

test('the owner panel shows fishery data and the three groups in the agreed order', function () {
    [$fishery, , $owner] = StayFixtures::fisheryWithPosition();
    $this->actingAs($owner);

    expect(groupedLabels(fisherySubNavigationItems($fishery->getKey())))->toBe(expectedFisherySubNavigation());
});

test('the admin panel shows the same layout as the owner panel', function () {
    [$fishery] = StayFixtures::fisheryWithPosition();
    $this->actingAs(fullAdmin($this));
    Filament::setCurrentPanel('admin');

    expect(groupedLabels(fisherySubNavigationItems($fishery->getKey())))->toBe(expectedFisherySubNavigation());
});

test('the rendered sub-navigation has group headings in order, also on the edit form', function (string $panel) {
    [$fishery, , $owner] = StayFixtures::fisheryWithPosition();
    $this->actingAs($panel === 'admin' ? fullAdmin($this) : $owner);
    Filament::setCurrentPanel($panel);

    foreach (['manage', 'edit'] as $page) {
        $this->get(FisheryResource::getUrl($page, ['record' => $fishery], panel: $panel))
            ->assertOk()
            ->assertSeeInOrder([
                __('Fishery data'),
                __('Operations'), __('Calendar'), __('Availability blocks'),
                __('Offer'), __('Positions'), __('Long term permits'),
                __('Sales terms'), __('Sale and seasons'), __('Documents'),
            ]);
    }
})->with(['owner', 'admin']);

test('only items that need action carry a badge', function () {
    [$fishery, , $owner] = StayFixtures::fisheryWithPosition();
    // Rekordy w każdej sekcji, która dawniej miała licznik (R269, R270) — plakietki i tak ma nie być.
    PositionGroup::factory()->create(['fishery_id' => $fishery->id]);
    AdditionalService::factory()->create(['fishery_id' => $fishery->id, 'is_active' => true]);
    LongTermPermit::factory()->forFishery($fishery)->create(['is_active' => true]);
    AvailabilityBlock::factory()->create(['fishery_id' => $fishery->id]);
    $this->actingAs($owner);

    $badged = collect(fisherySubNavigationItems($fishery->getKey()))
        ->filter(fn (NavigationItem $item): bool => filled($item->getBadge()))
        ->map(fn (NavigationItem $item): string => (string) $item->getLabel())
        ->values()
        ->all();

    // Bez spraw do załatwienia żadna pozycja nie ma plakietki; liczniki Rezerwacji, Pozwoleń wędkarzy i Do kontaktu
    // sprawdzają `ReservationPanelTest` i `PermitPurchaseTest`.
    expect($badged)->toBe([]);
});
