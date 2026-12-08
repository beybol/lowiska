<?php

namespace App\Policies;

use App\Models\PermitPurchase;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Pozwolenie wędkarza należy do łowiska SPRZEDAŻY, więc widoczność zawęża się po organizacji tego łowiska —
 * wzorzec identyczny jak w `ReservationPolicy` (zadanie 062).
 *
 * ⚠️ Pozwoleń wędkarzy się nie usuwa — anulacja i zwrot zostawiają historię (R3), więc `delete` i pokrewne
 * zwracają uprawnienie Shielda, którego właściciel nie ma.
 */
class PermitPurchasePolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('view_any:permit_purchase') || $user->hasRole('owner');
    }

    public function view(User $user, PermitPurchase $purchase): bool
    {
        return $user->can('view:permit_purchase') || $this->ownsFishery($user, $purchase);
    }

    /**
     * Kopia danych posiadacza przy pozwoleniu — numer karty i zdjęcie (zadanie 072, R33/R94): widzi ją KAŻDE łowisko
     * z zamrożonego zakresu pozwolenia, nie tylko łowisko sprzedaży. Bez nowego literału uprawnienia (`autoryzacja.md` §5).
     */
    public function viewHolderData(User $user, PermitPurchase $purchase): bool
    {
        if ($user->can('view:permit_purchase') || $this->ownsFishery($user, $purchase)) {
            return true;
        }

        return $user->hasRole('owner') && $purchase->coveredFisheries
            ->contains(fn ($fishery): bool => $user->belongsToOrganization($fishery->organization_id));
    }

    public function create(User $user): bool
    {
        return $user->can('create:permit_purchase') || $user->hasRole('owner');
    }

    /** Potwierdzenie, anulacja, zwrot i „do kontaktu". */
    public function update(User $user, PermitPurchase $purchase): bool
    {
        return $user->can('update:permit_purchase') || $this->ownsFishery($user, $purchase);
    }

    public function delete(User $user, PermitPurchase $purchase): bool
    {
        return $user->can('delete:permit_purchase');
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('delete_any:permit_purchase');
    }

    public function forceDelete(User $user, PermitPurchase $purchase): bool
    {
        return $user->can('force_delete:permit_purchase');
    }

    public function forceDeleteAny(User $user): bool
    {
        return $user->can('force_delete_any:permit_purchase');
    }

    public function restore(User $user, PermitPurchase $purchase): bool
    {
        return $user->can('restore:permit_purchase');
    }

    public function restoreAny(User $user): bool
    {
        return $user->can('restore_any:permit_purchase');
    }

    public function replicate(User $user, PermitPurchase $purchase): bool
    {
        return $user->can('replicate:permit_purchase');
    }

    public function reorder(User $user): bool
    {
        return $user->can('reorder:permit_purchase');
    }

    private function ownsFishery(User $user, PermitPurchase $purchase): bool
    {
        return $user->hasRole('owner') && $user->belongsToOrganization($purchase->fishery?->organization_id);
    }
}
