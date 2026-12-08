<?php

namespace App\Services;

use App\Enums\SaleMode;
use App\Enums\SaleUnavailabilityReason;
use App\Models\Fishery;
use App\Models\SalePeriod;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Jedyne miejsce, które liczy doby wędkarskie dla łowiska (ADR-010).
 *
 * ⚠️ Ani zasoby Filamenta, ani przyszłe zapytania o dostępność, cennik czy blokady
 * nie liczą dób po swojemu — wołają tę klasę. Drugi kod liczący doby jest defektem,
 * nie optymalizacją: asymetria reguł granic przestaje wtedy obowiązywać w jednym
 * z dwóch miejsc i nic tego nie sygnalizuje.
 *
 * Wszystkie wyliczenia biegną w strefie czasowej ŁOWISKA (`fisheries.timezone`).
 * Strefa aplikacji nie bierze w nich udziału.
 */
final class FishingDayCalendar
{
    public function __construct(private readonly Fishery $fishery) {}

    /**
     * Doba rozpoczynająca się danego dnia — albo `null`, gdy łowisko nie ma
     * zdefiniowanej doby i nie wiadomo, co właściwie sprzedaje.
     */
    public function dayStartingOn(CarbonInterface|string $date): ?FishingDay
    {
        if (! $this->hasFishingDayConfigured()) {
            return null;
        }

        $timezone = $this->fishery->timezoneName();
        $startsOn = CarbonImmutable::parse($date, $timezone)->startOfDay();

        return new FishingDay(
            startsOn: $startsOn,
            startsAt: $this->atTime($startsOn, (string) $this->fishery->day_start_time),
            // Doba zawsze kończy się DNIA NASTĘPNEGO, więc przedział zawsze
            // przechodzi przez północ (zadanie 015, „Pozostałe reguły zachowania").
            endsAt: $this->atTime($startsOn->addDay(), (string) $this->fishery->day_end_time),
        );
    }

    /**
     * Okno wpisu o dostępności (blokady, zawieszenia cechy) w momentach: od POCZĄTKU doby zaczętej
     * pierwszego dnia do KOŃCA doby zaczętej ostatniego dnia — „od" i „do" to pierwsza i ostatnia doba,
     * jak w rezerwacji (przełom dnia o godzinie doby, nie o północy). `null` jako `$last` = „do odwołania".
     *
     * ⚠️ Łowisko bez zdefiniowanej doby nie ma przełomu dnia — wtedy okno to całe dni kalendarzowe.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable|null}
     */
    public function nightsWindow(CarbonInterface|string $first, CarbonInterface|string|null $last): array
    {
        $timezone = $this->fishery->timezoneName();
        $start = $this->dayStartingOn($first)->startsAt ?? CarbonImmutable::parse($first, $timezone)->startOfDay();

        if ($last === null) {
            return [$start, null];
        }

        return [$start, $this->dayStartingOn($last)->endsAt ?? CarbonImmutable::parse($last, $timezone)->endOfDay()];
    }

    /**
     * Doby ZAWARTE w podanym zakresie dat — czyli takie, których cały przedział
     * mieści się między początkiem dnia `$from` a końcem dnia `$to`.
     *
     * Ta sama reguła zawierania co przy okresie sprzedaży, więc ostatnia doba
     * zakresu jest tą rozpoczynającą się przedostatniego dnia.
     *
     * @return array<int, FishingDay>
     */
    public function daysBetween(CarbonInterface|string $from, CarbonInterface|string $to): array
    {
        if (! $this->hasFishingDayConfigured()) {
            return [];
        }

        $timezone = $this->fishery->timezoneName();
        $windowStart = CarbonImmutable::parse($from, $timezone)->startOfDay();
        $windowEnd = CarbonImmutable::parse($to, $timezone)->endOfDay();

        $days = [];

        for ($date = $windowStart; $date <= $windowEnd; $date = $date->addDay()) {
            $day = $this->dayStartingOn($date);

            if ($day instanceof FishingDay && $day->isContainedIn($windowStart, $windowEnd)) {
                $days[] = $day;
            }
        }

        return $days;
    }

    /**
     * Czy dobę wolno sprzedać, a jeśli nie — to dlaczego.
     *
     * Doba jest sprzedawalna wtedy i tylko wtedy, gdy mieści się W CAŁOŚCI w oknie
     * któregoś okresu sprzedaży. Brak okresów oznacza brak sprzedaży — reguła jest
     * odwrotna do intuicji „nic nie ustawiłem, więc sprzedaję normalnie" i myli się
     * wyłącznie w stronę odmowy (zadanie 015, F2).
     */
    public function availability(FishingDay|CarbonInterface|string $day): FishingDayAvailability
    {
        $day = $day instanceof FishingDay ? $day : $this->dayStartingOn($day);

        if (! $day instanceof FishingDay) {
            return FishingDayAvailability::refused(SaleUnavailabilityReason::FishingDayNotConfigured);
        }

        return $this->salePeriodVerdict($day);
    }

