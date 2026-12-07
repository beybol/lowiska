<?php

namespace App\Mail;

use App\Models\PermitPurchase;

/**
 * Powiadomienie o pozwoleniu wpisanym przez łowisko, które jest aktywne od razu (łowisko nie wymaga potwierdzenia,
 * zadanie 062): szczegóły i „Zrezygnuj / to nie ja" (token pozwolenia) — bez przycisku potwierdzenia.
 */
class PermitNoticeMail extends PortalMailable
{
    public function __construct(
        public readonly PermitPurchase $purchase,
        public readonly string $manageUrl,
        ?string $mailLocale = null,
    ) {
        parent::__construct($purchase->fishery, $mailLocale);
    }

    public static function key(): string
    {
        return 'permit-notice';
    }

    protected function subjectLine(): string
    {
        return __('Your fishing permit');
    }

    protected function htmlView(): string
    {
        return 'emails.permit-notice';
    }

    protected function textView(): string
    {
        return 'emails.permit-notice-text';
    }

    protected function reason(): string
    {
        return __('You are receiving this message because a fishing permit was entered for you at this fishery.');
    }

    protected function viewData(): array
    {
        return [
            'details' => PermitMailDetails::rows($this->purchase),
            'canResign' => $this->purchase->beforeValidity(),
        ];
    }
}
