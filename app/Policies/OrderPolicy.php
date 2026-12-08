<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Zamówienia zakupu online ogląda wyłącznie administrator portalu (zadanie 074, R56, R123): zasób jest
 * zarejestrowany tylko w `/admin`, a rola `owner` nie dostaje żadnego z tych uprawnień — łowisko widzi numer
 * i stan zamówienia przy rezerwacji i pozwoleniu, nie listę zamówień.
 *
 * ⚠️ Zamówienia nie tworzy się, nie zmienia i nie usuwa z panelu — żyje wyłącznie przez usługi
 * z `App\Services\Orders` (stan i blokada zasobów zmieniają się razem). Metody zapisu zwracają `false` bez
 * pytania o uprawnienie: nadanie go roli nie może otworzyć drogi w bok.
 *
 * ⚠️ `OrderItem` polityki NIE dostaje — nie ma zasobu Filamenta (`docs/conventions/autoryzacja.md` §5);
 * autoryzuje się przez zamówienie.
 */
class OrderPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('view_any:order');
    }

    public function view(User $user, Order $order): bool
    {
        return $user->can('view:order');
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Order $order): bool
    {
        return false;
    }

    public function delete(User $user, Order $order): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, Order $order): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, Order $order): bool
    {
        return false;
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }

    public function replicate(User $user, Order $order): bool
    {
        return false;
    }

    public function reorder(User $user): bool
    {
        return false;
    }
}
