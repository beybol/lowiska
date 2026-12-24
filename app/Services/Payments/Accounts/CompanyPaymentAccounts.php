<?php

namespace App\Services\Payments\Accounts;

use App\Enums\CompanyAccountProblem;
use App\Enums\CompanyAccountStatus;
use App\Models\Company;
use App\Models\CompanyPaymentAccount;
use App\Models\Fishery;
use App\Models\User;
use App\Services\WriteTransaction;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * JEDYNE miejsce, które zmienia konto sprzedawcy firmy u operatora (zadanie 089, ADR-041): zgłoszenie, sprawdzenie,
 * przypięcie, zmiana NIP, przypomnienia i wycofanie łowisk po cofnięciu weryfikacji.
 *
 * Reguły:
 * - pytania do operatora poza transakcją; zmiana stanu w transakcji, pod blokadą wiersza firmy; maile po niej;
 * - ⚠️ API nie ma klucza idempotencji, więc KAŻDE zgłoszenie najpierw szuka konta po NIP, a dwa zgłoszenia tej samej
 *   firmy nie biegną naraz (`Cache::lock`);
 * - ⚠️ znalezione konto przypina się samo tylko przy zgodnym NIP i e-mailu i gdy nie należy do żadnej firmy (R17) —
 *   NIP jest jawny, więc sam NIP oddałby cudzą weryfikację;
 * - ⚠️ łowiska wycofuje tylko stan ODCZYTANY od operatora — błąd i nieznana wartość niczego nie zmieniają.
 */
final class CompanyPaymentAccounts
{
    private const LOCK_SECONDS = 120;

    public const FIRST_REMINDER_DAYS = 3;

    public const SECOND_REMINDER_DAYS = 7;

    public function __construct(
        private readonly TpayAccounts $api,
        private readonly CompanyAccountMails $mails,
    ) {}

    /** Nowa firma: zapamiętuje osobę kontaktową i zgłasza firmę po zatwierdzeniu zapisu. */
    public function register(Company $company, User $contact): void
    {
        if (! CompanyVerification::active()) {
            return;
        }

        $this->open($company, $contact, $contact->email);
        DB::afterCommit(fn () => $this->submitQuietly($company));
    }

    /**
     * Zgłasza firmę bez konta u operatora. Nigdy nie rzuca z powodu operatora — wynik niesie stan konta.
     */
    public function submit(Company $company): void
    {
        if (! CompanyVerification::active()) {
            return;
        }

        Cache::lock("company-payment-account:{$company->getKey()}", self::LOCK_SECONDS)->get(function () use ($company): void {
            $company = Company::query()->with('organization.owners')->find($company->getKey());
            $account = $company?->paymentAccount()->first();

            if ($company === null || $account?->provider_reference !== null) {
                return;
            }

            $contact = $this->contact($company, $account);

            if ($contact !== null && CompanyVerification::problem($company, $contact) === null) {
                $this->send($company, $contact, $account ?? $this->open($company, $contact, $contact->email));
            }
        });
    }

    private function send(Company $company, User $contact, CompanyPaymentAccount $account): void
    {
        // Adres zapamiętany przy zgłoszeniu rozpoznaje potem konto o nieznanym wyniku — po próbie się nie zmienia.
        if ($account->attempted_at === null) {
            $account->email = $contact->email;
        }

        $account->fill(['tax_id' => $company->tin, 'contact_user_id' => $contact->getKey()])->save();

        try {
            $found = $this->api->withTaxId((string) $account->tax_id);
            $reference = $found === [] ? $this->createAccount($company, $contact, $account) : $this->ownAccount($found, $account);
        } catch (MerchantApiException $exception) {
            $this->fail($account, $exception->refused ? CompanyAccountProblem::OperatorRefused : CompanyAccountProblem::OperatorUnavailable, $exception);

            return;
        }

        if ($reference === null) {
            $this->fail($account, CompanyAccountProblem::AccountExists);

            return;
        }

        $this->markSubmitted($account, $reference);
        $this->mails->submitted($account, $contact);
    }

    /**
     * Odczytuje stan konta od operatora. Zwraca `false`, gdy operator zwrócił nieznaną wartość.
     *
     * @throws MerchantApiException
     */
    public function refresh(CompanyPaymentAccount $account): bool
    {
        if ($account->provider_reference === null || ! CompanyVerification::active()) {
            return false;
        }

        $reported = $this->api->status($account->provider_reference);
        $change = $this->apply($account, $reported);

        if ($reported === null) {
            report(new RuntimeException("Tpay accounts API: unknown verification status of company payment account {$account->getKey()}."));
        }

        if ($change !== null) {
            $current = $account->refresh();
            $contact = $this->contact($current->company, $current);

            match ($change) {
                CompanyAccountStatus::Verified => $this->mails->ready($current, $contact),
                CompanyAccountStatus::Withdrawn => $this->mails->withdrawn($current, $contact),
                default => null,
            };
        }

        return $reported !== null;
    }

