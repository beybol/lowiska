<?php

namespace App\Services;

use App\Models\AdditionalService;
use App\Models\ReservationServiceItem;

/**
 * JEDYNE miejsce liczące, ile egzemplarzy usługi z limitem zostało w ciągu dób (ADR-025 pkt 7).
 *
 * `available_count` to liczba egzemplarzy dostępnych w KAŻDEJ dobie, a egzemplarz wzięty do pobytu
 * zajmuje każdą jego dobę przy obu jednostkach rozliczenia (`dostepnosc.md` §5). Zostaje więc
 * `limit − największa suma zajętych egzemplarzy w którejkolwiek dobie zakresu`. Egzemplarze trzymane przez
 * zamówienie na czas płatności zajmują tak samo jak egzemplarze rezerwacji — do terminu blokady (ADR-036).
 *
 * ⚠️ Odczyt bez blokady jest PODPOWIEDZIĄ dla formularza („zostało N z M"). Gwarancję daje
 * `ReservationBooking`, który woła tę klasę po założeniu blokady wiersza usługi, w tej samej
 * transakcji co zapis — tabela zajętości usług nie ma ograniczenia unikalności.
 */
final class ServiceStock
{
    /**
     * Limit łowiska: liczba egzemplarzy dostępna w każdej dobie, BEZ odejmowania zajętych; `null` = bez limitu.
     *
     * Tyle dostaje publiczny widok bez zajętości (zadanie 046) — zużycie egzemplarzy to cudze rezerwacje i blokady,
     * a tych portal łowiska bez publicznej dostępności nie pokazuje w żadnej postaci (`strona-publiczna.md` §9).
     */
    public static function limit(AdditionalService $service): ?int
    {
        return $service->available_count === null ? null : (int) $service->available_count;
    }

    /**
     * Ile egzemplarzy zostało w dobach zakresu; `null` = usługa bez limitu.
     *
     * @param  array<int, FishingDay>  $nights
     * @param  int|null  $excludingReservationId  rezerwacja zmieniana — jej egzemplarze nie zajmują
     */
    public static function remaining(AdditionalService $service, array $nights, ?int $excludingReservationId = null): ?int
    {
        $limit = self::limit($service);

        if ($limit === null || $nights === []) {
            return $limit;
        }

        $first = $nights[0];
        $last = $nights[count($nights) - 1];

        $items = ReservationServiceItem::query()
            ->where('additional_service_id', $service->getKey())
            ->where('starts_at', '<', $last->endsAt->utc()->format('Y-m-d H:i:s'))
            ->where('ends_at', '>', $first->startsAt->utc()->format('Y-m-d H:i:s'))
            // Blokady zamówień liczą się zawsze, do terminu (ADR-036, R112): `exceptReservation()` nie gubi wierszy
            // bez rezerwacji, a `live()` pomija blokady po terminie.
            ->live()
            ->exceptReservation($excludingReservationId)
            ->get(['quantity', 'starts_at', 'ends_at']);

        $busiest = 0;

        foreach ($nights as $night) {
            $taken = 0;

            foreach ($items as $item) {
                if ($night->overlaps($item->starts_at, $item->ends_at)) {
                    $taken += $item->quantity;
                }
            }

            $busiest = max($busiest, $taken);
        }

        return max(0, $limit - $busiest);
    }
}
