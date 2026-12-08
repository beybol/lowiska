<?php

namespace App\Filament\Resources\FisheryResource\Pages;

use App\Filament\Resources\FisheryResource;
use App\Filament\Resources\LongTermPermitResource;
use App\Models\LongTermPermit;
use App\Support\RowActions;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRelatedRecords;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * Pozwolenia długookresowe jednego łowiska — pozycja SUB-NAWIGACJI rekordu.
 *
 * ⚠️ Tabela i formularz DELEGUJĄ do `LongTermPermitResource`, zamiast powielać definicje
 * kolumn i pól. Jedna zmiana, jedno miejsce.
 *
 * ⚠️ Strona zastąpiła RelationManagera (ADR-006, aktualizacja z zadania 016): ekrany
 * jednego łowiska — listy i ustawienia — są stronami zasobu i żyją w jednej nawigacji.
 */
class ManageLongTermPermits extends ManageRelatedRecords
{
    protected static string $resource = FisheryResource::class;

    protected static string $relationship = 'longTermPermits';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-identification';

    public static function getNavigationLabel(): string
    {
        return __('Long term permits');
    }

    public function getTitle(): string
    {
        return __('Long term permits');
    }

    public function getBreadcrumb(): string
    {
        return __('Long term permits');
    }

    public function table(Table $table): Table
    {
        return LongTermPermitResource::table($table)
            // ⚠️ Strona jedzie po relacji `ownerRecord` (pozwolenia, których zakres obejmuje łowisko),
            // więc NIE przechodzi przez `getEloquentQuery()` zasobu i nie dziedziczy stamtąd eager-loadu.
            // Bez tego kolumny zakresu i ceny dociągają łowiska i walutę per wiersz.
            // ⚠️ Drugi bezpiecznik granicy organizacji: relacja nie przechodzi przez `forCurrentUser()`,
            // więc lista pokazuje wyłącznie pozwolenia organizacji łowiska (konfiguracja-lowiska.md §11).
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->where('long_term_permits.organization_id', $this->getOwnerRecord()->getAttribute('organization_id'))
                ->with('fisheries.currency')
                ->withCount(LongTermPermitResource::listCounts()))
            ->headerActions([
                Action::make('create')
                    ->label(__('Create'))
                    ->icon('heroicon-m-plus')
                    ->visible(fn (): bool => Gate::allows('create', LongTermPermit::class))
                    ->url(fn (): string => LongTermPermitResource::getUrl('create', [
                        'fishery' => $this->getOwnerRecord()->getKey(),
                    ])),
            ])
            // ⚠️ Zwykłe `Action` z adresem pełnej strony, nie akcje CRUD-owe z modalami.
            // Pełne strony niosą bramkę dostępu do łowiska-kontekstu, regułę zakresu przy
            // zapisie i własne przekierowania — modal omijałby te warstwy (R-B1).
            ->recordActions([RowActions::menu([
                Action::make('edit')
                    ->label(__('Edit'))
                    ->icon('heroicon-m-pencil-square')
                    ->visible(fn (LongTermPermit $record): bool => Gate::allows('update', $record))
                    ->url(fn (LongTermPermit $record): string => LongTermPermitResource::getUrl('edit', [
                        'record' => $record,
                        'fishery' => $this->getOwnerRecord()->getKey(),
                    ])),
            ])]);
    }
}
