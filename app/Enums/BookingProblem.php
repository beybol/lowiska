<?php

namespace App\Enums;

/**
 * Powód odmowy zapisu rezerwacji, który NIE jest odmową sprzedaży doby albo pobytu.
 *
 * ⚠️ Odmowy sprzedaży (sezon, blokada, zajętość, brak ceny) niesie `SaleUnavailabilityReason` —
 * enum jest jeden dla całej sprzedaży (`dostepnosc.md` §2). Tutaj trafia wyłącznie to, co dotyczy
 * SKŁADU rezerwacji albo braków w żądaniu operatora: pojemność (ADR-025 pkt 8), usługi z limitem
 * (pkt 7) i brakujący powód wyjątku.
 */
enum BookingProblem: string
{
    case CapacityExceeded = 'capacity_exceeded';

    case ServiceUnavailable = 'service_unavailable';

    case ServiceLimitExceeded = 'service_limit_exceeded';

    /** Wyjątek od reguł sprzedaży bez powodu — albo w kanale, który wyjątków nie dopuszcza. */
    case ExceptionReasonRequired = 'exception_reason_required';

    /** Cena uzgodniona bez powodu — albo w kanale, który jej nie dopuszcza. */
    case AgreedPriceReasonRequired = 'agreed_price_reason_required';

    /** Usługa niedostępna (nieoferowana, brak cechy) bez powodu wyjątku — albo w kanale bez wyjątków (047). */
    case ServiceExceptionReasonRequired = 'service_exception_reason_required';

    /** Adres e-mail ma już inna relacja wędkarza w tym łowisku (`unique(fishery_id, given_email_normalized)`). */
    case EmailTaken = 'email_taken';

    /** Rezerwacja nie jest aktywna, więc nie da się jej zmienić. */
    case NotActive = 'not_active';

    /** Rezerwacja z zakupu online — status płatności ustawia płatność, operator go nie zmienia (075 R64). */
    case PaidOnline = 'paid_online';

    /** Rezygnacja wędkarza z rezerwacji opłaconej online — zablokowana w wersji demonstracyjnej (076 R142). */
    case OnlineResignation = 'online_resignation';

    /**
     * Anulacja albo zmiana warunków (termin, stanowisko, obsada, usługi, cena) rezerwacji opłaconej online — zablokowane
     * w wersji demonstracyjnej, bo zmieniłyby kwotę już zapłaconą (078 R72, R73, R150). Uwagi zmienia `updateContact()`.
     */
    case OnlinePurchaseLocked = 'online_purchase_locked';

    public function label(): string
    {
        return match ($this) {
            self::CapacityExceeded => __('The position does not take that many people'),
            self::ServiceUnavailable => __('This service is not available at the position on those nights'),
            self::ServiceLimitExceeded => __('Not enough units of this service are left on those nights'),
            self::ExceptionReasonRequired => __('Give a reason to book against the sale rules'),
            self::AgreedPriceReasonRequired => __('Give a reason for the agreed price'),
            self::ServiceExceptionReasonRequired => __('Give a reason to add a service that is not available'),
            self::EmailTaken => __('Another angler of this fishery already uses this email address'),
            self::NotActive => __('The reservation is no longer active'),
            self::PaidOnline => __('This reservation was paid online — its payment status is set by the payment'),
            self::OnlineResignation => __('The reservation was paid online. To cancel it, contact the fishery.'),
            self::OnlinePurchaseLocked => __('This reservation was paid online — it can not be cancelled and its terms can not be changed yet. Only the internal note can be edited.'),
        };
    }
}
