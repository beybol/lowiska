<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Fishery;
use App\Services\Payments\Accounts\CompanyVerification;

/**
 * Publikacja łowiska i zmiana firmy opublikowanego łowiska — sprawdzenie pod tą samą blokadą wiersza firmy, pod którą
 * cofnięcie weryfikacji wycofuje łowiska (`CompanyPaymentAccounts`, zadanie 089).
 *
 * ⚠️ Kolejność blokad: firma → łowisko. Sprawdzenie zawsze PO blokadach; sprzed nich nie rozstrzyga, bo łowisko
 * opublikowane w chwili cofnięcia zostałoby w portalu na stałe.
 */
final class FisheryPublication
{
    /** `false` — łowiska nie można dziś opublikować. */
    public static function publish(Fishery $fishery): bool
    {
        return WriteTransaction::run(function () use ($fishery): bool {
            $companyId = $fishery->company_id;
            self::lock($companyId, $fishery);
            $fishery->refresh();

            // Firma zmieniona w międzyczasie nie jest zablokowana — publikację trzeba ponowić.
            return $fishery->company_id === $companyId
                && ! (new FisheryPublicationReadiness($fishery))->blocksPublication()
                && $fishery->update(['published_at' => now()]);
        });
    }

    /** Czy łowisko wolno przepiąć na tę firmę. ⚠️ Wołać w transakcji zapisu — blokady trwają do jej końca. */
    public static function canMoveTo(Fishery $fishery, ?int $companyId): bool
    {
        $company = self::lock($companyId, $fishery);

        return ! Fishery::withTrashed()->whereKey($fishery->getKey())->whereNotNull('published_at')->exists()
            || CompanyVerification::allows($company);
    }

    private static function lock(?int $companyId, Fishery $fishery): ?Company
    {
        $company = Company::query()->lockForUpdate()->find($companyId);
        Fishery::withTrashed()->lockForUpdate()->find($fishery->getKey());

        return $company;
    }
}
