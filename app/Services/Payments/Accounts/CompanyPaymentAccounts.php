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
 * przypięcie, zmiana NIP i wycofanie łowisk po cofnięciu weryfikacji.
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
     *
     * @return bool|null `true` — operator nie odpowiedział (`MerchantApiException::isOutage()`), `false` — odpowiedział,
     *                   `null` — nie było o co pytać albo tę firmę właśnie zgłasza kto inny
     */
    public function submit(Company $company): ?bool
    {
        if (! CompanyVerification::active()) {
            return null;
        }

        $lock = Cache::lock("company-payment-account:{$company->getKey()}", self::LOCK_SECONDS);

        // Bez `get($callback)`: zajęta blokada dałaby `false`, czyli „operator odpowiedział".
        if (! $lock->get()) {
            return null;
        }

        try {
            return $this->submitLocked($company);
        } finally {
            $lock->release();
        }
    }

    private function submitLocked(Company $company): ?bool
    {
        $company = Company::query()->with('organization.owners')->find($company->getKey());
        $account = $company?->paymentAccount()->first();

        if ($company === null || $account?->provider_reference !== null) {
            return null;
        }

        $contact = CompanyVerification::contact($company, $account);

        if ($contact === null || CompanyVerification::problem($company, $contact) !== null) {
            return null;
        }

        $account = $this->prepare($company, $contact);

        return $account === null ? null : $this->send($company, $contact, $account);
    }

    /** Wiersz konta z NIP, który zaraz pójdzie do operatora; `null` — firma zmieniła się od odczytu, rozstrzygnie kolejna próba. */
    private function prepare(Company $company, User $contact): ?CompanyPaymentAccount
    {
        return WriteTransaction::run(function () use ($company, $contact): ?CompanyPaymentAccount {
            if (Company::query()->lockForUpdate()->find($company->getKey())?->tin !== $company->tin) {
                return null;
            }

            $account = $company->paymentAccount()->first() ?? $this->open($company, $contact, $contact->email);

            // Administrator przypiął konto w międzyczasie.
            if ($account->provider_reference !== null) {
                return null;
            }

            // Adres zapamiętany przy zgłoszeniu rozpoznaje potem konto o nieznanym wyniku — po próbie się nie zmienia.
            if ($account->attempted_at === null) {
                $account->email = $contact->email;
            }

            $account->fill(['tax_id' => $company->tin, 'contact_user_id' => $contact->getKey()])->save();

            return $account;
        });
    }

    /** Pytania do operatora i zapis wyniku. Zwraca to samo co `submit()`. */
    private function send(Company $company, User $contact, CompanyPaymentAccount $account): bool
    {
        $attemptedBefore = $account->attempted_at;

        try {
            $found = $this->api->withTaxId((string) $account->tax_id);

            // Ślad próby PRZED pytaniem: od tej chwili konto może powstać, więc NIP i firma są zablokowane.
            if ($found === [] && ! $this->record($account, fn () => $account->forceFill(['attempted_at' => now()])->save())) {
                return false;
            }

            $reference = $found === []
                ? $this->api->create($company, $contact, (string) $account->email)
                : $this->ownAccount($found, $account);
        } catch (MerchantApiException $exception) {
            $this->record($account, function () use ($account, $exception, $attemptedBefore): void {
                // Odmowa = TA próba konta nie założyła. ⚠️ Ślad wcześniejszej, o nieznanym wyniku, zostaje.
                if ($exception->refused) {
                    $account->forceFill(['attempted_at' => $attemptedBefore]);
                }

                $this->fail($account, $exception->refused ? CompanyAccountProblem::OperatorRefused : CompanyAccountProblem::OperatorUnavailable, $exception);
            });

            return $exception->isOutage();
        }

        $recorded = $this->record($account, fn () => $reference === null
            ? $this->fail($account, CompanyAccountProblem::AccountExists)
            : $this->markSubmitted($account, $reference));

        // Konto, które w trakcie zgłoszenia przeszło do historii (zmiana NIP), nie dostaje instrukcji.
        if ($recorded && $reference !== null && $company->paymentAccount()->first()?->is($account)) {
            $this->mails->submitted($account, $contact);
        }

        return false;
    }

    /**
     * Zapis wyniku pytania pod blokadą wiersza firmy. `false` — w trakcie pytania zmienił się NIP tego konta albo
     * administrator przypiął do niego istniejące, więc odpowiedź go nie dotyczy i niczego nie zapisujemy.
     *
     * @param  callable(): mixed  $change
     */
    private function record(CompanyPaymentAccount $account, callable $change): bool
    {
        return WriteTransaction::run(function () use ($account, $change): bool {
            Company::query()->lockForUpdate()->find($account->company_id);

            $stored = CompanyPaymentAccount::query()->find($account->getKey());

            if ($stored?->tax_id !== $account->tax_id || $stored?->provider_reference !== null) {
                return false;
            }

            $account->refresh();
            $change();

            return true;
        });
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
            $contact = CompanyVerification::contact($current->company, $current);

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
            return self::noSuchAccount();
        }

        $refusal = WriteTransaction::run(function () use ($company, $merchant): ?string {
            $company = Company::query()->lockForUpdate()->findOrFail($company->getKey());
            $current = $company->paymentAccount()->first();

            // NIP mógł się zmienić w trakcie pytania do operatora.
            if ($merchant->taxId !== $company->tin) {
                return self::noSuchAccount();
            }

            if ($current?->status === CompanyAccountStatus::Verified || $this->isAttached($merchant->id)) {
                return __('This account is already attached, or the company is already confirmed.');
            }

            // Konto, które było u operatora, zostaje w historii — przypięcie zakłada kolejny wiersz.
            $contact = CompanyVerification::contact($company, $current);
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
     * NIP firmy się zmienił (`Company::updated`). Zgłoszoną firmę zmienia tak tylko administrator (R10): weryfikacja
     * dotyczyła starego numeru, więc zaczyna się od nowa, a łowiska znikają z portalu. Powrót do numeru zgłoszonego
     * wcześniej przywraca tamto konto, zamiast zakładać drugie. Konto jeszcze niezgłoszone traci tylko powód odmowy —
     * dotyczył starego numeru — i zostaje zgłoszone ponownie.
     */
    public function taxIdChanged(Company $company): void
    {
        $withdrawn = WriteTransaction::run(function () use ($company): ?int {
            Company::query()->lockForUpdate()->find($company->getKey());
            $current = $company->paymentAccount()->first();

            if ($current === null) {
                return null;
            }

            $earlier = $company->paymentAccounts()
                ->where('tax_id', $company->tin)
                ->whereNotNull('provider_reference')
                ->orderByDesc('sequence')
                ->first();

            if ($earlier !== null) {
                $earlier->sequence = $current->sequence + 1;
                $this->markSubmitted($earlier, (string) $earlier->provider_reference);
            } elseif ($current->isSubmitted()) {
                $this->open($company, CompanyVerification::contact($company, $current), $current->email);
            } else {
                $current->fill(['tax_id' => $company->tin, 'status' => CompanyAccountStatus::NotSubmitted, 'failure_reason' => null])->save();
            }

            return $current->isSubmitted() ? $this->withdrawFisheries($company) : 0;
        });

        if ($withdrawn === null) {
            return;
        }

        DB::afterCommit(function () use ($company, $withdrawn): void {
            $account = $company->paymentAccount()->firstOrFail();

            if ($withdrawn > 0) {
                $this->mails->taxIdChanged($account, CompanyVerification::contact($company, $account));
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
        return collect($found)->first(fn (MerchantAccount $merchant): bool => $merchant->email !== null
            && mb_strtolower($merchant->email) === mb_strtolower((string) $account->email)
            && ! $this->isAttached($merchant->id))?->id;
    }

    private static function noSuchAccount(): string
    {
        return __('Tpay has no account with this identifier and the TIN of the company.');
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
