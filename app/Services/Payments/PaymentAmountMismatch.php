<?php

namespace App\Services\Payments;

use App\Models\Payment;
use RuntimeException;

/**
 * Operator zgłosił zapłatę inną kwotą albo walutą niż płatność (zadanie 088) — tylko do `report()`: zamówienie zostaje
 * nieopłacone, a sprawa wymaga człowieka. ⚠️ Komunikat bez treści powiadomienia, bo ta zawiera dane płacącego.
 */
final class PaymentAmountMismatch extends RuntimeException
{
    public static function of(Payment $payment, PaymentNotification $notification): self
    {
        return new self(sprintf(
            'Payment #%d (%s): the operator reported %s %s, expected %d %s.',
            $payment->getKey(),
            $payment->driver,
            $notification->amountCents ?? '?',
            $notification->currency ?? '-',
            $payment->amount_cents,
            $payment->currency ?? '-',
        ));
    }
}
