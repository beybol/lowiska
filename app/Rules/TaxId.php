<?php

namespace App\Rules;

use App\Services\CSOService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Polski NIP: dziesięć cyfr z poprawną cyfrą kontrolną (zadanie 089, R13). Kreski i odstępy zdejmuje pole formularza. */
class TaxId implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (filled($value) && (! ctype_digit((string) $value) || ! CSOService::isValidTIN((string) $value))) {
            $fail(__('Enter a valid TIN: 10 digits.'));
        }
    }
}
