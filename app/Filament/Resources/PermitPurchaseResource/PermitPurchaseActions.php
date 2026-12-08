<?php

namespace App\Filament\Resources\PermitPurchaseResource;

use App\Enums\CancellationReason;
use App\Enums\ConfirmationSource;
use App\Enums\PermitPurchaseStatus;
use App\Models\PermitPurchase;
use App\Services\Permits\PermitGuardians;
use App\Services\Permits\PermitSale;
use App\Services\Permits\PermitSaleOutcome;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Gate;

/**
 * Krótkie akcje na pozwoleniu wędkarza w MODALACH (zadanie 062) — wzorzec `ReservationActions`: potwierdź,
 * anuluj (bez wpłaty), zwrot (wpłata oddana poza systemem), „oznacz jako załatwione".
 *
 * ⚠️ Świadome odstępstwo od „akcje prowadzą na pełne strony" (`panel-wlasciciela.md` §2) na tych samych warunkach
 * co rezerwacje: rekord przychodzi z zawężonego zapytania zasobu, akcja pyta politykę w `visible()` i ponownie
 * w `action()`, a zapis idzie przez `PermitSale`. Odmowa serwisu daje komunikat odmowy, nigdy „Zapisano".
 */
final class PermitPurchaseActions
{
    /**
     * @return array<int, Action>
     */
    public static function all(): array
    {
        return [
            self::confirm(),
            self::markContacted(),
            PermitHolderData::viewAction(),
            PermitHolderData::correctAction(),
            self::refund(),
            self::cancel(),
        ];
    }

    public static function confirm(): Action
    {
        return Action::make('confirmPermit')
            ->label(__('Confirm'))
            ->icon('heroicon-m-check-circle')
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading(__('Confirm the permit'))
            ->visible(fn (PermitPurchase $record): bool => $record->status === PermitPurchaseStatus::Pending && Gate::allows('update', $record))
            ->action(function (PermitPurchase $record): void {
                Gate::authorize('update', $record);
                $outcome = (new PermitSale)->confirm($record, ConfirmationSource::Operator);

                $outcome->succeeded
                    ? Notification::make()->success()->title(__('The permit was confirmed'))->send()
                    : self::refused($outcome);
            });
    }

    /** Anulacja bez wpłaty — tylko przed rozpoczęciem ważności (R3). */
    public static function cancel(): Action
    {
        return Action::make('cancelPermit')
            ->label(__('Cancel…'))
            ->icon('heroicon-m-x-circle')
            ->color('danger')
            ->modalHeading(__('Cancel the permit'))
            ->modalDescription(fn (PermitPurchase $record): string => self::withReservations(__('Use it when the angler has not paid. If the payment was returned, use "Refund" instead.'), $record))
            ->modalSubmitActionLabel(__('Cancel the permit'))
            // Pozwolenia opłaconego online łowisko nie anuluje (078 R72) — wyjaśnienie w podpowiedzi statusu; serwis i tak odmawia.
            ->visible(fn (PermitPurchase $record): bool => $record->isLive() && $record->beforeValidity() && ! $record->isOnlinePurchase() && Gate::allows('update', $record))
            ->schema([self::messageField()])
            ->action(fn (PermitPurchase $record, array $data) => self::withdraw($record, PermitPurchaseStatus::Cancelled, $data));
    }

    /**
     * Zwrot — wpłata oddana poza systemem (R3). Przed rozpoczęciem ważności; pozwolenie anulowane (np. rezygnacja
     * wędkarza) można oznaczyć jako zwrócone zawsze.
     */
    public static function refund(): Action
    {
        return Action::make('refundPermit')
            ->label(__('Refund…'))
            ->icon('heroicon-m-receipt-refund')
            ->color('warning')
            ->modalHeading(__('Refund the permit'))
            ->modalDescription(fn (PermitPurchase $record): string => self::withReservations(__('The payment is returned outside the system. The permit stops being valid.'), $record))
            ->modalSubmitActionLabel(__('Mark as refunded'))
            ->visible(fn (PermitPurchase $record): bool => (($record->isLive() && $record->beforeValidity()) || $record->status === PermitPurchaseStatus::Cancelled)
                && ! $record->isOnlinePurchase()
                && Gate::allows('update', $record))
            ->schema([self::messageField()])
            ->action(fn (PermitPurchase $record, array $data) => self::withdraw($record, PermitPurchaseStatus::Refunded, $data));
    }

    public static function markContacted(): Action
    {
        return Action::make('markPermitContacted')
            ->label(__('Mark as handled'))
            ->icon('heroicon-m-phone')
            ->requiresConfirmation()
            ->modalHeading(__('The angler has been contacted'))
            ->visible(fn (PermitPurchase $record): bool => $record->needsContact() && Gate::allows('update', $record))
            ->action(function (PermitPurchase $record): void {
                Gate::authorize('update', $record);
                (new PermitSale)->markContacted($record);
                Notification::make()->success()->title(__('Saved'))->send();
            });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function withdraw(PermitPurchase $record, PermitPurchaseStatus $to, array $data): void
    {
        Gate::authorize('update', $record);

        $outcome = (new PermitSale)->cancel(
            $record,
            $to,
            CancellationReason::FisheryDecision,
            auth()->user(),
            $data['message'] ?? null,
        );

        $outcome->succeeded
            ? Notification::make()->success()->title($to === PermitPurchaseStatus::Refunded ? __('The permit was refunded') : __('The permit was cancelled'))->send()
            : self::refused($outcome);
    }

    /**
     * Opis okna z ostrzeżeniami: rezerwacje zapisane na pozwoleniu zostają bez zmian (zadanie 064, R3), a zależne
     * pozwolenia dzieci są anulowane razem z pozwoleniem opiekuna (przegląd 058–064).
     */
    private static function withReservations(string $description, PermitPurchase $record): string
    {
        $reservations = $record->reservationsNotice();
        $children = $record->isLive() ? PermitGuardians::notice($record) : null;

        return implode(' ', array_filter([
            $description,
            $reservations,
            $reservations === null ? null : __('Cancel them yourself if needed.'),
            $children,
        ]));
    }

    private static function messageField(): Textarea
    {
        return Textarea::make('message')
            ->label(__('Note'))
            ->helperText(__('Optional. Visible in the permit history.'))
            ->rows(3)
            ->maxLength(2000);
    }

    /** Odmowa serwisu jako komunikat — np. ważność już się zaczęła. */
    private static function refused(PermitSaleOutcome $outcome): void
    {
        Notification::make()->danger()->title(__('Nothing was changed'))->body($outcome->message())->send();
    }
}
