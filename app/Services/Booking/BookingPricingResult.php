<?php

namespace App\Services\Booking;

use App\Services\StayPriceBreakdown;
use App\Services\StayServicesQuote;

/**
 * Pozytywny wynik kroków 5–6 zapisu (`BookingPricing`). Odmowa nie jest wynikiem — `BookingPricing`
 * zwraca ją jako `BookingOutcome`, więc stan „odmowa z rozbiciem ceny" nie istnieje.
 *
 * `breakdown` jest `null` wyłącznie wtedy, gdy pobytu nie da się wycenić, a operator podał cenę uzgodnioną.
 */
final readonly class BookingPricingResult
{
    /**
     * @param  list<array<string, mixed>>  $exceptions  wyjątki operatora dopisane przez wycenę (krok 5)
     */
    public function __construct(
        public ?StayPriceBreakdown $breakdown,
        public array $exceptions,
        public bool $agreedPriceUnchanged,
    ) {}

    /** Cena wyliczona zapisana obok ceny uzgodnionej — `null`, gdy pobytu nie dało się wycenić. */
    public function computedTotalCents(StayServicesQuote $services): ?int
    {
        return $this->breakdown === null ? null : $this->breakdown->totalInCents() + $services->totalInCents();
    }
}
