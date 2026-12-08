<?php

namespace App\Services\Booking;

use App\Enums\BookingProblem;
use App\Enums\SaleUnavailabilityReason;
use App\Models\Reservation;
use Carbon\CarbonImmutable;

/**
 * Wynik operacji `ReservationBooking`.
 *
 * ⚠️ Konflikt terminu jest ODMOWĄ z powodem (`SaleUnavailabilityReason::Occupied`), nie błędem
 * (ADR-025 pkt 4) — wołający pokazuje komunikat, a nie stronę błędu. Odmowa wskazuje dobę, gdy
 * dotyczy doby, i usługę, gdy dotyczy usługi. Termin trzymany przez zakup online to osobny powód
 * (`HeldByOnlineOrder`) z czasem końca blokady — też bez wyjątku operatora (zadanie 074).
 */
final readonly class BookingOutcome
{
    private function __construct(
        public bool $succeeded,
        public ?Reservation $reservation = null,
        public ?SaleUnavailabilityReason $reason = null,
        public ?BookingProblem $problem = null,
        public ?CarbonImmutable $night = null,
        public ?int $serviceId = null,
        // Koniec blokady zakupu online, gdy odmowa to `HeldByOnlineOrder` (zadanie 074, R53) — w strefie łowiska.
        public ?CarbonImmutable $heldUntil = null,
    ) {}

    public static function succeeded(Reservation $reservation): self
    {
        return new self(true, $reservation);
    }

    public static function refused(SaleUnavailabilityReason $reason, ?CarbonImmutable $night = null, ?CarbonImmutable $heldUntil = null): self
    {
        return new self(false, reason: $reason, night: $night, heldUntil: $heldUntil);
    }

    public static function problem(
        BookingProblem $problem,
        ?SaleUnavailabilityReason $reason = null,
        ?CarbonImmutable $night = null,
        ?int $serviceId = null,
    ): self {
        return new self(false, problem: $problem, reason: $reason, night: $night, serviceId: $serviceId);
    }

    /** Komunikat dla operatora — problem składu ma pierwszeństwo przed powodem odmowy sprzedaży. */
    public function message(): ?string
    {
        if ($this->problem !== null) {
            return $this->problem->label().($this->reason !== null ? ' — '.$this->reason->label() : '');
        }

        if ($this->reason === SaleUnavailabilityReason::HeldByOnlineOrder && $this->heldUntil !== null) {
            return __('The term is held by an online purchase in progress (until :time). Try again after that time or pick another term.', [
                'time' => $this->heldUntil->format('H:i'),
            ]);
        }

        return $this->reason?->label();
    }
}
