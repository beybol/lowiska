<?php

namespace App\Services;

use App\Models\Fishery;
use App\Models\Position;
use App\Rules\RecordsBelongToFishery;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Wymóg pozwolenia na stanowisku (zadanie 058, ADR-031 aktualizacja 06.12.2026). Warunek zakresu i listę
 * opcji (R3/R4) trzyma `PermitRequirement` — wspólny ze stanowiskiem i usługą (059). Tu JEDYNY dom:
 *
 * - zapisu tabeli `long_term_permit_position` z wpisem w dzienniku stanowiska (`dziennik-zmian.md` §4).
 *
 * ⚠️ Pozwolenie, które przestało obejmować łowisko stanowiska, przestaje być wymogiem — ODCZYT je pomija,
 * a wiersz zostaje (jak zakres liczony w 057). Każdy zapis zmienia wyłącznie wymóg obowiązujący; wiersze
 * „uśpione" przechodzą nietknięte i wracają, gdy pozwolenie znów obejmie łowisko.
 *
 * ⚠️ Wymóg dotyczy wyłącznie NOWYCH rezerwacji i nie tworzy kolizji konfiguracji (ADR-027) — sprawdzanie
 * przy zakładaniu rezerwacji robi `PermitEntitlements` (zadanie 064).
 */
final class PositionPermitRequirement
{
    /** Pole formularza stanowiska — nie kolumna; strona wyjmuje je z danych przed zapisem modelu. */
    public const FIELD = 'required_permits';

    /**
     * Lista opcji wymogu stanowiska — `PermitRequirement::options()` (R3/R4), jeden dom ze stanowiskiem i usługą.
     *
     * @param  array<int, int>  $assigned  z bazy, nigdy ze stanu formularza
     * @return array<int, string>
     */
    public static function options(Fishery $fishery, array $assigned = [], ?CarbonInterface $today = null): array
    {
        return PermitRequirement::options($fishery, $assigned, $today);
    }

    /**
     * Identyfikatory wymogu obowiązującego (posortowane) — postać pola formularza i wpisu w dzienniku.
     *
     * @return array<int, int>
     */
    public static function requiredIds(Position $position): array
    {
        $ids = $position->requiredPermits()->pluck('long_term_permits.id')->map(fn ($id): int => (int) $id)->all();
        sort($ids);

        return $ids;
    }

    /**
     * Zapis z formularza stanowiska: wymóg obowiązujący staje się wybranym zbiorem.
     *
     * ⚠️ Bramka jak w `AdditionalServiceSync`: identyfikatory są danymi od klienta. Reguła na wartościach
     * odrzuca je w formularzu; tutaj pozycje spoza listy opcji są dodatkowo POMIJANE.
     *
     * @param  array<int, mixed>  $chosen
     */
    public static function sync(Position $position, array $chosen): void
    {
        $fishery = $position->fishery;

        if (! $fishery instanceof Fishery) {
            return;
        }

        $before = self::requiredIds($position);
        $allowed = PermitRequirement::allowedIds($fishery, $before);
        $after = array_values(array_intersect(RecordsBelongToFishery::normalize($chosen), $allowed));

        self::write($position, $before, $after);
    }

    /**
     * Akcja zbiorcza „Wymagaj pozwolenia" — DOKŁADA wybrane pozwolenia, obecne wymogi zostają.
     * Pomija stanowiska, których operator nie może edytować, i pozwolenia spoza listy opcji łowiska.
     *
     * @param  iterable<int, Position>  $positions
     * @param  array<int, mixed>  $permitIds
     * @return int liczba zmienionych stanowisk
     */
    public static function require(iterable $positions, array $permitIds): int
    {
        $ids = RecordsBelongToFishery::normalize($permitIds);
        $changed = 0;

        foreach (self::editable($positions) as $position) {
            $fishery = $position->fishery;

            if (! $fishery instanceof Fishery) {
                continue;
            }

            $before = self::requiredIds($position);
            $added = array_intersect($ids, PermitRequirement::allowedIds($fishery));
            $changed += (int) self::write($position, $before, [...$before, ...$added]);
        }

        return $changed;
    }

    /**
     * Akcja zbiorcza „Zdejmij wymóg pozwolenia" — usuwa wybrane pozwolenia (`null` = wszystkie) z wymogu.
     *
     * @param  iterable<int, Position>  $positions
     * @param  array<int, mixed>|null  $permitIds
     * @return int liczba zmienionych stanowisk
     */
    public static function release(iterable $positions, ?array $permitIds): int
    {
        $ids = $permitIds === null ? null : RecordsBelongToFishery::normalize($permitIds);
        $changed = 0;

        foreach (self::editable($positions) as $position) {
            $before = self::requiredIds($position);
            $after = $ids === null ? [] : array_diff($before, $ids);
            $changed += (int) self::write($position, $before, $after);
        }

        return $changed;
    }

    /**
     * Opcje akcji „Zdejmij wymóg" — wszystkie pozwolenia obejmujące łowisko, bez filtra sezonu.
     *
     * @return array<int, string>
     */
    public static function removableOptions(Fishery $fishery): array
    {
        return PermitRequirement::removableOptions($fishery);
    }

    /**
     * @param  iterable<int, mixed>  $positions
     * @return array<int, Position>
     */
    private static function editable(iterable $positions): array
    {
        $allowed = [];

        foreach ($positions as $position) {
            if ($position instanceof Position && Gate::allows('update', $position)) {
                $allowed[] = $position;
            }
        }

        return $allowed;
    }

    /**
     * Zmienia wyłącznie wymóg obowiązujący; wiersze pozwoleń, które przestały obejmować łowisko, zostają.
     * Wpis w dzienniku stanowiska tylko przy zmianie (`dziennik-zmian.md` §4).
     *
     * @param  array<int, int>  $before  wymóg obowiązujący przed zmianą
     * @param  array<int, int>  $after
     */
    private static function write(Position $position, array $before, array $after): bool
    {
        $after = array_values(array_unique(array_map('intval', $after)));
        sort($after);

        if ($after === $before) {
            return false;
        }

        DB::transaction(function () use ($position, $before, $after): void {
            $removed = array_diff($before, $after);
            $added = array_diff($after, $before);

            if ($removed !== []) {
                $position->requiredPermits()->detach($removed);
            }

            if ($added !== []) {
                $position->requiredPermits()->attach($added);
            }

            activity()
                ->performedOn($position)
                ->event('updated')
                ->withChanges([
                    'old' => [self::FIELD => $before],
                    'attributes' => [self::FIELD => $after],
                ])
                ->log('updated');
        });

        $position->unsetRelation('requiredPermits');

        return true;
    }
}
