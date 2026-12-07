<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Język konta (zadanie 066, R4): `pl` / `en`, `null` = język domyślny aplikacji. Steruje mailami do odbiorcy
 * z kontem (`User::preferredLocale()`) i językiem portalu po zalogowaniu. Istniejące konta zostają z `null`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('locale', 5)->nullable()->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('locale');
        });
    }
};
