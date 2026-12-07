<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pozwolenie użyte w rezerwacji (zadanie 064): wskazanie na zakup (`permit_purchase_id`, limity liczą się po nim)
 * i kopia w zamrożonych warunkach (`reservation_terms.permit`, ADR-026 — nazwa, numer, sezon z chwili rezerwacji).
 *
 * Istniejące rezerwacje zostają bez pozwolenia — reguły z 058 dotyczą wyłącznie nowych rezerwacji.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->foreignId('permit_purchase_id')->nullable()->after('fishery_angler_id')
                ->constrained('permit_purchases')->nullOnDelete();
        });

        Schema::table('reservation_terms', function (Blueprint $table) {
            $table->json('permit')->nullable()->after('exceptions');
        });
    }

    public function down(): void
    {
        Schema::table('reservation_terms', function (Blueprint $table) {
            $table->dropColumn('permit');
        });

        Schema::table('reservations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('permit_purchase_id');
        });
    }
};
