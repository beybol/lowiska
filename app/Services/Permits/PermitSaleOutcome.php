<?php

namespace App\Services\Permits;

use App\Enums\PermitSaleProblem;
use App\Models\PermitPurchase;

/**
 * Wynik operacji `PermitSale` — odmowa to komunikat dla operatora, nie błąd.
 */
final readonly class PermitSaleOutcome
{
    private function __construct(
        public bool $succeeded,
        public ?PermitPurchase $purchase = null,
        public ?PermitSaleProblem $problem = null,
    ) {}

    public static function succeeded(PermitPurchase $purchase): self
    {
        return new self(true, $purchase);
    }

    public static function refused(PermitSaleProblem $problem): self
    {
        return new self(false, problem: $problem);
    }

    public function message(): ?string
    {
        return $this->problem?->label();
    }
}
