<?php

namespace App\Services;

use App\Models\Fishery;
use App\Models\LongTermPermit;
use App\Rules\FisheriesBelongToOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Zakres łowisk pozwolenia długookresowego — złożenie z formularza, walidacja, zapis z dziennikiem
 * (zadanie 057, ADR-031 opcja C).
 *
 * ⚠️ Jedyne miejsce, które zapisuje relację `LongTermPermit::fisheries()`: relacja N:M nie zostawia
 * wpisu w dzienniku sama (`dziennik-zmian.md` §4), więc zapis i wpis idą razem.
 */
final class LongTermPermitScope
{
    /** Pole formularza z łowiskami zakresu innymi niż łowisko-kontekst. */
    public const FIELD = 'fisheries';

    /** Przełącznik „Obejmuje wiele łowisk" — stan formularza, nie kolumna. */
    public const TOGGLE = 'covers_many_fisheries';

    /** Łowisko-kontekst (`?fishery`) — stan formularza, weryfikowany przy zapisie (R-B1). */
    public const CONTEXT = 'context_fishery_id';

    /**
     * Zakres do zapisu: łowisko-kontekst zawsze, pozostałe — tylko przy włączonym przełączniku.
     * Bez kontekstu (edycja w `/admin`) zakresem są wybrane łowiska.
     *
     * ⚠️ Wartości nieliczbowe przechodzą dalej nietknięte, żeby odrzuciła je reguła — nie znikają po cichu.
     *
     * @return list<mixed>
     */
    public static function resolve(?int $contextFisheryId, bool $coversMany, mixed $selected): array
    {
        $selected = array_map(
            fn (mixed $id): mixed => is_numeric($id) ? (int) $id : $id,
            is_array($selected) ? array_values($selected) : [],
        );

        if ($contextFisheryId === null) {
            return array_values(array_unique($selected, SORT_REGULAR));
        }

        return array_values(array_unique([$contextFisheryId, ...($coversMany ? $selected : [])], SORT_REGULAR));
    }

    /**
     * @param  list<mixed>  $fisheryIds
     *
     * @throws ValidationException
     */
    public static function validate(array $fisheryIds, ?int $organizationId, ?int $contextFisheryId): void
    {
        $validator = Validator::make(
            [self::FIELD => $fisheryIds],
            [self::FIELD => [new FisheriesBelongToOrganization($organizationId, $contextFisheryId)]],
        );

        if ($validator->fails()) {
            throw ValidationException::withMessages([
                'data.'.self::FIELD => $validator->errors()->first(self::FIELD),
            ]);
        }
    }

    /**
     * Wszystkie zapisane łowiska zakresu — także usunięte miękko (R3).
     *
     * @return list<int>
     */
    public static function storedFisheryIds(LongTermPermit $permit): array
    {
        return DB::table('fishery_long_term_permit')
            ->where('long_term_permit_id', $permit->getKey())
            ->orderBy('fishery_id')
            ->pluck('fishery_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    /**
     * Łowiska zakresu widoczne w formularzu — nieusunięte.
     *
     * @return list<int>
     */
    public static function liveFisheryIds(LongTermPermit $permit): array
    {
        return $permit->fisheries()
            ->orderBy('fisheries.id')
            ->pluck('fisheries.id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    public static function covers(LongTermPermit $permit, int $fisheryId): bool
    {
        return $permit->fisheries()->whereKey($fisheryId)->exists();
    }

    /**
     * Zapisuje zakres i — gdy się zmienił — zostawia wpis `updated` w dzienniku pozwolenia.
     *
     * ⚠️ Wiersze łowisk usuniętych miękko ZOSTAJĄ, choć formularz ich nie pokazuje: inaczej edycja
     * pozwolenia odpinałaby je po cichu, a przywrócenie łowiska nie przywróciłoby pozwolenia (R3).
     *
     * @param  list<int>  $liveFisheryIds  zwalidowany zakres z formularza
     */
    public static function sync(LongTermPermit $permit, array $liveFisheryIds): void
    {
        $before = self::storedFisheryIds($permit);

        $keptTrashed = $before === [] ? [] : Fishery::onlyTrashed()
            ->whereKey($before)
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        $after = array_values(array_unique([...$liveFisheryIds, ...$keptTrashed]));
        sort($after);

        if ($after === $before) {
            return;
        }

        $permit->fisheries()->sync($after);

        activity()
            ->performedOn($permit)
            ->event('updated')
            ->withChanges([
                'old' => [self::FIELD => $before],
                'attributes' => [self::FIELD => $after],
            ])
            ->log('updated');
    }
}
