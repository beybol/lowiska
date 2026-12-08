<?php

namespace App\Filament\Resources\PermitPurchaseResource;

use App\Enums\AnglerDataField;
use App\Http\Controllers\AnglerPhotoController;
use App\Models\Fishery;
use App\Models\FisheryAngler;
use App\Models\LongTermPermit;
use App\Models\PermitPurchase;
use App\Services\AnglerDataSharing;
use App\Services\Permits\PermitSale;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Facades\Gate;

/**
 * Dane dodatkowe posiadacza przy pozwoleniu (zadanie 072): pola formularza „Dodaj pozwolenie" (R29) i okno „Dane
 * posiadacza" z kopią zamrożoną oraz poprawką numeru (R30/R98).
 *
 * ⚠️ Podpowiedź z konta wyłącznie z relacji wędkarza z ŁOWISKIEM FORMULARZA i wyłącznie pola udostępnionego temu
 * łowisku (`AnglerDataSharing::visibleValue()`) — wędkarz wybrany z innego łowiska organizacji nie niesie danych konta
 * tamtego łowiska (R33). Zdjęcia operator nie wgrywa; brak danych nie blokuje wpisu.
 */
final class PermitHolderData
{
    /**
     * Pola sekcji „Pozwolenie" formularza wpisu.
     *
     * @param  Closure(Get): ?Fishery  $fishery
     * @param  Closure(?Fishery, mixed): ?LongTermPermit  $permit
     * @return array<int, mixed>
     */
    public static function formFields(Closure $fishery, Closure $permit): array
    {
        $required = fn (Get $get, AnglerDataField $field): bool => ($resolved = $fishery($get)) !== null
            && in_array($field, AnglerDataSharing::required($resolved), true)
            && ! $permit($resolved, $get('long_term_permit_id'))?->is_for_child;

        return [
            TextInput::make('holder_card_number')
                ->label(__('Fishing card number'))
                ->maxLength(AnglerDataSharing::CARD_NUMBER_MAX)
                ->helperText(fn (Get $get): string => self::accountValue($fishery($get), $get('fishery_angler_id'), AnglerDataField::CardNumber) !== null
                    ? __('From the angler\'s account. A missing number does not block the entry.')
                    : __('A missing number does not block the entry.'))
                ->visible(fn (Get $get): bool => $required($get, AnglerDataField::CardNumber)),
            Text::make(fn (Get $get): string => self::accountValue($fishery($get), $get('fishery_angler_id'), AnglerDataField::Photo) !== null
                ? __('The photo from the angler\'s account is saved with the permit. The operator does not upload a photo.')
                : __('The angler has not shared a photo with this fishery. The operator does not upload a photo.'))
                ->visible(fn (Get $get): bool => $required($get, AnglerDataField::Photo)),
        ];
    }

    /**
     * Po wyborze wędkarza z listy — numer karty z konta, gdy udostępniony łowisku formularza.
     *
     * @return Closure(?FisheryAngler, ?Fishery, Set): void
     */
    public static function afterAnglerPicked(): Closure
    {
        return function (?FisheryAngler $angler, ?Fishery $fishery, Set $set): void {
            $set('holder_card_number', self::accountValue($fishery, $angler?->getKey(), AnglerDataField::CardNumber));
        };
    }

    /** Wartość z konta wędkarza widoczna łowisku formularza — `null`, gdy relacja jest z innego łowiska albo bez udostępnienia. */
    private static function accountValue(?Fishery $fishery, mixed $anglerId, AnglerDataField $field): ?string
    {
        if ($fishery === null || ! is_numeric($anglerId)) {
            return null;
        }

        $angler = FisheryAngler::query()
            ->with('user.anglerProfile')
            ->where('fishery_id', $fishery->getKey())
            ->whereKey((int) $anglerId)
            ->first();

        return $angler === null ? null : AnglerDataSharing::visibleValue($angler, $field);
    }

    /**
     * „Dane posiadacza" — kopia zamrożona przy pozwoleniu (ADR-033): widzi ją każde łowisko z zakresu pozwolenia
     * (`PermitPurchasePolicy::viewHolderData`). Poprawka numeru — osobna akcja wiersza `correctAction()`.
     */
    public static function viewAction(): Action
    {
        return Action::make('holderData')
            ->label(__('Holder details'))
            ->icon('heroicon-m-identification')
            ->modalHeading(__('Details at the time of purchase'))
            ->modalDescription(__('Frozen copy — changes in the angler\'s account do not change it.'))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('Close'))
            ->visible(fn (PermitPurchase $record): bool => self::hasCopy($record) && Gate::allows('viewHolderData', $record))
            ->fillForm(fn (): array => [])
            ->schema(fn (PermitPurchase $record): array => self::copyEntries($record));
    }

    /** Kopia albo możliwość jej uzupełnienia — pozwolenie dla dziecka nie ma kopii (R24). */
    private static function hasCopy(PermitPurchase $record): bool
    {
        return ! $record->is_for_child
            && ($record->holder_card_number !== null || $record->holder_photo_path !== null
                || $record->fishery?->requires_card_number || $record->fishery?->requires_photo);
    }

    /**
     * @return array<int, mixed>
     */
    public static function copyEntries(PermitPurchase $record): array
    {
        return [
            TextEntry::make('holder_card_number')
                ->label(__('Fishing card number'))
                ->state(fn (): ?string => $record->holder_card_number)
                ->placeholder(__('Not provided')),
            ImageEntry::make('holder_photo')
                ->label(__('Angler photo'))
                ->state(fn (): ?string => $record->holder_photo_path === null ? null : AnglerPhotoController::permitUrl($record))
                ->imageHeight(160)
                ->placeholder(__('No photo'))
                ->visible(fn (): bool => $record->holder_photo_path !== null || (bool) $record->fishery?->requires_photo),
        ];
    }

    /** Poprawka numeru w kopii (R30/R98) — uprawnienie jak edycja pozwolenia, zapis przez `PermitSale`, wpis w dzienniku. */
    public static function correctAction(): Action
    {
        return Action::make('correctHolderCardNumber')
            ->label(__('Correct the card number'))
            ->icon('heroicon-m-pencil-square')
            ->modalHeading(__('Correct the fishing card number'))
            ->modalDescription(__('Changes only the copy saved with this permit — not the angler\'s account. The change is recorded in the permit history.'))
            ->visible(fn (PermitPurchase $record): bool => ! $record->is_for_child && Gate::allows('update', $record))
            ->fillForm(fn (PermitPurchase $record): array => ['holder_card_number' => $record->holder_card_number])
            ->schema([
                TextInput::make('holder_card_number')
                    ->label(__('Fishing card number'))
                    ->maxLength(AnglerDataSharing::CARD_NUMBER_MAX),
            ])
            ->action(function (PermitPurchase $record, array $data): void {
                Gate::authorize('update', $record);
                $outcome = (new PermitSale)->correctHolderCardNumber($record, $data['holder_card_number'] ?? null);

                $outcome->succeeded
                    ? Notification::make()->success()->title(__('Saved'))->send()
                    : Notification::make()->danger()->title(__('Nothing was changed'))->body($outcome->message())->send();
            });
    }
}
