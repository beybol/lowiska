<?php

namespace App\Mail;

use App\Models\PermitPurchase;

/**
 * Pozwolenie wpisane przez łowisko, które czeka na potwierdzenie (zadanie 062): szczegóły, „Potwierdź" (strona
 * wspólna z rezerwacjami — token relacji wędkarza) oraz „Zrezygnuj / to nie ja" (token pozwolenia). Rezygnacja
 * jest możliwa wyłącznie przed rozpoczęciem ważności — później przycisk prowadzi tylko do „To nie ja".
 */
class PermitRequestMail extends PortalMailable
{
    public function __construct(
        public readonly PermitPurchase $purchase,
        public readonly string $confirmUrl,
        public readonly string $manageUrl,
        ?string $mailLocale = null,
    ) {
        parent::__construct($purchase->fishery, $mailLocale);
    }

    public static function key(): string
    {
        return 'permit-request';
    }

    protected function subjectLine(): string
    {
        return __('Please confirm your fishing permit');
    }

    protected function htmlView(): string
    {
        return 'emails.permit-request';
    }

    protected function textView(): string
    {
        return 'emails.permit-request-text';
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
