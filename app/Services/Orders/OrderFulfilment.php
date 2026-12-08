<?php

namespace App\Services\Orders;

use App\Enums\OrderItemKind;
use App\Enums\OrderProblem;
use App\Enums\OrderStatus;
use App\Models\LongTermPermit;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Position;
use App\Services\Booking\StayHold;
use App\Services\Orders\Fulfilment\OrderItemFulfillers;
use App\Services\Orders\Fulfilment\OrderItemRefused;
use App\Services\Permits\PermitSalesCount;
use App\Services\WriteTransaction;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use LogicException;

/**
 * JEDYNE miejsce realizujące opłacone zamówienie (zadanie 074, ADR-036 R1) — woła je obsługa wyniku płatności (075).
 *
 * Jedna transakcja `WriteTransaction::run()`: blokada wiersza zamówienia → blokady stanowiska i rodzajów pozwoleń
 * (kolejność jedynej ścieżki zapisu, R111) → gdy blokada zasobów wygasła, ponowne jej założenie (R117) → realizacja
 * każdej pozycji z zamrożonej migawki przez jej realizatora (`OrderItemFulfillers`), w kolejności: pozwolenia własne
 * → pozwolenia dzieci → rezerwacja → stan `Paid`. Bez ponownej wyceny i bez ponownego sprawdzania reguł sprzedaży.
 *
 * ⚠️ **„Wszystko albo nic" (R118):** odmowa którejkolwiek pozycji (`OrderItemRefused`) albo konflikt po spóźnionej
 * płatności wycofuje CAŁĄ transakcję, a zamówienie przechodzi w `Failed` w osobnej transakcji, z powodem w dzienniku.
 * Płatność zostaje opłacona — zwrot należy do etapu 6 (w demo atrapa nic nie pobiera).
 *
 * Idempotentne: zamówienie już opłacone zwraca sukces bez zmian (powtórzone powiadomienie o płatności).
 */
final class OrderFulfilment
{
    public function __construct(private readonly OrderItemFulfillers $fulfillers) {}

    public function fulfil(Order $order): OrderOutcome
    {
        try {
            return WriteTransaction::run(fn (): OrderOutcome => $this->run($order));
        } catch (OrderUnfulfillable $failure) {
            return OrderOutcome::refused($failure->problem, $this->fail($order, $failure));
        }
    }

    private function run(Order $order): OrderOutcome
    {
        $locked = Order::query()->with('items')->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

        if ($locked->status === OrderStatus::Paid) {
            return OrderOutcome::succeeded($locked);
        }

        if ($locked->status === OrderStatus::Failed) {
            return OrderOutcome::refused(OrderProblem::NotAwaitingPayment, $locked);
        }

        $permits = $this->lockResources($locked->items);
        // Czas czytany PO blokadach: zapis czekający na wiersz stanowiska mógł w tym czasie doczekać terminu blokady.
        $now = CarbonImmutable::now();

        if (! $locked->isHolding($now)) {
            $this->retake($locked, $permits, $now);
        }

        foreach ($this->inFulfilmentOrder($locked->items) as $item) {
            $this->fulfilItem($item, $locked);
        }

        // Po przejęciu przez rezerwację żadna blokada nie zostaje; resztki zwalnia się razem ze zmianą stanu.
        StayHold::release($locked);
        $locked->update(['status' => OrderStatus::Paid, 'paid_at' => $now]);

        return OrderOutcome::succeeded($locked->load('items'));
    }

    private function fulfilItem(OrderItem $item, Order $order): void
    {
        try {
            $this->fulfillers->for($item->kind)->fulfil($item, $order);
        } catch (OrderItemRefused $refusal) {
            throw new OrderUnfulfillable(OrderProblem::FulfilmentRefused, $refusal->getMessage());
        }

        if (! $item->isFulfilled()) {
            throw new LogicException("The fulfiller of order item {$item->getKey()} did not record what it created.");
        }
    }

