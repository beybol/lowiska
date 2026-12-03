<?php

namespace App\Filament\Resources\LongTermPermitResource\Pages;

use App\Filament\Resources\LongTermPermitResource;
use App\Models\LongTermPermit;
use App\Services\FisheryAccess;
use App\Services\FisheryNavigation;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lista pozwoleń: w `/admin` bez `?fishery` — wszystkie pozwolenia (R7, bez filtra po łowisku);
 * z `?fishery` — pozwolenia obejmujące łowisko. W panelu właściciela łowisko jest obowiązkowe.
 */
class ListLongTermPermits extends ListRecords
{
    protected static string $resource = LongTermPermitResource::class;

    protected $queryString = [
        'fisheryId' => ['as' => 'fishery'],
    ];

    public ?int $fisheryId = null;

    public function mount(): void
    {
        // ⚠️ Przypisanie idzie PO bramce, bo `$fisheryId` jest typowane `?int`, a `request()->get()`
        // daje string — bramka normalizuje wartość i zwraca zweryfikowany `int`.
        $requested = request()->get('fishery');

        $this->fisheryId = FisheryAccess::isAdminPanel() && blank($requested)
            ? null
            : FisheryAccess::assertFisheryAccessOrAbort($requested);

        parent::mount();
    }

    protected function getHeaderActions(): array
    {
        return FisheryNavigation::getListHeaderActionsForFishery(static::$resource, $this->fisheryId);
    }

    public function getTitle(): string
    {
        return FisheryNavigation::getFisheryTitle($this->fisheryId, 'Long term permits');
    }

    protected function getTableQuery(): ?Builder
    {
        // ⚠️ Bramka na każdym żądaniu, nie tylko w `mount()` — `$fisheryId` jest publiczną
        // właściwością Livewire, czyli danymi od klienta.
        /** @var Builder<LongTermPermit> $query */
        $query = parent::getTableQuery();

        if ($this->fisheryId === null && FisheryAccess::isAdminPanel()) {
            return $query;
        }

        return $query->forFishery(FisheryAccess::assertFisheryAccessOrAbort($this->fisheryId));
    }

    public function getBreadcrumbs(): array
    {
        return FisheryNavigation::fisheryBreadcrumbs(
            $this->fisheryId,
            __('Long term permits'),
        );
    }
}
