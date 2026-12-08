<?php

namespace App\Enums;

/**
 * Rodzaj wpisu w dzienniku zdarzeń płatności (`payment_events`, zadanie 075, ADR-037).
 */
enum PaymentEventKind: string
{
    /** Aplikacja rozpoczęła płatność u operatora (wysłane żądanie, otrzymany adres przekierowania). */
    case Started = 'started';

    /** Powiadomienie od operatora — w wersji demonstracyjnej wywołane przez atrapę. */
    case Notification = 'notification';

    public function label(): string
    {
        return match ($this) {
            self::Started => __('Payment started'),
            self::Notification => __('Notification from the payment operator'),
        };
    }
}
