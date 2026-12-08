<?php

namespace App\Filament\Resources\FisheryResource;

use App\Enums\AnglerDataField;
use App\Http\Controllers\AnglerPhotoController;
use App\Models\FisheryAngler;
use App\Services\AnglerDataSharing;
use Carbon\CarbonImmutable;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;

/**
 * „Dane dodatkowe" w podglądzie wędkarza („Wędkarze", zadanie 072): bieżące dane z konta — WYŁĄCZNIE przy relacji
 * `linked` i wyłącznie pola udostępnione temu łowisku; pole wymagane, a nieudostępnione — „nie udostępniono" (R34).
 * Tylko wgląd, bez weryfikacji (R23). Reguły liczy `AnglerDataSharing::operatorView()`; zdjęcie przez trasę
 * z autoryzacją (`AnglerPhotoController`), nigdy publiczny adres. Relacja niepołączona — sekcji nie ma.
 */
final class AnglerAdditionalDataSection
{
    public static function make(string $timezone): Section
    {
        return Section::make(__('Additional details'))
            ->description(__('From the angler\'s account — details shared with this fishery.'))
            ->visible(fn (FisheryAngler $record): bool => AnglerDataSharing::operatorView($record) !== [])
            ->schema([
                Grid::make(['default' => 1, 'sm' => 3])->schema([
                    TextEntry::make('additional_card_number')
                        ->label(__('Fishing card number'))
                        ->state(fn (FisheryAngler $record): ?string => self::row($record, AnglerDataField::CardNumber)['value'] ?? null)
                        ->placeholder(__('Not shared'))
                        ->visible(fn (FisheryAngler $record): bool => self::row($record, AnglerDataField::CardNumber) !== null),
                    ImageEntry::make('additional_photo')
                        ->label(__('Angler photo'))
                        ->state(fn (FisheryAngler $record): ?string => (self::row($record, AnglerDataField::Photo)['value'] ?? null) !== null
                            ? AnglerPhotoController::anglerUrl($record)
                            : null)
                        ->imageHeight(120)
                        ->placeholder(__('Not shared'))
                        ->visible(fn (FisheryAngler $record): bool => self::row($record, AnglerDataField::Photo) !== null),
                    TextEntry::make('additional_shared_at')
                        ->label(__('Shared'))
                        ->state(fn (FisheryAngler $record): ?string => self::sharedSince($record, $timezone))
                        ->placeholder(__('Not shared')),
                ]),
            ]);
    }

    /**
     * @return array{field: AnglerDataField, shared: bool, value: ?string, shared_at: ?CarbonImmutable}|null
     */
    private static function row(FisheryAngler $record, AnglerDataField $field): ?array
    {
        foreach (AnglerDataSharing::operatorView($record) as $row) {
            if ($row['field'] === $field) {
                return $row;
            }
        }

        return null;
    }

    /** Najwcześniejsze udostępnienie (strefa łowiska). */
    private static function sharedSince(FisheryAngler $record, string $timezone): ?string
    {
        $moments = array_filter(array_map(
            fn (array $row): ?CarbonImmutable => $row['shared_at'],
            AnglerDataSharing::operatorView($record),
        ));

        return $moments === [] ? null : min($moments)->setTimezone($timezone)->format('d.m.Y');
    }
}
