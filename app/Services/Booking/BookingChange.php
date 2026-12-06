<?php

namespace App\Services\Booking;

use App\Models\Reservation;

/**
 * Zmiana warunków istniejącej rezerwacji (ADR-026 pkt 3): zablokowana rezerwacja, jej pola kształtujące
 * warunki SPRZED zmiany i powód. Stan „przed" powstaje przy konstrukcji — zanim zapis zaktualizuje wiersz.
 */
final readonly class BookingChange
{
    /** Pola rezerwacji kształtujące warunki — porównywane przy zmianie warunków i zapisywane w dzienniku. */
    public const TERMS_DRIVERS = ['position_id', 'first_night_on', 'nights', 'fishery_angler_id'];

    /** @var array<string, mixed> */
    public array $before;

    public function __construct(
        public Reservation $reservation,
        public string $reason,
    ) {
        $this->before = $reservation->only(self::TERMS_DRIVERS);
    }
}
