<?php

namespace App\Services\Payments;

use App\Enums\PaymentCancellation;
use App\Enums\PaymentState;
use App\Models\Payment;
use App\Services\Orders\OrderNumber;
use App\Services\PortalRoutes;
use SensitiveParameter;

/**
 * Atrapa operatora płatności — tryb demonstracyjny (zadanie 075, R60–R62). Ma KSZTAŁT prawdziwej płatności:
 * rozpoczęcie zwraca adres „bramki" (strona atrapy w aplikacji), a zapłatę zgłasza powiadomienie obsługiwane tym
 * samym kodem co u prawdziwego operatora. Niczego nie pobiera.
 *
 * Tylko scenariusz pozytywny (R60): atrapa umie zgłosić wyłącznie „opłacona". Powiadomienie wychodzi od razu,
 * synchronicznie, z kontrolera strony atrapy (R61) — publicznego adresu powiadomień w wersji demonstracyjnej nie
 * ma (R158): niepodpisany adres oznaczający zamówienie jako opłacone byłby luką.
 *
 * ⚠️ Nigdy na produkcji — pilnuje tego `PaymentDrivers::resolve()` i bramka startu w `AppServiceProvider` (R65).
 */
final class FakePaymentDriver implements PaymentDriver
{
    public const NAME = 'fake';

    public function name(): string
    {
        return self::NAME;
    }

    public function start(PaymentRequest $request): PaymentRedirect
    {
        return new PaymentRedirect(
            // Identyfikator wynika z klucza idempotencji — powtórzone rozpoczęcie daje tę samą płatność.
            'fake_'.$request->idempotencyKey,
            PortalRoutes::orderUrl('demo-payment', OrderNumber::toRoute($request->orderNumber)),
        );
    }

    /** Atrapa nie ma własnego stanu — pokazuje to, co zapisała obsługa powiadomienia. */
    public function stateOnReturn(Payment $payment, array $query): PaymentState
    {
        return $payment->status;
    }

    public function notification(#[SensitiveParameter] string $body, #[SensitiveParameter] array $headers = []): PaymentNotification
    {
        $payload = (array) json_decode($body, true);
        $reference = $payload['reference'] ?? null;
        $state = PaymentState::tryFrom((string) ($payload['status'] ?? ''));

        if (! is_string($reference) || $reference === '' || $state !== PaymentState::Paid) {
            throw new InvalidPaymentNotification('The fake payment driver reports paid payments only.');
        }

        $amount = $payload['amount_cents'] ?? null;
        $currency = $payload['currency'] ?? null;

        return new PaymentNotification(
            $reference,
            $state,
            is_int($amount) ? $amount : null,
            is_string($currency) ? $currency : null,
            $payload,
        );
    }

    public function journalFields(): array
    {
        return ['reference', 'status', 'amount_cents', 'currency', 'simulated'];
    }

    public function status(Payment $payment): PaymentState
    {
        return $payment->status;
    }

    /** Atrapa nie ma czego zamykać — odpowiada stanem zapisanym w bazie. */
    public function cancel(Payment $payment): PaymentCancellation
    {
        return $payment->status === PaymentState::Paid ? PaymentCancellation::AlreadyPaid : PaymentCancellation::Cancelled;
    }

    /**
     * Surowa treść (JSON) symulowanego powiadomienia „opłacona" — wysyła ją strona atrapy po kliknięciu „Zapłać".
     * Kwota i waluta to kwota i waluta płatności, także pusta waluta łowiska bez waluty (088-R3).
     */
    public function paidNotification(Payment $payment): string
    {
        return json_encode([
            'reference' => (string) $payment->provider_reference,
            'status' => PaymentState::Paid->value,
            'amount_cents' => $payment->amount_cents,
            'currency' => $payment->currency,
            'simulated' => true,
        ], JSON_THROW_ON_ERROR);
    }
}
