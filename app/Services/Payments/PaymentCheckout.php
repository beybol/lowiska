<?php

namespace App\Services\Payments;

use App\Enums\OrderProblem;
use App\Enums\PaymentEventKind;
use App\Enums\PaymentState;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Services\Orders\OrderLifecycle;
use App\Services\PortalRoutes;
use App\Services\WriteTransaction;
use Illuminate\Support\Str;

/**
 * „Przejdź do płatności" — JEDYNE miejsce rozpoczynające płatność zamówienia (zadanie 075, ADR-037).
 *
 * Kolejność: (1) `OrderLifecycle::beginPayment()` — zamówienie musi czekać na płatność i trzymać zasoby; blokada
 * przedłuża się jeden raz, zapisują się wersje zaakceptowanych dokumentów; (2) płatność `Started` pod blokadą wiersza
 * zamówienia; (3) rozpoczęcie u operatora POZA transakcją (u prawdziwego operatora to wywołanie sieciowe);
 * (4) zapis identyfikatora u operatora i adresu przekierowania razem z wpisem w dzienniku zdarzeń.
 *
 * Powtórzone wywołanie (dwuklik, powrót na podsumowanie) nie zakłada drugiej płatności: zwraca rozpoczętą —
 * ponownej płatności w wersji demonstracyjnej nie ma (R62).
 *
 * ⚠️ Rozpoczęcie płatności niczego nie opłaca. Stan płatności zmienia wyłącznie `PaymentNotifications::handle()`.
 */
final class PaymentCheckout
{
    public function __construct(private readonly OrderLifecycle $lifecycle) {}

    /**
     * @param  array<string, int|null>|null  $documents  wersje dokumentów zaakceptowane na podsumowaniu
     */
    public function begin(Order $order, ?array $documents = null): PaymentCheckoutOutcome
    {
        $driver = PaymentDrivers::active();

        if ($driver === null) {
            return PaymentCheckoutOutcome::refused(OrderProblem::OnlineSaleUnavailable);
        }

        $begun = $this->lifecycle->beginPayment($order, $documents);

        if (! $begun->succeeded || $begun->order === null) {
            return PaymentCheckoutOutcome::refused($begun->problem);
        }

        $payment = WriteTransaction::run(fn (): Payment => $this->startedPaymentOf($begun->order, $driver));

        if ($payment->provider_reference === null) {
            $payment = $this->register($payment, $driver->start($this->requestFor($payment)));
        }

        return PaymentCheckoutOutcome::started($payment);
    }

    /** Rozpoczęta płatność zamówienia w tym sterowniku albo nowa — pod blokadą wiersza zamówienia. */
    private function startedPaymentOf(Order $order, PaymentDriver $driver): Payment
    {
        $locked = Order::query()->with('fishery.company')->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

        $started = Payment::query()
            ->where('order_id', $locked->getKey())
            ->where('driver', $driver->name())
            ->where('status', PaymentState::Started->value)
            ->orderBy('id')
            ->first();

        return $started ?? Payment::query()->create([
            'order_id' => $locked->getKey(),
            'driver' => $driver->name(),
            'status' => PaymentState::Started,
            'amount_cents' => (int) $locked->total_cents,
            'currency' => $locked->currency,
            'idempotency_key' => (string) Str::uuid(),
            'company_id' => $locked->fishery?->company_id,
            'recipient_name' => $locked->fishery?->company?->name,
        ]);
    }

    private function requestFor(Payment $payment): PaymentRequest
    {
        $order = $payment->order()->with('fishery.company')->firstOrFail();

        return new PaymentRequest(
            idempotencyKey: (string) $payment->idempotency_key,
            amountCents: (int) $payment->amount_cents,
            currency: $payment->currency,
            description: __('Order :number', ['number' => $order->number]),
            returnUrl: PortalRoutes::orderUrl('status', $order->routeNumber()),
            orderNumber: (string) $order->number,
            recipient: $order->fishery?->company,
        );
    }

    /** Identyfikator u operatora i adres przekierowania — zapisywane raz, razem z wpisem „rozpoczęta" w dzienniku. */
    private function register(Payment $payment, PaymentRedirect $redirect): Payment
    {
        return WriteTransaction::run(function () use ($payment, $redirect): Payment {
            $locked = Payment::query()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->provider_reference !== null) {
                return $locked;
            }

            $locked->update(['provider_reference' => $redirect->reference, 'redirect_url' => $redirect->url]);

            PaymentEvent::query()->create([
                'payment_id' => $locked->getKey(),
                'driver' => $locked->driver,
                'kind' => PaymentEventKind::Started,
                'provider_reference' => $redirect->reference,
                'reported_status' => PaymentState::Started,
                'applied' => true,
                'payload' => ['idempotency_key' => $locked->idempotency_key, 'redirect_url' => $redirect->url],
            ]);

            return $locked;
        });
    }
}
