<?php

namespace App\Enums;

/**
 * Stan płatności zamówienia u operatora (zadanie 075, ADR-037) — byt `Payment`.
 *
 * ⚠️ To NIE jest `PaymentStatus` — tamten enum opisuje status płatności REZERWACJI widziany przez łowisko
 * („do zapłaty", „opłacona", „na miejscu", „zwrot"). Ten opisuje jedną próbę zapłaty za zamówienie.
 *
 * Wersja demonstracyjna przechodzi wyłącznie `Started` → `Paid` (R60). `Failed` i `Abandoned` ustawia powiadomienie
 * prawdziwego operatora (etap 6); `refunded` jest zarezerwowany na zwroty i dziś nie istnieje.
 */
enum PaymentState: string
{
    /** Płatność rozpoczęta — klient został (albo zaraz zostanie) przekierowany do operatora. */
    case Started = 'started';

    /** Operator potwierdził zapłatę powiadomieniem — jedyne źródło prawdy o opłaceniu. */
    case Paid = 'paid';

    /** Operator odrzucił płatność. */
    case Failed = 'failed';

    /** Klient nie dokończył płatności. */
    case Abandoned = 'abandoned';

    public function label(): string
    {
        return match ($this) {
            self::Started => __('Started'),
            self::Paid => __('Paid'),
            self::Failed => __('Rejected'),
            self::Abandoned => __('Payment abandoned'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Started => 'warning',
            self::Paid => 'success',
            self::Failed => 'danger',
            self::Abandoned => 'gray',
        };
    }

    /** Kolumna z chwilą wejścia w stan — `null` dla stanu początkowego. */
    public function timestampColumn(): ?string
    {
        return match ($this) {
            self::Started => null,
            self::Paid => 'paid_at',
            self::Failed, self::Abandoned => 'closed_at',
        };
    }
}
