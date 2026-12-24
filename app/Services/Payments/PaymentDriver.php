<?php

namespace App\Services\Payments;

use App\Enums\PaymentCancellation;
use App\Enums\PaymentState;
use App\Models\Payment;
use SensitiveParameter;

/**
 * Kontrakt operatora płatności (zadania 075, 088, ADR-037 opcja A) — pięć operacji. Etap 6 dokłada sterownik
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
     * ⚠️ Najpierw podpis, dopiero potem czytanie treści. Podpis obejmuje SUROWĄ treść żądania — z rozparsowanej
     * tablicy nie da się jej odtworzyć.
     *
     * ⚠️ `#[SensitiveParameter]` trzeba powtórzyć w KAŻDYM sterowniku — z interfejsu się nie dziedziczy, a bez niego
     * zgłoszenie błędu wysyła treść z danymi płacącego. Pilnuje tego `PaymentContractTest`.
     *
     * @param  string  $body  surowa treść żądania, bajt w bajt
     * @param  array<string, string>  $headers  nagłówki żądania, nazwy małymi literami
     *
     * @throws InvalidPaymentNotification
     */
    public function notification(#[SensitiveParameter] string $body, #[SensitiveParameter] array $headers = []): PaymentNotification;

    /**
     * Pola powiadomienia, które wolno zapisać w dzienniku zdarzeń: identyfikatory, kwoty, stan, daty. ⚠️ Bez danych
     * płacącego i tokenów kart. Filtruje `PaymentNotifications` — tylko klucze najwyższego poziomu i wartości proste.
     *
     * @return list<string>
     */
    public function journalFields(): array;

    /** Stan płatności odczytany u operatora — do uzgadniania, gdy powiadomienie nie dotarło. Tylko odczyt. */
    public function status(Payment $payment): PaymentState;

    /**
     * Zamknij nieopłaconą płatność u operatora, żeby nie dało się jej już opłacić. Jak pozostałe operacje niczego nie
     * zapisuje w bazie. Błąd sieci to `Retry`, nie wyjątek. ⚠️ Wołaj poza transakcją.
     */
    public function cancel(Payment $payment): PaymentCancellation;
}
