<?php

namespace App\Mail;

/** Do administracji Fisherya: firma wymaga kontaktu — weryfikacja trwa ponad 7 dni albo została cofnięta (zadanie 089). */
class CompanyAccountAdminMail extends CompanyAccountMail
{
    public function __construct(
        string $companyName,
        string $panelUrl,
        ?string $mailLocale = null,
        public readonly bool $withdrawn = false,
        public readonly ?string $contactEmail = null,
    ) {
        parent::__construct($companyName, $panelUrl, $mailLocale);
    }

    public static function key(): string
    {
        return 'company-account-admin';
    }

    protected function subjectLine(): string
    {
        return $this->withdrawn
            ? __('Tpay withdrew the confirmation of :company', ['company' => $this->companyName])
            : __(':company has been waiting for Tpay for 7 days', ['company' => $this->companyName]);
    }

    protected function paragraphs(): array
    {
        return array_values(array_filter([
            $this->withdrawn
                ? __('The fisheries of the company were withdrawn from the portal and their online sales stopped.')
                : __('The company has not finished the registration in Tpay. Contact the fishery and offer help.'),
            $this->contactEmail === null ? null : __('Contact: :email', ['email' => $this->contactEmail]),
        ]));
    }

    protected function reason(): string
    {
        return __('You are receiving this message because this is the administration address of Fisherya.');
    }
}
