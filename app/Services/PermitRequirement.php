<?php

namespace App\Services;

use App\Enums\PermitHolding;
use App\Models\Fishery;
use App\Models\LongTermPermit;
use App\Models\Position;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Database\Query\Builder;

/**
 * Wymóg pozwolenia — część WSPÓLNA stanowiska (zadanie 058) i usługi dodatkowej (zadanie 059). Jedyny dom:
 *
 * - warunku „pozwolenie obejmuje nieusunięte łowisko rekordu" (`constrainToCovering()`, obie strony relacji);
 * - listy pozwoleń do wyboru (`options()`, R3/R4 zadania 058) — formularze, akcja zbiorcza, reguła na wartościach.
 *
 * ⚠️ Pozwolenie, które przestało obejmować łowisko rekordu, przestaje być wymogiem — ODCZYT je pomija (warunek
 * stoi w samych relacjach), a wiersz zostaje (jak zakres liczony w 057). Zapis zmienia wyłącznie wymóg obowiązujący.
 */
final class PermitRequirement
{
    /**
     * Czy wymóg pozwolenia stanowiska odmawia sprzedaży temu pytającemu (zadanie 060, R8).
     *
     * ⚠️ Posiadacz spełnia tu wymóg niezależnie od rodzaju — uproszczenie podglądu „posiadacz pozwolenia" w kalendarzu.
     * Zapis i formularz rezerwacji porównują rodzaje i sezon w `PermitEntitlements` (zadanie 064). Czyta relację
     * `requiredPermits` (z warunkiem pokrycia łowiska) — wołający z wieloma stanowiskami wczytuje ją z góry.
     */
    public static function refuses(Position $position, PermitHolding $holding): bool
    {
        return $holding->failsPermitRequirement() && $position->requiredPermits->isNotEmpty();
    }

    /**
     * Warunek: pozwolenie (`$permitColumn`) obejmuje nieusunięte łowisko rekordu `$ownerTable` (`$ownerColumn` to
     * jego klucz) — rekord to stanowisko albo usługa, oba z `fishery_id`.
     *
     * @param  Builder  $query
     * @param  'positions'|'additional_services'  $ownerTable
     */
    public static function constrainToCovering($query, string $permitColumn, string $ownerTable, string $ownerColumn): void
    {
        $query->whereExists(fn (Builder $exists) => $exists->selectRaw('1')
            ->from('fishery_long_term_permit as covering_scope')
            ->join('fisheries as covering_fishery', 'covering_fishery.id', '=', 'covering_scope.fishery_id')
            ->join($ownerTable.' as covering_owner', 'covering_owner.fishery_id', '=', 'covering_scope.fishery_id')
            ->whereNull('covering_fishery.deleted_at')
            ->whereColumn('covering_scope.long_term_permit_id', $permitColumn)
            ->whereColumn('covering_owner.id', $ownerColumn));
    }

    /**
     * Pozwolenia do wyboru w wymogu rekordu łowiska (R3/R4 zadania 058), `id => etykieta`.
     *
     * - bieżące (sezon obejmuje dziś w strefie łowiska) i aktywne — bez dopisku;
     * - przyszłe, aktywne i nieaktywne — z dopiskiem sezonu (przygotowanie przed sprzedażą);
     * - przeszłe i bieżące nieaktywne — ukryte, CHYBA ŻE są w `$assigned`: wtedy z dopiskiem, żeby dało się
     *   je świadomie odpiąć, a zapis niczego nie gubił po cichu.
     *
     * ⚠️ `$assigned` ma pochodzić z bazy (wymóg zapisany na rekordzie), nigdy ze stanu formularza — inaczej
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
     * Pozwolenia obejmujące łowisko — bez filtra sezonu (zdjąć wymóg da się z każdego).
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
}
