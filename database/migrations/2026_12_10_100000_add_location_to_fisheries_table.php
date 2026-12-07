<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lokalizacja łowiska (zadanie 071): ulica i kod pocztowy opcjonalne (jezioro w lesie, wieś bez ulic),
 * współrzędne geograficzne jako główna lokalizacja, dłuższe wskazówki dojazdu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fisheries', function (Blueprint $table) {
            $table->string('street')->nullable()->change();
            $table->string('zip_code')->nullable()->change();
            $table->text('directions')->nullable()->change();
            $table->decimal('latitude', 10, 7)->nullable()->after('zip_code');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
        });
    }

    /**
     * ⚠️ Cofnięcie zawsze się udaje (rozstrzygnięcie 7 zadania 071): dłuższe wskazówki są obcinane
     * do 255 znaków, a puste ulica i kod dostają `''` przed przywróceniem `NOT NULL`.
     */
    public function down(): void
    {
        DB::table('fisheries')->whereRaw('CHAR_LENGTH(directions) > 255')
            ->update(['directions' => DB::raw('LEFT(directions, 255)')]);
        DB::table('fisheries')->whereNull('street')->update(['street' => '']);
        DB::table('fisheries')->whereNull('zip_code')->update(['zip_code' => '']);

        Schema::table('fisheries', function (Blueprint $table) {
            $table->dropColumn(['latitude', 'longitude']);
            $table->string('directions')->nullable()->change();
            $table->string('zip_code')->nullable(false)->change();
            $table->string('street')->nullable(false)->change();
        });
    }
};
