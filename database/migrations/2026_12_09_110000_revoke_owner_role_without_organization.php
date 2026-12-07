<?php

use App\Models\User;
use App\Services\OwnerRoleProvisioner;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Rozdzielenie kont wędkarzy i właścicieli (zadanie 065, R1): rola `owner` bez członkostwa w organizacji znika —
 * takie konto (zarejestrowane, bez firmy i łowiska) staje się kontem wędkarza. Konta z członkostwem zachowują rolę.
 *
 * ⚠️ Nieodwracalna co do danych: `down()` niczego nie przywraca — po wycofaniu kodu zadania i tak każda rejestracja
 * nadawała rolę od nowa, a to, KTO ją stracił, nie jest nigdzie zapisane poza dziennikiem migracji.
 */
return new class extends Migration
{
    public function up(): void
    {
        $roleId = DB::table('roles')->where('name', OwnerRoleProvisioner::ROLE)->value('id');

        if ($roleId === null) {
            return;
        }

        DB::table('model_has_roles')
            ->where('role_id', $roleId)
            ->where('model_type', (new User)->getMorphClass())
            ->whereNotIn('model_id', DB::table('organization_user')->select('user_id'))
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Celowo pusto — patrz opis klasy.
    }
};
