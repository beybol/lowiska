<?php

namespace App\Rules;

use App\Models\Position;
use App\Services\FisheryAccess;
use App\Services\PositionPermitRequirement;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Wymóg pozwolenia stanowiska (zadanie 058) — każde wskazane pozwolenie jest na liście opcji łowiska
 * (`PositionPermitRequirement::options()`, R3/R4): obejmuje łowisko stanowiska i nie jest ukryte po sezonie.
 *
 * ⚠️ Warstwa 4 z `autoryzacja.md` §4: zawężenie `options()` nie jest walidacją, stan komponentu da się
 * podmienić. Ukryte pozwolenie przechodzi wyłącznie wtedy, gdy jest już ZAPISANE na tym stanowisku — zbiór
 * „przypisanych" bierzemy z bazy, nie z formularza.
 *
 * Pustą wartość przepuszcza — pusta lista znaczy „stanowisko dla każdego".
 */
class PermitsRequirableOnPosition implements ValidationRule
{
    /**
     * @param  int|string|null  $fisheryId  łowisko z pola `Hidden` — bramka zapisu weryfikuje je osobno
     */
    public function __construct(
        private readonly int|string|null $fisheryId,
        private readonly ?Position $position = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $ids = RecordsBelongToFishery::normalize($value);

        if ($ids === []) {
            return;
        }

        // Łowisko spoza zasięgu operatora nie ma opcji — nazwy cudzych pozwoleń nie wyciekają, wartość odpada.
        $fishery = is_numeric($this->fisheryId) ? FisheryAccess::findFishery((int) $this->fisheryId) : null;
        $assigned = $this->position !== null && (int) $this->position->fishery_id === (int) $this->fisheryId
            ? PositionPermitRequirement::requiredIds($this->position)
            : [];

        if ($fishery === null || array_diff($ids, PositionPermitRequirement::allowedIds($fishery, $assigned)) !== []) {
            $fail(__('Every required permit must cover the fishery of the position.'));
        }
    }
}
