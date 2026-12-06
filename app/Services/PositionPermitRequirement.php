<?php

namespace App\Services;

use App\Models\Fishery;
use App\Models\LongTermPermit;
use App\Models\Position;
use App\Rules\RecordsBelongToFishery;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Wymóg pozwolenia na stanowisku (zadanie 058, ADR-031 aktualizacja 06.12.2026) — JEDYNY dom:
 *
 * - warunku „pozwolenie obejmuje łowisko stanowiska" (`constrainToCovering()`, obie strony relacji);
 * - listy pozwoleń do wyboru (`options()`, R3/R4) — formularz, akcja zbiorcza i reguła na wartościach;
 * - zapisu tabeli `long_term_permit_position` z wpisem w dzienniku stanowiska (`dziennik-zmian.md` §4).
 *
 * ⚠️ Pozwolenie, które przestało obejmować łowisko stanowiska, przestaje być wymogiem — ODCZYT je pomija,
 * a wiersz zostaje (jak zakres liczony w 057). Każdy zapis zmienia wyłącznie wymóg obowiązujący; wiersze
 * „uśpione" przechodzą nietknięte i wracają, gdy pozwolenie znów obejmie łowisko.
 *
 * ⚠️ Wymóg dotyczy wyłącznie NOWYCH rezerwacji i nie tworzy kolizji konfiguracji (ADR-027) — sprawdzanie
 * przy zakładaniu rezerwacji powstaje w etapie 4.2.
 */
final class PositionPermitRequirement
{
    /** Pole formularza stanowiska — nie kolumna; strona wyjmuje je z danych przed zapisem modelu. */
    public const FIELD = 'required_permits';

    /**
     * Warunek: pozwolenie (`$permitColumn`) obejmuje nieusunięte łowisko stanowiska (`$positionColumn`).
     *
     * @param  Builder  $query
     */
    public static function constrainToCovering($query, string $permitColumn, string $positionColumn): void
    {
        $query->whereExists(fn (Builder $exists) => $exists->selectRaw('1')
            ->from('fishery_long_term_permit as covering_scope')
            ->join('fisheries as covering_fishery', 'covering_fishery.id', '=', 'covering_scope.fishery_id')
            ->join('positions as covering_position', 'covering_position.fishery_id', '=', 'covering_scope.fishery_id')
            ->whereNull('covering_fishery.deleted_at')
            ->whereColumn('covering_scope.long_term_permit_id', $permitColumn)
            ->whereColumn('covering_position.id', $positionColumn));
    }

    /**
     * Pozwolenia do wyboru w wymogu stanowiska łowiska (R3/R4), `id => etykieta`.
     *
     * - bieżące (sezon obejmuje dziś w strefie łowiska) i aktywne — bez dopisku;
     * - przyszłe, aktywne i nieaktywne — z dopiskiem sezonu (przygotowanie stanowisk przed sprzedażą);
     * - przeszłe i bieżące nieaktywne — ukryte, CHYBA ŻE są w `$assigned`: wtedy z dopiskiem, żeby dało się
     *   je świadomie odpiąć, a zapis niczego nie gubił po cichu.
     *
     * ⚠️ `$assigned` ma pochodzić z bazy (wymóg zapisany na stanowisku), nigdy ze stanu formularza — inaczej
     * podmiana stanu odblokowałaby ukryte pozwolenie.
     *
     * @param  array<int, int>  $assigned
     * @return array<int, string>
     */
    public static function options(Fishery $fishery, array $assigned = [], ?CarbonInterface $today = null): array
    {
        $today = CarbonImmutable::instance($today ?? now())->setTimezone($fishery->timezoneName())->toDateString();

        return LongTermPermit::query()
            ->scopes(['ordered'])
            ->forFishery((int) $fishery->getKey())
            ->get()
            ->filter(fn (LongTermPermit $permit): bool => self::isSelectable($permit, $today)
                || in_array((int) $permit->getKey(), $assigned, true))
            ->mapWithKeys(fn (LongTermPermit $permit): array => [
                (int) $permit->getKey() => self::label($permit, $today),
            ])
            ->all();
    }

    /**
     * @param  array<int, int>  $assigned
     * @return array<int, int>
     */
    public static function allowedIds(Fishery $fishery, array $assigned = []): array
    {
        return array_keys(self::options($fishery, $assigned));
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
        $allowed = self::allowedIds($fishery, $before);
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
            $added = array_intersect($ids, self::allowedIds($fishery));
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
     * Pozwolenia obejmujące łowisko — opcje akcji „Zdejmij wymóg" (bez filtra sezonu: zdjąć da się każde).
     *
     * @return array<int, string>
     */
    public static function removableOptions(Fishery $fishery): array
    {
        return LongTermPermit::query()
            ->scopes(['ordered'])
            ->forFishery((int) $fishery->getKey())
            ->pluck('name', 'id')
            ->mapWithKeys(fn (string $name, int|string $id): array => [(int) $id => $name])
            ->all();
    }

    private static function isSelectable(LongTermPermit $permit, string $today): bool
    {
        return match (self::season($permit, $today)) {
            'future' => true,
            'current' => (bool) $permit->is_active,
            default => false,
        };
    }

    private static function label(LongTermPermit $permit, string $today): string
    {
        $season = self::season($permit, $today);

        return match (true) {
            $season === 'future' => $permit->name.' · '.__('next season :from – :to', [
                'from' => $permit->valid_from?->format('d.m.Y') ?? '…',
                'to' => $permit->valid_to?->format('d.m.Y') ?? '…',
            ]),
            $season === 'past' => $permit->name.' ('.__('season ended').')',
            ! $permit->is_active => $permit->name.' ('.__('permit inactive').')',
            default => $permit->name,
        };
    }

    /**
     * Sezon względem dziś. Pusta granica (dane sprzed wymagalności dat) = sezon otwarty z tej strony.
     *
     * @return 'past'|'current'|'future'
     */
    private static function season(LongTermPermit $permit, string $today): string
    {
        if ($permit->valid_to !== null && $permit->valid_to->toDateString() < $today) {
            return 'past';
        }

        if ($permit->valid_from !== null && $permit->valid_from->toDateString() > $today) {
            return 'future';
        }

        return 'current';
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
