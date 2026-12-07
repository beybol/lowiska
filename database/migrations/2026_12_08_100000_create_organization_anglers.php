<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Osoba wędkarza w organizacji (zadanie 063, ADR-034 C): klucz grupujący relacje `fishery_anglers` tej samej osoby
 * w łowiskach jednej organizacji. Bez danych osobowych — te zostają w relacjach łowisk (ADR-024).
 *
 * Wypełnienie wstecz: relacje z tym samym kontem (`user_id`) w organizacji dostają jedną osobę, pozostałe — po osobie
 * każda. ⚠️ Nie łączymy po adresie e-mail: wpisany przez operatora nie jest zweryfikowany (ADR-024 pkt 4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_anglers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::table('fishery_anglers', function (Blueprint $table) {
            $table->unsignedBigInteger('organization_angler_id')->nullable()->after('user_id');
        });

        $people = [];
        $relations = DB::table('fishery_anglers')
            ->join('fisheries', 'fisheries.id', '=', 'fishery_anglers.fishery_id')
            ->select('fishery_anglers.id', 'fishery_anglers.user_id', 'fisheries.organization_id')
            ->orderBy('fishery_anglers.id')
            ->get();

        foreach ($relations as $relation) {
            $key = $relation->user_id !== null ? $relation->organization_id.':'.$relation->user_id : null;
            $person = $key !== null ? ($people[$key] ?? null) : null;

            if ($person === null) {
                $person = DB::table('organization_anglers')->insertGetId([
                    'organization_id' => $relation->organization_id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            if ($key !== null) {
                $people[$key] = $person;
            }

            DB::table('fishery_anglers')->where('id', $relation->id)->update(['organization_angler_id' => $person]);
        }

        Schema::table('fishery_anglers', function (Blueprint $table) {
            $table->unsignedBigInteger('organization_angler_id')->nullable(false)->change();
            $table->foreign('organization_angler_id')->references('id')->on('organization_anglers')->restrictOnDelete();
            $table->index(['organization_angler_id', 'fishery_id']);
        });
    }

    public function down(): void
    {
        Schema::table('fishery_anglers', function (Blueprint $table) {
            $table->dropForeign(['organization_angler_id']);
            $table->dropIndex(['organization_angler_id', 'fishery_id']);
            $table->dropColumn('organization_angler_id');
        });

        Schema::dropIfExists('organization_anglers');
    }
};
