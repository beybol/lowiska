<?php

namespace App\Mail;

/**
 * Wspólna podstawa wiadomości o koncie firmy w Tpay (zadanie 089): akapity i jeden przycisk na wspólnych widokach.
 * Wiadomość OD portalu — bez `fishery` w layoucie (`integracje.md` §2).
 */
abstract class CompanyAccountMail extends PortalMailable
{
    public function __construct(
        public readonly string $companyName,
        public readonly string $panelUrl,
        ?string $mailLocale = null,
    ) {
        parent::__construct(null, $mailLocale);
    }

    /** @return list<string> */
    abstract protected function paragraphs(): array;

    protected function buttonLabel(): string
    {
        return __('Open the company');
    }

    protected function htmlView(): string
    {
        return 'emails.company-account';
    }

    protected function textView(): string
    {
        return 'emails.company-account-text';
    }

    protected function reason(): string
    {
        return __('You are receiving this message because you manage this company on Fisherya.');
    }

    protected function viewData(): array
    {
        return ['paragraphs' => $this->paragraphs(), 'buttonLabel' => $this->buttonLabel(), 'panelUrl' => $this->panelUrl];
    }
}
