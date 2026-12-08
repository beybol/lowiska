<?php

namespace App\Services\Orders;

use App\Enums\OrderProblem;
use RuntimeException;

/**
 * Realizacja zamówienia nie może się zakończyć — wyjątek wewnętrzny `OrderFulfilment`: wycofuje transakcję
 * realizacji, a wołający dostaje `OrderOutcome` z powodem i zamówieniem w stanie `Failed`.
 */
final class OrderUnfulfillable extends RuntimeException
{
    public function __construct(public readonly OrderProblem $problem, string $message = '')
    {
        parent::__construct($message);
    }
}
