<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/**
 * Zaznaczony zakres pobytu w kalendarzu i reguła, jak zmienia go kliknięcie dnia (zadanie 080, R280) — jeden dom dla
 * kalendarza panelu (`ManageCalendar`) i kalendarza portalu.
 *
 * Model połówek (`rezerwacje.md` §2): kolumna to dzień kalendarzowy, a zaznaczenie biegnie od połowy dnia przyjazdu
 * do połowy dnia wyjazdu. `first` i `last` to pierwsza i OSTATNIA doba; dzień wyjazdu to dzień po ostatniej dobie.
 *
 * Reguła kliku:
 * - bez zaznaczenia w tym wierszu — nowe zaznaczenie (domyślnie jedna doba od klikniętego dnia; wołający może podać
 *   własny początek, np. najkrótszy sprzedawalny pobyt w portalu);
 * - dzień PRZYJAZDU — zdejmuje zaznaczenie;
 * - późniejszy dzień — to dzień WYJAZDU; zakres kończy się przed pierwszą dobą niewybieralną. Bieżący dzień wyjazdu
 *   przedłuża pobyt o dobę (inaczej klik nie dawałby efektu);
 * - wcześniejszy dzień — przesuwa przyjazd, o ile doby do dotychczasowego są wybieralne.
 *
 * ⚠️ Klasa nie zna widoku, Livewire ani źródła dostępności: „czy doba jest wybieralna" podaje wołający (panel —
 * `ReservationCalendar`, portal — `SaleCalendar`). To wygoda zaznaczania, nie reguła sprzedaży: o tym, czy zakres
 * wolno kupić, rozstrzyga warstwa oferty.
 */
final readonly class StayRangeSelection
{
    public function __construct(
        public int $positionId,
        public CarbonImmutable $first,
        public CarbonImmutable $last,
    ) {}

    public static function of(int $positionId, CarbonImmutable $first, int $nights): self
    {
        return new self($positionId, $first, $first->addDays(max(1, $nights) - 1));
    }

    public function nights(): int
    {
        return (int) $this->first->diffInDays($this->last) + 1;
    }

    /** Dzień wyjazdu — dzień po ostatniej dobie. */
    public function departure(): CarbonImmutable
    {
        return $this->last->addDay();
    }

    public function equals(?self $other): bool
    {
        return $other !== null
            && $other->positionId === $this->positionId
            && $other->first->equalTo($this->first)
            && $other->last->equalTo($this->last);
    }

    /**
     * Zaznaczenie po kliknięciu dnia. `null` — brak zaznaczenia; ten sam obiekt — klik niczego nie zmienił.
     *
     * @param  callable(CarbonImmutable): bool  $selectable  czy doba od tego dnia może należeć do pobytu
     * @param  (callable(): ?self)|null  $fresh  nowe zaznaczenie od klikniętego dnia — domyślnie jedna doba;
     *                                           `null` z wywołania = klik niczego nie zaznacza
     */
    public static function click(?self $current, int $positionId, CarbonImmutable $day, callable $selectable, ?callable $fresh = null): ?self
    {
        $sameRow = $current !== null && $current->positionId === $positionId;

        if ($sameRow && $day->equalTo($current->first)) {
            return null;
        }

        if ($sameRow && $day > $current->first) {
            return $current->departingOn($day, $selectable);
        }

        if (! $selectable($day)) {
            return $current;
        }

        if ($sameRow) {
            return $current->arrivingOn($day, $selectable);
        }

        return $fresh === null ? new self($positionId, $day, $day) : ($fresh() ?? $current);
    }

    /**
     * Klik w późniejszy dzień: wskazuje dzień wyjazdu, a zakres zatrzymuje się przed pierwszą dobą niewybieralną.
     *
     * @param  callable(CarbonImmutable): bool  $selectable
     */
    private function departingOn(CarbonImmutable $day, callable $selectable): self
    {
        // Klik w BIEŻĄCY dzień wyjazdu działa jak klik w dzień następny — przedłuża pobyt o dobę.
        if ($day->equalTo($this->departure())) {
            $day = $day->addDay();
        }

        $last = $this->first;

        for ($night = $this->first->addDay(); $night < $day; $night = $night->addDay()) {
            if (! $selectable($night)) {
                break;
            }

            $last = $night;
        }

        return new self($this->positionId, $this->first, $last);
    }

    /**
     * Klik we wcześniejszy dzień: przesuwa przyjazd, o ile doby do dotychczasowego są wybieralne.
     *
     * @param  callable(CarbonImmutable): bool  $selectable
     */
    private function arrivingOn(CarbonImmutable $day, callable $selectable): self
    {
        $first = $this->first;

        for ($night = $this->first->subDay(); $night >= $day; $night = $night->subDay()) {
            if (! $selectable($night)) {
                break;
            }

            $first = $night;
        }

        return new self($this->positionId, $first, $this->last);
    }
}
