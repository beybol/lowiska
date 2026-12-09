<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Zadanie 086 (086-R4, R7): osobna polityka zwrotu dla dniówek i wejściówek — progi `{days, percent}` jak
 * `refund_policy` dób (zadanie 021), liczone od daty dnia.
 *
 * ⚠️ Inaczej niż przy dobach brak progów NIE jest „polityką nieustawioną", tylko „bez zwrotu" (086-R7) — łowisko
 * ustawia ją świadomie, a ekran i podsumowanie zakupu mówią to wprost. Znaczenie progów ma jeden dom w
 * `RefundPolicy`; kolumna jest bieżąca i bez wersji, zamrożenie robią warunki rezerwacji (ADR-026).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fisheries', function (Blueprint $table) {
            $table->json('day_sale_refund_policy')->nullable()->after('refund_policy');
        });
    }

    public function down(): void
    {
        Schema::table('fisheries', function (Blueprint $table) {
            $table->dropColumn('day_sale_refund_policy');
        });
    }
};
