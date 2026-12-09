<?php

namespace App\Services;

use App\Enums\ReservationKind;
use App\Models\Fishery;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Reservation;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Opis pobytu dla człowieka: przyjazd i wyjazd z godzinami doby, w strefie łowiska, i liczba dób (zadanie 080, R280) —
 * „śr 9.12.2026 od 13:00 → pt 11.12.2026 do 13:00 · 2 doby". Jeden dom dla dymka zaznaczenia w panelu, kalendarza
 * portalu, konfiguratora, podsumowania, potwierdzenia, maili zakupu i „Moich rezerwacji".
 *
 * ⚠️ **Dwa źródła chwil, jeden format (R281):**
 * - zakres jeszcze NIEZAPISANY (`forNights()`) — chwile z `FishingDayCalendar`, czyli z bieżących godzin doby;
 * - pobyt ZAPISANY (`ofReservation()`, `ofOrderItem()`) — wyłącznie z `starts_at` / `ends_at`.
 *   Opis zapisanego pobytu z bieżących godzin doby zmieniałby historię po zmianie ustawień łowiska (ADR-026).
 *
 * Klasa niczego nie liczy: doby wyznacza `FishingDayCalendar` (`dostepnosc.md` §1), tutaj jest tylko format.
 *
 * **Dzień — dniówka i wejściówka (zadanie 084):** „pt 11.12.2026 od 5:00 do 22:00" — `forDay()` dla dnia niezapisanego
 * (z `FishingDayCalendar::daySaleWindowOn()`), `ofReservation()` dla zapisanego (z zamrożonych `starts_at`/`ends_at`).
 * Zamiast liczby dób opis niesie typ („Dniówka", „Wejściówka") — `nightsLabel()` zwraca wtedy nazwę typu.
 */
final readonly class StayDescription
{
    private function __construct(
        public CarbonImmutable $arrival,
        public CarbonImmutable $departure,
        public int $nights,
        // Typ terminu — `Stay` dla pobytu w dobach; dla dnia opis jest jednodniowy (zadanie 084).
        public ReservationKind $kind = ReservationKind::Stay,
    ) {}

    /** Dzień niezapisany — `null`, gdy łowisko nie ma godzin dnia. */
    public static function forDay(Fishery $fishery, CarbonInterface|string $date, ReservationKind $kind, ?FishingDayCalendar $calendar = null): ?self
    {
        $window = ($calendar ?? new FishingDayCalendar($fishery))->daySaleWindowOn($date);

        return $window === null ? null : self::dayBetween($window->startsAt, $window->endsAt, $kind);
    }

    /** Dzień zapisany albo wyznaczony — chwile w strefie łowiska. */
    public static function dayBetween(CarbonInterface $starts, CarbonInterface $ends, ReservationKind $kind): self
    {
        return new self(CarbonImmutable::instance($starts), CarbonImmutable::instance($ends), 1, $kind);
    }

    public function isDay(): bool
    {
        return $this->kind->isDay();
    }

    /**
     * Zakres jeszcze niezapisany — `null`, gdy łowisko nie ma godzin doby albo doby nie da się wyznaczyć.
     */
    public static function forNights(Fishery $fishery, CarbonInterface|string $firstNight, int $nights, ?FishingDayCalendar $calendar = null): ?self
    {
        $nights = max(1, $nights);
        $calendar ??= new FishingDayCalendar($fishery);
        $first = CarbonImmutable::parse(
            $firstNight instanceof CarbonInterface ? $firstNight->toDateString() : $firstNight,
            $fishery->timezoneName(),
        )->startOfDay();
        $arrival = $calendar->dayStartingOn($first)?->startsAt;
        $departure = $calendar->dayStartingOn($first->addDays($nights - 1))?->endsAt;

        return $arrival === null || $departure === null
            ? null
            : self::between($arrival->setTimezone($fishery->timezoneName()), $departure->setTimezone($fishery->timezoneName()), $nights);
    }

    /** Pobyt zapisany — z jego przedziału; chwile przychodzą JUŻ w strefie łowiska (`Reservation::local()`, `Order::local()`). */
    public static function between(CarbonInterface $arrival, CarbonInterface $departure, int $nights): self
    {
        return new self(CarbonImmutable::instance($arrival), CarbonImmutable::instance($departure), max(1, $nights));
    }

    public static function ofReservation(Reservation $reservation): ?self
    {
        $arrival = $reservation->local($reservation->starts_at);
        $departure = $reservation->local($reservation->ends_at);

        if ($arrival === null || $departure === null) {
            return null;
        }

        return $reservation->isDay()
            ? self::dayBetween($arrival, $departure, $reservation->kind)
            : self::between($arrival, $departure, (int) $reservation->nights);
    }

    /** Pozycja rezerwacji w zamówieniu — strefę łowiska sprzedaży zna zamówienie. */
    public static function ofOrderItem(OrderItem $item, Order $order): ?self
    {
        $arrival = $order->local($item->starts_at);
        $departure = $order->local($item->ends_at);
        $day = $item->dayKind();

        if ($arrival === null || $departure === null) {
            return null;
        }

        // Dzień w zamówieniu (zadanie 086) — godziny dnia z zapisanego przedziału pozycji.
        return $day === null ? self::between($arrival, $departure, (int) $item->nights) : self::dayBetween($arrival, $departure, $day);
    }

    /** „śr 9.12.2026 od 13:00" */
    public function arrivalLabel(?string $locale = null): string
    {
        return __(':day from :time', ['day' => $this->day($this->arrival, $locale), 'time' => $this->arrivalTime()]);
    }

    /** „pt 11.12.2026 do 13:00" */
    public function departureLabel(?string $locale = null): string
    {
        return __(':day until :time', ['day' => $this->day($this->departure, $locale), 'time' => $this->departureTime()]);
    }

    public function arrivalTime(): string
    {
        return $this->arrival->format('H:i');
    }

    public function departureTime(): string
    {
        return $this->departure->format('H:i');
    }

    public function nightsLabel(): string
    {
        if ($this->isDay()) {
            return $this->kind->label();
        }

        return trans_choice(':count night|:count nights', $this->nights, ['count' => $this->nights]);
    }

    /** „śr 9.12.2026 od 13:00 → pt 11.12.2026 do 13:00"; dzień — „pt 11.12.2026 od 5:00 do 22:00" */
    public function range(?string $locale = null): string
    {
        if ($this->isDay()) {
            return __(':day from :start until :end', [
                'day' => $this->day($this->arrival, $locale),
                'start' => $this->arrival->format('G:i'),
                'end' => $this->departure->format('G:i'),
            ]);
        }

        return $this->arrivalLabel($locale).' → '.$this->departureLabel($locale);
    }

    /** „śr 9.12.2026 od 13:00 → pt 11.12.2026 do 13:00 · 2 doby"; dzień — „pt 11.12.2026 od 5:00 do 22:00 · Dniówka" */
    public function line(?string $locale = null): string
    {
        return $this->range($locale).' · '.$this->nightsLabel();
    }

    private function day(CarbonImmutable $moment, ?string $locale): string
    {
        return $moment->locale($locale ?? app()->getLocale())->isoFormat('ddd D.MM.YYYY');
    }
}
