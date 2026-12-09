<?php

namespace App\Services\Orders;

use App\Enums\ReservationKind;
use App\Enums\SaleUnavailabilityReason;
use App\Models\Fishery;
use App\Models\PermitPurchase;
use App\Models\Position;
use App\Models\ReservationTerms;
use App\Services\AnglerReservationView;
use App\Services\DayOfferVerdict;
use App\Services\Permits\DayPermitEntitlement;
use App\Services\Permits\PermitOfferCard;
use App\Services\ReservationTermsSnapshot;
use App\Services\StayDescription;
use Carbon\CarbonImmutable;

/**
 * Wynik `DayConfigurator::configure()` (zadanie 086, 086-R5) — wszystko, co pokazuje konfigurator dniówki albo
 * wejściówki w portalu, i żądanie zamówienia, które z niego powstaje. Odpowiednik `StayConfiguration`: tylko dane
 * i prezentacja — reguły i kwoty pochodzą z warstwy oferty dnia (`DayOffer`) i `PermitEntitlements::forDay()`.
 *
 * - `state` — stan ZNORMALIZOWANY (skład przycięty do stanowiska, pozwolenie tylko to, które wejdzie do zamówienia);
 * - `entitlement` — pozwolenie użyte w dniu, z wybranym do kupienia liczonym jak posiadane (076, R145);
 * - `cards` / `selected` — pozwolenia do kupienia spełniające wymóg stanowiska dniówki (wejściówka wymogu nie ma, R7);
 * - `dropped` — dlaczego pozwolenie z adresu nie weszło do zamówienia (R146) albo `null`.
 */
final readonly class DayConfiguration
{
    /**
     * @param  list<PermitOfferCard>  $cards
     */
    public function __construct(
        public Fishery $fishery,
        public ReservationKind $kind,
        public ?Position $position,
        public CarbonImmutable $date,
        public DayPurchaseState $state,
        public DayPermitEntitlement $entitlement,
        public array $cards,
        public ?PermitOfferCard $selected,
        public DayOfferVerdict $verdict,
        public ?string $dropped = null,
    ) {}

    /** Pozwolenie posiadacza, którego użyje dzień — dobrane przez system (najkorzystniejsze, 084). */
    public function usedPermit(): ?PermitPurchase
    {
        return $this->entitlement->permit;
    }

    /** Stanowisko dniówki wymaga pozwolenia, wędkarz go nie ma, a jest z czego wybrać — „Dalej" czeka na wybór. */
    public function needsPermitChoice(): bool
    {
        return $this->cards !== [] && $this->entitlement->refusal !== null && $this->selected === null;
    }

    /** Odmowa, której wędkarz nie usunie wyborem — słownik odmów (G11); zajęty dzień brzmi jak przy pobycie (R54). */
    public function refusal(): ?string
    {
        if ($this->needsPermitChoice()) {
            return null;
        }

        $reason = $this->entitlement->refusal ?? ($this->verdict->isAvailable() ? null : $this->verdict->refusalReason());

        return match (true) {
            $reason === null => null,
            $reason->isOccupancy() => StayConfiguration::occupiedNotice($this->fishery),
            default => $reason->label(),
        };
    }

    public function canOrder(): bool
    {
        return $this->entitlement->refusal === null && $this->verdict->isAvailable() && $this->verdict->breakdown !== null;
    }

    public function dayTotalCents(): int
    {
        return (int) $this->verdict->totalInCents();
    }

    public function totalCents(): int
    {
        return $this->dayTotalCents() + (int) $this->selected?->priceCents;
    }

    /** Dzień z godzinami („pt 11.12.2026 od 5:00 do 22:00") — `null`, gdy łowisko nie ma godzin dnia. */
    public function description(): ?StayDescription
    {
        $window = $this->verdict->window;

        return $window === null
            ? StayDescription::forDay($this->fishery, $this->date, $this->kind)
            : StayDescription::dayBetween($window->startsAt, $window->endsAt, $this->kind);
    }

    /**
     * Rozbicie ceny — ta sama funkcja i ten sam kształt co „Moje rezerwacje" i podsumowanie zamówienia.
     *
     * @return array{nights: list<array{label: string, total_cents: int, lines: list<array{label: string, amount_cents: int}>}>, services: list<array{label: string, amount_cents: int}>, total_cents: int, agreed: bool}|null
     */
    public function price(): ?array
    {
        $breakdown = $this->verdict->breakdown;

        if (! $this->canOrder() || $breakdown === null) {
            return null;
        }

        return AnglerReservationView::priceLines((new ReservationTerms)->forceFill([
            'day' => ['kind' => $this->kind->value],
            'price_breakdown' => ReservationTermsSnapshot::dayBreakdown($breakdown),
            'permit' => ReservationTermsSnapshot::permit($this->usedPermit()) ?? ($this->selected === null ? null : ['name' => $this->selected->permit->name]),
            'stay_total_cents' => $this->dayTotalCents(),
            'total_cents' => $this->dayTotalCents(),
        ]));
    }

    public function dayRequest(): OrderDayRequest
    {
        return new OrderDayRequest($this->kind, $this->position, $this->date->toDateString(), $this->state->anglers, $this->state->companions);
    }

    /**
     * @return list<OrderPermitRequest>
     */
    public function permitRequests(): array
    {
        return $this->selected === null ? [] : [new OrderPermitRequest($this->selected->permit)];
    }

    /** Wymóg stanowiska dniówki niespełniony przez posiadane pozwolenia — wtedy (i tylko wtedy) jest co dokupić. */
    public static function lacksPermit(DayPermitEntitlement $owned): bool
    {
        return $owned->refusal === SaleUnavailabilityReason::PermitHoldersOnly;
    }
}
