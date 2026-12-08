<?php

namespace App\Services;

use App\Enums\SaleUnavailabilityReason;
use Carbon\CarbonImmutable;

/**
 * Odpowiedź warstwy oferty dnia (zadanie 084, ADR-040, 084-R3): dzień sprzedawalny i wyceniony albo odmowa z jednym
 * powodem — w kształcie werdyktu doby (`SaleOfferVerdict`).
 *
 * `fromSaleRules` — odmowa pochodzi z reguł sprzedaży dnia (`DaySellability`), więc kanał operatora może ją przekroczyć
 * wyjątkiem z powodem; zajętości (`SaleUnavailabilityReason::isOccupancy()`) nie przekracza nikt. Odmowa z wymogu
 * pozwolenia i z braku ceny mają własne drogi (wyjątek pozwolenia, cena uzgodniona).
 */
final readonly class DayOfferVerdict implements SaleOfferVerdict
{
    private function __construct(
        public bool $available,
        public ?DaySaleWindow $window,
        public ?DayPriceBreakdown $breakdown = null,
        public ?SaleUnavailabilityReason $reason = null,
        public bool $fromSaleRules = false,
        public ?CarbonImmutable $heldUntil = null,
    ) {}

    public static function offered(DaySaleWindow $window, DayPriceBreakdown $breakdown): self
    {
        return new self(true, $window, $breakdown);
    }

    public static function notSellable(DaySellabilityVerdict $verdict): self
    {
        return new self(false, $verdict->window, reason: $verdict->reason, fromSaleRules: true, heldUntil: $verdict->heldUntil);
    }

    public static function permitHoldersOnly(): self
    {
        return new self(false, null, reason: SaleUnavailabilityReason::PermitHoldersOnly);
    }

    /** Dzień sprzedawalny, bez stawki łowiącego — jedyna odmowa, którą może zastąpić cena uzgodniona. */
    public static function notPriced(DaySaleWindow $window, DayPriceBreakdown $breakdown): self
    {
        return new self(false, $window, $breakdown, SaleUnavailabilityReason::NoDayPrice);
    }

    public function isUnpriced(): bool
    {
        return $this->reason === SaleUnavailabilityReason::NoDayPrice;
    }

    public function isAvailable(): bool
    {
        return $this->available;
    }

    public function refusalReason(): ?SaleUnavailabilityReason
    {
        return $this->reason;
    }

    public function totalInCents(): ?int
    {
        return $this->available ? $this->breakdown?->totalInCents() : null;
    }

    public function priceExplanation(?string $permitName = null): ?StayPriceExplanation
    {
        return $this->available && $this->breakdown !== null ? StayPriceExplanation::ofDay($this->breakdown, $permitName) : null;
    }
}
