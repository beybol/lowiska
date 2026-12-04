<?php

namespace App\Filament\Resources\LongTermPermitResource\Pages;

use App\Filament\Resources\LongTermPermitResource;
use App\Models\LongTermPermit;
use App\Services\FisheryAccess;
use App\Services\FisheryNavigation;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

/**
 * Samodzielna lista pozwoleń obejmujących łowisko — `?fishery` obowiązkowe w obu panelach. Zapasowy cel
 * `FisheryNavigation::fisherySectionUrl()`; na co dzień pozwolenia żyją w sub-nawigacji łowiska.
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
        $this->fisheryId = FisheryAccess::assertFisheryAccessOrAbort(request()->get('fishery'));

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
