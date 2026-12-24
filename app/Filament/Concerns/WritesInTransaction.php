<?php

namespace App\Filament\Concerns;

use App\Services\WriteTransaction;

/**
 * Zapis strony Filamenta (tworzenie, edycja) w jednej transakcji, w izolacji `WriteTransaction`.
 *
 * ⚠️ Sama flaga `$hasDatabaseTransactions` nie wystarcza tam, gdzie zapis czeka na blokadę wiersza: strona otwiera
 * transakcję w REPEATABLE READ, walidacja robi w niej pierwszy odczyt i wszystko po blokadzie widzi stan sprzed niej.
 */
trait WritesInTransaction
{
    public function hasDatabaseTransactions(): bool
    {
        return true;
    }

    protected function beginDatabaseTransaction(): void
    {
        WriteTransaction::useReadCommitted();

        parent::beginDatabaseTransaction();
    }
}
