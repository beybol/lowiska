<?php

namespace App\Rules;

use App\Models\Company;
use App\Models\Fishery;
use App\Services\Payments\Accounts\CompanyVerification;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Opublikowanego łowiska nie przepina się na firmę bez weryfikacji (zadanie 089) — inaczej publikacja omijałaby
 * bramkę. Zapis bez zmiany firmy przechodzi: łowiska opublikowane przed włączeniem weryfikacji muszą dać się edytować.
 *
 * To komunikat przy polu; rozstrzyga powtórzone sprawdzenie pod blokadą — `FisheryPublication::canMoveTo()`.
 */
class PublishedFisheryKeepsVerifiedCompany implements ValidationRule
{
    public function __construct(private readonly ?Fishery $fishery) {}

    public static function message(): string
    {
        return __('A published fishery can only be moved to a company confirmed by Tpay.');
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->fishery === null || ! $this->fishery->isPublished() || (int) $value === (int) $this->fishery->company_id) {
            return;
        }

        if (! CompanyVerification::allows(is_numeric($value) ? Company::query()->find((int) $value) : null)) {
            $fail(self::message());
        }
    }
}
