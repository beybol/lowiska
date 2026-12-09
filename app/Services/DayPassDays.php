<?php

namespace App\Services;

use App\Enums\ReservationKind;
use App\Models\Fishery;
use Carbon\CarbonImmutable;

/**
 * Dni małego kalendarza „Kup wejściówkę" w portalu (zadanie 086, 086-R2, R4): od dziś przez `DAYS` dni, każdy z
 * werdyktem `DaySellability` — dzień spoza okresów sprzedaży, poza wyprzedzeniem i dziś po godzinie granicznej jest
 * wyłączony. Klasa niczego nie rozstrzyga sama: wyłącznie pyta warstwę sprzedaży dnia (084).
 */
final class DayPassDays
{
    /** Ile dni pokazuje mały kalendarz — cztery tygodnie od dziś. */
    public const DAYS = 28;

    /**
     * @return list<array{date: CarbonImmutable, sellable: bool}>
     */
    public static function for(Fishery $fishery, ?CarbonImmutable $now = null): array
    {
        $today = ($now ?? CarbonImmutable::now())->setTimezone($fishery->timezoneName())->startOfDay();
        $sellability = new DaySellability($fishery);
        $days = [];

        for ($offset = 0; $offset < self::DAYS; $offset++) {
            $date = $today->addDays($offset);
            $days[] = ['date' => $date, 'sellable' => $sellability->verdict(ReservationKind::DayPass, $date, $now)->sellable];
        }

        return $days;
    }

    /** Pierwszy dzień, w którym da się kupić wejściówkę — adres zapasowy przycisku bez skryptu; `null` — żaden. */
    public static function first(Fishery $fishery, ?CarbonImmutable $now = null): ?CarbonImmutable
    {
        foreach (self::for($fishery, $now) as $day) {
            if ($day['sellable']) {
                return $day['date'];
            }
        }

        return null;
    }
}
