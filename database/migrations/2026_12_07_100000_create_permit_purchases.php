<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pozwolenia wędkarzy — zadanie 062 (ADR-033 opcja A).
 *
 * - `permit_purchases` — zakup rodzaju pozwolenia przez wędkarza: posiadacz to relacja z ŁOWISKIEM SPRZEDAŻY
 *   (`fishery_anglers`, ADR-024), dziecko to pola na zakupie, nazwa, sezon, cena i flaga „dla dziecka"
 *   są zamrożone w chwili wpisu (wzorem ADR-026);
 * - `permit_purchase_fishery` — zamrożony zakres łowisk; status posiadacza sprawdza się po nim, nie po bieżącym
 *   zakresie rodzaju (ADR-031).
 *
 * ⚠️ `unique(organization_id, number)` to gwarancja numeru unikalnego w organizacji (062, R4) — numer ręczny
 * z papierowego pozwolenia i numer automatyczny dzielą jedną przestrzeń. Nie usuwaj indeksu „bo kod pilnuje".
 * ⚠️ Limit sprzedaży i „jedno na osobę" pilnuje blokada wiersza rodzaju pozwolenia w `PermitSale`, nie indeks.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permit_purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('fishery_id')->constrained()->cascadeOnDelete();
            $table->foreignId('long_term_permit_id')->constrained()->restrictOnDelete();
            $table->foreignId('fishery_angler_id')->constrained()->restrictOnDelete();
            $table->string('child_name')->nullable();
            // Znormalizowane imię i nazwisko dziecka (małe litery, pojedyncze spacje) — „jedno na osobę".
            $table->string('child_name_normalized')->nullable();
            $table->string('permit_name');
            $table->date('valid_from');
            $table->date('valid_to');
            $table->boolean('is_for_child')->default(false);
            $table->string('currency', 16)->nullable();
            // Kwoty w groszach: cena rodzaju z chwili wpisu i — opcjonalnie — cena uzgodniona z powodem.
            $table->integer('price_cents')->nullable();
            $table->integer('agreed_price_cents')->nullable();
            $table->string('agreed_price_reason', 500)->nullable();
            $table->string('number', 32);
            // Numer automatyczny „RRRR/kolejny" — rok i kolejny numer; numer ręczny ma oba puste.
            $table->unsignedSmallInteger('number_year')->nullable();
            $table->unsignedInteger('number_sequence')->nullable();
            $table->string('status');
            $table->string('source');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('confirmed_at')->nullable();
            $table->string('confirmation_source')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason')->nullable();
            $table->text('cancel_message')->nullable();
            $table->dateTime('needs_contact_at')->nullable();
            $table->dateTime('contacted_at')->nullable();
            $table->string('manage_token_hash', 64)->nullable()->unique();
            $table->timestamps();

            $table->unique(['organization_id', 'number']);
            $table->index(['organization_id', 'number_year', 'number_sequence'], 'permit_purchases_number_sequence_index');
            $table->index(['long_term_permit_id', 'status']);
            $table->index(['fishery_id', 'status']);
            $table->index(['fishery_angler_id', 'status']);
        });

        Schema::create('permit_purchase_fishery', function (Blueprint $table) {
            $table->foreignId('permit_purchase_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fishery_id')->constrained()->cascadeOnDelete();

            $table->primary(['permit_purchase_id', 'fishery_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('permit_purchase_fishery');
        Schema::dropIfExists('permit_purchases');
    }
};
