<?php

namespace App\Services\Orders;

use App\Enums\OrderProblem;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Position;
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
        return WriteTransaction::run(function () use ($order, $documents, $now): OrderOutcome {
            $locked = $this->locked($order);
            // Kolejność blokad jak w realizacji: zamówienie → stanowisko. Czas czytany PO blokadach — żądanie, które
            // na nie czekało, nie może uznać blokady za trwającą na podstawie zegara sprzed oczekiwania.
            $positionIds = $this->lockPositions($locked);
            $now = CarbonImmutable::instance($now ?? now());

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

                // Zamówienie z pobytem bez ani jednego slotu straciło blokadę (usunął ją zapis innego wędkarza albo
                // operatora) — przedłużenie samego terminu na zamówieniu udawałoby, że termin jest nadal trzymany.
                if (StayHold::extend($locked, $until) === 0 && $positionIds !== []) {
                    return OrderOutcome::refused(OrderProblem::HoldExpired, $locked);
                }
            }

            $locked->update($changes);

            return OrderOutcome::succeeded($locked);
        });
    }

    /**
     * Blokada wierszy stanowisk pozycji zamówienia, rosnąco po id — zapis rezerwacji usuwa wygasłe blokady właśnie
     * pod tą blokadą (`StayHold::purgeExpired()`), więc dopiero za nią stan slotów zamówienia jest pewny.
     *
     * @return list<int>
     */
    private function lockPositions(Order $order): array
    {
        $ids = $order->items()->whereNotNull('position_id')->orderBy('position_id')->pluck('position_id')
            ->map(fn (mixed $id): int => (int) $id)->unique()->values()->all();

        if ($ids !== []) {
            Position::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
        }

        return $ids;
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
     *
     * ⚠️ Kolejność blokad: konto → zamówienia → STANOWISKA → dopiero zwolnienie slotów. Stanowiska zamykanych zamówień
     * i stanowisko nowego pobytu (`$newPositionIds`) blokuje się JEDNYM zapytaniem, rosnąco po id, zanim zniknie
     * pierwszy slot: usunięcie slotów bez blokady stanowiska, a potem sięgnięcie po nią dla nowego pobytu zakleszczało
     * się z zapisem, który tę blokadę już trzymał i czekał na te same wiersze slotów.
     *
     * @param  list<int>  $newPositionIds  stanowiska, które nowe zamówienie zablokuje zaraz potem
     */
    public function closePendingOf(User $user, CarbonImmutable $now, array $newPositionIds = []): void
    {
        $pending = Order::query()
            ->where('user_id', $user->getKey())
            ->where('status', OrderStatus::AwaitingPayment->value)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $positionIds = OrderItem::query()->whereIn('order_id', $pending->modelKeys())->whereNotNull('position_id')->pluck('position_id')
            ->merge($newPositionIds)->map(fn (mixed $id): int => (int) $id)->unique()->sort()->values()->all();

        if ($positionIds !== []) {
            Position::query()->whereKey($positionIds)->orderBy('id')->lockForUpdate()->get();
        }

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