    /**
     * Blokady wierszy z góry, w kolejności jedynej ścieżki zapisu: stanowisko, potem rodzaje pozwoleń rosnąco po id.
     * Realizatory blokują te same wiersze ponownie (w tej samej transakcji), więc ich kolejność wywołania —
     * pozwolenia przed rezerwacją — nie odwraca kolejności blokad.
     *
     * @param  Collection<int, OrderItem>  $items
     * @return Collection<int, LongTermPermit> rodzaje pozwoleń zamówienia, kluczowane id
     */
    private function lockResources(Collection $items): Collection
    {
        $positionIds = $items->pluck('position_id')->filter()->unique()->sort()->values()->all();
        $permitIds = $items->pluck('long_term_permit_id')->filter()->unique()->sort()->values()->all();

        if ($positionIds !== []) {
            Position::query()->whereKey($positionIds)->orderBy('id')->lockForUpdate()->get();
        }

        return $permitIds === []
            ? new Collection
            : LongTermPermit::query()->whereKey($permitIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    /**
     * Spóźniona płatność (R117): zasoby sprawdzane od nowa pod blokadami wierszy — stanowisko i egzemplarze usług
     * (`StayHold::retake()`), miejsce w limicie sprzedaży każdego rodzaju. Reguł sprzedaży i ceny NIE sprawdza się
     * ponownie; konflikt kończy realizację.
     *
     * @param  Collection<int, LongTermPermit>  $permits
     */
    private function retake(Order $order, Collection $permits, CarbonImmutable $now): void
    {
        $until = $now->addMinutes((int) config('orders.hold_minutes'));
        $wanted = [];

        foreach ($order->items as $item) {
            if ($item->kind === OrderItemKind::Reservation && ! StayHold::retake($item, $until)) {
                throw new OrderUnfulfillable(OrderProblem::ResourcesTaken, 'position or services taken');
            }

            if ($item->kind === OrderItemKind::Permit) {
                $wanted[(int) $item->long_term_permit_id] = ($wanted[(int) $item->long_term_permit_id] ?? 0) + 1;
            }
        }

        foreach ($wanted as $permitId => $count) {
            $permit = $permits->get($permitId);

            if ($permit === null || ! self::hasPlaces($permit, $count, $now, (int) $order->getKey())) {
                throw new OrderUnfulfillable(OrderProblem::ResourcesTaken, 'permit sales limit reached');
            }
        }
    }

    private static function hasPlaces(LongTermPermit $permit, int $count, CarbonImmutable $now, int $orderId): bool
    {
        return $permit->sales_limit === null
            || PermitSalesCount::sold($permit) + PermitSalesCount::held($permit, $now, $orderId) + $count <= $permit->sales_limit;
    }

    /**
     * Pozwolenia własne → pozwolenia dzieci → rezerwacja (R111): opiekun przed dzieckiem, a rezerwacja po
     * pozwoleniu, które ma wskazać.
     *
     * @param  Collection<int, OrderItem>  $items
     * @return Collection<int, OrderItem>
     */
    private function inFulfilmentOrder(Collection $items): Collection
    {
        return $items->sortBy(fn (OrderItem $item): array => [
            match (true) {
                $item->kind === OrderItemKind::Reservation => 2,
                $item->child_name !== null => 1,
                default => 0,
            },
            (int) $item->getKey(),
        ])->values();
    }

    /** Zamówienie opłacone, ale niezrealizowane: stan `Failed`, blokada zwolniona, powód w dzienniku (R117, R118). */
    private function fail(Order $order, OrderUnfulfillable $failure): Order
    {
        return WriteTransaction::run(function () use ($order, $failure): Order {
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status->isFinal()) {
                return $locked;
            }

            $locked->update([
                'status' => OrderStatus::Failed,
                'failed_at' => CarbonImmutable::now(),
                'failure_reason' => mb_substr($failure->problem->value.': '.$failure->getMessage(), 0, 255),
            ]);
            StayHold::release($locked);

            return $locked;
        });
    }
}
