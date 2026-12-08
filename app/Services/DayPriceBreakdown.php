<?php

namespace App\Services;

use App\Enums\DayHolderEffect;
use App\Enums\ReservationKind;

/**
 * Wycena DNIA — dniówki albo wejściówki (zadanie 084): rozbicie, nie jedna liczba, jak `StayPriceBreakdown` dla doby.
 *
 * Składowe: stawka łowiącego × łowiący, stawka osoby towarzyszącej × towarzyszący (083), opłata rezerwacyjna dniówki
 * (082, tylko dniówka) i ulga posiadacza pozwolenia wg „Wpływu na dniówki" (083, `DayHolderEffect`). Kwoty w groszach.
 *
 * ⚠️ Brak stawki łowiącego to brak ceny (`anglerRateInCents === null`, 083-R3) — odmowę nazywa warstwa oferty dnia.
 */
final readonly class DayPriceBreakdown
{
    public function __construct(
        public ReservationKind $kind,
        public int $anglers,
        public int $companions,
        public ?int $anglerRateInCents,
        public int $companionRateInCents,
        public int $reservationFeeInCents,
        // Wpływ pozwolenia użytego w wycenie — `null` = wycena bez pozwolenia.
        public ?DayHolderEffect $holderEffect = null,
        public int $holderDiscountInCents = 0,
    ) {}

    public function isPriced(): bool
    {
        return $this->anglerRateInCents !== null;
    }

    public function anglersInCents(): int
    {
        return $this->anglers * (int) $this->anglerRateInCents;
    }

    public function companionsInCents(): int
    {
        return $this->companions * $this->companionRateInCents;
    }

    /** Stawki osób przed ulgą posiadacza, bez opłaty rezerwacyjnej. */
    public function subtotalInCents(): int
    {
        return $this->anglersInCents() + $this->companionsInCents();
    }

    public function totalInCents(): int
    {
        return max(0, $this->subtotalInCents() + $this->reservationFeeInCents - $this->holderDiscountInCents);
    }
}
