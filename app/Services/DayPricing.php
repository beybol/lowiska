<?php

namespace App\Services;

use App\Enums\DayHolderEffect;
use App\Enums\ReservationKind;
use App\Models\Fishery;
use InvalidArgumentException;

/**
 * Cennik DNIA (zadanie 084, ADR-040): stawki za osobę z `DayRates` (083), opłata rezerwacyjna dniówki (082) i ulga
 * posiadacza pozwolenia wg „Wpływu na dniówki" rodzaju (083). Nie pyta o sprzedawalność — to robi warstwa oferty dnia.
 *
 * Ulga posiadacza dotyczy JEDNEGO łowiącego — posiadacza pozwolenia, na którego zapisuje się rezerwacja („za osobę" to
 * główna oś rozliczenia dnia, ustalenie 21):
 * - `ReservationFeeOnly` — znika stawka łowiącego posiadacza; opłata rezerwacyjna i pozostałe osoby zostają
 *   (przy wejściówce, bez opłaty rezerwacyjnej, posiadacz płaci 0 zł);
 * - `Waived` — znika stawka łowiącego posiadacza i opłata rezerwacyjna;
 * - `None` — pełna cena.
 *
 * ⚠️ Cena posiadacza łowiska (`holder_price_mode`, 060) dnia NIE obejmuje (`cennik.md` §4). ⚠️ Kwoty czyta wyłącznie
 * `DayRates` — tu się ich nie przelicza z kolumn.
 */
final class DayPricing
{
    private ?DayRates $rates = null;

    public function __construct(private readonly Fishery $fishery) {}

    /**
     * @param  DayHolderEffect|null  $holderEffect  wpływ pozwolenia użytego w rezerwacji; `null` = bez pozwolenia
     */
    public function breakdown(ReservationKind $kind, int $anglers = 1, int $companions = 0, ?DayHolderEffect $holderEffect = null): DayPriceBreakdown
    {
        if ($anglers < 1 || $companions < 0) {
            throw new InvalidArgumentException('A day needs at least one angler.');
        }

        $rates = $this->rates();
        [$angler, $companion, $fee] = match ($kind) {
            ReservationKind::DayTicket => [$rates->ticketAngler(), $rates->ticketCompanion(), $rates->ticketReservationFee()],
            ReservationKind::DayPass => [$rates->passAngler(), $rates->passCompanion(), 0],
            ReservationKind::Stay => throw new InvalidArgumentException('A stay is priced in fishing days, not as a day.'),
        };

        return new DayPriceBreakdown(
            kind: $kind,
            anglers: $anglers,
            companions: $companions,
            anglerRateInCents: $angler,
            companionRateInCents: $companion,
            reservationFeeInCents: $fee,
            holderEffect: $holderEffect,
            holderDiscountInCents: $this->holderDiscount($holderEffect, (int) $angler, $fee),
        );
    }

    private function holderDiscount(?DayHolderEffect $effect, int $anglerRate, int $fee): int
    {
        return match ($effect) {
            null, DayHolderEffect::None => 0,
            DayHolderEffect::ReservationFeeOnly => $anglerRate,
            DayHolderEffect::Waived => $anglerRate + $fee,
        };
    }

    private function rates(): DayRates
    {
        return $this->rates ??= new DayRates($this->fishery);
    }
}
