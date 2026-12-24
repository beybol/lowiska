<?php

namespace App\Services\Payments\Accounts;

use App\Enums\CompanyAccountStatus;
use App\Models\CompanyPaymentAccount;

/** Przypomnienia o weryfikacji firmy niedokończonej u operatora (zadanie 089, R11). Stanu konta nie zmieniają. */
final class CompanyAccountReminders
{
    public const FIRST_REMINDER_DAYS = 3;

    public const SECOND_REMINDER_DAYS = 7;

    public function __construct(private readonly CompanyAccountMails $mails) {}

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
            $this->mails->reminder($account, CompanyVerification::contact($account->company, $account), $second);
        }
    }
}
