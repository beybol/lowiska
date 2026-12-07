<?php

namespace App\Filament\Resources\FisheryResource\Pages;

use App\Enums\PermitPurchaseStatus;
use App\Filament\Resources\FisheryResource;
use App\Filament\Resources\PermitPurchaseResource;
use App\Models\Fishery;
use App\Models\PermitPurchase;
use App\Services\FisheryNavigation;
use Filament\Actions\Action;
use Filament\Navigation\NavigationItem;
use Filament\Resources\Pages\ManageRelatedRecords;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * Pozwolenia wędkarzy sprzedane w łowisku — pozycja SUB-NAWIGACJI rekordu, zaraz za „Wędkarzami" (zadanie 062).
 *
 * ⚠️ Tabela DELEGUJE do `PermitPurchaseResource::table()`; strona dokłada eager-load i przycisk „Dodaj pozwolenie"
 * prowadzący na PEŁNĄ stronę formularza. Krótkie akcje są modalami — odstępstwo opisane w `PermitPurchaseActions`.
 */
class ManagePermitPurchases extends ManageRelatedRecords
{
    protected static string $resource = FisheryResource::class;

    protected static string $relationship = 'permitPurchases';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-identification';

    public static function getNavigationLabel(): string
    {
        return __('Angler permits');
    }

    public function getTitle(): string
    {
        return __('Angler permits').': '.$this->fishery()->name;
    }

    private function fishery(): Fishery
    {
        /** @var Fishery $fishery */
        $fishery = $this->getOwnerRecord();

        return $fishery;
    }

    public function getBreadcrumb(): string
    {
        return __('Angler permits');
    }

    /**
     * @return array<int|string, string>
     */
    public function getBreadcrumbs(): array
    {
        return FisheryNavigation::fisheryBreadcrumbs($this->fishery()->getKey(), __('Angler permits'));
    }

    /**
     * Plakietka: pozwolenia czekające na potwierdzenie (nie wygasają, więc operator ma je widzieć).
     *
     * ⚠️ Liczona z rekordu przekazanego przez sub-nawigację, nie z trasy (`panel-wlasciciela.md` §2).
     *
     * @param  array<string, mixed>  $urlParameters
     * @return array<int, NavigationItem>
     */
    public static function getNavigationItems(array $urlParameters = []): array
    {
        $items = parent::getNavigationItems($urlParameters);
        $fishery = $urlParameters['record'] ?? null;

        if ($fishery instanceof Fishery) {
            foreach ($items as $item) {
                $item->badge(static::badgeFor($fishery), 'warning');
            }
        }

        return $items;
    }

    public static function badgeFor(Fishery $fishery): ?string
    {
        $count = $fishery->permitPurchases()->where('status', PermitPurchaseStatus::Pending->value)->count();

        return $count > 0 ? (string) $count : null;
    }

    public function table(Table $table): Table
    {
        return PermitPurchaseResource::table($table)
            // ⚠️ Strona jedzie po relacji `ownerRecord`, więc nie dziedziczy eager-loadu zasobu.
            ->modifyQueryUsing(fn (Builder $query) => $query->with(PermitPurchaseResource::eagerLoads())->withCount('coveredFisheries'))
            ->headerActions([
                Action::make('create')
                    ->label(__('Add permit'))
                    ->icon('heroicon-m-plus')
                    ->visible(fn (): bool => Gate::allows('create', PermitPurchase::class))
                    ->url(fn (): string => PermitPurchaseResource::getUrl('create', [
                        'fishery' => $this->fishery()->getKey(),
                    ])),
            ]);
    }
}
