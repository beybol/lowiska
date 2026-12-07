<?php

namespace App\Mail;

use App\Models\PermitPurchase;

/**
 * Wiersze bloku „szczegóły pozwolenia" w mailach (zadanie 062) — jeden dom etykiet i formatu dla wariantu HTML
 * i tekstowego. Dane z ZAMROŻONYCH kolumn zakupu, nie z bieżącego rodzaju.
 */
final class PermitMailDetails
{
    /**
     * @return array<string, string|null>
     */
    public static function rows(PermitPurchase $purchase): array
    {
        return [
            __('Fishery') => $purchase->fishery?->name,
            __('Permit') => $purchase->permit_name,
            __('Permit number') => $purchase->number,
            __('Holder') => $purchase->holderName(),
            __('Season') => $purchase->seasonLabel(),
            __('Amount') => $purchase->totalCents() === null ? null : $purchase->totalLabel(),
        ];
    }
}
