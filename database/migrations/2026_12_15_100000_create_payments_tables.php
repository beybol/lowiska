<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Płatność zamówienia i dziennik jej zdarzeń — zadanie 075 (ADR-037, opcja A).
 *
 * - `payments` — jedna próba zapłaty za zamówienie (1:N do zamówienia). Odbiorcą środków jest firma łowiska
 *   sprzedaży (niezmiennik S1), dlatego płatność niesie `company_id` i nazwę odbiorcy z chwili płatności.
 * - `payment_events` — surowe zdarzenia: rozpoczęcie i każde powiadomienie operatora, także powtórzone.
 *
 * ⚠️ `unique(driver, provider_reference)` jest warunkiem idempotencji obsługi powiadomień: powiadomienie wskazuje
 * płatność parą (sterownik, identyfikator u operatora) i musi trafić w dokładnie jeden wiersz.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            // Sterownik operatora; `fake` = płatność symulowana (R161) — bez osobnej flagi.
            $table->string('driver', 32);
            // Identyfikator płatności u operatora — znany dopiero po rozpoczęciu.
            $table->string('provider_reference', 191)->nullable();
            $table->string('status', 16);
            $table->integer('amount_cents');
            $table->string('currency', 16)->nullable();
            // Klucz idempotencji rozpoczęcia — powtórzone żądanie nie zakłada drugiej płatności u operatora.
            $table->string('idempotency_key', 64)->unique();
            // Odbiorca środków: firma łowiska sprzedaży (S1). Nazwa zostaje także po usunięciu firmy.
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->string('recipient_name')->nullable();
            $table->text('redirect_url')->nullable();
            $table->dateTime('paid_at')->nullable();
            // Odrzucenie albo porzucenie — stany prawdziwego operatora (etap 6).
            $table->dateTime('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['driver', 'provider_reference']);
            $table->index(['order_id', 'status']);
        });

        Schema::create('payment_events', function (Blueprint $table) {
            $table->id();
            // Powiadomienie, którego nie da się przypisać do płatności, też zostaje w dzienniku.
            $table->foreignId('payment_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('driver', 32);
            $table->string('kind', 32);
            $table->string('provider_reference', 191)->nullable();
            // Stan zgłoszony przez operatora w tym zdarzeniu.
            $table->string('reported_status', 16)->nullable();
            // Czy zdarzenie zmieniło stan płatności — powtórzone powiadomienie zostawia `false`.
            $table->boolean('applied')->default(false);
            $table->json('payload')->nullable();
            $table->dateTime('created_at');

            $table->index(['driver', 'provider_reference']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_events');
        Schema::dropIfExists('payments');
    }
};
