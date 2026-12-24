<?php

namespace App\Console\Commands;

use App\Enums\CompanyAccountProblem;
use App\Models\Company;
use App\Models\CompanyPaymentAccount;
use App\Services\Payments\Accounts\CompanyPaymentAccounts;
use App\Services\Payments\Accounts\CompanyVerification;
use App\Services\Payments\Accounts\MerchantApiException;
use App\Services\Payments\Accounts\TpayAccounts;
use Illuminate\Console\Command;
use Throwable;

/**
 * `companies:check-payment-accounts` — co godzinę (zadanie 089): zgłasza do Tpay firmy bez konta (nieudane zgłoszenia
 * i firmy sprzed włączenia weryfikacji), odczytuje stan zgłoszonych kont — także zweryfikowanych, bo Tpay może
 * weryfikację cofnąć — i wysyła przypomnienia.
 *
 * Idempotentna i bezpieczna przy nakładających się przebiegach (`CompanyPaymentAccounts`). Brak łączności kończy
 * przebieg jednym zgłoszeniem błędu; kłopot z jednym kontem nie zatrzymuje pozostałych.
 */
class CheckCompanyPaymentAccountsCommand extends Command
{
    protected $signature = 'companies:check-payment-accounts';

    protected $description = 'Send companies to Tpay, read the state of their merchant accounts and send reminders';

    public function handle(CompanyPaymentAccounts $accounts, TpayAccounts $api): int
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

        $checked = 0;

        foreach (Company::query()->with('paymentAccount.contactUser')->lazyById(100) as $company) {
            try {
                $account = $company->paymentAccount;

                if ($account?->provider_reference === null) {
                    // Konto z tym NIP już istnieje — rozstrzyga administrator, nie kolejna próba.
                    if ($account?->failure_reason !== CompanyAccountProblem::AccountExists) {
                        $accounts->submit($company);
                    }

                    continue;
                }

                $this->check($accounts, $account);
                $checked++;
            } catch (Throwable $exception) {
                report($exception);

                if ($exception instanceof MerchantApiException && $exception->stopsRun()) {
                    $this->warn('Tpay accounts API stopped answering.');

                    break;
                }
            }
        }

        $this->info("Checked accounts: {$checked}.");

        return self::SUCCESS;
    }

    private function check(CompanyPaymentAccounts $accounts, CompanyPaymentAccount $account): void
    {
        $accounts->refresh($account);
        // Przypomnienie dopiero po odczycie — konto potwierdzone przed chwilą go nie dostaje.
        $accounts->remind($account->refresh());
    }
}