    /**
     * Dzień łowiska (zadanie 084) — przedział godzin dnia sprzedaży w danej dacie, w strefie łowiska — albo `null`, gdy
     * łowisko nie ma godzin dnia. Jedyne miejsce, które składa godziny dnia z datą (`dostepnosc.md` §1).
     */
    public function daySaleWindowOn(CarbonInterface|string $date): ?DaySaleWindow
    {
        if (blank($this->fishery->day_sale_start_time) || blank($this->fishery->day_sale_end_time)) {
            return null;
        }

        $on = CarbonImmutable::parse($date instanceof CarbonInterface ? $date->format('Y-m-d') : $date, $this->fishery->timezoneName())->startOfDay();

        return new DaySaleWindow(
            date: $on,
            startsAt: $this->atTime($on, (string) $this->fishery->day_sale_start_time),
            endsAt: $this->atTime($on, (string) $this->fishery->day_sale_end_time),
        );
    }

    /**
     * Godzina graniczna zakupu na dzień bieżący jako chwila w dacie dnia (082 R301) — `null`, gdy łowisko jej nie ustawiło
     * (zakup na dziś do końca dnia).
     */
    public function daySaleCutoffOn(DaySaleWindow $day): ?CarbonImmutable
    {
        return blank($this->fishery->day_sale_cutoff_time) ? null : $this->atTime($day->date, (string) $this->fishery->day_sale_cutoff_time);
    }

    /**
     * Czy dzień leży w okresie sprzedaży (zadanie 084, ustalenie 27: dni sprzedają się w TYCH SAMYCH okresach co doby).
     * Ta sama reguła zawierania i te same powody odmowy co dla doby — jedna implementacja (`salePeriodVerdict()`).
     */
    public function daySaleAvailability(DaySaleWindow $day): FishingDayAvailability
    {
        return $this->salePeriodVerdict($day);
    }

    /**
     * Doba albo dzień w oknach okresów sprzedaży: przedział musi mieścić się W CAŁOŚCI w oknie któregoś okresu.
     */
    private function salePeriodVerdict(FishingDay|DaySaleWindow $day): FishingDayAvailability
    {
        $periods = $this->salePeriods();

        if ($periods === []) {
            return FishingDayAvailability::refused(SaleUnavailabilityReason::NoSalePeriodDefined);
        }

        $startsBeforeEveryPeriod = true;
        $endsAfterItsPeriod = false;

        foreach ($periods as $period) {
            [$windowStart, $windowEnd] = $this->windowOf($period);

            if ($day->isContainedIn($windowStart, $windowEnd)) {
                return FishingDayAvailability::sellable();
            }

            if ($day->startsAt >= $windowStart) {
                $startsBeforeEveryPeriod = false;
            }

            // Doba zaczyna się wewnątrz okna, ale z niego wystaje — to jest ten
            // przypadek, dla którego ostatnie pozwolenie jednodobowe kupuje się
            // na PRZEDOSTATNI dzień sezonu.
            if ($day->startsAt >= $windowStart && $day->startsAt <= $windowEnd) {
                $endsAfterItsPeriod = true;
            }
        }

        if ($endsAfterItsPeriod) {
            return FishingDayAvailability::refused(SaleUnavailabilityReason::EndsAfterSalePeriod);
        }

        if ($startsBeforeEveryPeriod) {
            return FishingDayAvailability::refused(SaleUnavailabilityReason::StartsBeforeSalePeriod);
        }

        return FishingDayAvailability::refused(SaleUnavailabilityReason::OutsideSalePeriod);
    }

    public function isSellable(FishingDay|CarbonInterface|string $day): bool
    {
        return $this->availability($day)->sellable;
    }

    /**
     * Okno okresu sprzedaży: daty kalendarzowe, od północy do końca dnia,
     * w strefie łowiska.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function windowOf(SalePeriod $period): array
    {
        $timezone = $this->fishery->timezoneName();

        return [
            CarbonImmutable::parse($period->starts_on->toDateString(), $timezone)->startOfDay(),
            CarbonImmutable::parse($period->ends_on->toDateString(), $timezone)->endOfDay(),
        ];
    }

    /**
     * Okresy sprzedaży — z magazynu odczytów na żądanie (ADR-029): `availability()` pyta o nie przy każdej
     * dobie, a siatka tworzy kalendarz na stanowisko, więc odczyt w instancji powtarzał zapytanie dziesiątki razy.
     *
     * @return array<int, SalePeriod>
     */
    private function salePeriods(): array
    {
        return FisheryReadCache::instance()->salePeriods($this->fishery);
    }

    private function hasFishingDayConfigured(): bool
    {
        if (blank($this->fishery->day_start_time) || blank($this->fishery->day_end_time)) {
            return false;
        }

        // ⚠️ `match` BEZ gałęzi domyślnej, a nie porównanie z jedyną dzisiejszą
        // wartością: porównanie przy jednowariantowym enumie jest tautologią
        // (Larastan słusznie ją zgłasza), a wyczerpujący `match` zaczerwieni się
        // sam, gdy dojdzie tryb godzinowy albo turnus — czyli dokładnie wtedy,
        // gdy ta metoda przestanie być prawdziwa. Wartość nigdy nie jest `null`:
        // kolumna jest NOT NULL, a `Fishery::$attributes` niesie tę samą domyślną.
        return match ($this->fishery->sale_mode) {
            SaleMode::DailyPeriod => true,
        };
    }

    private function atTime(CarbonImmutable $date, string $time): CarbonImmutable
    {
        // Sklejamy datę lokalną z godziną i rozwiązujemy w strefie łowiska, więc
        // doba biegnie po ZEGARZE LOKALNYM — stąd 23 albo 25 godzin przy zmianie czasu.
        return CarbonImmutable::parse(
            $date->format('Y-m-d').' '.substr($time, 0, 8),
            $this->fishery->timezoneName(),
        );
    }
}
