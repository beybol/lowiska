<?php

namespace App\Events;

use App\Models\Order;
use App\Models\Payment;

/**
 * Zamówienie zostało opłacone i zrealizowane w całości (zadanie 075) — rozgłaszane RAZ, po zatwierdzeniu transakcji
 * realizacji, przez `PaymentNotifications::handle()`. Powtórzone powiadomienie operatora go nie powtarza.
 *
 * Tu podpinają się skutki poza bazą — maile o zakupie (zadanie 078): realizatory pozycji ich nie wysyłają
 * (`zakup-online.md` §4).
 */
final readonly class OrderPaid
{
    public function __construct(
        public Order $order,
        public Payment $payment,
    ) {}
}
