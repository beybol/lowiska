<?php

namespace App\Services\Payments;

use App\Enums\PaymentState;

/**
 * Powiadomienie operatora we wspólnym kształcie (ADR-037): której płatności dotyczy, jaki stan zgłasza i treść
 * w oryginale (do dziennika zdarzeń).
 */
final readonly class PaymentNotification
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $reference,
        public PaymentState $state,
        public array $payload,
    ) {}
}
