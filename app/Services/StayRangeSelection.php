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
 * **Tryb dnia** (zadanie 085, łowisko sprzedające dniówki — włącza go wołający, 085-R9): pierwszy klik zaznacza CAŁY
 * dzień (`$day = true`, `first` = `last` = kliknięty dzień) — wołający proponuje wtedy dniówkę albo dobę. Klik
 * w późniejszy dzień tego wiersza przechodzi w zaznaczanie w połówkach: kliknięty dzień jest dniem WYJAZDU pobytu od
 * zaznaczonego dnia (bez przedłużenia o dobę — dzień nie miał jeszcze dnia wyjazdu). Klik we wcześniejszy dzień
 * przesuwa przyjazd i też kończy tryb dnia. Bez trybu dnia reguła jest taka jak wyżej (portal do 086).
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
        public bool $day = false,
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
            && $other->last->equalTo($this->last)
            && $other->day === $this->day;
    }

    /**
     * Zaznaczenie po kliknięciu dnia. `null` — brak zaznaczenia; ten sam obiekt — klik niczego nie zmienił.
     *
     * @param  callable(CarbonImmutable): bool  $selectable  czy doba od tego dnia może należeć do pobytu
     * @param  (callable(): ?self)|null  $fresh  nowe zaznaczenie od klikniętego dnia — domyślnie jedna doba;
     *                                           `null` z wywołania = klik niczego nie zaznacza
     * @param  bool  $dayMode  łowisko sprzedaje dniówki: nowe zaznaczenie to cały dzień (zadanie 085)
     */
    public static function click(?self $current, int $positionId, CarbonImmutable $day, callable $selectable, ?callable $fresh = null, bool $dayMode = false, ?callable $dayFree = null): ?self
    {
        $sameRow = $current !== null && $current->positionId === $positionId;

        if ($sameRow && $day->equalTo($current->first)) {
            return null;
        }

        // Zakres dób rośnie wyłącznie od wolnej doby — zaznaczony dzień, którego doba jest zajęta (tylko dniówka), nie
        // przechodzi w połówki: klik obok zaczyna od nowa.
        if ($sameRow && $selectable($current->first) && ($day > $current->first || $selectable($day))) {
            return $day > $current->first ? $current->departingOn($day, $selectable) : $current->arrivingOn($day, $selectable);
        }

        // Tryb dnia (085): pierwszy klik zaznacza cały dzień — także taki, w którym wolny jest tylko dzień (dniówka).
        if ($dayMode && ($selectable($day) || ($dayFree !== null && $dayFree($day)))) {
            return new self($positionId, $day, $day, true);
        }

        if (! $selectable($day)) {
            return $current;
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
        // Klik w BIEŻĄCY dzień wyjazdu działa jak klik w dzień następny — przedłuża pobyt o dobę. Zaznaczony dzień
        // (tryb dnia) nie ma jeszcze dnia wyjazdu: dzień po nim to wyjazd po jednej dobie.
        if (! $this->day && $day->equalTo($this->departure())) {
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
