<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Transakcja ścieżek zapisu chronionych blokadą wiersza (rezerwacje, pozwolenia) — w izolacji READ COMMITTED.
 *
 * ⚠️ Wzorzec „blokada wiersza → ponowne liczenie" (limit pozwolenia, egzemplarze usług, zajętość) działa wyłącznie
 * wtedy, gdy liczenie PO blokadzie widzi zatwierdzone zapisy transakcji, która blokadę trzymała. W domyślnym
 * REPEATABLE READ MySQL-a zwykły odczyt widzi migawkę z pierwszego odczytu transakcji — sprzed blokady — więc dwie
 * równoległe rezerwacje na różnych stanowiskach policzyłyby ten sam limit pozwolenia od zera. Odczyty blokujące
 * (`sharedLock()`) zamiast tego zakładają blokady luk na indeksie i grożą zakleszczeniem z zapisami bez pozwolenia.
 * READ COMMITTED daje każdemu odczytowi świeżą migawkę, a szeregowanie zostaje przy blokadach wierszy.
 *
 * Poziom ustawia się wyłącznie przed transakcją najwyższego poziomu — wewnątrz otwartej (np. testu
 * z `RefreshDatabase`) MySQL go nie zmienia, a wołający dostaje jej poziom.
 */
final class WriteTransaction
{
    /**
     * @template T
     *
     * @param  callable(): T  $operation
     * @return T
     */
    public static function run(callable $operation): mixed
    {
        self::useReadCommitted();

        return DB::transaction($operation);
    }

    /** Poziom izolacji dla transakcji, którą zaraz otworzy ktoś inny (strona Filamenta — `WritesInTransaction`). */
    public static function useReadCommitted(): void
    {
        if (DB::transactionLevel() === 0 && DB::getDriverName() === 'mysql') {
            DB::statement('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        }
    }
}
