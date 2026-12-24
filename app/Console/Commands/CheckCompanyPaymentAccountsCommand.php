<?php

namespace App\Console\Commands;

use App\Enums\CompanyAccountProblem;
use App\Models\Company;
use App\Services\Payments\Accounts\CompanyAccountReminders;
use App\Services\Payments\Accounts\CompanyPaymentAccounts;
use App\Services\Payments\Accounts\CompanyVerification;
use App\Services\Payments\Accounts\MerchantApiException;
use App\Services\Payments\Accounts\TpayAccounts;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use Throwable;

/**
 * `companies:check-payment-accounts` — co godzinę (zadanie 089): zgłasza do Tpay firmy bez konta (nieudane zgłoszenia
 * i firmy sprzed włączenia weryfikacji), odczytuje stan zgłoszonych kont — także zweryfikowanych, bo Tpay może
 * weryfikację cofnąć — i wysyła przypomnienia.
 *
 * Idempotentna i bezpieczna przy nakładających się przebiegach (`CompanyPaymentAccounts`). Brak łączności na
 * początku albo kilka pytań z rzędu bez odpowiedzi kończą przebieg; kłopot z jednym kontem nie zatrzymuje pozostałych.
 */
class CheckCompanyPaymentAccountsCommand extends Command
{
    /** Pojedynczy błąd może dotyczyć jednego konta; tyle z rzędu to awaria, a każdy kosztuje pełny limit czasu. */
    private const MAX_OUTAGES_IN_A_ROW = 3;

    protected $signature = 'companies:check-payment-accounts';

    protected $description = 'Send companies to Tpay, read the state of their merchant accounts and send reminders';

    public function handle(CompanyPaymentAccounts $accounts, CompanyAccountReminders $reminders, TpayAccounts $api): int
    {
        if (! CompanyVerification::active()) {
            $this->info('Tpay accounts API is not configured — nothing to do.');

            return self::SUCCESS;
        }

        try {
            $api->authorize();
        } catch (MerchantApiException $exception) {
            report($exception);
            $this->warn('Tpay accounts API is not available.');

            return self::SUCCESS;
        }

        $outages = 0;

        foreach ($this->companies() as $company) {
            $outages = match ($this->process($company, $accounts, $reminders)) {
                true => $outages + 1,
                false => 0,
                null => $outages,
            };

            if ($outages >= self::MAX_OUTAGES_IN_A_ROW) {
                $this->warn('Tpay accounts API stopped answering.');

                break;
            }
        }

        return self::SUCCESS;
    }

    /**
     * Firmy w losowej kolejności: gdy przebieg się przerwie, w następnym zacznie się od innych, więc kilka kont
     * z trwałym błędem nie odcina pozostałych.
     *
     * @return LazyCollection<int, Company>
     */
    private function companies(): LazyCollection
    {
        return Company::query()->pluck('id')->shuffle()->chunk(100)->lazy()
            ->flatMap(function (Collection $ids): Collection {
                $companies = Company::query()->with('paymentAccount.contactUser')->findMany($ids)->keyBy('id');

                // Baza zwraca wiersze po `id`, nie w kolejności listy — losową trzeba odtworzyć.
                return $ids->map(fn (int $id): ?Company => $companies->get($id))->filter()->values();
            });
    }

    /** `true` — operator nie odpowiedział, `false` — odpowiedział, `null` — nie było o co pytać. */
    private function process(Company $company, CompanyPaymentAccounts $accounts, CompanyAccountReminders $reminders): ?bool
    {
        $account = $company->paymentAccount;

        try {
            if ($account?->provider_reference === null) {
                // Konto z tym NIP już istnieje — rozstrzyga administrator, nie kolejna próba.
                return $account?->failure_reason === CompanyAccountProblem::AccountExists ? null : $accounts->submit($company);
            }

            $accounts->refresh($account);
            // Przypomnienie dopiero po odczycie — konto potwierdzone przed chwilą go nie dostaje.
            $reminders->remind($account->refresh());

            return false;
        } catch (Throwable $exception) {
            report($exception);

            return $exception instanceof MerchantApiException ? $exception->isOutage() : null;
        }
    }
}
