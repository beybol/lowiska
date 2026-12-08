<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Wyznacza organizację konta i zakłada członkostwo (ADR-030, zadania 056 R6 i 065).
 *
 * ⚠️ JEDYNE miejsce, które nadaje rolę Shielda `owner` (zadanie 065, ADR-030 „Aktualizacja"): rola idzie razem
 * z założeniem członkostwa — rejestracja i logowanie w portalu jej nie nadają. Wejście do `/owner` rozstrzyga
 * członkostwo (`User::canAccessPanel()`), rola — co wolno w panelu.
 *
 * ⚠️ JEDYNE miejsce, które zakłada „konto ma najwyżej jedną organizację". Model danych i sprawdzenie
 * dostępu (`User::organizationIds()`) działają dla wielu organizacji — gdy dojdzie przełącznik
 * bieżącej organizacji, zmienia się ta klasa, nie klucze ani polityki (zadanie 056 R5).
 *
 * Wołające: rejestracja łowiska (`FisheryAccountRegistration`), akcja administratora „Nadaj dostęp do panelu
 * łowiska", `CreateCompany` (oba panele), kreator łowiska (gałąź „nowa firma"), fabryki.
 */
final class OrganizationProvisioner
{
    /**
     * Organizacja, w której konto ma rolę `owner`; zakłada nową (z członkostwem i rolą Shielda), gdy konto
     * takiej nie ma.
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
            // ⚠️ Samo przypisanie roli — bez `syncPermissions()` (`autoryzacja.md` §4, „Rola nadawana z członkostwem, uprawnienia definiowane osobno").
            OwnerRoleProvisioner::addOwnerRole($user);

            return $organization;
        });

        // Członkostwa pamiętane na instancji (`User::organizationIds()`) — po założeniu nowego
        // byłyby nieaktualne do końca żądania.
        $user->forgetOrganizationIds();

        return $organization;
    }
}
