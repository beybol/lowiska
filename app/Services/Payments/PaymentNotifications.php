<?php

namespace App\Services\Payments;

use App\Enums\PaymentEventKind;
use App\Enums\PaymentState;
use App\Events\OrderPaid;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Services\Orders\OrderFulfilment;
use App\Services\Orders\OrderOutcome;
use App\Services\WriteTransaction;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use SensitiveParameter;

/**
 * Obsługa powiadomienia operatora płatności — JEDYNE miejsce zmieniające stan płatności i jedyne, które oznacza
 * zamówienie jako opłacone (zadanie 075, ADR-037). Ten sam kod dla atrapy (woła go strona atrapy, R61) i dla
 * prawdziwego operatora (adres powiadomień — etap 6).
 *
 * Kolejność: (1) sterownik sprawdza i normalizuje powiadomienie; (2) jedna transakcja: blokada wiersza płatności
 * wskazanej parą `(driver, provider_reference)`, porównanie kwoty i waluty, zmiana stanu WYŁĄCZNIE ze
 * `Started`, wpis w dzienniku zdarzeń (tylko pola z listy dozwolonej sterownika);
 * (3) po zatwierdzeniu — `OrderFulfilment::fulfil()` dla płatności opłaconej; (4) zdarzenie `OrderPaid`, gdy
 * realizacja właśnie się dokonała.
 *
 * **Idempotencja:** powtórzone powiadomienie zostawia ślad w dzienniku (`applied = false`) i nie zmienia stanu.
 * Realizacja jest wołana także dla powtórzenia — jest idempotentna, a powtórzenie domyka zamówienie, którego
 * realizację przerwała awaria między zapisem płatności a realizacją. Maile nie wychodzą drugi raz.
 *
 * **Niezgodna kwota albo waluta** przy zgłoszeniu „opłacona" (także nadpłata) niczego nie opłaca: wpis w dzienniku
 * z `applied = false` i `report()` — sprawa wymaga człowieka (zadanie 088).
 *
 * ⚠️ Nie otwieraj tej ścieżki publicznym adresem bez sprawdzenia podpisu w sterowniku (R158).
 */
final class PaymentNotifications
{
    public function __construct(private readonly OrderFulfilment $fulfilment) {}

    /**
     * ⚠️ Zgłoszenia błędów niosą argumenty wywołań, a treść ma dane płacącego — stąd `SensitiveParameter`.
     *
     * @param  string  $body  surowa treść żądania, bajt w bajt — podpis obejmuje ją całą
     * @param  array<string, string>  $headers  nagłówki żądania, nazwy małymi literami
     *
     * @throws InvalidPaymentNotification gdy sterownik nie przyjął powiadomienia
     */
    public function handle(PaymentDriver $driver, #[SensitiveParameter] string $body, #[SensitiveParameter] array $headers = []): PaymentNotificationResult
    {
        $notification = $driver->notification($body, $headers);

        [$payment, $applied] = WriteTransaction::run(fn (): array => $this->record($driver, $notification));

        if ($payment !== null && self::mismatches($payment, $notification)) {
            report(PaymentAmountMismatch::of($payment, $notification));
        }

        if ($payment === null || $payment->status !== PaymentState::Paid) {
            return new PaymentNotificationResult($payment, $applied);
        }

        return new PaymentNotificationResult($payment, $applied, $this->settle($payment));
    }

    /**
     * Domknięcie realizacji zamówienia, którego płatność jest JUŻ opłacona (awaria między zapisem płatności
     * a realizacją) — bez powiadomienia operatora i bez zmiany stanu płatności; ta sama droga, którą idzie powtórzone
     * powiadomienie. Woła `PaymentCheckout::begin()`, gdy wędkarz wraca do „Przejdź do płatności". Płatność w innym
     * stanie niczego nie realizuje.
     */
    public function resume(Payment $payment): ?OrderOutcome
    {
        return $payment->status === PaymentState::Paid ? $this->settle($payment) : null;
    }

    /** Realizacja zamówienia opłaconej płatności (idempotentna) i zdarzenie `OrderPaid`, gdy właśnie się dokonała. */
    private function settle(Payment $payment): OrderOutcome
    {
        $fulfilment = $this->fulfilment->fulfil($payment->order()->firstOrFail());

        if (self::justFulfilled($fulfilment)) {
            event(new OrderPaid($fulfilment->order, $payment));
        }

        return $fulfilment;
    }

    /**
     * Stan płatności i wpis w dzienniku — w jednej transakcji, pod blokadą wiersza płatności.
     *
     * @return array{0: Payment|null, 1: bool}
     */
    private function record(PaymentDriver $driver, PaymentNotification $notification): array
    {
        $payment = Payment::query()
            ->where('driver', $driver->name())
            ->where('provider_reference', $notification->reference)
            ->lockForUpdate()
            ->first();

        // Stan zmienia się raz: z „rozpoczęta" na to, co zgłasza operator. Kolejne powiadomienia są powtórzeniami.
        $applied = $payment !== null
            && $payment->status === PaymentState::Started
            && $notification->state !== PaymentState::Started
            && ! self::mismatches($payment, $notification);

        if ($payment !== null && $applied) {
            $payment->update([
                'status' => $notification->state,
                (string) $notification->state->timestampColumn() => CarbonImmutable::now(),
            ]);
        }

        PaymentEvent::query()->create([
            'payment_id' => $payment?->getKey(),
            'driver' => $driver->name(),
            'kind' => PaymentEventKind::Notification,
            'provider_reference' => $notification->reference,
            'reported_status' => $notification->state,
            'amount_cents' => $notification->amountCents,
            'currency' => $notification->currency,
            'applied' => $applied,
            'payload' => self::journalPayload($driver, $notification),
        ]);

        return [$payment, $applied];
    }

    /** Zapłata inną kwotą albo walutą niż płatność; pozostałe stany kwoty nie sprawdzają (088-R3). */
    private static function mismatches(Payment $payment, PaymentNotification $notification): bool
    {
        return $notification->state === PaymentState::Paid
            && ! $payment->matchesAmount($notification->amountCents, $notification->currency);
    }

    /**
     * Treść do dziennika: pola z listy dozwolonej sterownika i tylko wartości proste — zagnieżdżona struktura mogłaby
     * wnieść dane płacącego pod dozwolonym kluczem (088-R6).
     *
     * @return array<string, scalar|null>
     */
    private static function journalPayload(PaymentDriver $driver, PaymentNotification $notification): array
    {
        return array_filter(
            Arr::only($notification->payload, $driver->journalFields()),
            fn (mixed $value): bool => $value === null || is_scalar($value),
        );
    }

    /**
     * Czy realizacja dokonała się w TYM wywołaniu: `OrderFulfilment` zwraca wtedy model, na którym właśnie zapisał
     * stan `Paid`; dla zamówienia opłaconego wcześniej zwraca model świeżo odczytany, bez zmian.
     *
     * @phpstan-assert-if-true !null $outcome->order
     */
    private static function justFulfilled(OrderOutcome $outcome): bool
    {
        return $outcome->succeeded && $outcome->order !== null && $outcome->order->wasChanged('status');
    }
}
