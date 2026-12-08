<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dniówka i wejściówka w modelu rezerwacji (zadanie 084, ADR-039, 084-R1/R2).
 *
 * - `reservations.kind` — typ rezerwacji (`stay` / `day_ticket` / `day_pass`); istniejące rezerwacje to pobyty w dobach.
 *   Termin dnia NIE dostaje nowych kolumn: `first_night_on` = data dnia, `nights` = 1, godziny dnia w `starts_at`/`ends_at`.
 * - `reservations.position_id` nullable — wejściówka nie ma stanowiska (wyjątek od ADR-025 pkt 11).
 * - `reservation_terms.day` — typ i godziny dnia w zamrożonych warunkach (`SCHEMA_VERSION` 4, 084-R10);
 *   `position_snapshot` nullable — wejściówka nie ma stanowiska do zamrożenia.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->string('kind', 16)->default('stay')->after('fishery_angler_id');
            $table->foreignId('position_id')->nullable()->change();
            // Licznik wejściówek dnia (084-R8) czyta po łowisku, typie i dniu.
            $table->index(['fishery_id', 'kind', 'first_night_on']);
        });

        Schema::table('reservation_terms', function (Blueprint $table) {
            $table->json('day')->nullable()->after('permit');
            $table->json('position_snapshot')->nullable()->change();
        });
    }

    /**
     * ⚠️ Wycofanie wymaga, żeby nie było wejściówek (rezerwacji bez stanowiska) — kolumna wraca do NOT NULL.
     */
    public function down(): void
    {
        Schema::table('reservation_terms', function (Blueprint $table) {
            $table->dropColumn('day');
            $table->json('position_snapshot')->nullable(false)->change();
        });

        Schema::table('reservations', function (Blueprint $table) {
            $table->dropIndex(['fishery_id', 'kind', 'first_night_on']);
            $table->dropColumn('kind');
            $table->foreignId('position_id')->nullable(false)->change();
        });
    }
};
