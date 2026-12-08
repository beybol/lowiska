<?php

namespace App\Services\Orders;

use App\Enums\OrderProblem;
use App\Enums\PermitSaleProblem;
use App\Models\Order;
use App\Services\Booking\BookingOutcome;

/**
 * Wynik operacji na zamówieniu (`OrderPlacement`, `OrderLifecycle`, `OrderFulfilment`) — odmowa to komunikat dla
 * wędkarza, nie błąd. Odmowę z reguł sprzedaży niesie w oryginale: `$booking` (pobyt — powód, doba, usługa)
 * albo `$permitProblem` (pozwolenie); `OrderProblem` mówi tylko, która część zamówienia odmówiła.
 */
final readonly class OrderOutcome
{
    private function __construct(
        public bool $succeeded,
        public ?Order $order = null,
        public ?OrderProblem $problem = null,
        public ?BookingOutcome $booking = null,
        public ?PermitSaleProblem $permitProblem = null,
    ) {}

    public static function succeeded(Order $order): self
    {
        return new self(true, $order);
    }

    public static function refused(OrderProblem $problem, ?Order $order = null): self
    {
        return new self(false, $order, $problem);
    }

    public static function stayRefused(BookingOutcome $booking): self
    {
        return new self(false, problem: OrderProblem::StayRefused, booking: $booking);
    }

    public static function permitRefused(PermitSaleProblem $problem): self
    {
        return new self(false, problem: OrderProblem::PermitRefused, permitProblem: $problem);
    }

    /** Komunikat odmowy — szczegół z reguł sprzedaży ma pierwszeństwo przed ogólnym powodem zamówienia. */
    public function message(): ?string
    {
        return $this->booking?->message() ?? $this->permitProblem?->label() ?? $this->problem?->label();
    }
}
