<?php

namespace App\Services\Orders\Fulfilment;

use App\Models\Order;
use App\Models\OrderItem;

/**
 * Kontrakt realizacji JEDNEJ pozycji opłaconego zamówienia (zadanie 074, ADR-036 R1). Realizator danego rodzaju
 * pozycji rejestruje się w `OrderItemFulfillers`; woła go wyłącznie `OrderFulfilment::fulfil()`.
 *
 * Co gwarantuje wołający:
 * - transakcja `WriteTransaction::run()` jest otwarta (READ COMMITTED), wiersz zamówienia jest zablokowany;
 * - wiersze stanowiska i rodzajów pozwoleń zamówienia są już zablokowane, w kolejności jedynej ścieżki zapisu;
 * - blokada zasobów pozycji TRWA (po spóźnionej płatności została założona ponownie) — sloty i egzemplarze usług
 *   pozycji istnieją, a miejsce w limicie sprzedaży jest wolne;
 * - kolejność pozycji: pozwolenia własne → pozwolenia dzieci → rezerwacja (R111), więc rezerwacja może wskazać
 *   pozwolenie zapisane chwilę wcześniej (`$order->items` niosą już `permit_purchase_id`).
 *
 * Czego wymaga się od realizatora:
 * - zapis WYŁĄCZNIE z zamrożonej migawki (`$item->snapshot`) — bez ponownej wyceny i bez ponownego sprawdzania reguł
 *   sprzedaży i limitów; żadnych parametrów wyjątków operatora z zewnątrz;
 * - zapis przez jedyną ścieżkę zapisu swojego bytu (`ReservationBooking`, `PermitSale`), bez własnej transakcji
 *   najwyższego poziomu (transakcję otwiera wyłącznie `WriteTransaction` wołającego);
 * - pozycja rezerwacji przejmuje blokadę: `StayHold::transfer($item, $reservation)`;
 * - po zapisie ustawia na pozycji `reservation_id` albo `permit_purchase_id` (R120); relację wędkarza z łowiskiem
 *   zapisuje też w `$order->fishery_angler_id`, żeby kolejne pozycje użyły tej samej;
 * - odmowa to `OrderItemRefused` — wycofuje CAŁE zamówienie („wszystko albo nic", R118). Maile i inne skutki
 *   poza bazą wysyła wołający po zatwierdzeniu, nie realizator.
 */
interface OrderItemFulfiller
{
    public function fulfil(OrderItem $item, Order $order): void;
}
