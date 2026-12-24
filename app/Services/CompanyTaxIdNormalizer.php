<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Zapis NIP firm jako same cyfry (zadanie 089, R13) — wołane z migracji, w klasie, żeby dało się przetestować
 * na zasianych danych (`dziennik-zmian.md` §2). NIP, który po oczyszczeniu powtórzyłby numer innej firmy, zostaje
 * bez zmian: rozstrzyga go człowiek przy najbliższej edycji (formularz odrzuci powtórzenie).
 */
final class CompanyTaxIdNormalizer
{
    public static function run(): void
    {
        DB::table('companies')->whereNotNull('tin')->orderBy('id')->get(['id', 'tin'])->each(function (object $company): void {
            $digits = CSOService::digits($company->tin);

            if ($digits === $company->tin || ($digits !== '' && DB::table('companies')->where('tin', $digits)->exists())) {
                return;
            }

            DB::table('companies')->where('id', $company->id)->update(['tin' => $digits === '' ? null : $digits]);
        });
    }
}
