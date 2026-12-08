<?php

namespace App\Enums;

/**
 * Stan zamówienia wędkarza (zadanie 074, R115). Zamówienie powstaje razem z blokadą zasobów, od razu jako
 * `AwaitingPayment` — stanu „otwarte" nie ma.
 *
 * Blokadę (sloty, egzemplarze usług, miejsce w limicie pozwolenia) trzyma wyłącznie zamówienie oczekujące
 * z terminem `hold_expires_at` w przyszłości. ⚠️ O wygaśnięciu rozstrzyga CZAS, nie stan (R114): zamówienie po
 * terminie nie blokuje niczego także wtedy, gdy harmonogram nie zdążył zmienić stanu na `Expired`.
 */
enum OrderStatus: string
{
    case AwaitingPayment = 'awaiting_payment';

    /** Opłacone i zrealizowane w całości („wszystko albo nic"). */
    case Paid = 'paid';

    /** Minął termin blokady bez płatności. */
    case Expired = 'expired';

    /** „Zmień wybór" albo nowe zamówienie tego samego konta (R113) — blokada zwolniona od razu. */
    case Abandoned = 'abandoned';

    /** Opłacone, ale niezrealizowane: spóźniona płatność i konflikt albo odmowa przy realizacji (R117, R118). */
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::AwaitingPayment => __('Awaiting payment'),
            self::Paid => __('Paid'),
            self::Expired => __('Expired'),
            self::Abandoned => __('Abandoned'),
            self::Failed => __('Failed'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::AwaitingPayment => 'warning',
            self::Paid => 'success',
            self::Failed => 'danger',
            self::Expired, self::Abandoned => 'gray',
        };
    }

    /** Stany końcowe — zamówienie nie zmieni się już samo ani przez płatność. */
    public function isFinal(): bool
    {
        return $this === self::Paid || $this === self::Failed;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $status) {
            $options[$status->value] = $status->label();
        }

        return $options;
    }
}
