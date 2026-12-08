<?php

namespace App\Services\Orders;

use App\Services\Payments\PaymentCheckoutOutcome;

/**
 * Wynik „Przejdź do płatności" (`OrderCheckout::pay()`): albo lista braków, które wędkarz musi uzupełnić na
 * podsumowaniu (`$errors`: pole formularza → komunikat), albo wynik rozpoczęcia płatności.
 */
final readonly class OrderCheckoutOutcome
{
    /**
     * @param  array<string, string>  $errors
     */
    public function __construct(
        public array $errors = [],
        public ?PaymentCheckoutOutcome $payment = null,
    ) {}

    /** Płatność się nie zaczęła, bo podsumowanie jest niekompletne. */
    public function blocked(): bool
    {
        return $this->errors !== [];
    }
}
