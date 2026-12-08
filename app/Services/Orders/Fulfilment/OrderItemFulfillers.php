<?php

namespace App\Services\Orders\Fulfilment;

use App\Enums\OrderItemKind;
use LogicException;

/**
 * Rejestr realizatorów pozycji zamówienia — jeden na rodzaj pozycji (zadanie 074). Singleton kontenera
 * (`AppServiceProvider::register()`); realizatory dopisuje się w `AppServiceProvider::boot()`:
 *
 *     app(OrderItemFulfillers::class)->register(OrderItemKind::Permit, PermitItemFulfiller::class);
 *
 * ⚠️ Rodzaj bez realizatora to błąd konfiguracji, nie odmowa: `for()` rzuca `LogicException`, transakcja realizacji
 * się wycofuje, a zamówienie NIE przechodzi w `Failed` — wraca do niego kolejne powiadomienie o płatności.
 */
final class OrderItemFulfillers
{
    /** @var array<string, class-string<OrderItemFulfiller>|OrderItemFulfiller> */
    private array $fulfillers = [];

    /**
     * @param  class-string<OrderItemFulfiller>|OrderItemFulfiller  $fulfiller  klasa rozwiązywana z kontenera albo instancja
     */
    public function register(OrderItemKind $kind, string|OrderItemFulfiller $fulfiller): void
    {
        $this->fulfillers[$kind->value] = $fulfiller;
    }

    public function for(OrderItemKind $kind): OrderItemFulfiller
    {
        $fulfiller = $this->fulfillers[$kind->value]
            ?? throw new LogicException("No fulfiller is registered for order items of kind [{$kind->value}].");

        return $fulfiller instanceof OrderItemFulfiller ? $fulfiller : app($fulfiller);
    }
}
