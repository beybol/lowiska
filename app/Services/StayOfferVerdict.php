<?php

namespace App\Services;

use App\Enums\ParticipantRole;
use App\Enums\PricingFailure;
use App\Enums\SaleUnavailabilityReason;
use Carbon\CarbonImmutable;

/**
 * Odpowiedź warstwy oferty: albo pobyt jest **sprzedawalny i wyceniony**, albo odmowa
 * z **jednym** powodem — niezależnie od tego, która warstwa niżej ją zgłosiła (ADR-015).
 *
 * ⚠️ Odmowa wskazuje, **czego dotyczy**, tak samo jak w 017: powód ze sprzedawalności niesie
 * dobę albo zakres pakietu (przepuszczony z `StaySellabilityVerdict`), a odmowa „brak ceny" —
 * dobę, rolę i obsadę, dla których zabrakło stawki. Sam powód bez wskazania jest bezużyteczny
 * przy pobycie wielodobowym i wieloosobowym: operator nie wie, którą regułę dopisać.
 */
final readonly class StayOfferVerdict implements SaleOfferVerdict
{
    private function __construct(
        public bool $available,
        public ?StayPriceBreakdown $breakdown = null,
        public ?SaleUnavailabilityReason $reason = null,
        public ?StaySellabilityVerdict $sellability = null,
        public ?CarbonImmutable $unpricedNight = null,
        public ?ParticipantRole $unpricedRole = null,
        public ?int $unpricedAnglersCount = null,
    ) {}

    public static function offered(StayPriceBreakdown $breakdown): self
    {
        return new self(true, $breakdown);
    }

    /** Odmowa ze sprzedawalności (017) — powód, doba albo zakres pakietu wracają bez zmian. */
    public static function notSellable(StaySellabilityVerdict $verdict): self
    {
        return new self(false, null, $verdict->reason, $verdict);
    }

    /** Odmowa z wymogu pozwolenia stanowiska (058) — pytający nie jest posiadaczem (zadanie 060, R8). */
    public static function permitHoldersOnly(): self
    {
        return new self(false, null, SaleUnavailabilityReason::PermitHoldersOnly);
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
        return $this->available && $this->breakdown !== null ? StayPriceExplanation::of($this->breakdown, permitName: $permitName) : null;
    }

    /** Pobyt sprzedawalny, ale bez ceny — jedyna odmowa, którą może zastąpić cena uzgodniona. */
    public function isUnpriced(): bool
    {
        return ! $this->available
            && $this->sellability === null
            && in_array($this->reason, [SaleUnavailabilityReason::NoPriceDefined, SaleUnavailabilityReason::NoCompanionPrice], true);
    }

    /**
     * Odmowa z cennika — doba jest sprzedawalna, ale nie ma dla niej ceny.
     *
     * ⚠️ Powód **tłumaczy się z `PricingFailure`**, a nie jest stały: brak stawki i brak kwoty
     * za osobę towarzyszącą to dwie różne odmowy, bo każe się po nich zrobić co innego.
     * To tutaj, w warstwie oferty, słownik wyceny zamienia się na słownik sprzedaży (ADR-015).
     */
    public static function notPriced(StayPriceBreakdown $breakdown): self
    {
        return new self(
            available: false,
            reason: match ($breakdown->failure) {
                PricingFailure::NoCompanionPrice => SaleUnavailabilityReason::NoCompanionPrice,
                default => SaleUnavailabilityReason::NoPriceDefined,
            },
            unpricedNight: $breakdown->failedNight,
            unpricedRole: $breakdown->failedRole,
            unpricedAnglersCount: $breakdown->failedAnglersCount,
        );
    }
}
