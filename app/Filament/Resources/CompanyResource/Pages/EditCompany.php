<?php

namespace App\Filament\Resources\CompanyResource\Pages;

use App\Filament\Concerns\WritesInTransaction;
use App\Filament\Resources\CompanyResource;
use App\Models\Company;
use App\Services\Payments\Accounts\CompanyPaymentAccounts;
use App\Services\Payments\Accounts\CompanyVerification;
use App\Services\Payments\Accounts\MerchantApiException;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Gate;

class EditCompany extends EditRecord
{
    // Zmiana NIP i unieważnienie weryfikacji zapisują się razem albo wcale (zadanie 089).
    use WritesInTransaction;

    protected static string $resource = CompanyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->checkAccountAction(),
            $this->submitAccountAction(),
            $this->attachAccountAction(),
            DeleteAction::make()
                ->failureNotificationTitle(CompanyResource::deletionRefusal()),
        ];
    }

    private function company(): Company
    {
        /** @var Company $company */
        $company = $this->getRecord();

        return $company;
    }

    /** Akcje konta w Tpay są dla administratora (zadanie 089); uprawnienie sprawdza widoczność i samo wykonanie. */
    private function canManageAccount(): bool
    {
        return CompanyVerification::active() && Gate::allows('managePaymentAccount', $this->company());
    }

    private function checkAccountAction(): Action
    {
        return Action::make('check_payment_account')
            ->label(__('Check in Tpay now'))
            ->icon('heroicon-o-arrow-path')
            ->color('gray')
            ->visible(fn (): bool => $this->canManageAccount() && $this->company()->paymentAccount?->provider_reference !== null)
            ->action(function (CompanyPaymentAccounts $accounts): void {
                Gate::authorize('managePaymentAccount', $this->company());

                $this->askTpay(fn (): ?string => $accounts->refresh($this->company()->paymentAccount()->firstOrFail())
                    ? null
                    : __('Tpay returned a status we do not know. The state of the company did not change.'));
            });
    }

    private function submitAccountAction(): Action
    {
        return Action::make('submit_payment_account')
            ->label(__('Send to Tpay again'))
            ->icon('heroicon-o-paper-airplane')
            ->color('gray')
            ->requiresConfirmation()
            // Firma z kontem w Tpay nie dostaje drugiego zgłoszenia — to byłoby drugie konto.
            ->visible(fn (): bool => $this->canManageAccount() && $this->company()->paymentAccount?->provider_reference === null)
            ->action(function (CompanyPaymentAccounts $accounts): void {
                Gate::authorize('managePaymentAccount', $this->company());

                $this->askTpay(function () use ($accounts): ?string {
                    $asked = $accounts->submit($this->company()) !== null;
                    $account = $this->company()->paymentAccount()->first();
                    $contact = CompanyVerification::contact($this->company(), $account);

                    return match (true) {
                        $account?->provider_reference !== null => null,
                        // Dane są w porządku, a nie zapytano — firmę zgłasza właśnie kto inny albo zadanie cogodzinne.
                        ! $asked && CompanyVerification::problem($this->company(), $contact) === null => __('This company is being sent to Tpay right now. Try again in a moment.'),
                        default => $account?->failure_reason?->label() ?? __('The company could not be sent — check its TIN and the profile of its owner.'),
                    };
                });
            });
    }

    private function attachAccountAction(): Action
    {
        return Action::make('attach_payment_account')
            ->label(__('Attach an existing Tpay account'))
            ->icon('heroicon-o-link')
            ->color('gray')
            ->visible(fn (): bool => $this->canManageAccount() && ! $this->company()->hasVerifiedAccount())
            ->modalDescription(__('The account must be on our list in Tpay and have the same TIN as the company. Its state is read from Tpay.'))
            ->schema([
                TextInput::make('reference')
                    ->label(__('Tpay account identifier'))
                    ->required()
                    ->maxLength(64),
            ])
            ->action(function (array $data, CompanyPaymentAccounts $accounts): void {
                Gate::authorize('managePaymentAccount', $this->company());

                $this->askTpay(fn (): ?string => $accounts->attach($this->company(), (string) $data['reference']));
            });
    }

    /**
     * @param  Closure(): ?string  $question  zwraca komunikat odmowy albo `null`
     */
    private function askTpay(Closure $question): void
    {
        try {
            $refusal = $question();
        } catch (MerchantApiException $exception) {
            report($exception);
            $refusal = __('Tpay did not respond. Try again later.');
        }

        $this->company()->unsetRelation('paymentAccount');

        $notification = Notification::make();
        $refusal === null
            ? $notification->success()->title(__('The state of the company was read from Tpay.'))
            : $notification->danger()->title($refusal);
        $notification->send();
    }

    /**
     * Pole „Owner" (tylko `/admin`) nie jest kolumną — w edycji pokazuje właściciela organizacji firmy.
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Company $company */
        $company = $this->getRecord();
        $data[CompanyResource::OWNER_FIELD] = $company->organization?->owner()?->id;

        return $data;
    }

    /**
     * Zmiana konta w polu „Owner" przepina firmę do organizacji tego konta (zadanie 056 R7), a hak
     * `updated` w `Company` — jej łowiska.
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var Company $company */
        $company = $this->getRecord();

        // Druga warstwa blokady NIP — pierwszą jest wyłączone pole (zadanie 089, R13).
        if (CompanyVerification::taxIdLocked($company)) {
            unset($data['tin']);
        }

        return CompanyResource::assignOrganization($data, $company);
    }

    public function getTitle(): string
    {
        return __('Edit company');
    }
}
