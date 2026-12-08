<?php

namespace App\Services\Booking;

use App\Models\Fishery;
use App\Services\PositionAvailability;

/**
 * Krok 3 zapisu: zajętość pobytu — rezerwacja (`Occupied`) albo blokada zakupu online (`HeldByOnlineOrder`,
 * z czasem końca blokady w strefie łowiska; zadanie 074, R53). Nieomijalna w żadnym kanale.
 *
 * ⚠️ Buduje NOWĄ instancję `PositionAvailability` — wołać po założeniu blokady wiersza stanowiska, żeby odczyt
 * widział stan po blokadzie (`dostepnosc.md` §6). Klasa tylko decyduje: odmowę zwraca, nie rzuca (zadanie 061).
 */
final class BookingOccupancy
{
    public static function refusal(BookingStay $stay): ?BookingOutcome
    {
        $availability = new PositionAvailability($stay->position);

        foreach ($stay->nights as $night) {
            $reason = $availability->occupancyReason($night);

            if ($reason !== null) {
                return BookingOutcome::refused(
                    $reason,
                    $night->startsOn,
                    $availability->heldUntil($night)?->setTimezone($stay->position->fishery?->timezoneName() ?? Fishery::DEFAULT_TIMEZONE),
                );
            }
        }

        return null;
    }
}
