<?php

namespace App\Services\Orders;

use App\Enums\ReservationKind;
use App\Models\Position;
use InvalidArgumentException;

/**
 * Pozycja DNIA w żądaniu zamówienia (zadanie 086) — dniówka (ze stanowiskiem) albo wejściówka (bez stanowiska): typ,
 * data dnia łowiska (strefa łowiska) i skład. Odpowiednik `OrderStayRequest`; reguły sprzedaży sprawdza
 * `ReservationBooking::holdDay()`, nie ten obiekt.
 */
final readonly class OrderDayRequest
{
    public function __construct(
        public ReservationKind $kind,
        public ?Position $position,
        public string $date,
        public int $anglers = 1,
        public int $companions = 0,
    ) {
        if (! $kind->isDay()) {
            throw new InvalidArgumentException('A stay is ordered through OrderStayRequest.');
        }

        if ($kind->hasPosition() !== ($position !== null)) {
            throw new InvalidArgumentException('A day ticket needs a position and a day pass has none.');
        }
    }
}
