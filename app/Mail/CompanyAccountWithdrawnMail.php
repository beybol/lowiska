<?php

namespace App\Mail;

/** Do łowiska: łowiska firmy zniknęły z portalu — Tpay cofnął weryfikację albo zmienił się NIP (zadanie 089). */
class CompanyAccountWithdrawnMail extends CompanyAccountMail
{
    public function __construct(
        string $companyName,
        string $panelUrl,
        ?string $mailLocale = null,
        public readonly bool $taxIdChanged = false,
    ) {
        parent::__construct($companyName, $panelUrl, $mailLocale);
    }

    public static function key(): string
    {
        return 'company-account-withdrawn';
    }

    protected function subjectLine(): string
    {
        return __('Online sales of :company are stopped', ['company' => $this->companyName]);
    }

    protected function paragraphs(): array
    {
        return [
            $this->taxIdChanged
                ? __('The TIN of :company was changed, so Tpay has to confirm the company again.', ['company' => $this->companyName])
                : __('Tpay withdrew the confirmation of :company. Contact Tpay to find out why.', ['company' => $this->companyName]),
            __('Until the company is confirmed, its fisheries are not visible in the portal and do not sell online.'),
            __('Existing reservations and permits stay valid, and anglers still see them in their accounts.'),
            __('Once Tpay confirms the company, publish the fisheries again.'),
        ];
    }
}
