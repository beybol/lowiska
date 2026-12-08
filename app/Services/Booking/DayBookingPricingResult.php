<?php

namespace App\Services\Booking;

use App\Services\DayPriceBreakdown;

/**
 * Wynik `DayBookingPricing` (zadanie 084): wycena dnia (`null`, gdy brak stawki zastąpiła cena uzgodniona) i wyjątki
 * operatora do zamrożenia w warunkach.
 */
final readonly class DayBookingPricingResult
{
    /**
     * @param  list<array<string, mixed>>  $exceptions
     */
    public function __construct(
        public ?DayPriceBreakdown $breakdown,
        public array $exceptions,
    ) {}
}
