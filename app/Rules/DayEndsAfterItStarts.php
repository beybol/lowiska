<?php

namespace App\Rules;

use App\Support\TimeOfDay;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Dzień sprzedaży dziennej kończy się PO swoim początku (zadanie 082, R10, R299).
 *
 * ⚠️ Inaczej niż doba wędkarska dzień nie przechodzi przez północ — „5:00–22:00" to jeden kalendarzowy dzień, więc
 * koniec równy początkowi albo wcześniejszy jest błędem, a nie dobą 24-godzinną. Reguła siedzi na polu KOŃCA dnia.
 * Gdy któraś godzina jest pusta, reguła milczy: obowiązek jej wypełnienia ma samo pole (wymagane przy włączonej
 * sprzedaży dziennej), a przy wyłączonej puste godziny są poprawne.
 */
class DayEndsAfterItStarts implements ValidationRule
{
    /**
     * @param  mixed  $startsAt  godzina początku dnia — stan pola formularza
     */
    public function __construct(private readonly mixed $startsAt) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $start = TimeOfDay::minutes($this->startsAt);
        $end = TimeOfDay::minutes($value);

        if ($start === null || $end === null) {
            return;
        }

        if ($end <= $start) {
            $fail(__('The day has to end after it starts — it does not cross midnight.'));
        }
    }
}
