<?php

namespace App\Services\Payments\Accounts;

use App\Filament\Resources\CompanyResource;
use App\Filament\Resources\FisheryResource;
use App\Mail\CompanyAccountAdminMail;
use App\Mail\CompanyAccountReadyMail;
use App\Mail\CompanyAccountReminderMail;
use App\Mail\CompanyAccountSubmittedMail;
use App\Mail\CompanyAccountWithdrawnMail;
use App\Mail\PortalMailable;
use App\Models\CompanyPaymentAccount;
use App\Models\User;
use App\Services\MailLocale;
use App\Services\PortalRoutes;
use Illuminate\Support\Facades\Mail;
use SensitiveParameter;

/**
 * Maile o koncie firmy w Tpay (zadanie 089). Wołają je wyłącznie `CompanyPaymentAccounts` (z przejścia stanu)
 * i `CompanyAccountReminders` (po warunkowym zapisie) — stąd każdy wychodzi raz. Błąd wysyłki tylko `report()`: stan konta jest już zapisany i widać go w panelu.
 */
final class CompanyAccountMails
{
    public function submitted(CompanyPaymentAccount $account, ?User $contact): void
    {
        $this->toFishery($account, $contact, new CompanyAccountSubmittedMail(...$this->company($account), mailLocale: MailLocale::forUser($contact)));
    }

    public function ready(CompanyPaymentAccount $account, ?User $contact): void
    {
        $this->toFishery($account, $contact, new CompanyAccountReadyMail(
            (string) $account->company?->name,
            FisheryResource::getUrl('index', panel: 'owner'),
            MailLocale::forUser($contact),
        ));
    }

    public function reminder(CompanyPaymentAccount $account, ?User $contact, bool $second): void
    {
        $this->toFishery($account, $contact, new CompanyAccountReminderMail(...$this->company($account), mailLocale: MailLocale::forUser($contact)));

        if ($second) {
            $this->toAdministration($account, $contact, withdrawn: false);
        }
    }

    public function withdrawn(CompanyPaymentAccount $account, ?User $contact): void
    {
        $this->toFishery($account, $contact, new CompanyAccountWithdrawnMail(...$this->company($account), mailLocale: MailLocale::forUser($contact)));
        $this->toAdministration($account, $contact, withdrawn: true);
    }

    /** NIP zmienił administrator, więc wiadomość dostaje tylko łowisko. */
    public function taxIdChanged(CompanyPaymentAccount $account, ?User $contact): void
    {
        $this->toFishery($account, $contact, new CompanyAccountWithdrawnMail(...$this->company($account), mailLocale: MailLocale::forUser($contact), taxIdChanged: true));
    }

    private function toAdministration(CompanyPaymentAccount $account, ?User $contact, bool $withdrawn): void
    {
        $this->send(config('app.admin_email'), new CompanyAccountAdminMail(
            (string) $account->company?->name,
            CompanyResource::getUrl('edit', ['record' => $account->company_id], panel: 'admin'),
            PortalRoutes::DEFAULT_LOCALE,
            $withdrawn,
            $this->address($account, $contact),
        ));
    }

    private function toFishery(CompanyPaymentAccount $account, ?User $contact, PortalMailable $mail): void
    {
        $this->send($this->address($account, $contact), $mail);
    }

    /** Adres zgłoszenia, dopóki firmę prowadzi ta sama osoba; po zmianie właściciela — adres nowego. */
    private function address(CompanyPaymentAccount $account, ?User $contact): ?string
    {
        return $contact === null || $contact->getKey() === $account->contact_user_id
            ? $account->email
            : $contact->email;
    }

    /** @return array{companyName: string, panelUrl: string} */
    private function company(CompanyPaymentAccount $account): array
    {
        return [
            'companyName' => (string) $account->company?->name,
            'panelUrl' => CompanyResource::getUrl('edit', ['record' => $account->company_id], panel: 'owner'),
        ];
    }

    private function send(#[SensitiveParameter] mixed $address, PortalMailable $mail): void
    {
        if (is_string($address) && filled($address)) {
            rescue(fn () => Mail::to($address)->send($mail));
        }
    }
}
