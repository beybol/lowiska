<?php

namespace App\Rules;

use App\Models\Fishery;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Zakres łowisk pozwolenia długookresowego (zadanie 057, R-B1 warstwa 4): zbiór NIEPUSTY,
 * każde łowisko (nieusunięte) należy do organizacji pozwolenia, a łowisko-kontekst — gdy jest —
 * należy do zbioru.
 *
 * ⚠️ Sprawdza WARTOŚCI, nie tylko zawężenie opcji: zakres jest stanem komponentu Livewire i da się
 * go podmienić w żądaniu (`autoryzacja.md` §4). Wartość podaje strona po złożeniu zakresu
 * (`LongTermPermitScope::resolve()`), więc reguła widzi to, co zostanie zapisane.
 */
class FisheriesBelongToOrganization implements ValidationRule
{
    public function __construct(
        private readonly ?int $organizationId,
        private readonly ?int $contextFisheryId = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $ids = is_array($value) ? $value : [];

        if ($ids === [] || array_filter($ids, fn (mixed $id): bool => ! is_int($id)) !== []) {
            $fail(__('Select at least one fishery.'));

            return;
        }

        if ($this->contextFisheryId !== null && ! in_array($this->contextFisheryId, $ids, true)) {
            $fail(__('The current fishery must stay in the scope.'));

            return;
        }

        $ids = array_values(array_unique($ids));

        $matching = $this->organizationId === null ? 0 : Fishery::query()
            ->where('organization_id', $this->organizationId)
            ->whereKey($ids)
            ->count();

        if ($matching !== count($ids)) {
            $fail(__('Every selected fishery must belong to the permit owner.'));
        }
    }
}
