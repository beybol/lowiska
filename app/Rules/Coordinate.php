<?php

namespace App\Rules;

use App\Services\FisheryLocation;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Szerokość albo długość geograficzna (zadanie 071): przecinek lub kropka dziesiętna, zakres ±`$limit`.
 * Normalizacja żyje w `FisheryLocation::coordinate()` — reguła odrzuca to, czego ta metoda nie przyjmie.
 */
class Coordinate implements ValidationRule
{
    public function __construct(private readonly int $limit) {}

    public static function latitude(): self
    {
        return new self(FisheryLocation::LATITUDE_LIMIT);
    }

    public static function longitude(): self
    {
        return new self(FisheryLocation::LONGITUDE_LIMIT);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (blank($value)) {
            return;
        }

        if (FisheryLocation::coordinate($value, $this->limit) === null) {
            $fail(__('Enter a number between -:limit and :limit, e.g. 52.6312 or 52,6312.', ['limit' => $this->limit]));
        }
    }
}
