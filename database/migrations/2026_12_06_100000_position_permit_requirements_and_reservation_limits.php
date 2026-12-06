<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Zadanie 058 (ADR-031, aktualizacja 06.12.2026):
 *
 * - `long_term_permit_position` wraca z NOWYM znaczeniem — „stanowisko może zarezerwować wyłącznie posiadacz jednego
 *   z tych pozwoleń". Zadanie 057 usunęło tabelę o tej nazwie bez znaczenia; tu powstaje pusta.
 * - Limity rezerwacji na rodzaju pozwolenia: `NULL` = bez limitu, wartości 1–99 i 1–31 pilnuje formularz.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('long_term_permit_position', function (Blueprint $table) {
            $table->unsignedBigInteger('position_id');
            $table->unsignedBigInteger('long_term_permit_id');
            $table->foreign('position_id', 'ltp_pos_pos_id_foreign')
                ->references('id')->on('positions')->onDelete('cascade');
            $table->foreign('long_term_permit_id', 'ltp_pos_ltp_id_foreign')
                ->references('id')->on('long_term_permits')->onDelete('cascade');
            // Odwrotny kierunek (licznik stanowisk na liście pozwoleń) obsługuje indeks, który MySQL zakłada
            // sam pod klucz obcy `long_term_permit_id`.
            $table->primary(['position_id', 'long_term_permit_id'], 'ltp_pos_primary');
        });

        Schema::table('long_term_permits', function (Blueprint $table) {
            $table->unsignedTinyInteger('max_active_reservations')->nullable()->after('sales_limit');
            $table->unsignedTinyInteger('max_nights_per_month')->nullable()->after('max_active_reservations');
        });
    }

    public function down(): void
    {
        Schema::table('long_term_permits', function (Blueprint $table) {
            $table->dropColumn(['max_active_reservations', 'max_nights_per_month']);
        });

        Schema::dropIfExists('long_term_permit_position');
    }
};
