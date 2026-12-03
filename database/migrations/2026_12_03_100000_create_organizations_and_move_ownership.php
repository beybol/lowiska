<?php

use App\Models\Organization;
use App\Services\OrganizationOwnershipMigrator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Właściciel jako organizacja (zadanie 056, ADR-030).
 *
 * `organization_id` zastępuje `user_id` w `fisheries` i `companies`. Plan przypisań liczy
 * `OrganizationOwnershipMigrator` (tam reguły, w tym korekta łowisk niespójnych z firmą — R9).
 *
 * `down()` odtwarza `user_id` z członka organizacji z rolą `owner`. Odwrócenie jest stratne
 * w jednym miejscu, świadomie: łowisko poprawione przez `up()` (inne `user_id` niż firma) wraca
 * z właścicielem firmy, nie z dawnym, niespójnym `user_id`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
        });

        Schema::create('organization_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 32);
            $table->timestamps();

            // ⚠️ Unikalna PARA, nie samo `user_id` — konto będzie należeć do kilku organizacji (R5).
            $table->unique(['organization_id', 'user_id']);
        });

        // ⚠️ Jawne nazwy tabel, bez pętli — Larastan wyprowadza kolumny modeli z migracji i nazwy
        // z pętli nie rozpozna (zgłosiłby `organization_id` jako nieistniejącą właściwość).
        Schema::table('companies', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('id')->constrained()->restrictOnDelete();
        });

        Schema::table('fisheries', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('id')->constrained()->restrictOnDelete();
        });

        $this->moveOwnershipToOrganizations();

        Schema::table('companies', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable(false)->change();
            $table->dropConstrainedForeignId('user_id');
        });

        Schema::table('fisheries', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable(false)->change();
            $table->dropConstrainedForeignId('user_id');
        });
    }

    public function down(): void
    {
        foreach (['companies', 'fisheries'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->foreignId('user_id')->nullable()->after('id')->constrained()->nullOnDelete();
            });

            $owners = DB::table('organization_user')
                ->where('role', Organization::ROLE_OWNER)
                ->groupBy('organization_id')
                ->selectRaw('organization_id, MIN(user_id) as user_id');

            DB::table($tableName)
                ->joinSub($owners, 'owners', 'owners.organization_id', '=', "{$tableName}.organization_id")
                ->update(["{$tableName}.user_id" => DB::raw('owners.user_id')]);

            Schema::table($tableName, function (Blueprint $table) {
                $table->dropConstrainedForeignId('organization_id');
            });
        }

        Schema::dropIfExists('organization_user');
        Schema::dropIfExists('organizations');
    }

    private function moveOwnershipToOrganizations(): void
    {
        $companies = DB::table('companies')->orderBy('id')->get(['id', 'user_id'])
            ->map(fn (object $row): array => [
                'id' => (int) $row->id,
                'user_id' => $row->user_id === null ? null : (int) $row->user_id,
            ])->values()->all();

        $fisheries = DB::table('fisheries')->orderBy('id')->get(['id', 'user_id', 'company_id'])
            ->map(fn (object $row): array => [
                'id' => (int) $row->id,
                'user_id' => $row->user_id === null ? null : (int) $row->user_id,
                'company_id' => $row->company_id === null ? null : (int) $row->company_id,
            ])->values()->all();

        $plan = OrganizationOwnershipMigrator::plan($companies, $fisheries);

        // Autor widzi na stagingu, ile łowisk zmieniło właściciela przez korektę R9.
        if ($plan['mismatched_fisheries'] !== []) {
            $message = sprintf(
                'Zadanie 056: %d łowisk(a) z user_id innym niż firma przechodzi do organizacji firmy: %s',
                count($plan['mismatched_fisheries']),
                implode(', ', $plan['mismatched_fisheries']),
            );
            Log::warning($message);

            if (app()->runningInConsole() && ! app()->runningUnitTests()) {
                fwrite(STDOUT, $message.PHP_EOL);
            }
        }

        $now = now();
        $organizationIds = [];

        foreach ($plan['organizations'] as $key => $ownerId) {
            $organizationIds[$key] = DB::table('organizations')->insertGetId([
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($ownerId !== null) {
                DB::table('organization_user')->insert([
                    'organization_id' => $organizationIds[$key],
                    'user_id' => $ownerId,
                    'role' => Organization::ROLE_OWNER,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        foreach (['companies' => $plan['companies'], 'fisheries' => $plan['fisheries']] as $tableName => $assignments) {
            foreach ($assignments as $recordId => $key) {
                DB::table($tableName)->where('id', $recordId)->update(['organization_id' => $organizationIds[$key]]);
            }
        }
    }
};
