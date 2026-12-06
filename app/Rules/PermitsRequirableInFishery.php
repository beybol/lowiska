<?php

namespace App\Rules;

use App\Services\FisheryAccess;
use App\Services\PermitRequirement;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Wymóg pozwolenia stanowiska (058) albo usługi (059) — każde wskazane pozwolenie jest na liście opcji łowiska
 * (`PermitRequirement::options()`, R3/R4): obejmuje łowisko rekordu i nie jest ukryte po sezonie.
 *
 * ⚠️ Warstwa 4 z `autoryzacja.md` §4: zawężenie `options()` nie jest walidacją, stan komponentu da się
 * podmienić. Ukryte pozwolenie przechodzi wyłącznie wtedy, gdy jest już ZAPISANE na rekordzie — `$assigned`
 * podaje wołający z BAZY (i tylko dla rekordu tego samego łowiska), nigdy ze stanu formularza.
 *
 * Pustą wartość przepuszcza — pusta lista znaczy „dla każdego".
 */
class PermitsRequirableInFishery implements ValidationRule
{
    /**
     * @param  int|string|null  $fisheryId  łowisko z pola `Hidden` — bramka zapisu weryfikuje je osobno
     * @param  array<int, int>  $assigned  wymóg obowiązujący zapisany na rekordzie (z bazy)
     */
    public function __construct(
        private readonly int|string|null $fisheryId,
        private readonly array $assigned = [],
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $ids = RecordsBelongToFishery::normalize($value);

        if ($ids === []) {
            return;
        }

        // Łowisko spoza zasięgu operatora nie ma opcji — nazwy cudzych pozwoleń nie wyciekają, wartość odpada.
        $fishery = is_numeric($this->fisheryId) ? FisheryAccess::findFishery((int) $this->fisheryId) : null;

        if ($fishery === null || array_diff($ids, PermitRequirement::allowedIds($fishery, $this->assigned)) !== []) {
            $fail(__('Every required permit must cover the fishery.'));
        }
    }
}
