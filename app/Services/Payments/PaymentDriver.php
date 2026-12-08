<?php

namespace App\Services\Payments;

use App\Enums\PaymentState;
use App\Models\Payment;

/**
 * Kontrakt operatora płatności (zadanie 075, ADR-037 opcja A) — cztery operacje. Etap 6 dokłada sterownik
 * prawdziwego operatora; stany zamówienia i przepływ się nie zmieniają.
 *
 * Sterownik TŁUMACZY: zamienia żądanie aplikacji na wywołanie operatora i odpowiedź operatora na wspólny kształt.
 * **Niczego nie zapisuje w bazie** — płatność zakłada `PaymentCheckout`, a jej stan zmienia wyłącznie
 * `PaymentNotifications`, tym samym kodem dla każdego sterownika.
 *
 * ⚠️ Niezmiennik S1: odbiorcą środków jest firma łowiska sprzedaży (`PaymentRequest::$recipient`). Sterownik nie
 * może zakładać, że pieniądze przechodzą przez rachunek Fisherya.
 */
interface PaymentDriver
{
    /** Nazwa sterownika — wartość `payments.driver` i pierwsza część pary `(driver, provider_reference)`. */
    public function name(): string;

    /**
     * Rozpocznij płatność: identyfikator płatności u operatora i adres, na który trzeba przekierować klienta.
     * Powtórzone wywołanie z tym samym kluczem idempotencji nie zakłada u operatora drugiej płatności.
     */
    public function start(PaymentRequest $request): PaymentRedirect;

    /**
     * Powrót klienta z bramki — TYLKO ODCZYT: stan, który operator zgłasza w adresie powrotu, do pokazania
     * klientowi. ⚠️ Nie jest dowodem zapłaty i nie zmienia stanu płatności ani zamówienia.
     *
     * @param  array<string, mixed>  $query  parametry adresu powrotu
     */
    public function stateOnReturn(Payment $payment, array $query): PaymentState;

    /**
     * Powiadomienie od operatora — jedyne źródło prawdy o opłaceniu. Sterownik sprawdza autentyczność (podpis)
     * i zwraca powiadomienie we wspólnym kształcie; nieautentyczne albo nieczytelne odrzuca wyjątkiem
     * `InvalidPaymentNotification`. Skutki nakłada `PaymentNotifications::handle()`.
     *
     * @param  array<string, mixed>  $payload  treść powiadomienia
     * @param  array<string, mixed>  $headers  nagłówki żądania (podpis)
     */
    public function notification(array $payload, array $headers = []): PaymentNotification;

    /** Stan płatności odczytany u operatora — do uzgadniania, gdy powiadomienie nie dotarło. Tylko odczyt. */
    public function status(Payment $payment): PaymentState;
}
