<?php

namespace App\Services;

use App\Enums\PositionStatus;
use App\Enums\ReservationKind;
use App\Enums\SaleUnavailabilityReason;
use App\Models\Fishery;
use App\Models\Position;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Sprzedawalność DNIA — dniówki i wejściówki (zadanie 084, ADR-040): czy łowisko wolno sprzedać ten produkt na ten
 * dzień, a jeśli nie — jeden powód. Odpowiednik `StaySellability` dla dnia; niczego nie wycenia.
 *
 * Kolejność — od przyczyny najtrwalszej do najbardziej przemijającej, jak przy dobie:
 * 1. łowisko: przełącznik sprzedaży produktu, godziny dnia;
 * 2. stanowisko (dniówka): wycofane, niewyznaczone przy „tylko na wyznaczonych" (082);
 * 3. czas: okres sprzedaży (TEN SAM co dla dób — `FishingDayCalendar`), zamknięcie zakupu (dzień minął albo minęła
 *    godzina graniczna dnia bieżącego, 082 R301), wyprzedzenie do POCZĄTKU dnia (082 R300);
 * 4. stanowisko w tym dniu (dniówka): blokada sprzedaży, zajętość — przez `PositionAvailability`, ta sama reguła
 *    przecięcia przedziałów co dla doby (ADR-025 pkt 3).
 *
 * ⚠️ Wymóg pozwolenia stanowiska i pojemność to nie sprzedawalność dnia: wymóg rozstrzyga warstwa oferty
 * (`PermitRequirement`), pojemność — ścieżka zapisu. ⚠️ Klasa nie liczy czasu sama: dzień, okres i godzinę graniczną
 * składa `FishingDayCalendar` (`dostepnosc.md` §1).
 */
final class DaySellability
{
    private ?FishingDayCalendar $calendar = null;

    private ?PositionAvailability $availability = null;

    public function __construct(
        private readonly Fishery $fishery,
        // Stanowisko dniówki; wejściówka nie ma stanowiska.
        private readonly ?Position $position = null,
        // `false` wyłącznie dla widoków bez zajętości — jak `PositionAvailability`.
        private readonly bool $includeOccupancy = true,
        // `false` — kanał operatora i admina: wyprzedzenie sprzedaży dnia go nie wiąże (decyzja autora, 09.12.2026).
        private readonly bool $withHorizon = true,
    ) {}

    public function verdict(ReservationKind $kind, CarbonInterface|string $date, ?CarbonInterface $now = null): DaySellabilityVerdict
    {
        if ($kind === ReservationKind::Stay) {
            throw new InvalidArgumentException('A stay is sold in fishing days, not as a day.');
        }

        $position = $kind === ReservationKind::DayTicket
            ? $this->position ?? throw new InvalidArgumentException('A day ticket needs a position.')
            : null;

        $disabled = $this->productRefusal($kind);
        $window = $this->calendar()->daySaleWindowOn($date);

        if ($disabled !== null || $window === null) {
            return DaySellabilityVerdict::refused($disabled ?? SaleUnavailabilityReason::DaySaleHoursNotConfigured, $window);
        }

        $now = CarbonImmutable::instance($now ?? CarbonImmutable::now());
        $reason = ($position === null ? null : $this->positionRefusal($position))
            ?? $this->timeRefusal($window, $now)
            ?? ($position === null ? null : $this->dayRefusal($window));

        return $reason === null
            ? DaySellabilityVerdict::sellable($window)
            : DaySellabilityVerdict::refused($reason, $window, $reason->isOccupancy() ? $this->availability()->heldUntil($window) : null);
    }

    private function productRefusal(ReservationKind $kind): ?SaleUnavailabilityReason
    {
        $enabled = $kind === ReservationKind::DayTicket ? $this->fishery->day_ticket_sale_enabled : $this->fishery->day_pass_sale_enabled;

        return $enabled ? null : SaleUnavailabilityReason::DaySaleDisabled;
    }

    private function positionRefusal(Position $position): ?SaleUnavailabilityReason
    {
        if ($position->status !== PositionStatus::Available) {
            return SaleUnavailabilityReason::PositionWithdrawn;
        }

        return $this->fishery->day_ticket_selected_positions_only && ! $position->sells_day_tickets
            ? SaleUnavailabilityReason::DayTicketNotOnPosition
            : null;
    }

    private function timeRefusal(DaySaleWindow $window, CarbonImmutable $now): ?SaleUnavailabilityReason
    {
        $period = $this->calendar()->daySaleAvailability($window);

        if (! $period->sellable) {
            return $period->reason;
        }

        $cutoff = $this->calendar()->daySaleCutoffOn($window);

        // Godzina graniczna dotyczy wyłącznie dnia bieżącego (R301); dzień już zakończony nie sprzedaje się nigdy.
        if ($now >= $window->endsAt || ($cutoff !== null && $window->date->isSameDay($now->setTimezone($window->date->timezone)) && $now > $cutoff)) {
            return SaleUnavailabilityReason::DaySaleClosed;
        }

        // Wyprzedzenie do POCZĄTKU dnia, granica domknięta (R300); dzień już rozpoczęty mieści się zawsze.
        // Operator i admin wpisują dzień dowolnie daleko — bez odmowy i bez wyjątku (`$withHorizon`).
        $horizon = $this->withHorizon ? $this->fishery->day_sale_horizon_hours : null;

        return $horizon !== null && $window->startsAt > $now->addHours((int) $horizon)
            ? SaleUnavailabilityReason::BeyondSaleHorizon
            : null;
    }

    private function dayRefusal(DaySaleWindow $window): ?SaleUnavailabilityReason
    {
        if ($this->availability()->isBlocked($window)) {
            return SaleUnavailabilityReason::SaleBlocked;
        }

        return $this->includeOccupancy ? $this->availability()->occupancyReason($window) : null;
    }

    private function calendar(): FishingDayCalendar
    {
        return $this->calendar ??= new FishingDayCalendar($this->fishery);
    }

    private function availability(): PositionAvailability
    {
        return $this->availability ??= new PositionAvailability(
            $this->position ?? throw new InvalidArgumentException('A day pass has no position to ask about.'),
            $this->includeOccupancy,
        );
    }
}
