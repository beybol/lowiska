<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Wyznacza organizację konta przy tworzeniu firmy (ADR-030, zadanie 056 R6).
 *
 * ⚠️ JEDYNE miejsce, które zakłada „konto ma najwyżej jedną organizację". Model danych i sprawdzenie
 * dostępu (`User::organizationIds()`) działają dla wielu organizacji — gdy dojdzie przełącznik
 * bieżącej organizacji, zmienia się ta klasa, nie klucze ani polityki (zadanie 056 R5).
 *
 * Wołające: `CreateCompany` (oba panele), kreator łowiska (gałąź „nowa firma"), fabryki.
 */
final class OrganizationProvisioner
{
    /**
     * Organizacja, w której konto ma rolę `owner`; zakłada nową, gdy konto takiej nie ma.
     */
    public static function forOwner(User $user): Organization
    {
        $organization = DB::transaction(function () use ($user): Organization {
            // Blokada wiersza konta: dwa równoległe zapisy pierwszej firmy nie założą dwóch organizacji.
            User::query()->whereKey($user->getKey())->lockForUpdate()->first();

            $existing = $user->organizations()
                ->wherePivot('role', Organization::ROLE_OWNER)
                ->orderBy('organizations.id')
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $organization = Organization::query()->create();
            $organization->users()->attach($user->getKey(), ['role' => Organization::ROLE_OWNER]);

            return $organization;
        });

        // Członkostwa pamiętane na instancji (`User::organizationIds()`) — po założeniu nowego
        // byłyby nieaktualne do końca żądania.
        $user->forgetOrganizationIds();

        return $organization;
    }
}
