<?php

namespace App\Services\Orders\Fulfilment;

use App\Enums\OrderItemKind;
use App\Enums\ReservationKind;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PermitPurchase;
use App\Services\Booking\ReservationBooking;

/**
 * Realizator pozycji REZERWACJI opłaconego zamówienia (zadanie 076, ADR-036 R1) — zarejestrowany dla
 * `OrderItemKind::Reservation` w `AppServiceProvider::boot()`. Kontrakt: `OrderItemFulfiller`.
 *
 * Relacja wędkarza z łowiskiem sprzedaży (`PurchaseRelation`: utworzona albo połączona, od razu `linked`) → rezerwacja
 * z zamrożonej migawki pozycji przez jedyną ścieżkę zapisu (`ReservationBooking::fulfil()`: potwierdzona, opłacona,
 * źródło `online`, potwierdzenie `payment`, sloty przejęte od pozycji) → wskazanie na pozycji.
 *
 * Pozwolenie użyte w rezerwacji (`pozwolenia-wedkarzy.md` §6):
 * - posiadane w chwili zamówienia — `snapshot.permit_purchase_id`;
 * - kupowane w TYM SAMYM zamówieniu — `snapshot.future_permit_id` wskazuje rodzaj, a zakup powstał chwilę wcześniej
 *   z pozycji pozwolenia własnego tego rodzaju (kolejność realizacji: pozwolenia przed rezerwacją, R111).
 *
 * ⚠️ Realizator niczego nie wycenia i nie sprawdza reguł sprzedaży; nie przyjmuje i nie przekazuje wyjątków operatora
 * ani ceny uzgodnionej (R148). Maile wysyła słuchacz `OrderPaid` po zatwierdzeniu realizacji (zadanie 078).
 */
final class ReservationItemFulfiller implements OrderItemFulfiller
{
    public function __construct(
        private readonly PurchaseRelation $relations,
        private readonly ReservationBooking $booking,
    ) {}

    public function fulfil(OrderItem $item, Order $order): void
    {
        $snapshot = $item->snapshot ?? [];

        // Wejściówka (zadanie 086) nie ma stanowiska; pobyt i dniówka — zawsze.
        $positionless = $item->dayKind() === ReservationKind::DayPass;

        if ($item->kind !== OrderItemKind::Reservation || ($item->position_id === null) !== $positionless || ! is_array($snapshot['terms'] ?? null)) {
            throw new OrderItemRefused('the reservation item has no position or no frozen terms');
        }

        $angler = $this->relations->for($order);

        if ((int) $angler->fishery_id !== (int) $order->fishery_id) {
            throw new OrderItemRefused('the angler relation belongs to another fishery');
        }

        $reservation = $this->booking->fulfil($item, $angler, $order->user, $this->permitOf($snapshot, $order));

        $item->update(['reservation_id' => $reservation->getKey()]);
    }

    /**
     * Pozwolenie, które rezerwacja wskazuje jako użyte — bez ponownego doboru: to samo, które dało cenę w chwili
     * zamówienia. Pozwolenie przyszłe bez zrealizowanej pozycji to błąd zamówienia, nie rezerwacja bez pozwolenia.
     *
     * @param  array<string, mixed>  $snapshot
     */
    private function permitOf(array $snapshot, Order $order): ?PermitPurchase
    {
        if (isset($snapshot['permit_purchase_id'])) {
            return PermitPurchase::query()->find((int) $snapshot['permit_purchase_id']);
        }

        if (! isset($snapshot['future_permit_id'])) {
            return null;
        }

        $bought = $order->items->first(fn (OrderItem $sibling): bool => $sibling->kind === OrderItemKind::Permit
            && (int) $sibling->long_term_permit_id === (int) $snapshot['future_permit_id']
            && $sibling->child_name === null
            && $sibling->permit_purchase_id !== null);

        return PermitPurchase::query()->find($bought?->permit_purchase_id)
            ?? throw new OrderItemRefused('the permit bought with the stay was not fulfilled before the reservation');
    }
}
