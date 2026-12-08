<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * „Dzień łowiska" — przedział godzin dnia sprzedaży (np. 5:00–22:00) w JEDNEJ dacie, w strefie łowiska (zadanie 084).
 * Termin dniówki i wejściówki; obok doby (`FishingDay`), nie zamiast niej.
 *
 * Wyznacza go wyłącznie `FishingDayCalendar::daySaleWindowOn()` — jedyny dom liczenia czasu łowiska
 * (`dostepnosc.md` §1). Godziny dnia nie przechodzą przez północ (082, `DayEndsAfterItStarts`).
 *
 * ⚠️ Reguły granic są TE SAME co doby i z tego samego powodu asymetryczne: okres sprzedaży DOPUSZCZA, więc wymaga
 * zawierania (`isContainedIn`); blokada i zajętość WYŁĄCZAJĄ, więc wystarczy przecięcie (`overlaps`, ADR-025 pkt 3) —
 * dlatego dniówka w dniu D koliduje z dobą kończącą się i zaczynającą w D.
 */
final readonly class DaySaleWindow
{
    public function __construct(
        public CarbonImmutable $date,
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
    ) {}

    public function isContainedIn(CarbonInterface $windowStart, CarbonInterface $windowEnd): bool
    {
        return $this->startsAt >= $windowStart && $this->endsAt <= $windowEnd;
    }

    public function overlaps(CarbonInterface $windowStart, CarbonInterface $windowEnd): bool
    {
        return $this->startsAt < $windowEnd && $this->endsAt > $windowStart;
    }
}
