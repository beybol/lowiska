<?php

namespace App\Services\Permits;

use App\Models\PermitPurchase;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Pozwolenia dla dziecka zależne od pozwolenia opiekuna (ADR-033; anulacja kaskadowa — przegląd 058–064).
 *
 * Pozwolenie dziecka sprzedaje się wyłącznie opiekunowi z WŁASNYM żywym pozwoleniem obejmującym łowisko sprzedaży
 * (`PermitSale::assertGuardian()`). Gdy opiekun traci to pozwolenie (anulacja albo zwrot), zależne pozwolenia dzieci
 * idą za nim — chyba że opiekunowi zostało inne własne żywe pozwolenie, które je uzasadnia.
 *
 * Zależne = żywe pozwolenie dla dziecka tej samej osoby (ADR-034), z sezonem nakładającym się na pozwolenie opiekuna,
 * sprzedane w łowisku z zamrożonego zakresu pozwolenia opiekuna, bez innego uzasadniającego pozwolenia opiekuna.
 * ⚠️ Kaskada respektuje regułę anulacji (062, R3): pozwolenie dziecka, którego ważność już się zaczęła, zostaje.
 */
final class PermitGuardians
{
    /**
     * WŁASNE żywe pozwolenia osoby, które uzasadniają pozwolenie dla dziecka sprzedawane w łowisku na podany sezon:
     * nie „dla dziecka", zamrożony zakres obejmuje łowisko sprzedaży, sezony się nakładają. JEDYNY zapis tej reguły —
     * czyta go sprzedaż (`PermitSale::assertGuardian()`, z blokadą wierszy) i oferta w portalu (`PermitOffer`).
     *
     * @return Builder<PermitPurchase>
     */
    public static function justifying(int $person, int $fisheryId, CarbonInterface|string $from, CarbonInterface|string $to): Builder
    {
        return PermitPurchase::query()
            ->live()
            ->ofPerson($person)
            ->where('is_for_child', false)
            ->overlapping($from, $to)
            ->coveringFishery($fisheryId)
            ->orderBy('id');
    }

    /**
     * @return Collection<int, PermitPurchase>
     */
    public static function dependentChildren(PermitPurchase $guardian, bool $lock = false): Collection
    {
        $person = $guardian->angler?->organization_angler_id;

        if ($guardian->is_for_child || $person === null) {
            return collect();
        }

        $scope = $guardian->coveredFisheries()->pluck('fisheries.id')->map(fn ($id): int => (int) $id)->all();

        return PermitPurchase::query()
            ->with('fishery')
            ->live()
            ->ofPerson($person)
            ->where('is_for_child', true)
            ->whereIn('fishery_id', $scope)
            ->overlapping($guardian->valid_from, $guardian->valid_to)
            ->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->get()
            ->filter(fn (PermitPurchase $child): bool => $child->beforeValidity() && ! self::otherGuardianPermit($child, $guardian, $person))
            ->values();
    }

    /** Ostrzeżenie w oknie anulacji i zwrotu pozwolenia opiekuna — `null`, gdy nic nie idzie za nim. */
    public static function notice(PermitPurchase $guardian): ?string
    {
        $list = self::childList($guardian);

        return $list === null ? null : __('The permits for children of this guardian will be cancelled too: :list.', ['list' => $list]);
    }

    /** To samo ostrzeżenie dla wędkarza na stronie rezygnacji z maila — rezygnacja idzie tą samą kaskadą. */
    public static function anglerNotice(PermitPurchase $guardian): ?string
    {
        $list = self::childList($guardian);

        return $list === null ? null : __('Cancelling also cancels the permits of your children: :list.', ['list' => $list]);
    }

    private static function childList(PermitPurchase $guardian): ?string
    {
        $children = self::dependentChildren($guardian);

        return $children->isEmpty() ? null : $children->map(fn (PermitPurchase $child): string => $child->child_name.' ('.$child->number.')')->implode(', ');
    }

    private static function otherGuardianPermit(PermitPurchase $child, PermitPurchase $guardian, int $person): bool
    {
        return PermitPurchase::query()
            ->live()
            ->ofPerson($person)
            ->where('is_for_child', false)
            ->whereKeyNot($guardian->getKey())
            ->overlapping($child->valid_from, $child->valid_to)
            ->coveringFishery((int) $child->fishery_id)
            ->exists();
    }
}
