<?php

namespace App\Enums;

/**
 * Wynik zamknięcia nieopłaconej płatności u operatora (`PaymentDriver::cancel()`, zadanie 088, ADR-037).
 */
enum PaymentCancellation: string
{
    /** Płatności nie da się już opłacić. */
    case Cancelled = 'cancelled';

    /** Klient zdążył zapłacić. ⚠️ Nie opłaca zamówienia — robi to wyłącznie powiadomienie operatora. */
    case AlreadyPaid = 'already_paid';

    /** Operator nie odpowiedział albo odpowiedział niejednoznacznie — stan nieznany, ponów później. */
    case Retry = 'retry';
}
