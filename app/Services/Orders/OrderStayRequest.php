<?php

namespace App\Services\Orders;

use App\Models\Position;

/**
 * Pozycja rezerwacji w żądaniu zamówienia: stanowisko, dzień rozpoczęcia pierwszej doby (strefa łowiska), liczba dób,
 * skład i usługi (id usługi → liczba egzemplarzy; obowiązkowe dochodzą same) — jak `BookingRequest`, bez pól
 * kanału operatora.
 */
final readonly class OrderStayRequest
{
    /**
     * @param  array<int, int>  $services
     */
    public function __construct(
        public Position $position,
        public string $startsOn,
        public int $nights,
        public int $anglers = 1,
        public int $companions = 0,
        public array $services = [],
    ) {}
}
