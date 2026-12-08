<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Zadanie 083 (etap 8, `docs/project/DNIOWKI-I-WEJSCIOWKI.md`): stawki dzienne łowiska i wpływ rodzaju pozwolenia
 * długookresowego na cenę dnia.
 *
 * ⚠️ Nazwy z przedrostkiem `day_ticket_` / `day_pass_` / `day_sale_`, nigdy gołe `day_*` — to doba (082 R295).
 * Kolumny są jedynie zapisem konfiguracji; wycenę dnia liczy warstwa oferty z zadania 084.
 *
 * `fisheries` (083-R1) — jedna para stawek na łowisko, bez zależności od okresu sprzedaży (R6), kwoty jak
 * `reservation_fee` (`decimal 8,2`):
 * - `day_ticket_angler_price` / `day_ticket_companion_price` — dniówka (dzień na stanowisku), za łowiącego
 *   i za osobę towarzyszącą;
 * - `day_pass_angler_price` / `day_pass_companion_price` — wejściówka (dzień bez stanowiska), jak wyżej.
 * `NULL` w stawce łowiącego = brak ceny, produktu nie da się sprzedać; `0` = darmowy. `NULL` w stawce osoby
 * towarzyszącej = 0 zł (083-R3).
 *
 * `long_term_permits` (083-R5, R14):
 * - `day_sale_holder_effect` — „Wpływ na dniówki": `none` (pełna cena) / `reservation_fee_only` / `waived`.
 *   Działa na dniówkę i wejściówkę, w każdym łowisku zakresu pozwolenia; domyślnie `none`, więc istniejące
 *   rodzaje nie zmieniają ceny.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fisheries', function (Blueprint $table) {
            $table->decimal('day_ticket_angler_price', 8, 2)->nullable()->after('day_ticket_reservation_fee');
            $table->decimal('day_ticket_companion_price', 8, 2)->nullable()->after('day_ticket_angler_price');
            $table->decimal('day_pass_angler_price', 8, 2)->nullable()->after('day_ticket_companion_price');
            $table->decimal('day_pass_companion_price', 8, 2)->nullable()->after('day_pass_angler_price');
        });

        Schema::table('long_term_permits', function (Blueprint $table) {
            $table->string('day_sale_holder_effect', 32)->default('none')->after('max_nights_per_month');
        });
    }

    public function down(): void
    {
        Schema::table('long_term_permits', function (Blueprint $table) {
            $table->dropColumn('day_sale_holder_effect');
        });

        Schema::table('fisheries', function (Blueprint $table) {
            $table->dropColumn([
                'day_ticket_angler_price',
                'day_ticket_companion_price',
                'day_pass_angler_price',
                'day_pass_companion_price',
            ]);
        });
    }
};
