<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Płatność pozwolenia wędkarza (zadanie 087).
 *
 * - `permit_purchases.payment_status` — ten sam słownik co rezerwacje (`PaymentStatus`), domyślnie „nieopłacone” (R78);
 *   pozwolenia z zakupu online powstają wyłącznie z opłaconego zamówienia (`PermitSale::issue()`), więc dostają „opłacone”;
 * - stan „zwrócone” znika (R76 wariant b): „zwrócone” → „anulowane” z płatnością „do zwrotu”.
 *
 * ⚠️ Pozwolenia operatora tracą uprawnienia do czasu opłacenia — skutek przyjęty (aplikacja nie działa produkcyjnie).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('permit_purchases', function (Blueprint $table) {
            $table->string('payment_status')->default('unpaid')->after('status');
        });

        DB::table('permit_purchases')->where('source', 'online')->update(['payment_status' => 'paid']);
        DB::table('permit_purchases')->where('status', 'refunded')->update(['status' => 'cancelled', 'payment_status' => 'refund']);
    }

    public function down(): void
    {
        DB::table('permit_purchases')->where('status', 'cancelled')->where('payment_status', 'refund')->update(['status' => 'refunded']);

        Schema::table('permit_purchases', function (Blueprint $table) {
            $table->dropColumn('payment_status');
        });
    }
};
