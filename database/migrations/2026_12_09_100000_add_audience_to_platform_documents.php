<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adresat dokumentu Fisherya (zadanie 065, ADR-035): `angler` albo `fishery`. Dotychczasowe dokumenty Fisherya
 * były dokumentami wędkarza — dostają `angler`. Dokumenty łowisk zostają z `null`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->string('audience', 16)->nullable()->after('market_country_id');
        });

        DB::table('documents')->whereNull('fishery_id')->update(['audience' => 'angler']);
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn('audience');
        });
    }
};
