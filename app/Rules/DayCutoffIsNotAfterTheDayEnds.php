<?php

namespace App\Rules;

use App\Support\TimeOfDay;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Godzina graniczna zakupu na dzień bieżący nie wypada po końcu dnia (zadanie 082, R299, R301).
 *
 * Zakup na dziś po końcu dnia i tak nie miałby czego sprzedać, więc godzina późniejsza niż koniec to pomyłka,
 * nie ustawienie. ⚠️ Równa końcowi dnia jest dozwolona (zakup do ostatniej chwili), a PRZED początkiem dnia także
 * — „zakup na dziś tylko przed jego rozpoczęciem" jest sensowną polityką. Reguła siedzi na polu godziny granicznej;
 * puste pole (bez ograniczenia) i pusty koniec dnia przepuszcza.
 */
class DayCutoffIsNotAfterTheDayEnds implements ValidationRule
{
    /**
     * @param  mixed  $endsAt  godzina końca dnia — stan pola formularza
     */
    public function __construct(private readonly mixed $endsAt) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $cutoff = TimeOfDay::minutes($value);
        $end = TimeOfDay::minutes($this->endsAt);

        if ($cutoff === null || $end === null) {
            return;
        }

        if ($cutoff > $end) {
            $fail(__('The cut-off hour can not be after the day ends.'));
        }
    }
}
