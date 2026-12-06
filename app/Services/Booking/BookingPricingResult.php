<?php

namespace App\Services\Booking;

use App\Services\StayPriceBreakdown;
use App\Services\StayServicesQuote;

/**
 * Wynik kroków 5–6 zapisu (`BookingPricing`): albo odmowa, albo rozbicie ceny pobytu (`null`, gdy pobytu
 * nie da się wycenić, a operator podał cenę uzgodnioną) z wyjątkami dopisanymi przez wycenę.
 *
 * ⚠️ Klasa niczego nie rzuca — odmowę zamienia na `BookingRefused` wyłącznie `ReservationBooking`.
 */
final readonly class BookingPricingResult
{
    /**
     * @param  list<array<string, mixed>>  $exceptions
     */
    private function __construct(
        public ?BookingOutcome $refusal = null,
        public ?StayPriceBreakdown $breakdown = null,
        public array $exceptions = [],
        public ?BookingOutcome $unpriced = null,
        public bool $agreedPriceUnchanged = false,
    ) {}

    public static function refused(BookingOutcome $refusal): self
    {
        return new self(refusal: $refusal);
    }

    /**
     * @param  list<array<string, mixed>>  $exceptions
     */
    public static function priced(?StayPriceBreakdown $breakdown, array $exceptions = []): self
    {
        return new self(breakdown: $breakdown, exceptions: $exceptions);
    }

    /**
     * Pobytu nie da się wycenić. To jeszcze nie odmowa: ceną uzgodnioną operator może ją zastąpić,
     * więc `unpriced` zgłasza się dopiero przy sprawdzeniu ceny uzgodnionej (krok 6).
     *
     * @param  list<array<string, mixed>>  $exceptions
     */
    public static function unpriced(BookingOutcome $refusal, array $exceptions = []): self
    {
        return new self(exceptions: $exceptions, unpriced: $refusal);
    }

    public function withAgreedPriceUnchanged(bool $unchanged): self
    {
        return new self($this->refusal, $this->breakdown, $this->exceptions, $this->unpriced, $unchanged);
    }

    /** Cena wyliczona zapisana obok ceny uzgodnionej — `null`, gdy pobytu nie dało się wycenić. */
    public function computedTotalCents(StayServicesQuote $services): ?int
    {
        return $this->breakdown === null ? null : $this->breakdown->totalInCents() + $services->totalInCents();
    }
}
