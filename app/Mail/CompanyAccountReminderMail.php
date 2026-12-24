<?php

namespace App\Mail;

/** Do łowiska: weryfikacja w Tpay nadal niedokończona — po 3 i po 7 dniach (zadanie 089, R11). */
class CompanyAccountReminderMail extends CompanyAccountMail
{
    public static function key(): string
    {
        return 'company-account-reminder';
    }

    protected function subjectLine(): string
    {
        return __('The registration of :company in Tpay is not finished', ['company' => $this->companyName]);
    }

    protected function paragraphs(): array
    {
        return [
            __('Tpay has not confirmed :company yet, so its fisheries can not be published.', ['company' => $this->companyName]),
            __('Look for a message from Tpay, also in the spam folder, and complete the registration there. If you need help, write to us.'),
        ];
    }
}
