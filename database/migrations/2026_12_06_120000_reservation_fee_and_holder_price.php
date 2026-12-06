<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Zadanie 060 (ADR-032, opcja A): opłata rezerwacyjna i cena posiadacza pozwolenia jako ustawienia łowiska,
 * obok cennika regułowego.
 *
 * - `reservation_fee` — kwota za dobę, niezależna od liczby osób; `NULL` = łowisko jej nie pobiera.
 * - `holder_price_mode` — opłata stanowiskowa posiadacza: `full` / `waived` / `percent` / `amount`
 *   (`HolderPriceMode`); domyślnie `full`, więc istniejące łowiska wyceniają dokładnie jak dotąd.
 * - `holder_discount` — procent albo kwota za dobę; znaczenie wynika z wariantu, przy `full` / `waived` pusta.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fisheries', function (Blueprint $table) {
            $table->decimal('reservation_fee', 8, 2)->nullable()->after('refund_policy');
            $table->string('holder_price_mode', 16)->default('full')->after('reservation_fee');
            $table->decimal('holder_discount', 8, 2)->nullable()->after('holder_price_mode');
        });
    }

    public function down(): void
    {
        Schema::table('fisheries', function (Blueprint $table) {
            $table->dropColumn(['reservation_fee', 'holder_price_mode', 'holder_discount']);
        });
    }
};
