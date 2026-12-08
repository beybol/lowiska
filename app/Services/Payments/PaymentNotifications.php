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

/**
 * Obsługa powiadomienia operatora płatności — JEDYNE miejsce zmieniające stan płatności i jedyne, które oznacza
 * zamówienie jako opłacone (zadanie 075, ADR-037). Ten sam kod dla atrapy (woła go strona atrapy, R61) i dla
 * prawdziwego operatora (adres powiadomień — etap 6).
 *
 * Kolejność: (1) sterownik sprawdza i normalizuje powiadomienie; (2) jedna transakcja: blokada wiersza płatności
 * wskazanej parą `(driver, provider_reference)`, zmiana stanu WYŁĄCZNIE ze `Started`, wpis w dzienniku zdarzeń;
 * (3) po zatwierdzeniu — `OrderFulfilment::fulfil()` dla płatności opłaconej; (4) zdarzenie `OrderPaid`, gdy
 * realizacja właśnie się dokonała.
 *
 * **Idempotencja:** powtórzone powiadomienie zostawia ślad w dzienniku (`applied = false`) i nie zmienia stanu.
 * Realizacja jest wołana także dla powtórzenia — jest idempotentna, a powtórzenie domyka zamówienie, którego
 * realizację przerwała awaria między zapisem płatności a realizacją. Maile nie wychodzą drugi raz.
 *
 * ⚠️ Nie otwieraj tej ścieżki publicznym adresem bez sprawdzenia podpisu w sterowniku (R158).
 */
final class PaymentNotifications
{
    public function __construct(private readonly OrderFulfilment $fulfilment) {}

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $headers
     *
     * @throws InvalidPaymentNotification gdy sterownik nie przyjął powiadomienia
     */
    public function handle(PaymentDriver $driver, array $payload, array $headers = []): PaymentNotificationResult
    {
        $notification = $driver->notification($payload, $headers);

        [$payment, $applied] = WriteTransaction::run(fn (): array => $this->record($driver, $notification));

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
            && $notification->state !== PaymentState::Started;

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
            'applied' => $applied,
            'payload' => $notification->payload,
        ]);

        return [$payment, $applied];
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
