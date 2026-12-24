<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Zapis płatności to dokument rozliczeniowy (zadanie 088, R1, R4): zamiast kaskady baza odmawia trwałego usunięcia
 * łowiska z zamówieniem, zamówienia z płatnością i płatności ze zdarzeniami. Zdarzenie dostaje zgłoszoną kwotę i walutę.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropForeign(['fishery_id']));
        Schema::table('orders', fn (Blueprint $table) => $table->foreign('fishery_id')->references('id')->on('fisheries')->restrictOnDelete());

        Schema::table('payments', fn (Blueprint $table) => $table->dropForeign(['order_id']));
        Schema::table('payments', fn (Blueprint $table) => $table->foreign('order_id')->references('id')->on('orders')->restrictOnDelete());

        Schema::table('payment_events', fn (Blueprint $table) => $table->dropForeign(['payment_id']));
        Schema::table('payment_events', function (Blueprint $table) {
            $table->foreign('payment_id')->references('id')->on('payments')->restrictOnDelete();
            // Kwota zgłoszona przez operatora w tym zdarzeniu; `null` — zdarzenie jej nie niesie.
            $table->integer('amount_cents')->nullable()->after('reported_status');
            $table->string('currency', 16)->nullable()->after('amount_cents');
        });
    }

    public function down(): void
    {
        Schema::table('payment_events', fn (Blueprint $table) => $table->dropForeign(['payment_id']));
        Schema::table('payment_events', function (Blueprint $table) {
            $table->dropColumn(['amount_cents', 'currency']);
            $table->foreign('payment_id')->references('id')->on('payments')->cascadeOnDelete();
        });

        Schema::table('payments', fn (Blueprint $table) => $table->dropForeign(['order_id']));
        Schema::table('payments', fn (Blueprint $table) => $table->foreign('order_id')->references('id')->on('orders')->cascadeOnDelete());

        Schema::table('orders', fn (Blueprint $table) => $table->dropForeign(['fishery_id']));
        Schema::table('orders', fn (Blueprint $table) => $table->foreign('fishery_id')->references('id')->on('fisheries')->cascadeOnDelete());
    }
};
