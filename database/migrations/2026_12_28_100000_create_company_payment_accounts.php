<?php

use App\Services\CompanyTaxIdNormalizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Konto sprzedawcy firmy u operatora płatności (zadanie 089, ADR-041 opcja A) — wiersz na każde zgłoszenie.
 * O weryfikacji firmy decyduje stan tego konta, więc ręczny przełącznik `companies.is_verified` znika.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_payment_accounts', function (Blueprint $table) {
            $table->id();
            // Konto wiąże się z rozliczeniami — baza odmawia usunięcia firmy, która je ma (089-R15).
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            // Bieżące konto firmy = najwyższy numer.
            $table->unsignedInteger('sequence');
            $table->string('driver', 32);
            $table->string('provider_reference', 64)->nullable();
            $table->string('status', 32);
            $table->string('failure_reason', 32)->nullable();
            $table->string('tax_id', 10)->nullable();
            $table->string('email')->nullable();
            $table->foreignId('contact_user_id')->nullable()->constrained('users')->nullOnDelete();
            // Zgłoszenie wyszło, ale wynik może być nieznany — konto u operatora mogło powstać.
            $table->dateTime('attempted_at')->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->dateTime('verified_at')->nullable();
            $table->dateTime('withdrawn_at')->nullable();
            $table->dateTime('last_checked_at')->nullable();
            $table->dateTime('first_reminder_at')->nullable();
            $table->dateTime('second_reminder_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'sequence']);
            $table->unique(['driver', 'provider_reference']);
        });

        CompanyTaxIdNormalizer::run();

        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('is_verified'));
    }

    public function down(): void
    {
        Schema::table('companies', fn (Blueprint $table) => $table->boolean('is_verified')->default(false)->after('organization_id'));
        Schema::dropIfExists('company_payment_accounts');
    }
};
