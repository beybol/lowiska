<?php

namespace App\Services\Booking;

use App\Enums\ReservationKind;
use App\Models\Fishery;
use App\Models\Position;
use App\Services\DayPriceBreakdown;
use App\Services\DaySaleWindow;
use App\Services\Permits\DayPermitEntitlement;

/**
 * Wynik kroków decyzyjnych zapisu DNIA (`DayBooking::prepare()`, zadanie 084): świeże łowisko, zablokowane stanowisko
 * dniówki, dzień łowiska, pozwolenie, cena i wyjątki — wszystko, czego potrzebuje zapis rezerwacji albo blokada
 * zasobów pozycji zamówienia (`holdDay()`). Tylko dane; żyje wyłącznie wewnątrz transakcji zapisu.
 */
final readonly class PreparedDayBooking
{
    /**
     * @param  list<array<string, mixed>>  $exceptions  wyjątki operatora do zamrożenia w warunkach
     */
    public function __construct(
        public ReservationKind $kind,
        public Fishery $fishery,
        public ?Position $position,
        public DaySaleWindow $window,
        public DayPermitEntitlement $permit,
        public ?DayPriceBreakdown $breakdown,
        public array $exceptions,
    ) {}
}
