<?php

namespace App\Services\Booking;

use App\Enums\PermitHolding;
use App\Models\PermitPurchase;
use App\Services\Permits\PermitEntitlement;

/**
 * Pozytywny wynik kroku pozwolenia (`BookingPermit`): pozwolenie zapisywane w rezerwacji (`null` = bez pozwolenia)
 * i wyjątki operatora dopisane przez ten krok.
 */
final readonly class BookingPermitResult
{
    /**
     * @param  list<array<string, mixed>>  $exceptions
     */
    public function __construct(
        public PermitEntitlement $entitlement,
        public ?PermitPurchase $permit,
        public array $exceptions,
    ) {}

    /** Kto pyta warstwę oferty — cena posiadacza wyłącznie z pozwoleniem zapisanym w rezerwacji. */
    public function holding(): PermitHolding
    {
        return $this->permit === null ? PermitHolding::Unverified : PermitHolding::Holder;
    }

    /**
     * Rodzaje pozwoleń ważnych w całym pobycie — dla wymogu pozwolenia usług (059).
     *
     * @return array<int, int>
     */
    public function heldPermitIds(): array
    {
        return $this->entitlement->heldPermitIds;
    }
}
