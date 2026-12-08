<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Services\Orders\OrderOutcome;

/**
 * Wynik obsługi powiadomienia operatora (`PaymentNotifications::handle()`).
 *
 * - `$payment` — płatność, której dotyczyło; `null`, gdy żadna nie pasuje do identyfikatora;
 * - `$applied` — czy TO powiadomienie zmieniło stan płatności (powtórzone: `false`);
 * - `$fulfilment` — wynik realizacji zamówienia, gdy płatność jest opłacona.
 */
final readonly class PaymentNotificationResult
{
    public function __construct(
        public ?Payment $payment,
        public bool $applied,
        public ?OrderOutcome $fulfilment = null,
    ) {}
}
