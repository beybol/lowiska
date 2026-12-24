<?php

namespace App\Mail;

/** Do łowiska: Tpay potwierdził firmę, można sprzedawać (zadanie 089). Łowisko nie publikuje się samo — mail to mówi. */
class CompanyAccountReadyMail extends CompanyAccountMail
{
    public static function key(): string
    {
        return 'company-account-ready';
    }

    protected function subjectLine(): string
    {
        return __('Payments for :company are ready', ['company' => $this->companyName]);
    }

    protected function paragraphs(): array
    {
        return [
            __('Tpay confirmed :company. You can start selling online.', ['company' => $this->companyName]),
            __('Fisheries that are not in the portal have to be published by you: open the fishery and choose “Publish”.'),
        ];
    }

    protected function buttonLabel(): string
    {
        return __('Open my fisheries');
    }
}
