<?php

namespace App\Enums;

/**
 * Stan konta sprzedawcy firmy u operatora płatności (zadanie 089, ADR-041).
 *
 * ⚠️ Zmienia go WYŁĄCZNIE `CompanyPaymentAccounts` — nigdy formularz ani panel. Firma jest zweryfikowana tylko
 * w stanie `Verified`; pyta się o to `CompanyVerification`, nie ten enum.
 */
enum CompanyAccountStatus: string
{
    case NotSubmitted = 'not_submitted';

    case SubmissionFailed = 'submission_failed';

    case InVerification = 'in_verification';

    case Verified = 'verified';

    case Rejected = 'rejected';

    /** Operator cofnął wcześniejszą weryfikację. */
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::NotSubmitted => __('Not sent to Tpay'),
            self::SubmissionFailed => __('Sending to Tpay failed'),
            self::InVerification => __('Being verified by Tpay'),
            self::Verified => __('Confirmed by Tpay'),
            self::Rejected => __('Rejected by Tpay'),
            self::Withdrawn => __('Confirmation withdrawn by Tpay'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::NotSubmitted => 'gray',
            self::InVerification => 'warning',
            self::Verified => 'success',
            self::SubmissionFailed, self::Rejected, self::Withdrawn => 'danger',
        };
    }
}
