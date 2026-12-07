<?php

namespace App\Services\Permits;

use App\Enums\PermitHolding;
use App\Enums\SaleUnavailabilityReason;
use App\Models\PermitPurchase;

/**
 * Wynik `PermitEntitlements::resolve()` — co pozwolenia wędkarza dają w JEDNYM pobycie na JEDNYM stanowisku
 * (zadanie 064). Tylko dane; reguły żyją w `PermitEntitlements`.
 *
 * - `permit` — pozwolenie dobrane regułą (pierwsze z wolnym limitem, przy równych wcześniejszy koniec ważności);
 * - `refusal` — odmowa z wymogu stanowiska: brak wymaganego rodzaju, sezon nie obejmuje pobytu albo wyczerpany limit.
 *   Stanowisko bez wymogu nie odmawia nigdy — bez pozwolenia rezerwacja idzie po cenie bez zniżki;
 * - `exhausted` — przy odmowie z limitu: pozwolenie, które wyjątek operatora użyje ponad limit (R2);
 * - `heldPermitIds` — rodzaje pozwoleń ważnych w CAŁYM pobycie, dla wymogu pozwolenia usług (059).
 */
final readonly class PermitEntitlement
{
    /**
     * @param  array<int, int>  $heldPermitIds
     * @param  array{active: ?int, months: array<string, int>}|null  $remaining  limit pozostały PO tej rezerwacji
     *                                                                           dobranego pozwolenia (`null` = bez limitów)
     */
    public function __construct(
        public ?PermitPurchase $permit = null,
        public ?SaleUnavailabilityReason $refusal = null,
        public ?PermitPurchase $exhausted = null,
        public array $heldPermitIds = [],
        public ?array $remaining = null,
    ) {}

    /** Pozwolenie, z którego skorzysta rezerwacja, jeśli przejdzie — także ponad limit, wyjątkiem operatora. */
    public function usedPermit(): ?PermitPurchase
    {
        return $this->permit ?? $this->exhausted;
    }

    /**
     * Kto pyta warstwę oferty. Wymóg stanowiska rozstrzyga ten wynik (odmowa albo wyjątek operatora), więc oferta
     * dostaje `Holder` — cena posiadacza — albo `Unverified`: cena bez zniżki, bez ponownego sprawdzania wymogu.
     */
    public function offerHolding(): PermitHolding
    {
        return $this->usedPermit() === null ? PermitHolding::Unverified : PermitHolding::Holder;
    }
}
