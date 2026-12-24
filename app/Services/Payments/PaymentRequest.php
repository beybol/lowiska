<?php

namespace App\Services\Payments;

use App\Models\Company;

/**
 * Żądanie rozpoczęcia płatności u operatora (ADR-037): kwota, waluta, opis, adresy powrotu (po sukcesie i po błędzie),
 * klucz idempotencji, odbiorca środków — firma łowiska sprzedaży (S1) — oraz płacący (konto zamawiającego) i język
 * strony operatora.
 */
final readonly class PaymentRequest
{
    public function __construct(
        public string $idempotencyKey,
        public int $amountCents,
        public ?string $currency,
        public string $description,
        public string $returnUrl,
        public string $orderNumber,
        public ?Company $recipient,
        public string $errorUrl,
        public ?string $payerEmail,
        public ?string $payerName,
        public string $locale,
    ) {}
}
