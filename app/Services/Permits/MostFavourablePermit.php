<?php

namespace App\Services\Permits;

use App\Models\LongTermPermit;
use App\Models\PermitPurchase;

/**
 * JEDYNE miejsce reguły „które pozwolenie daje wędkarzowi największą ulgę" (zadanie 084, 084-R6 — decyzja autora).
 *
 * Wybiera z kandydatów ten o NAJWIĘKSZEJ korzyści (`$benefit`, wyższa liczba = taniej dla wędkarza); przy równych —
 * kolejność doboru z 058: wcześniejszy koniec ważności, potem starsze. Klasa nie wie, skąd bierze się korzyść — podaje
 * ją wołający (dzień: `forDay()` z „Wpływu na dniówki"), więc tej samej reguły może użyć inny produkt, gdyby reguła
 * doboru dla doby miała się zmienić. Wycena i ścieżka zapisu NIE porównują ulg same.
 *
 * ⚠️ Klasa tylko wybiera — kto jest kandydatem (status, sezon, zakres, wymóg stanowiska), rozstrzyga `PermitEntitlements`.
 */
final class MostFavourablePermit
{
    /**
     * @template T of PermitPurchase|LongTermPermit
     *
     * @param  iterable<T>  $candidates
     * @param  callable(T): int  $benefit
     * @return T|null
     */
    public static function choose(iterable $candidates, callable $benefit): PermitPurchase|LongTermPermit|null
    {
        $best = null;
        $bestKey = null;

        foreach ($candidates as $candidate) {
            // Większa korzyść wygrywa; przy równej — wcześniejszy koniec ważności, potem niższe id (porównanie krotek).
            $key = [-$benefit($candidate), $candidate->valid_to?->toDateString(), (int) $candidate->getKey()];

            if ($bestKey === null || $key < $bestKey) {
                $best = $candidate;
                $bestKey = $key;
            }
        }

        return $best;
    }

    /**
     * Pozwolenie posiadane o największej uldze w cenie DNIA — wg „Wpływu na dniówki" rodzaju (083, `DayHolderEffect`).
     *
     * @param  iterable<PermitPurchase>  $purchases
     */
    public static function forDay(iterable $purchases): ?PermitPurchase
    {
        $chosen = self::choose($purchases, fn (PermitPurchase $purchase): int => $purchase->permit?->dayHolderEffect()->benefit() ?? 0);

        return $chosen instanceof PermitPurchase ? $chosen : null;
    }

    /**
     * Rodzaj kupowany w tym samym zamówieniu o największej uldze w cenie dnia (pozwolenie przyszłe, zadanie 076).
     *
     * @param  iterable<LongTermPermit>  $kinds
     */
    public static function kindForDay(iterable $kinds): ?LongTermPermit
    {
        $chosen = self::choose($kinds, fn (LongTermPermit $kind): int => $kind->dayHolderEffect()->benefit());

        return $chosen instanceof LongTermPermit ? $chosen : null;
    }
}