    /**
     * Przypina istniejące konto operatora (R8, tylko administrator). Zwraca komunikat odmowy albo `null`.
     *
     * @throws MerchantApiException
     */
    public function attach(Company $company, string $reference): ?string
    {
        $merchant = $this->api->find(trim($reference));

        if ($merchant === null || $merchant->taxId === null || $merchant->taxId !== $company->tin) {
            return __('Tpay has no account with this identifier and the TIN of the company.');
        }

        $refusal = WriteTransaction::run(function () use ($company, $merchant): ?string {
            $company = Company::query()->lockForUpdate()->findOrFail($company->getKey());
            $current = $company->paymentAccount()->first();

            if ($current?->status === CompanyAccountStatus::Verified || $this->isAttached($merchant->id)) {
                return __('This account is already attached, or the company is already confirmed.');
            }

            // Konto, które było u operatora, zostaje w historii — przypięcie zakłada kolejny wiersz.
            $contact = $this->contact($company, $current);
            $account = $current === null || $current->provider_reference !== null
                ? $this->open($company, $contact, $merchant->email ?? $contact?->email)
                : $current;
            $account->fill(['tax_id' => $company->tin, 'email' => $merchant->email ?? $account->email]);
            $this->markSubmitted($account, $merchant->id);

            return null;
        });

        if ($refusal === null) {
            $this->refresh($company->paymentAccount()->firstOrFail());
        }

        return $refusal;
    }

    /**
     * NIP zgłoszonej firmy się zmienił (`Company::updated`, robi to administrator — R10): weryfikacja dotyczyła starego
     * numeru, więc zaczyna się od nowa, a łowiska znikają z portalu. Powrót do numeru zgłoszonego wcześniej przywraca
     * tamto konto, zamiast zakładać drugie.
     */
    public function taxIdChanged(Company $company): void
    {
        $withdrawn = WriteTransaction::run(function () use ($company): ?int {
            Company::query()->lockForUpdate()->find($company->getKey());
            $current = $company->paymentAccount()->first();

            if ($current === null || ! $current->isSubmitted()) {
                return null;
            }

            $earlier = $company->paymentAccounts()
                ->where('tax_id', $company->tin)
                ->whereNotNull('provider_reference')
                ->orderByDesc('sequence')
                ->first();

            if ($earlier === null) {
                $this->open($company, $this->contact($company, $current), $current->email);
            } else {
                $earlier->sequence = $current->sequence + 1;
                $this->markSubmitted($earlier, (string) $earlier->provider_reference);
            }

            return $this->withdrawFisheries($company);
        });

        if ($withdrawn === null) {
            return;
        }

        DB::afterCommit(function () use ($company, $withdrawn): void {
            $account = $company->paymentAccount()->firstOrFail();

            if ($withdrawn > 0) {
                $this->mails->taxIdChanged($account, $this->contact($company, $account));
            }

            if ($account->provider_reference === null) {
                $this->submitQuietly($company);

                return;
            }

            try {
                $this->refresh($account);
            } catch (MerchantApiException $exception) {
                report($exception);
            }
        });
    }

    /** Przypomnienia o niedokończonej weryfikacji (R11) — każde raz; po przerwie w pracy komendy wychodzi tylko późniejsze. */
    public function remind(CompanyPaymentAccount $account): void
    {
        $days = $account->submitted_at?->diffInDays(now()) ?? 0;

        if ($account->status !== CompanyAccountStatus::InVerification || $days < self::FIRST_REMINDER_DAYS) {
            return;
        }

        $second = $days >= self::SECOND_REMINDER_DAYS;
        $column = $second ? 'second_reminder_at' : 'first_reminder_at';

        // Warunkowy zapis rozstrzyga, który z równoległych przebiegów wysyła.
        if (CompanyPaymentAccount::query()->whereKey($account->getKey())->whereNull($column)->update([$column => now()->utc()->format('Y-m-d H:i:s')]) === 1) {
            $this->mails->reminder($account, $this->contact($account->company, $account), $second);
        }
    }

    /** Osoba kontaktowa: konto, które dodało firmę, dopóki należy do jej organizacji; inaczej właściciel organizacji. */
    public function contact(Company $company, ?CompanyPaymentAccount $account): ?User
    {
        $user = $account?->contactUser;

        return $user !== null && $user->belongsToOrganization($company->organization_id)
            ? $user
            : $company->organization?->owner();
    }

