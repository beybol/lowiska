<?php

namespace App\Services;

use App\Enums\PositionStatus;
use App\Models\Fishery;
use App\Models\Position;
use App\Rules\RecordsBelongToFishery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Stanowiska wyznaczone do sprzedaży dniówek (zadanie 082, R296, R297).
 *
 * Wyznaczenie to flaga `positions.sells_day_tickets`. Ma znaczenie wyłącznie przy włączonym przełączniku łowiska
 * „dniówki tylko na wyznaczonych stanowiskach" (`fisheries.day_ticket_selected_positions_only`) — to, czy dniówka
 * sprzedaje się na danym stanowisku, rozstrzyga warstwa oferty dnia (zadanie 084). Tu JEDYNY dom zapisu flagi
 * z dwóch wejść: wyboru stanowisk na ekranie „Sprzedaż i sezony" (`sync()`) i akcji zbiorczych listy stanowisk
 * (`designate()` / `release()`). Trzecie wejście — pole w formularzu stanowiska — zapisuje tę samą kolumnę
 * przez model, więc wpis w dzienniku wygląda tak samo.
 *
 * ⚠️ Zapis idzie przez `save()` na KAŻDYM zmienianym stanowisku, nigdy masowym `UPDATE`: dziennik zmian dostaje wtedy
 * po jednym wpisie na stanowisko (`konfiguracja-lowiska.md` §8, `dziennik-zmian.md` §7), a nic nie jest zapisywane,
 * gdy flaga się nie zmienia.
 *
 * ⚠️ Każde zmieniane stanowisko przechodzi `update` polityki — identyfikatory z formularza i zaznaczenie z tabeli są
 * danymi od klienta. Stanowiska, których operator nie może edytować, są pomijane (jak wymóg pozwolenia, 058).
 */
final class DayTicketPositions
{
    /** Pole formularza „Sprzedaż i sezony" — nie kolumna; strona wyjmuje je z danych przed zapisem łowiska. */
    public const FIELD = 'day_ticket_position_ids';

    /**
     * Stanowiska łowiska do wyboru — porządek naturalny nazw, wycofane z dopiskiem (R296).
     *
     * @return array<int, string>
     */
    public static function options(Fishery $fishery): array
    {
        return $fishery->positions()
            ->orderByName()
            ->get(['id', 'name', 'status'])
            ->mapWithKeys(fn (Position $position): array => [
                $position->id => $position->status === PositionStatus::Available
                    ? $position->name
                    : $position->name.' ('.__('withdrawn').')',
            ])
            ->all();
    }

    /**
     * Identyfikatory wyznaczonych stanowisk łowiska (posortowane) — postać pola formularza.
     *
     * @return array<int, int>
     */
    public static function designatedIds(Fishery $fishery): array
    {
        return $fishery->positions()
            ->where('sells_day_tickets', true)
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Wyznaczone stają się dokładnie wybrane stanowiska łowiska; pozostałe tracą wyznaczenie.
     * Identyfikatory spoza łowiska są ignorowane — reguła na wartościach odrzuca je już w formularzu.
     *
     * @param  array<int, mixed>  $chosen
     * @return int liczba stanowisk, którym zmieniono flagę
     */
    public static function sync(Fishery $fishery, array $chosen): int
    {
        $ids = RecordsBelongToFishery::normalize($chosen);

        return DB::transaction(function () use ($fishery, $ids): int {
            $changed = 0;

            foreach ($fishery->positions()->get() as $position) {
                // Łowisko już mamy — bez tego polityka dociągałaby je osobnym zapytaniem przy każdym stanowisku.
                $position->setRelation('fishery', $fishery);
                $changed += (int) self::apply($position, in_array($position->id, $ids, true));
            }

            return $changed;
        });
    }

    /**
     * Akcja zbiorcza „Sprzedawaj dniówki".
     *
     * @param  iterable<int, mixed>  $positions
     * @return int liczba zmienionych stanowisk
     */
    public static function designate(iterable $positions): int
    {
        return self::setMany($positions, true);
    }

    /**
     * Akcja zbiorcza „Nie sprzedawaj dniówek".
     *
     * @param  iterable<int, mixed>  $positions
     * @return int liczba zmienionych stanowisk
     */
    public static function release(iterable $positions): int
    {
        return self::setMany($positions, false);
    }

    /**
     * Łowisko sprzedaje dniówki wyłącznie na wyznaczonych stanowiskach, a żadne stanowisko w sprzedaży nie jest
     * wyznaczone — dniówki nie sprzedają się wtedy nigdzie (R297). Powód ostrzeżenia po zapisie, nie błędu.
     */
    public static function leavesNoPositionSelling(Fishery $fishery): bool
    {
        if (! $fishery->day_ticket_sale_enabled || ! $fishery->day_ticket_selected_positions_only) {
            return false;
        }

        return ! $fishery->positions()->available()->where('sells_day_tickets', true)->exists();
    }

    /**
     * @param  iterable<int, mixed>  $positions
     */
    private static function setMany(iterable $positions, bool $designated): int
    {
        return DB::transaction(function () use ($positions, $designated): int {
            $changed = 0;

            foreach ($positions as $position) {
                if ($position instanceof Position) {
                    $changed += (int) self::apply($position, $designated);
                }
            }

            return $changed;
        });
    }

    private static function apply(Position $position, bool $designated): bool
    {
        if ($position->sells_day_tickets === $designated || ! Gate::allows('update', $position)) {
            return false;
        }

        $position->sells_day_tickets = $designated;
        $position->save();

        return true;
    }
}
