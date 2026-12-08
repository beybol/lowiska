<?php

namespace App\Mail;

use App\Models\FisheryAngler;

/**
 * Do ŁOWISKA (zadanie 067, R12, R82): właściciel adresu wybrał w koncie „To nie moje" przy rekordach łowiska —
 * prośba o sprawdzenie adresu. Świadomie ujawnia łowisku, że pod adresem jest konto w portalu (odstępstwo od ADR-024
 * pkt 3, aktualizacja 2026-12-08). Wiadomość OD portalu, nie od łowiska — bez `fishery` w layoucie (bez stopki
 * „kontakt do łowiska"); nazwa łowiska jest w treści.
 */
class AnglerLinkRejectedMail extends PortalMailable
{
    public function __construct(
        public readonly FisheryAngler $angler,
        public readonly string $panelUrl,
        ?string $mailLocale = null,
    ) {
        parent::__construct(null, $mailLocale);
    }

    public static function key(): string
    {
        return 'angler-link-rejected';
    }

    protected function subjectLine(): string
    {
        return __('An angler does not recognise records at :fishery', ['fishery' => $this->angler->fishery->name ?? '']);
    }

    protected function htmlView(): string
    {
        return 'emails.angler-link-rejected';
    }

    protected function textView(): string
    {
        return 'emails.angler-link-rejected-text';
    }

    protected function reason(): string
    {
        return __('You are receiving this message because this address is the contact address of the fishery on Fisherya.');
    }

    protected function viewData(): array
    {
        return [
            'fisheryName' => $this->angler->fishery->name ?? '',
            'details' => [
                __('Name and surname') => $this->angler->given_name,
                __('Email') => $this->angler->given_email,
                __('Phone') => $this->angler->given_phone,
            ],
        ];
    }
}
