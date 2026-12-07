<?php

namespace App\Rules;

use App\Services\GoogleMapsLink;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Link Google Maps, z którego da się wyciągnąć współrzędne łowiska (zadanie 071). Reguły parsowania
 * i komunikaty żyją w `GoogleMapsLink` — tu tylko ich zgłoszenie walidatorowi.
 */
class GoogleMapsUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $problem = GoogleMapsLink::problem(is_string($value) ? $value : null);

        if ($problem !== null) {
            $fail($problem);
        }
    }
}