    private function submitQuietly(Company $company): void
    {
        // Firma jest już zapisana — awaria zgłoszenia nie może wyglądać jak nieudany zapis; ponowi je komenda.
        rescue(fn () => $this->submit($company));
    }

    private function open(Company $company, ?User $contact, ?string $email): CompanyPaymentAccount
    {
        return $company->paymentAccounts()->create([
            'sequence' => (int) $company->paymentAccounts()->max('sequence') + 1,
            'driver' => TpayAccounts::DRIVER,
            'status' => CompanyAccountStatus::NotSubmitted,
            'tax_id' => $company->tin,
            'email' => $email,
            'contact_user_id' => $contact?->getKey(),
        ]);
    }

    /**
     * Konto z listy, które wolno przypiąć bez administratora (R17); `null` — żadnego nie wolno.
     *
     * @param  list<MerchantAccount>  $found
     */
    private function ownAccount(array $found, CompanyPaymentAccount $account): ?string
    {
        foreach ($found as $merchant) {
            if ($merchant->email !== null
                && mb_strtolower($merchant->email) === mb_strtolower((string) $account->email)
                && ! $this->isAttached($merchant->id)) {
                return $merchant->id;
            }
        }

        return null;
    }

    /**
     * @throws MerchantApiException
     */
    private function createAccount(Company $company, User $contact, CompanyPaymentAccount $account): string
    {
        $account->forceFill(['attempted_at' => now()])->save();

        try {
            return $this->api->create($company, $contact, (string) $account->email);
        } catch (MerchantApiException $exception) {
            if ($exception->refused) {
                // Odmowa = konto na pewno nie powstało, więc właściciel może poprawić NIP.
                $account->forceFill(['attempted_at' => null])->save();
            }

            throw $exception;
        }
    }

    private function isAttached(string $reference): bool
    {
        return CompanyPaymentAccount::query()
            ->where('driver', TpayAccounts::DRIVER)
            ->where('provider_reference', $reference)
            ->exists();
    }

    private function markSubmitted(CompanyPaymentAccount $account, string $reference): void
    {
        $account->fill([
            'provider_reference' => $reference,
            'status' => CompanyAccountStatus::InVerification,
            'failure_reason' => null,
            'submitted_at' => now(),
            'verified_at' => null,
            'withdrawn_at' => null,
        ])->forceFill([
            'attempted_at' => $account->attempted_at ?? now(),
            'first_reminder_at' => null,
            'second_reminder_at' => null,
        ])->save();
    }

    private function fail(CompanyPaymentAccount $account, CompanyAccountProblem $problem, ?MerchantApiException $exception = null): void
    {
        // Zgłoszenie błędu raz na przyczynę, nie co godzinę.
        if ($exception !== null && $account->failure_reason !== $problem) {
            report($exception);
        }

        $account->fill(['status' => CompanyAccountStatus::SubmissionFailed, 'failure_reason' => $problem])->save();
    }

    /** Zapisuje odczytany stan; zwraca nowy stan tylko wtedy, gdy ten zapis go zmienił. */
    private function apply(CompanyPaymentAccount $account, ?CompanyAccountStatus $reported): ?CompanyAccountStatus
    {
        return WriteTransaction::run(function () use ($account, $reported): ?CompanyAccountStatus {
            $company = Company::query()->lockForUpdate()->findOrFail($account->company_id);
            $current = $company->paymentAccount()->firstOrFail();

            // Między pytaniem a zapisem administrator zmienił NIP — odpowiedź dotyczy konta z historii.
            if ($current->getKey() !== $account->getKey()) {
                return null;
            }

            $current->forceFill(['last_checked_at' => now()]);
            $target = match (true) {
                $reported === null, $reported === CompanyAccountStatus::Verified => $reported,
                in_array($current->status, [CompanyAccountStatus::Verified, CompanyAccountStatus::Withdrawn], true) => CompanyAccountStatus::Withdrawn,
                default => $reported,
            };

            if ($target === null || $target === $current->status) {
                $current->save();

                return null;
            }

            $current->status = $target;

            if ($target === CompanyAccountStatus::Verified) {
                $current->fill(['verified_at' => now(), 'withdrawn_at' => null]);
            }

            if ($target === CompanyAccountStatus::Withdrawn) {
                $current->withdrawn_at = now();
                $this->withdrawFisheries($company);
            }

            $current->save();

            return $target;
        });
    }

    /** Wycofuje z portalu łowiska firmy, także usunięte miękko — każde przez model, żeby trafiło do dziennika. */
    private function withdrawFisheries(Company $company): int
    {
        return $company->fisheries()->withTrashed()->whereNotNull('published_at')->get()
            ->each(fn (Fishery $fishery) => $fishery->update(['published_at' => null]))
            ->count();
    }
}
