<?php

namespace App\Services\Orders\Fulfilment;

use App\Enums\OrderItemKind;
use App\Models\Fishery;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\Permits\PermitSale;

/**
 * Realizator pozycji POZWOLENIA opłaconego zamówienia (zadanie 077, ADR-036 R1) — zarejestrowany dla
 * `OrderItemKind::Permit` w `AppServiceProvider::boot()`. Kontrakt: `OrderItemFulfiller`.
 *
 * Relacja wędkarza z łowiskiem sprzedaży (`PurchaseRelation`: utworzona albo połączona, od razu `linked`) → pozwolenie
 * z zamrożonej migawki pozycji przez jedyną ścieżkę zapisu (`PermitSale::issue()`: `Active`, źródło `online`,
 * potwierdzenie `payment`, numer nadany teraz, kopia numeru karty i zdjęcia z konta) → wskazanie na pozycji.
 *
 * Bez maila z prośbą o potwierdzenie i bez zużywania limitów próśb (wędkarz kupił sam); mail o zakupie wysyła słuchacz
 * zdarzenia `OrderPaid` po zatwierdzeniu realizacji (zadanie 078).
 */
final class PermitItemFulfiller implements OrderItemFulfiller
{
    public function __construct(
        private readonly PurchaseRelation $relations,
        private readonly PermitSale $permits,
    ) {}

    public function fulfil(OrderItem $item, Order $order): void
    {
        $fishery = $order->fishery;
        $snapshot = $item->snapshot ?? [];

        if ($item->kind !== OrderItemKind::Permit || ! $fishery instanceof Fishery || ! isset($snapshot['permit_id'])) {
            throw new OrderItemRefused('the permit item has no fishery or no frozen terms');
        }

        $purchase = $this->permits->issue($fishery, $this->relations->for($order), $snapshot, $order->user);

        $item->update(['permit_purchase_id' => $purchase->getKey()]);
    }
}
