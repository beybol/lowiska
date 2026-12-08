<?php

namespace App\Services\Payments;

/**
 * Wynik rozpoczęcia płatności u operatora: identyfikator płatności u operatora i adres przekierowania klienta.
 */
final readonly class PaymentRedirect
{
    public function __construct(
        public string $reference,
        public string $url,
    ) {}
}
