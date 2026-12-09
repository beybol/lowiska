<?php

namespace App\Services;

use App\Enums\DayHolderEffect;
use App\Enums\PermitHolding;
use App\Enums\ReservationKind;
use App\Models\Fishery;
use App\Models\Position;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Warstwa oferty DNIA — jedyne wejście dla pytających „czy tę dniówkę / wejściówkę wolno sprzedać i za ile" (zadanie
 * 084, ADR-040): panel (085), portal i zakup online (086), ścieżka zapisu. Odpowiednik `StayOffer` dla dnia.
 *
 * Kolejność jak w ofercie doby: wymóg pozwolenia stanowiska (najtrwalszy, niezależny od daty) → sprzedawalność dnia
 * (`DaySellability`) → cena (`DayPricing`). Dzień niesprzedawalny nie jest wyceniany.
 *
 * ⚠️ **Ta warstwa nie liczy niczego własnego** — tak samo jak `StayOffer` (ADR-015). Wspólne klocki obu warstw są
 * wydzielone, nie skopiowane (084-R11): okres sprzedaży i dzień — `FishingDayCalendar`, zajętość i blokady —
 * `PositionAvailability`, wymóg pozwolenia — `PermitRequirement`, status posiadacza — `PermitEntitlements`.
 */
final class DayOffer
{
    private ?DaySellability $sellability = null;

    private ?DayPricing $pricing = null;

    /**
     * @param  Position|null  $position  stanowisko dniówki; wejściówka nie ma stanowiska
     * @param  PermitHolding  $holding  kto pyta w sensie pozwolenia — jak w `StayOffer` (`None` odmawia przy wymogu)
     * @param  DayHolderEffect|null  $holderEffect  wpływ pozwolenia użytego w rezerwacji (`PermitEntitlements::forDay()`);
     *                                              `null` = wycena bez ulgi
     */
    public function __construct(
        private readonly Fishery $fishery,
        private readonly ?Position $position = null,
        private readonly bool $includeOccupancy = true,
        private readonly PermitHolding $holding = PermitHolding::Unverified,
        private readonly ?DayHolderEffect $holderEffect = null,
        // `false` — kanał operatora i admina: wyprzedzenie sprzedaży dnia nie obowiązuje (`DaySellability`).
        private readonly bool $withHorizon = true,
    ) {
        if ($position !== null && (int) $position->fishery_id !== (int) $fishery->getKey()) {
            throw new InvalidArgumentException('The position belongs to another fishery.');
        }
    }

    public function offer(ReservationKind $kind, CarbonInterface|string $date, int $anglers = 1, int $companions = 0): DayOfferVerdict
    {
        // 0. Wymóg pozwolenia stanowiska (058) — także dla dniówki (ustalenie 24). Wejściówka nie ma stanowiska.
        if ($kind === ReservationKind::DayTicket && $this->position !== null && PermitRequirement::refuses($this->position, $this->holding)) {
            return DayOfferVerdict::permitHoldersOnly();
        }

        // 1. Sprzedawalność dnia.
        $sellability = $this->sellability()->verdict($kind, $date);

        if (! $sellability->sellable || $sellability->window === null) {
            return DayOfferVerdict::notSellable($sellability);
        }

        // 2. Cena — wyłącznie dla dnia, który wolno sprzedać.
        return $this->priced($kind, $sellability->window, $anglers, $companions);
    }

    /**
     * Cena dnia BEZ pytania o sprzedawalność — dla wyjątku operatora od reguł sprzedaży (jak `BookingPricing` pyta
     * cennik doby wprost). Odmowa „brak ceny" wraca tak samo jak z `offer()`.
     */
    public function priced(ReservationKind $kind, DaySaleWindow $window, int $anglers = 1, int $companions = 0): DayOfferVerdict
    {
        $breakdown = $this->pricing()->breakdown($kind, $anglers, $companions, $this->holderEffect);

        return $breakdown->isPriced()
            ? DayOfferVerdict::offered($window, $breakdown)
            : DayOfferVerdict::notPriced($window, $breakdown);
    }

    private function sellability(): DaySellability
    {
        return $this->sellability ??= new DaySellability($this->fishery, $this->position, $this->includeOccupancy, $this->withHorizon);
    }

    private function pricing(): DayPricing
    {
        return $this->pricing ??= new DayPricing($this->fishery);
    }
}
