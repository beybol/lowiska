<?php

namespace App\Enums;

/**
 * Rodzaj pozycji zamówienia (zadanie 074). Zamówienie ma najwyżej jedną rezerwację i dowolną liczbę pozwoleń
 * (073 R43); każdy rodzaj ma własnego realizatora (`OrderItemFulfillers`).
 */
enum OrderItemKind: string
{
    case Reservation = 'reservation';

    case Permit = 'permit';

    public function label(): string
    {
        return match ($this) {
            self::Reservation => __('reservation'),
            self::Permit => __('permit'),
        };
    }
}
