<?php

namespace App\Services;

use App\Enums\ReservationKind;
use App\Models\Fishery;
use App\Models\Reservation;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Licznik wejściówek na dzień (zadanie 084, 084-R8, ustalenia 29 i 32): SUMA OSÓB — łowiący i towarzyszący — z rezerwacji
 * typu wejściówka na ten dzień, które nie są anulowane ani wygasłe (także czekające na potwierdzenie — „wpisane").
 * Jeden wędkarz kupił dla 1 osoby, drugi dla 3 → 4.
 *
 * ⚠️ Zakup online tworzy rezerwację dopiero po opłaceniu (ADR-036), więc zamówienia w toku się nie liczą (R7) —
 * licznik czyta wyłącznie rezerwacje, nie pozycje zamówień. Wejściówki nie mają limitu (wyłączenie etapu), więc licznik
 * niczego nie blokuje; służy kalendarzom panelu i portalu (085, 086).
 */
final class DayPassCounter
{
    public static function on(Fishery $fishery, CarbonInterface|string $date): int
    {
        $day = $date instanceof CarbonInterface ? $date->format('Y-m-d') : substr($date, 0, 10);

        return self::between($fishery, $day, $day)[$day] ?? 0;
    }

    /**
     * Liczby osób dzień po dniu w zakresie dat (włącznie) — jedno zapytanie dla siatki kalendarza; dni bez wejściówek
     * nie występują.
     *
     * @return array<string, int> data `Y-m-d` → liczba osób
     */
    public static function between(Fishery $fishery, CarbonInterface|string $from, CarbonInterface|string $to): array
    {
        $from = $from instanceof CarbonInterface ? $from->format('Y-m-d') : substr($from, 0, 10);
        $to = $to instanceof CarbonInterface ? $to->format('Y-m-d') : substr($to, 0, 10);

        return Reservation::query()
            ->active()
            ->join('reservation_terms', 'reservation_terms.reservation_id', '=', 'reservations.id')
            ->where('reservations.fishery_id', $fishery->getKey())
            ->where('reservations.kind', ReservationKind::DayPass->value)
            ->whereBetween('reservations.first_night_on', [$from, $to])
            ->groupBy('reservations.first_night_on')
            ->orderBy('reservations.first_night_on')
            ->get([
                'reservations.first_night_on as day',
                DB::raw('SUM(reservation_terms.anglers + reservation_terms.companions) as people'),
            ])
            ->mapWithKeys(fn (Reservation $row): array => [substr((string) $row->getAttribute('day'), 0, 10) => (int) $row->getAttribute('people')])
            ->all();
    }
}
