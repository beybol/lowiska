<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Zadanie 082 (etap 8, `docs/project/DNIOWKI-I-WEJSCIOWKI.md`): ustawienia sprzedaży dziennej łowiska — dniówek
 * (dzień na stanowisku) i wejściówek (dzień bez stanowiska).
 *
 * ⚠️ Nazwy z przedrostkiem `day_sale_` / `day_ticket_` / `day_pass_`, nigdy gołe `day_*`: `day_start_time`
 * i `day_end_time` znaczą DOBĘ wędkarską (R295). Ustawienia sprzedaży dziennej są jedynie zapisem — liczy je
 * warstwa oferty dnia z zadania 084.
 *
 * `fisheries`:
 * - `day_ticket_sale_enabled` / `day_pass_sale_enabled` — przełączniki sprzedaży; domyślnie wyłączone, więc istniejące
 *   łowiska sprzedają dokładnie jak dotąd.
 * - `day_sale_start_time` / `day_sale_end_time` — godziny dnia w strefie łowiska; koniec po początku, bez północy (R10).
 * - `day_sale_horizon_hours` — wyprzedzenie sprzedaży w godzinach, liczone do początku dnia (R300); `NULL` = bez limitu.
 * - `day_sale_cutoff_time` — godzina graniczna zakupu na dzień bieżący, jedna dla dniówki i wejściówki (R3);
 *   `NULL` = do końca dnia.
 * - `day_ticket_selected_positions_only` — dniówki tylko na wyznaczonych stanowiskach (R297); flagi stanowisk
 *   zostają przy wyłączeniu przełącznika.
 * - `day_ticket_reservation_fee` — opłata rezerwacyjna dniówki, osobna kwota (R17); `NULL` = brak, jak `reservation_fee`.
 *
 * `positions`:
 * - `sells_day_tickets` — stanowisko wyznaczone do sprzedaży dniówek (R296); domyślnie niewyznaczone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fisheries', function (Blueprint $table) {
            $table->boolean('day_ticket_sale_enabled')->default(false)->after('public_availability_enabled');
            $table->boolean('day_pass_sale_enabled')->default(false)->after('day_ticket_sale_enabled');
            $table->time('day_sale_start_time')->nullable()->after('day_pass_sale_enabled');
            $table->time('day_sale_end_time')->nullable()->after('day_sale_start_time');
            $table->unsignedSmallInteger('day_sale_horizon_hours')->nullable()->after('day_sale_end_time');
            $table->time('day_sale_cutoff_time')->nullable()->after('day_sale_horizon_hours');
            $table->boolean('day_ticket_selected_positions_only')->default(false)->after('day_sale_cutoff_time');
            $table->decimal('day_ticket_reservation_fee', 8, 2)->nullable()->after('day_ticket_selected_positions_only');
        });

        Schema::table('positions', function (Blueprint $table) {
            $table->boolean('sells_day_tickets')->default(false)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('positions', function (Blueprint $table) {
            $table->dropColumn('sells_day_tickets');
        });

        Schema::table('fisheries', function (Blueprint $table) {
            $table->dropColumn([
                'day_ticket_sale_enabled',
                'day_pass_sale_enabled',
                'day_sale_start_time',
                'day_sale_end_time',
                'day_sale_horizon_hours',
                'day_sale_cutoff_time',
                'day_ticket_selected_positions_only',
                'day_ticket_reservation_fee',
            ]);
        });
    }
};
