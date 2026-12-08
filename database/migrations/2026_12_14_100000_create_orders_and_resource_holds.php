<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Zamówienie i czasowa blokada zasobów — zadanie 074 (ADR-036, opcja A + R1).
 *
 * - `orders`, `order_items` — zamówienie wędkarza i jego pozycje (rezerwacja, pozwolenie) z zamrożoną migawką;
 * - `reservation_slots`, `reservation_service_items` — slot i egzemplarz usługi należą do rezerwacji ALBO do pozycji
 *   zamówienia: `reservation_id` staje się nullable, dochodzi `order_item_id` i `hold_expires_at` (termin blokady,
 *   kopia `orders.hold_expires_at` — odczyt zajętości nie łączy tabel).
 *
 * ⚠️ „Dokładnie jedno z dwojga" pilnuje CHECK w bazie. MySQL dopuszcza CHECK na kolumnie klucza obcego wyłącznie
 * z `ON DELETE CASCADE` (nie z `SET NULL`) — dlatego oba klucze kaskadują i tak ma zostać.
 *
 * ⚠️ `unique(position_id, starts_at)` obejmuje też blokady: para blokada–rezerwacja nie wejdzie na tę samą dobę,
 * a wygasłą blokadę ścieżka zapisu usuwa pod blokadą wiersza stanowiska, zanim założy nowy slot (R114).
 *
 * `down()` usuwa wyłącznie blokady zamówień (wiersze bez rezerwacji) — sloty i egzemplarze rezerwacji zostają.
 */
return new class extends Migration
{
    private const OWNED_TABLES = ['reservation_slots', 'reservation_service_items'];

    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            // „2027/K7Q2XM" — rok + 6 losowych znaków (073 R48, R103); unikalność wymusza indeks.
            $table->string('number', 16)->unique();
            $table->foreignId('fishery_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // Relacja wędkarza z łowiskiem powstaje dopiero przy realizacji (ADR-036).
            $table->foreignId('fishery_angler_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status');
            $table->string('currency', 16)->nullable();
            $table->integer('total_cents')->default(0);
            $table->dateTime('hold_expires_at');
            $table->dateTime('hold_extended_at')->nullable();
            $table->json('documents')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->dateTime('expired_at')->nullable();
            $table->dateTime('abandoned_at')->nullable();
            $table->dateTime('failed_at')->nullable();
            $table->string('failure_reason')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['status', 'hold_expires_at']);
            $table->index(['fishery_id', 'status']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('kind');
            // Pozycja rezerwacji: stanowisko i przedział pobytu (pasek blokady w kalendarzu operatora).
            $table->foreignId('position_id')->nullable()->constrained()->nullOnDelete();
            $table->date('first_night_on')->nullable();
            $table->unsignedSmallInteger('nights')->nullable();
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            // Pozycja pozwolenia: rodzaj (miejsce w limicie sprzedaży) i dziecko.
            $table->foreignId('long_term_permit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('child_name')->nullable();
            $table->integer('amount_cents')->default(0);
            $table->json('snapshot');
            // Wynik realizacji (R120) — tędy panel pokazuje numer i stan zamówienia.
            $table->foreignId('reservation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('permit_purchase_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['position_id', 'starts_at']);
        });

        // Dwa dosłowne wywołania zamiast pętli: Larastan czyta schemat z migracji statycznie i nazwy tabeli ze zmiennej
        // nie rozwija — kolumny byłyby dla niego nieznane.
        Schema::table('reservation_slots', function (Blueprint $table) {
            $table->unsignedBigInteger('reservation_id')->nullable()->change();
            $table->foreignId('order_item_id')->nullable()->after('reservation_id')->constrained()->cascadeOnDelete();
            $table->dateTime('hold_expires_at')->nullable();
        });

        Schema::table('reservation_service_items', function (Blueprint $table) {
            $table->unsignedBigInteger('reservation_id')->nullable()->change();
            $table->foreignId('order_item_id')->nullable()->after('reservation_id')->constrained()->cascadeOnDelete();
            $table->dateTime('hold_expires_at')->nullable();
        });

        foreach (self::OWNED_TABLES as $name) {
            if (DB::getDriverName() === 'mysql') {
                DB::statement("ALTER TABLE `{$name}` ADD CONSTRAINT `{$name}_single_owner` CHECK ((`reservation_id` IS NULL) <> (`order_item_id` IS NULL))");
            }
        }
    }

    public function down(): void
    {
        foreach (self::OWNED_TABLES as $name) {
            if (DB::getDriverName() === 'mysql') {
                DB::statement("ALTER TABLE `{$name}` DROP CHECK `{$name}_single_owner`");
            }

            // Blokady zamówień nie mają rezerwacji — znikają razem z zamówieniami; wiersze rezerwacji zostają.
            DB::table($name)->whereNull('reservation_id')->delete();

            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('order_item_id');
                $table->dropColumn('hold_expires_at');
                $table->unsignedBigInteger('reservation_id')->nullable(false)->change();
            });
        }

        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
