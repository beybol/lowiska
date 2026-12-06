<?php

namespace App\Services\Booking;

use App\Models\Position;
use App\Services\FishingDay;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Pobyt ustalony w krokach 1–2 zapisu: zablokowane stanowisko, pierwsza doba w strefie łowiska i doby
 * policzone przez `FishingDayCalendar` (`dostepnosc.md` §1). Wejście kroków 3–8.
 */
final readonly class BookingStay
{
    /**
     * @param  list<FishingDay>  $nights  co najmniej jedna doba, w kolejności
     */
    public function __construct(
        public Position $position,
        public CarbonImmutable $first,
        public array $nights,
    ) {
        if ($nights === []) {
            throw new InvalidArgumentException('A stay needs at least one night.');
        }
    }

    public function startsAt(): CarbonImmutable
    {
        return $this->nights[0]->startsAt;
    }

    public function endsAt(): CarbonImmutable
    {
        return $this->nights[count($this->nights) - 1]->endsAt;
    }
}
