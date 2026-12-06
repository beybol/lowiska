<?php

namespace App\Rules;

use App\Models\AdditionalService;
use App\Services\AdditionalServiceSync;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Wymóg pozwolenia w formularzu usługi (zadanie 059, R5): nowego wymogu nie ustawia się usłudze, która jest
 * gdzieś przypięta jako obowiązkowa — komunikat wskazuje te stanowiska. Wymóg już zapisany przechodzi.
 */
class PermitRequirementWithoutRequiredPins implements ValidationRule
{
    public function __construct(private readonly ?AdditionalService $service) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->service === null || RecordsBelongToFishery::normalize($value) === []) {
            return;
        }

        $added = array_diff(
            RecordsBelongToFishery::normalize($value),
            AdditionalServiceSync::requiredPermitIds($this->service),
        );
        $positions = AdditionalServiceSync::requiredPinPositions($this->service);

        if ($added !== [] && $positions !== []) {
            $fail(__('The service is required on: :positions. A service that requires a permit can not be required — make it optional there first.', [
                'positions' => implode(', ', $positions),
            ]));
        }
    }
}
