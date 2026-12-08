<?php

namespace App\Services\Orders;

use App\Models\LongTermPermit;

/**
 * Pozycja pozwolenia w żądaniu zamówienia: rodzaj i — przy pozwoleniu dla dziecka — imię i nazwisko dziecka.
 * Posiadaczem pozwolenia własnego jest konto zamawiającego.
 */
final readonly class OrderPermitRequest
{
    public function __construct(
        public LongTermPermit $permit,
        public ?string $childName = null,
    ) {}
}
