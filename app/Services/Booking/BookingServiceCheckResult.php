<?php

namespace App\Services\Booking;

use App\Services\StayServiceLine;

/**
 * Wynik `BookingServiceCheck`: albo odmowa, albo wyjątki dopisane dla usług niedostępnych i usługi
 * z limitem egzemplarzy (rosnąco po id — w tej kolejności `ReservationBooking` blokuje ich wiersze).
 */
final readonly class BookingServiceCheckResult
{
    /**
     * @param  list<array<string, mixed>>  $exceptions
     * @param  array<int, StayServiceLine>  $limited
     */
    private function __construct(
        public ?BookingOutcome $refusal = null,
        public array $exceptions = [],
        public array $limited = [],
    ) {}

    public static function refused(BookingOutcome $refusal): self
    {
        return new self(refusal: $refusal);
    }

    /**
     * @param  list<array<string, mixed>>  $exceptions
     * @param  array<int, StayServiceLine>  $limited
     */
    public static function passed(array $exceptions, array $limited): self
    {
        return new self(exceptions: $exceptions, limited: $limited);
    }
}
