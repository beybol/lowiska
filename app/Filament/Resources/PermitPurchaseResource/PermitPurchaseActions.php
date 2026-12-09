<?php

namespace App\Filament\Resources\PermitPurchaseResource;

use App\Enums\CancellationReason;
use App\Enums\ConfirmationSource;
use App\Enums\PaymentStatus;
use App\Enums\PermitPurchaseStatus;
use App\Models\PermitPurchase;
use App\Services\Permits\PermitGuardians;
use App\Services\Permits\PermitSale;
use App\Services\Permits\PermitSaleOutcome;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Krótkie akcje na pozwoleniu wędkarza w MODALACH (zadanie 062) — wzorzec `ReservationActions`: potwierdź, płatność
 * i „oznacz jako opłacone" (087), anuluj (wpłacone → „do zwrotu", 087 R76), „oznacz jako załatwione".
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
            self::markPaid(),
            self::payment(),
            self::markContacted(),
            PermitHolderData::viewAction(),
            PermitHolderData::correctAction(),
            self::cancel(),
        ];
    }

    /**
     * Płatność pozwolenia (zadanie 087) — wzór `ReservationActions::payment()`. Pozwolenia z zakupu online płatności nie
     * zmienia się ręcznie (akcja ukryta, serwis i tak odmawia); „do zwrotu" ustawia wyłącznie anulacja.
     */
    public static function payment(): Action
    {
        return Action::make('permitPayment')
            ->label(__('Payment…'))
            ->icon('heroicon-m-banknotes')
            ->modalHeading(__('Payment status'))
            ->modalDescription(__('A paid permit (also "Pay on site") gives the holder rights; an unpaid one does not. Paying confirms a permit awaiting confirmation.'))
            ->visible(fn (PermitPurchase $record): bool => self::paymentEditable($record))
            ->fillForm(fn (PermitPurchase $record): array => ['payment_status' => $record->payment_status->value])
            ->schema([self::paymentSelect()])
            ->action(function (PermitPurchase $record, array $data): void {
                Gate::authorize('update', $record);
                $outcome = (new PermitSale)->setPaymentStatus($record, PaymentStatus::from($data['payment_status']));

                $outcome->succeeded ? Notification::make()->success()->title(__('Saved'))->send() : self::refused($outcome);
            });
    }

    /** „Oznacz jako opłacone" — skrót do płatności, jak w rezerwacjach (087). */
    public static function markPaid(): Action
    {
        return Action::make('markPermitPaid')
            ->label(__('Mark as paid'))
            ->icon('heroicon-m-banknotes')
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading(__('Mark the permit as paid'))
            ->visible(fn (PermitPurchase $record): bool => self::paymentEditable($record) && $record->payment_status !== PaymentStatus::Paid)
            ->action(function (PermitPurchase $record): void {
                Gate::authorize('update', $record);
                $outcome = (new PermitSale)->setPaymentStatus($record, PaymentStatus::Paid);

                $outcome->succeeded ? Notification::make()->success()->title(__('Saved'))->send() : self::refused($outcome);
            });
    }

    /**
     * Akcje zbiorcze listy pozwoleń (087): „Oznacz jako opłacone". Pozwolenia z zakupu online i nieżywe serwis pomija
     * odmową — jak w rezerwacjach.
     *
     * @return array<int, BulkAction>
     */
    public static function bulk(): array
    {
        return [
            BulkAction::make('bulkMarkPermitsPaid')
                ->label(__('Mark as paid'))
                ->icon('heroicon-m-banknotes')
                ->requiresConfirmation()
                ->modalHeading(__('Mark the selected permits as paid'))
                ->action(function (Collection $records): void {
                    $saved = 0;

                    foreach ($records->filter(fn (PermitPurchase $record): bool => Gate::allows('update', $record)) as $record) {
                        if ((new PermitSale)->setPaymentStatus($record, PaymentStatus::Paid)->succeeded) {
                            $saved++;
                        }
                    }

                    Notification::make()->success()
                        ->title(trans_choice(':count permit marked as paid|:count permits marked as paid', $saved, ['count' => $saved]))
                        ->send();
                }),
        ];
    }

    /** Pole „Płatność" — statusy ustawiane ręcznie; wspólne dla akcji i formularza wpisu (087). */
    public static function paymentSelect(string $name = 'payment_status'): Select
    {
        return Select::make($name)
            ->label(__('Payment'))
            ->options(PaymentStatus::manualOptions())
            ->default(PaymentStatus::Unpaid->value)
            ->native(false)
            ->required();
    }

    /** Akcje płatności — ta sama reguła co serwis (`manualPaymentProblem()`), plus polityka. */
    private static function paymentEditable(PermitPurchase $record): bool
    {
        return $record->manualPaymentProblem(PaymentStatus::Paid) === null && Gate::allows('update', $record);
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

    /**
     * Anulacja — tylko przed rozpoczęciem ważności (R3). Jedna akcja dla pozwolenia opłaconego i nieopłaconego (087, R76):
     * okno mówi, czy powstanie zwrot (wpłacone → „do zwrotu" i „Do kontaktu").
     */
    public static function cancel(): Action
    {
        return Action::make('cancelPermit')
            ->label(__('Cancel…'))
            ->icon('heroicon-m-x-circle')
            ->color('danger')
            ->modalHeading(__('Cancel the permit'))
            ->modalDescription(fn (PermitPurchase $record): string => self::withReservations(self::refundNotice($record), $record))
            ->modalSubmitActionLabel(__('Cancel the permit'))
            // Pozwolenia opłaconego online łowisko nie anuluje (078 R72) — wyjaśnienie w podpowiedzi statusu; serwis i tak odmawia.
            ->visible(fn (PermitPurchase $record): bool => $record->isLive() && $record->beforeValidity() && ! $record->isOnlinePurchase() && Gate::allows('update', $record))
            ->schema([self::messageField()])
            ->action(fn (PermitPurchase $record, array $data) => self::withdraw($record, $data));
    }

    /** Czy anulacja da zwrot — wpłacone (opłacone albo płatne na miejscu) dostaje „do zwrotu" (087, R76, R84). */
    private static function refundNotice(PermitPurchase $record): string
    {
        return $record->isSettled()
            ? __('The permit is paid (:payment). Cancelling marks the payment for a refund and puts the permit on "To contact" — return the money outside the system and mark it as handled there.', ['payment' => $record->payment_status->label()])
            : __('The permit is not paid — cancelling it creates no refund.');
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
    private static function withdraw(PermitPurchase $record, array $data): void
    {
        Gate::authorize('update', $record);

        $outcome = (new PermitSale)->cancel(
            $record,
            CancellationReason::FisheryDecision,
            auth()->user(),
            $data['message'] ?? null,
        );

        $outcome->succeeded
            ? Notification::make()->success()->title(__('The permit was cancelled'))->send()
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
