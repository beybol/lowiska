<?php

namespace App\Services\Orders;

use App\Models\Fishery;
use App\Models\User;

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
     */
    public function __construct(
        public User $user,
        public Fishery $fishery,
        public ?OrderStayRequest $stay = null,
        public array $permits = [],
    ) {}
}
