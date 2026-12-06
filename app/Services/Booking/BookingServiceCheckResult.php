<?php

namespace App\Services\Booking;

use App\Services\StayServiceLine;

/**
 * Pozytywny wynik `BookingServiceCheck`: wyjątki dopisane dla usług niedostępnych i usługi z limitem
 * egzemplarzy (rosnąco po id — w tej kolejności `ReservationBooking` blokuje ich wiersze). Odmowa nie jest
 * wynikiem — `BookingServiceCheck` zwraca ją jako `BookingOutcome`.
 */
final readonly class BookingServiceCheckResult
{
    /**
     * @param  list<array<string, mixed>>  $exceptions
     * @param  array<int, StayServiceLine>  $limited
     */
    public function __construct(
        public array $exceptions,
        public array $limited,
    ) {}
}
