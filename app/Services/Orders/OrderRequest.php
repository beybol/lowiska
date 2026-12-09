<?php

namespace App\Services\Orders;

use App\Models\Fishery;
use App\Models\Position;
use App\Models\User;
use InvalidArgumentException;

/**
 * Żądanie utworzenia zamówienia — wejście `OrderPlacement::place()` (zadanie 074).
 *
 * Jedno zamówienie = jedno łowisko sprzedaży i jedno konto; najwyżej jedna rezerwacja (`$stay`) i dowolna liczba
 * pozwoleń (073 R43). Kanał wędkarza nie niesie wyjątków operatora ani ceny uzgodnionej — żądanie nie ma na nie pól.
 */
final readonly class OrderRequest
{
    /**
     * @param  list<OrderPermitRequest>  $permits
     * @param  string|null  $ipAddress  adres klienta — licznik limitu nowych zamówień na IP (`OrderPlacementLimit`, R264)
     * @param  OrderDayRequest|null  $day  dniówka albo wejściówka (zadanie 086) — zamiast pobytu, nigdy razem z nim
     */
    public function __construct(
        public User $user,
        public Fishery $fishery,
        public ?OrderStayRequest $stay = null,
        public array $permits = [],
        public ?string $ipAddress = null,
        public ?OrderDayRequest $day = null,
    ) {
        if ($stay !== null && $day !== null) {
            throw new InvalidArgumentException('An order holds a stay or a day, never both.');
        }
    }

    /** Stanowisko pozycji rezerwacji — pobytu albo dniówki; `null` dla zamówienia bez stanowiska. */
    public function position(): ?Position
    {
        return $this->stay->position ?? $this->day?->position;
    }

    public function isEmpty(): bool
    {
        return $this->stay === null && $this->day === null && $this->permits === [];
    }
}
