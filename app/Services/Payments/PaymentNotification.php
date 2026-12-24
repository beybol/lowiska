<?php

namespace App\Services\Payments;

use App\Enums\PaymentState;

/**
 * Powiadomienie operatora we wspólnym kształcie (ADR-037): której płatności dotyczy, jaki stan zgłasza, jaką
 * kwotę i walutę, oraz rozparsowana treść (do dziennika trafiają z niej tylko `PaymentDriver::journalFields()`).
 *
 * Zgłoszenie „opłacona" bez kwoty jest nieczytelne — nie da się go porównać z płatnością (zadanie 088).
 */
final readonly class PaymentNotification
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $reference,
        public PaymentState $state,
        public ?int $amountCents,
        public ?string $currency,
        public array $payload,
    ) {
        if ($state === PaymentState::Paid && $amountCents === null) {
            throw new InvalidPaymentNotification('A paid notification must carry the amount.');
        }
    }
}
