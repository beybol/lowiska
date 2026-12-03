<?php

use App\Models\LongTermPermit;
use App\Services\LongTermPermitScopeMigrator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Rodzaje pozwoleń długookresowych (zadanie 057, ADR-031 opcja C).
 *
 * Pozwolenie należy do organizacji (`organization_id`) i obejmuje zakres łowisk
 * (`fishery_long_term_permit`) zamiast jednego `fishery_id`. Plan przeniesienia liczy
 * `LongTermPermitScopeMigrator`. Dochodzą `name` i `is_for_child`, opis staje się opcjonalny,
 * limit `0` zamienia się na `NULL` (R5), a `long_term_permit_position` znika bez zapisu (R2).
 *
 * `down()` jest stratny świadomie: `fishery_id` wraca z najmniejszego ID łowiska zakresu, limit
 * „bez limitu" zostaje `NULL`, a `long_term_permit_position` wraca pusta.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('long_term_permits', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('id')->constrained()->restrictOnDelete();
            $table->string('name')->nullable()->after('organization_id');
            $table->boolean('is_for_child')->default(false)->after('sales_limit');
            $table->text('description')->nullable()->change();
        });

        Schema::create('fishery_long_term_permit', function (Blueprint $table) {
            $table->foreignId('fishery_id')->constrained()->cascadeOnDelete();
            $table->foreignId('long_term_permit_id')->constrained()->cascadeOnDelete();
            $table->primary(['fishery_id', 'long_term_permit_id']);
        });

        $this->moveToScope();

        DB::table('long_term_permits')->where('sales_limit', 0)->update(['sales_limit' => null]);

        Schema::table('long_term_permits', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable(false)->change();
            $table->string('name')->nullable(false)->change();
            $table->dropConstrainedForeignId('fishery_id');
        });

        Schema::dropIfExists('long_term_permit_position');
    }

    public function down(): void
    {
        Schema::create('long_term_permit_position', function (Blueprint $table) {
            $table->unsignedBigInteger('position_id');
            $table->unsignedBigInteger('long_term_permit_id');
            $table->foreign('position_id', 'ltp_pos_pos_id_foreign')
                ->references('id')->on('positions')->onDelete('cascade');
            $table->foreign('long_term_permit_id', 'ltp_pos_ltp_id_foreign')
                ->references('id')->on('long_term_permits')->onDelete('cascade');
            $table->primary(['position_id', 'long_term_permit_id'], 'ltp_pos_primary');
        });

        Schema::table('long_term_permits', function (Blueprint $table) {
            $table->foreignId('fishery_id')->nullable()->after('valid_to')->constrained()->onDelete('set null');
        });

        $firstFishery = DB::table('fishery_long_term_permit')
            ->groupBy('long_term_permit_id')
            ->selectRaw('long_term_permit_id, MIN(fishery_id) as fishery_id');

        DB::table('long_term_permits')
            ->joinSub($firstFishery, 'scope', 'scope.long_term_permit_id', '=', 'long_term_permits.id')
            ->update(['long_term_permits.fishery_id' => DB::raw('scope.fishery_id')]);

        DB::table('long_term_permits')->whereNull('description')->update(['description' => '']);

        Schema::dropIfExists('fishery_long_term_permit');

        Schema::table('long_term_permits', function (Blueprint $table) {
            $table->text('description')->nullable(false)->change();
            $table->dropColumn(['name', 'is_for_child']);
            $table->dropConstrainedForeignId('organization_id');
        });
    }

    private function moveToScope(): void
    {
        $permits = DB::table('long_term_permits')->orderBy('id')->get(['id', 'fishery_id', 'description'])
            ->map(fn (object $row): array => [
                'id' => (int) $row->id,
                'fishery_id' => $row->fishery_id === null ? null : (int) $row->fishery_id,
                'description' => $row->description,
            ])->values()->all();

        $fisheryOrganizations = DB::table('fisheries')->pluck('organization_id', 'id')
            ->mapWithKeys(fn ($organizationId, $fisheryId): array => [(int) $fisheryId => (int) $organizationId])
            ->all();

        $orphans = array_column(array_filter($permits, fn (array $permit): bool => $permit['fishery_id'] === null), 'id');
        $loggedFisheries = [];

        if ($orphans !== []) {
            DB::table('activity_log')
                ->where('subject_type', LongTermPermit::class)
                ->whereIn('subject_id', $orphans)
                ->orderBy('id')
                ->get(['subject_id', 'attribute_changes'])
                ->each(function (object $entry) use (&$loggedFisheries): void {
                    $changes = json_decode((string) $entry->attribute_changes, true);

                    if (is_array($changes) && array_key_exists('fishery_id', $changes['attributes'] ?? [])) {
                        $value = $changes['attributes']['fishery_id'];
                        $loggedFisheries[(int) $entry->subject_id][] = is_numeric($value) ? (int) $value : null;
                    }
                });
        }

        $plan = LongTermPermitScopeMigrator::plan($permits, $fisheryOrganizations, $loggedFisheries);

        if ($plan['unresolved'] !== []) {
            $message = sprintf(
                'Zadanie 057: %d pozwoleń bez ustalonego łowiska dostaje organizację bez członków i pusty zakres: %s',
                count($plan['unresolved']),
                implode(', ', $plan['unresolved']),
            );
            Log::warning($message);

            if (app()->runningInConsole() && ! app()->runningUnitTests()) {
                fwrite(STDOUT, $message.PHP_EOL);
            }
        }

        $now = now();

        foreach ($plan['permits'] as $permitId => $row) {
            $organizationId = $row['organization_id'] ?? DB::table('organizations')->insertGetId([
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('long_term_permits')->where('id', $permitId)->update([
                'organization_id' => $organizationId,
                'name' => $row['name'],
            ]);

            if ($row['fishery_id'] !== null) {
                DB::table('fishery_long_term_permit')->insert([
                    'fishery_id' => $row['fishery_id'],
                    'long_term_permit_id' => $permitId,
                ]);
            }
        }
    }
};
