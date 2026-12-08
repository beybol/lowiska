<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * „To nie moje" z konta wędkarza (zadanie 067, R77): moment odrzucenia propozycji połączenia przez właściciela
 * adresu. Stan „odrzucone" = relacja `unlinked` z wypełnioną kolumną — bez nowej wartości statusu, więc reguła danych
 * efektywnych zostaje bez zmian. Zeruje ją nowa prośba o potwierdzenie (`AnglerLinking::issueLinkToken()`) i zmiana
 * adresu relacji (hak `saving` modelu). Istniejące relacje zostają z `null`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fishery_anglers', function (Blueprint $table) {
            $table->timestamp('link_rejected_at')->nullable()->after('link_email');
        });
    }

    public function down(): void
    {
        Schema::table('fishery_anglers', function (Blueprint $table) {
            $table->dropColumn('link_rejected_at');
        });
    }
};
