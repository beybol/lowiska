<?php

namespace App\Services\Permits;

use App\Mail\PortalMailable;
use App\Models\PermitPurchase;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Wysyłka wiadomości o pozwoleniu do wędkarza (zadanie 062) — ta sama reguła co `ReservationMailer`:
 * wiadomość idzie PO zatwierdzeniu zapisu, a brak adresu albo błąd wysyłki oznacza pozwolenie „do kontaktu"
 * (wspólna lista z rezerwacjami, R5). Błąd wysyłki niczego nie cofa.
 */
final class PermitMailer
{
    public function __construct(private readonly PermitSale $sale = new PermitSale) {}

    /**
     * @return bool czy wiadomość wyszła; `false` = pozwolenie oznaczone „do kontaktu"
     */
    public function deliver(PermitPurchase $purchase, PortalMailable $mail): bool
    {
        $email = $purchase->angler?->effectiveEmail();

        if (blank($email)) {
            $this->sale->markNeedsContact($purchase);

            return false;
        }

        try {
            Mail::to($email)->send($mail);
        } catch (Throwable $exception) {
            report($exception);
            $this->sale->markNeedsContact($purchase);

            return false;
        }

        return true;
    }
}
