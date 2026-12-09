<?php

namespace App\Services;

use App\Enums\ReservationKind;
use App\Models\Fishery;
use App\Models\Reservation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Wiersz „Wejściówki" nad siatką kalendarza panelu (zadanie 085, R16, 085-R3): liczba osób z wejściówkami dzień po
 * dniu (`DayPassCounter` — jedno zapytanie na okno) i lista wejściówek jednego dnia do okna po kliknięciu liczby.
 *
 * Wiersz jest widoczny przy włączonej sprzedaży wejściówek ALBO gdy w oknie są wejściówki (sprzedane przed wyłączeniem
 * sprzedaży); przycisk „+ Wejściówka" — tylko przy włączonej sprzedaży (`$onSale`).
 */
final readonly class ReservationCalendarDayPasses
{
    /**
     * @param  array<string, int>  $counts  data `Y-m-d` → liczba osób (dni bez wejściówek nie występują)
     */
    public function __construct(
        public bool $onSale,
        public array $counts,
    ) {}

    /**
     * @param  list<CarbonImmutable>  $days  dni okna siatki
     */
    public static function for(Fishery $fishery, array $days): self
    {
        $counts = $days === [] ? [] : DayPassCounter::between($fishery, $days[0], $days[count($days) - 1]);

        return new self((bool) $fishery->day_pass_sale_enabled, $counts);
    }

    public function visible(): bool
    {
        return $this->onSale || array_sum($this->counts) > 0;
    }

    public function countOn(CarbonImmutable $day): int
    {
        return $this->counts[$day->toDateString()] ?? 0;
    }

    /**
     * Wejściówki jednego dnia łowiska — nieanulowane i niewygasłe, jak w liczniku. ⚠️ Data przychodzi od klienta:
     * wołający podaje datę już sprawdzoną, a zapytanie i tak biegnie po relacji łowiska strony.
     *
     * @return Collection<int, Reservation>
     */
    public static function on(Fishery $fishery, ?CarbonImmutable $day): Collection
    {
        // Dzień nieczytelny (dane od klienta) — pusta lista, nie wyjątek.
        if ($day === null) {
            return new Collection;
        }

        return $fishery->reservations()
            ->active()
            ->where('kind', ReservationKind::DayPass->value)
            ->where('first_night_on', $day->toDateString())
            ->with(['angler.user', 'terms'])
            ->orderBy('id')
            ->get();
    }
}
