<?php

namespace App\Services\Permits;

use App\Enums\PermitSaleProblem;
use RuntimeException;

/**
 * Odmowa wewnątrz transakcji `PermitSale` — wycofuje zapis; wynik powstaje dopiero poza transakcją.
 */
final class PermitSaleRefused extends RuntimeException
{
    public function __construct(public readonly PermitSaleProblem $problem)
    {
        parent::__construct($problem->value);
    }
}
