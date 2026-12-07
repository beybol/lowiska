<?php

namespace App\Services\Permits;

use App\Models\PermitPurchase;
use Illuminate\Database\Eloquent\Builder;

/**
 * Ostrzeżenie przy przeniesieniu łowisk do innej organizacji (zmiana firmy łowiska albo właściciela firmy), gdy łowiska
 * mają żywe pozwolenia — sprzedane w nich albo obejmujące je zamrożonym zakresem.
 *
 * ⚠️ Przeniesienie NIE jest blokowane i nie przepina pozwoleń (decyzja z przeglądu 058–064): zakup zachowuje
 * organizację sprzedaży (ADR-034). Ostrzeżenie mówi tylko tyle, co pewne — skutki dla posiadacza i zarządzania
 * pozwoleniem po przeniesieniu nie są jeszcze rozstrzygnięte, więc treść ich nie obiecuje.
 */
final class PermitTransferWarning
{
    /**
     * @param  list<int>  $fisheryIds
     */
    public static function livePermits(array $fisheryIds): int
    {
        if ($fisheryIds === []) {
            return 0;
        }

        return PermitPurchase::query()
            ->live()
            ->where(fn (Builder $query) => $query
                ->whereIn('fishery_id', $fisheryIds)
                ->orWhereHas('coveredFisheries', fn (Builder $fisheries) => $fisheries->whereKey($fisheryIds)))
            ->count();
    }

    /**
     * @param  list<int>  $fisheryIds
     */
    public static function message(array $fisheryIds): ?string
    {
        $count = self::livePermits($fisheryIds);

        return $count === 0 ? null : trans_choice(
            'Moving to another owner affects :count active or pending permit. The transfer does not reassign it to the new owner — check it before saving.|Moving to another owner affects :count active or pending permits. The transfer does not reassign them to the new owner — check them before saving.',
            $count,
            ['count' => $count],
        );
    }
}
