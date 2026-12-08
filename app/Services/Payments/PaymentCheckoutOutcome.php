<?php

namespace App\Services\Payments;

use App\Enums\OrderProblem;
use App\Models\Payment;

/**
 * Wynik „Przejdź do płatności" (`PaymentCheckout::begin()`): rozpoczęta płatność z adresem przekierowania albo
 * odmowa — komunikat dla wędkarza, nie błąd.
 */
final readonly class PaymentCheckoutOutcome
{
    private function __construct(
        public bool $succeeded,
        public ?Payment $payment = null,
        public ?string $redirectUrl = null,
        public ?OrderProblem $problem = null,
    ) {}

    public static function started(Payment $payment): self
    {
        return new self(true, $payment, (string) $payment->redirect_url);
    }

    /**
     * Płatność była już opłacona — nowej się nie zakłada i nie ma dokąd przekierować; wołający pokazuje stronę stanu
     * zamówienia, którego realizację właśnie domknięto (albo które okazało się nie do zrealizowania).
     */
    public static function alreadyPaid(Payment $payment): self
    {
        return new self(true, $payment);
    }

    public static function refused(?OrderProblem $problem): self
    {
        return new self(false, problem: $problem);
    }

    public function message(): ?string
    {
        return $this->problem?->label();
    }
}
