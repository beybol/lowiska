<?php

namespace App\Services\Permits;

use App\Enums\DayHolderEffect;
use App\Enums\PermitHolding;
use App\Enums\SaleUnavailabilityReason;
use App\Models\LongTermPermit;
use App\Models\PermitPurchase;

/**
 * Wynik `PermitEntitlements::forDay()` — co pozwolenia wędkarza dają w JEDNYM dniu (dniówka albo wejściówka, zadanie
 * 084). Tylko dane; reguły w `PermitEntitlements`, wybór pozwolenia w `MostFavourablePermit`.
 *
 * - `permit` — pozwolenie posiadane o największej uldze w cenie dnia (084-R6), zapisywane w rezerwacji jako użyte;
 * - `future` — rodzaj kupowany w tym samym zamówieniu (076), gdy żadne posiadane nie zostało dobrane;
 * - `refusal` — wyłącznie przy dniówce na stanowisku z wymogiem, gdy wędkarz nie ma wymaganego rodzaju ważnego w tym dniu.
 *   Limitów rodzaju dni nie zużywają (084-R9), więc odmowy z limitu tu nie ma. Wymagany rodzaj jest, ale nieopłacony —
 *   odmowa `PermitUnpaid` (zadanie 087, R82);
 * - `unpaid` — aktywne, niewpłacone pozwolenie, które dałoby ulgę albo spełniło wymóg, gdyby było opłacone (R82).
 */
final readonly class DayPermitEntitlement
{
    public function __construct(
        public ?PermitPurchase $permit = null,
        public ?LongTermPermit $future = null,
        public ?SaleUnavailabilityReason $refusal = null,
        public ?PermitPurchase $unpaid = null,
    ) {}

    /** Rodzaj pozwolenia, z którego idzie ulga — posiadany albo kupowany w tym samym zamówieniu. */
    public function kind(): ?LongTermPermit
    {
        return $this->permit === null ? $this->future : $this->permit->permit;
    }

    /** Ulga w cenie dnia — `null`, gdy wędkarz nie ma pozwolenia (wycena bez ulgi). */
    public function holderEffect(): ?DayHolderEffect
    {
        return $this->kind()?->dayHolderEffect();
    }

    /** Kto pyta warstwę oferty dnia: posiadacz albo `Unverified` — wymóg rozstrzyga ten wynik, jak przy dobie. */
    public function offerHolding(): PermitHolding
    {
        return PermitHolding::of($this->kind() !== null);
    }
}
