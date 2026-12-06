<?php

namespace App\Rules;

use App\Services\AdditionalServiceSync;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Pole „Obowiązkowa" przy przypięciu usługi (zadanie 059, R5): usługa z wymogiem pozwolenia nie bywa obowiązkowa —
 * nieposiadacz nie mógłby wtedy zarezerwować stanowiska bez wyjątku, co dubluje wymóg stanowiska z 058.
 *
 * Bramka zapisu (`AdditionalServiceSync`) pilnuje tego niezależnie; reguła daje operatorowi komunikat przy polu.
 */
class ServiceCanBeRequired implements ValidationRule
{
    public function __construct(private readonly mixed $serviceId) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ((bool) $value && AdditionalServiceSync::requiresPermit(is_numeric($this->serviceId) ? (int) $this->serviceId : null)) {
            $fail(__('A service that requires a permit can not be required on a position.'));
        }
    }
}
