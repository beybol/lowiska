<?php

namespace App\Services;

use App\Enums\SaleUnavailabilityReason;
use Carbon\CarbonImmutable;

/**
 * Odpowiedź `DaySellability` (zadanie 084): dzień sprzedawalny albo odmowa z jednym powodem. Niesie dzień łowiska
 * (`window`), gdy łowisko ma godziny dnia — zapis i opis terminu biorą go stąd, nie liczą drugi raz.
 */
final readonly class DaySellabilityVerdict
{
    private function __construct(
        public bool $sellable,
        public ?DaySaleWindow $window,
        public ?SaleUnavailabilityReason $reason = null,
        // Przy odmowie z blokady zakupu online — do kiedy trwa (jak przy dobie, zadanie 074).
        public ?CarbonImmutable $heldUntil = null,
    ) {}

    public static function sellable(DaySaleWindow $window): self
    {
        return new self(true, $window);
    }

    public static function refused(SaleUnavailabilityReason $reason, ?DaySaleWindow $window, ?CarbonImmutable $heldUntil = null): self
    {
        return new self(false, $window, $reason, $heldUntil);
    }
}
