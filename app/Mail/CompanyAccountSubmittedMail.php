<?php

namespace App\Mail;

/** Do łowiska: firma zgłoszona do Tpay — co dalej (zadanie 089). */
class CompanyAccountSubmittedMail extends CompanyAccountMail
{
    public static function key(): string
    {
        return 'company-account-submitted';
    }

    protected function subjectLine(): string
    {
        return __('Finish the registration of :company in Tpay', ['company' => $this->companyName]);
    }

    protected function paragraphs(): array
    {
        return [
            __('We sent the details of :company to Tpay, our payment partner.', ['company' => $this->companyName]),
            __('Tpay will contact you with a link to activate the account and confirm the company. Complete the registration there — Tpay may ask for documents.'),
            __('Meanwhile you can set up the fishery. You will be able to publish it once Tpay confirms the company — we will let you know.'),
        ];
    }
}
