<?php

namespace Tests\Support;

use App\Enums\PaymentCancellation;
use App\Enums\PaymentState;
use App\Models\Payment;
use App\Services\Payments\InvalidPaymentNotification;
use App\Services\Payments\PaymentDriver;
use App\Services\Payments\PaymentNotification;
use App\Services\Payments\PaymentRedirect;
use App\Services\Payments\PaymentRequest;
use SensitiveParameter;

/**
 * Sterownik w kształcie prawdziwego operatora (zadanie 088, R7): powiadomienie to formularz z danymi płacącego,
 * a podpis obejmuje surową treść. Istnieje tylko w testach i trafia do `PaymentNotifications::handle()` wprost.
 */
final class SignedPaymentDriver implements PaymentDriver
{
    public const NAME = 'signed';

    private const SECRET = 'test-secret';

    public ?PaymentRequest $started = null;

    public function name(): string
    {
        return self::NAME;
    }

    public function start(PaymentRequest $request): PaymentRedirect
    {
        $this->started = $request;

        return new PaymentRedirect('signed_'.$request->idempotencyKey, 'https://operator.test/pay');
    }

    public function stateOnReturn(Payment $payment, array $query): PaymentState
    {
        return $payment->status;
    }

    public function notification(#[SensitiveParameter] string $body, #[SensitiveParameter] array $headers = []): PaymentNotification
    {
        if (! hash_equals(self::sign($body)['x-signature'], $headers['x-signature'] ?? '')) {
            throw new InvalidPaymentNotification('Wrong signature.');
        }

        parse_str($body, $fields);

        return new PaymentNotification(
            (string) $fields['id'],
            PaymentState::from((string) $fields['status']),
            isset($fields['amount']) ? (int) round(((float) $fields['amount']) * 100) : null,
            $fields['currency'] ?? null,
            $fields,
        );
    }

    /** `card` jest na liście celowo: zagnieżdżona struktura nie może przejść mimo dozwolonego klucza. */
    public function journalFields(): array
    {
        return ['id', 'status', 'amount', 'currency', 'card'];
    }

    public function status(Payment $payment): PaymentState
    {
        return $payment->status;
    }

    public function cancel(Payment $payment): PaymentCancellation
    {
        return PaymentCancellation::Retry;
    }

    /** @return array<string, string> */
    public static function sign(string $body): array
    {
        return ['x-signature' => hash_hmac('sha256', $body, self::SECRET)];
    }

    /** @param  array<string, mixed>  $fields */
    public static function body(Payment $payment, array $fields = []): string
    {
        return http_build_query(array_merge([
            'id' => $payment->provider_reference,
            'status' => 'paid',
            'amount' => number_format($payment->amount_cents / 100, 2, '.', ''),
            'currency' => $payment->currency,
            'email' => 'platnik@example.com',
            'name' => 'Jan Płatnik',
            'card' => ['token' => 'secret-card-token'],
        ], $fields));
    }
}
