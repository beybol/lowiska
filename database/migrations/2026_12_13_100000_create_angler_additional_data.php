<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dane dodatkowe wędkarza i wymagania łowiska (zadanie 072, R91).
 *
 * - `angler_profiles` — dane dodatkowe konta (1:1 z `users`): numer karty wędkarskiej i ścieżka zdjęcia na dysku
 *   prywatnym (`media-library.disk_name`, R92). Osobna tabela, nie kolumny `users` — dane wymagane przez łowiska,
 *   nie tożsamość konta.
 * - `fisheries.requires_*` — wymagania łowiska wobec wędkarzy przy każdym zakupie online (R21, R32).
 * - `fishery_anglers.*_shared_at` — KTÓRE pola wędkarz udostępnił łowisku i KIEDY (R26): to, a nie bieżące ustawienie
 *   łowiska, decyduje o wglądzie.
 * - `permit_purchases.holder_*` — kopia zamrożona przy pozwoleniu (ADR-033): numer i OSOBNY plik zdjęcia.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('angler_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('card_number', 50)->nullable();
            $table->string('photo_path')->nullable();
            $table->timestamp('photo_updated_at')->nullable();
            $table->timestamps();
        });

        Schema::table('fisheries', function (Blueprint $table) {
            $table->boolean('requires_card_number')->default(false)->after('campfires_banned');
            $table->boolean('requires_photo')->default(false)->after('requires_card_number');
        });

        Schema::table('fishery_anglers', function (Blueprint $table) {
            $table->dateTime('card_number_shared_at')->nullable()->after('linked_at');
            $table->dateTime('photo_shared_at')->nullable()->after('card_number_shared_at');
        });

        Schema::table('permit_purchases', function (Blueprint $table) {
            $table->string('holder_card_number', 50)->nullable()->after('child_name_normalized');
            $table->string('holder_photo_path')->nullable()->after('holder_card_number');
        });
    }

    public function down(): void
    {
        Schema::table('permit_purchases', function (Blueprint $table) {
            $table->dropColumn(['holder_card_number', 'holder_photo_path']);
        });

        Schema::table('fishery_anglers', function (Blueprint $table) {
            $table->dropColumn(['card_number_shared_at', 'photo_shared_at']);
        });

        Schema::table('fisheries', function (Blueprint $table) {
            $table->dropColumn(['requires_card_number', 'requires_photo']);
        });

        Schema::dropIfExists('angler_profiles');
    }
};
