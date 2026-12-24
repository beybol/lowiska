<?php

namespace App\Services\Payments;

use App\Enums\OrderProblem;
use App\Enums\PaymentEventKind;
use App\Enums\PaymentState;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Services\Orders\OrderLifecycle;
use App\Services\Payments\Accounts\CompanyVerification;
use App\Services\PortalRoutes;
use App\Services\WriteTransaction;
use Illuminate\Support\Str;

/**
 * „Przejdź do płatności" — JEDYNE miejsce rozpoczynające płatność zamówienia (zadanie 075, ADR-037).
 *
 * Kolejność: (1) JEDNA transakcja pod blokadą wiersza zamówienia: `OrderLifecycle::beginPayment()` — zamówienie musi
 * czekać na płatność i trzymać zasoby; blokada przedłuża się jeden raz, zapisują się wersje zaakceptowanych
 * dokumentów — oraz płatność `Started`; (2) rozpoczęcie u operatora POZA transakcją (u prawdziwego operatora to
 * wywołanie sieciowe); (3) zapis identyfikatora u operatora i adresu przekierowania razem z wpisem w dzienniku zdarzeń.
 *
 * Powtórzone wywołanie (dwuklik, powrót na podsumowanie) nie zakłada drugiej płatności: zwraca rozpoczętą —
 * ponownej płatności w wersji demonstracyjnej nie ma (R62). Zamówienie z płatnością już OPŁACONĄ, które nadal czeka,
 * nie dostaje nowej płatności: domyka się jego realizację (`PaymentNotifications::resume()`).
 *
 * ⚠️ Rozpoczęcie płatności niczego nie opłaca. Stan płatności zmienia wyłącznie `PaymentNotifications::handle()`.
 */
final class PaymentCheckout
{
    public function __construct(
        private readonly OrderLifecycle $lifecycle,
        private readonly PaymentNotifications $notifications,
    ) {}

    /**
     * @param  array<string, int|null>|null  $documents  wersje dokumentów zaakceptowane na podsumowaniu
     */
    public function begin(Order $order, ?array $documents = null): PaymentCheckoutOutcome
    {
        $driver = PaymentDrivers::active();

        if ($driver === null) {
            return PaymentCheckoutOutcome::refused(OrderProblem::OnlineSaleUnavailable);
        }

        $payment = WriteTransaction::run(fn (): Payment|OrderProblem => $this->open($order, $documents, $driver));

        if ($payment instanceof OrderProblem) {
            return PaymentCheckoutOutcome::refused($payment);
        }

        // Płatność już opłacona, a zamówienie nadal czeka (awaria między zapisem płatności a realizacją): drugiej
        // płatności się nie zakłada — domyka się realizację tą samą drogą, co powtórzone powiadomienie.
        if ($payment->status === PaymentState::Paid) {
            $this->notifications->resume($payment);

            return PaymentCheckoutOutcome::alreadyPaid($payment);
        }

        if ($payment->provider_reference === null) {
            $payment = $this->register($payment, $driver->start($this->requestFor($payment)));
        }

        return PaymentCheckoutOutcome::started($payment);
    }

    /**
     * Jedna transakcja pod blokadą wiersza zamówienia: płatność opłacona (zwracana bez zmian) → firma zweryfikowana → warunki rozpoczęcia
     * i przedłużenie blokady (`OrderLifecycle::beginPayment()`: zamówienie czeka na płatność i trzyma zasoby) →
     * rozpoczęta płatność tego sterownika albo nowa. Sprawdzenie stanu i założenie płatności nie mogą się rozejść —
     * inaczej równoległa realizacja albo porzucenie zostawiłyby płatność rozpoczętą dla zamkniętego zamówienia.
     *
     * @param  array<string, int|null>|null  $documents
     */
    private function open(Order $order, ?array $documents, PaymentDriver $driver): Payment|OrderProblem
    {
        $locked = Order::query()->with('fishery.company')->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

        $paid = Payment::query()
            ->where('order_id', $locked->getKey())
            ->where('status', PaymentState::Paid->value)
            ->orderBy('id')
            ->first();

        if ($paid !== null) {
            return $paid;
        }

        // Weryfikacja firmy mogła zostać cofnięta po złożeniu zamówienia — odbiorca wpłaty musi ją mieć teraz (089).
        if (! CompanyVerification::allows($locked->fishery?->company)) {
            return OrderProblem::OnlineSaleUnavailable;
        }

        $begun = $this->lifecycle->beginPayment($locked, $documents);

        if (! $begun->succeeded) {
            return $begun->problem ?? OrderProblem::NotAwaitingPayment;
        }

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
        $order = $payment->order()->with(['fishery.company', 'user'])->firstOrFail();
        $statusUrl = PortalRoutes::orderUrl('status', $order->routeNumber());

        return new PaymentRequest(
            idempotencyKey: (string) $payment->idempotency_key,
            amountCents: (int) $payment->amount_cents,
            currency: $payment->currency,
            description: __('Order :number', ['number' => $order->number]),
            returnUrl: $statusUrl,
            orderNumber: (string) $order->number,
            recipient: $order->fishery?->company,
            // Po błędzie ta sama strona co po sukcesie: czyta stan z bazy, niczego nie zmienia (088-R5).
            errorUrl: $statusUrl,
            payerEmail: $order->user?->email,
            payerName: $order->user === null ? null : trim($order->user->getFilamentName()),
            locale: app()->getLocale(),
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
