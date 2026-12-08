<?php

namespace App\Services\Orders;

use App\Enums\OrderProblem;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use App\Services\Booking\StayHold;
use App\Services\WriteTransaction;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Zmiany stanu zamówienia PRZED płatnością (zadanie 074): porzucenie („Zmień wybór"), przedłużenie blokady przy
 * rozpoczęciu płatności i wygaśnięcie. Każda idzie pod blokadą wiersza zamówienia, w `WriteTransaction::run()`,
 * i w tej samej transakcji zwalnia albo przesuwa blokadę zasobów (`StayHold`). Opłacenie — `OrderFulfilment`.
 *
 * ⚠️ O tym, czy zamówienie trzyma zasoby, rozstrzyga CZAS (`Order::isHolding()`), nie stan (R114): zmiana stanu na
 * `Expired` przez harmonogram jest sprzątaniem. Dlatego każda metoda sprawdza termin sama, pod blokadą wiersza.
 */
final class OrderLifecycle
{
    /** „Zmień wybór": zamówienie oczekujące → `Abandoned`, blokada zwolniona od razu (073 R37). */
    public function abandon(Order $order): OrderOutcome
    {
        return WriteTransaction::run(function () use ($order): OrderOutcome {
            $locked = $this->locked($order);

            if ($locked->status !== OrderStatus::AwaitingPayment) {
                return OrderOutcome::refused(OrderProblem::NotAwaitingPayment, $locked);
            }

            $this->close($locked, OrderStatus::Abandoned, CarbonImmutable::now());

            return OrderOutcome::succeeded($locked);
        });
    }

    /**
     * Rozpoczęcie płatności (R116): termin blokady = pierwotny + `config('orders.payment_extension_minutes')`,
     * jednorazowo — kolejne wywołanie niczego nie przesuwa. Po terminie blokady płatności się nie zaczyna
     * (073 R102: „Sprawdź termin ponownie"). `$documents` — wersje dokumentów zaakceptowane na podsumowaniu.
     *
     * @param  array<string, int|null>|null  $documents
     */
    public function beginPayment(Order $order, ?array $documents = null, ?CarbonInterface $now = null): OrderOutcome
    {
        $now = CarbonImmutable::instance($now ?? now());

        return WriteTransaction::run(function () use ($order, $documents, $now): OrderOutcome {
            $locked = $this->locked($order);

            if ($locked->status !== OrderStatus::AwaitingPayment) {
                return OrderOutcome::refused(OrderProblem::NotAwaitingPayment, $locked);
            }

            if (! $locked->isHolding($now)) {
                return OrderOutcome::refused(OrderProblem::HoldExpired, $locked);
            }

            $changes = $documents === null ? [] : ['documents' => $documents];

            if ($locked->hold_extended_at === null) {
                $until = $locked->hold_expires_at->addMinutes((int) config('orders.payment_extension_minutes'));
                $changes += ['hold_expires_at' => $until, 'hold_extended_at' => $now];
                StayHold::extend($locked, $until);
            }

            $locked->update($changes);

            return OrderOutcome::succeeded($locked);
        });
    }

    /**
     * Wygaszenie zamówienia po terminie blokady (R114) — woła `reservations:expire`. Idempotentne: zamówienie przed
     * terminem, już wygasłe, porzucone albo opłacone zwraca `false` i niczego nie zmienia.
     */
    public function expire(Order $order, ?CarbonInterface $now = null): bool
    {
        $now = CarbonImmutable::instance($now ?? now());

        return WriteTransaction::run(function () use ($order, $now): bool {
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->first();

            if ($locked === null || $locked->status !== OrderStatus::AwaitingPayment || $locked->isHolding($now)) {
                return false;
            }

            $this->close($locked, OrderStatus::Expired, $now);

            return true;
        });
    }

    /**
     * Zamknięcie oczekujących zamówień konta przed utworzeniem nowego (R113): trzymające blokadę → `Abandoned`,
     * po terminie → `Expired`. ⚠️ Woła `OrderPlacement` WEWNĄTRZ swojej transakcji, po blokadzie wiersza konta.
     */
    public function closePendingOf(User $user, CarbonImmutable $now): void
    {
        $pending = Order::query()
            ->where('user_id', $user->getKey())
            ->where('status', OrderStatus::AwaitingPayment->value)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($pending as $order) {
            $this->close($order, $order->isHolding($now) ? OrderStatus::Abandoned : OrderStatus::Expired, $now);
        }
    }

    /** Stan końcowy bez płatności i zwolnienie blokady — zamówienie już zablokowane przez wołającego. */
    private function close(Order $order, OrderStatus $status, CarbonImmutable $now): void
    {
        $order->update([
            'status' => $status,
            $status === OrderStatus::Abandoned ? 'abandoned_at' : 'expired_at' => $now,
        ]);

        StayHold::release($order);
    }

    private function locked(Order $order): Order
    {
        return Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
    }
}
