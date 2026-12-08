<?php

namespace App\Services\Booking;

use App\Models\Position;
use App\Services\StayServicesQuote;
use Carbon\CarbonImmutable;

/**
 * Wynik kroków 1–7 zapisu (`ReservationBooking::prepare()`): zablokowane stanowisko, doby, pozwolenie, cena
 * i usługi — wszystko, czego potrzebuje krok 8. Krok 8 ma dwie postaci: rezerwacja (`write()`) albo blokada zasobów
 * dla pozycji zamówienia (`hold()`, zadanie 074). Tylko dane; obiekt żyje wyłącznie wewnątrz transakcji zapisu.
 */
final readonly class PreparedBooking
{
    public function __construct(
        public Position $position,
        public CarbonImmutable $first,
        public BookingStay $stay,
        public BookingExceptions $exceptions,
        public BookingPermitResult $permit,
        public BookingPricingResult $pricing,
        public StayServicesQuote $quote,
        public BookingServiceCheckResult $services,
        public bool $keepsPrice,
    ) {}
}
