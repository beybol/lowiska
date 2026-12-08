<?php

namespace App\Models;

use App\Enums\PositionStatus;
use App\Services\PermitRequirement;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Position extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    protected $fillable = [
        'name',
        'description',
        'fishery_id',
        'max_anglers',
        'max_people',
        'status',
        // Wyznaczenie do sprzedaży dniówek (zadanie 082, R296) — ma znaczenie, gdy łowisko sprzedaje dniówki wyłącznie
        // na wyznaczonych stanowiskach; wyłączenie tego przełącznika flagi nie czyści (R297).
        'sells_day_tickets',
    ];

    protected $casts = [
        'status' => PositionStatus::class,
        'sells_day_tickets' => 'boolean',
    ];

    /**
     * Domyślne lustro wartości z bazy, żeby świeżo utworzony model miał stan także
     * PRZED odświeżeniem — `create()` nie czyta z powrotem kolumn wypełnionych
     * domyślną wartością po stronie MySQL-a.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'available',
        'sells_day_tickets' => false,
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly($this->fillable);
    }

    /**
     * @return BelongsTo<Fishery, $this>
     */
    public function fishery(): BelongsTo
    {
        return $this->belongsTo(Fishery::class);
    }

    /**
     * @return BelongsToMany<AdditionalService, $this>
     */
    public function additionalServices(): BelongsToMany
    {
        return $this->belongsToMany(AdditionalService::class)
            ->withPivot('is_required');
    }

    /**
     * @return BelongsToMany<PositionGroup, $this>
     */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(PositionGroup::class, 'group_position');
    }

    /**
     * Wymóg pozwolenia (zadanie 058, ADR-031 akt.): stanowisko może zarezerwować wyłącznie posiadacz jednego
     * z tych pozwoleń; pusto = każdy.
     *
     * ⚠️ Relacja niesie wymóg OBOWIĄZUJĄCY: pozwolenie, które przestało obejmować łowisko stanowiska, odpada tu
     * samo, choć jego wiersz zostaje (`PermitRequirement::constrainToCovering()`). Zapisuje ją wyłącznie
     * `PositionPermitRequirement` — nigdy `sync()` relacji wprost.
     *
     * @return BelongsToMany<LongTermPermit, $this>
     */
    public function requiredPermits(): BelongsToMany
    {
        return $this->belongsToMany(LongTermPermit::class)
            ->where(fn ($query) => PermitRequirement::constrainToCovering(
                $query,
                'long_term_permits.id',
                'positions',
                'long_term_permit_position.position_id',
            ));
    }

    /**
     * @return HasMany<PositionAttributeValue, $this>
     */
    public function attributeValues(): HasMany
    {
        return $this->hasMany(PositionAttributeValue::class);
    }

    /**
     * @return BelongsToMany<AvailabilityBlock, $this, AvailabilityBlockPosition>
     */
    public function availabilityBlocks(): BelongsToMany
    {
        // Model tabeli łączącej — zmiany zbioru stanowisk unieważniają magazyn odczytów (ADR-029).
        return $this->belongsToMany(AvailabilityBlock::class, 'availability_block_position')->using(AvailabilityBlockPosition::class);
    }

    /**
     * Sloty zajętości stanowiska (ADR-025) — czyta `PositionAvailability`, pisze `ReservationBooking`.
     *
     * @return HasMany<ReservationSlot, $this>
     */
    public function reservationSlots(): HasMany
    {
        return $this->hasMany(ReservationSlot::class);
    }

    /**
     * @return HasMany<Reservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /**
     * Stanowiska będące w sprzedaży — zastępuje dawny zakres `isActive()`.
     *
     * ⚠️ To jest stan WŁASNY stanowiska, decyzja operatora. Nie odpowiada na pytanie
     * „czy da się tu łowić w konkretnym terminie" — dostępność w czasie składa
     * usługa z zadania 016 z blokad, okresów sprzedaży i tego stanu.
     */
    #[Scope]
    protected function available(Builder $query): void
    {
        $query->where('status', PositionStatus::Available->value);
    }

    /**
     * Kolejność nazw stanowisk zbliżona do naturalnej (1, 2, 10 — nie 1, 10, 2), jak w portalu
     * (`strnatcasecmp`). SQL nie ma sortowania naturalnego, więc: najpierw nazwy od cyfry, potem liczba
     * z początku nazwy, długość i nazwa — „Stanowisko 2" przed „Stanowisko 10". Rozjazd z portalem zostaje tylko przy różnych
     * przedrostkach różnej długości („Z1" przed „A10").
     *
     * ⚠️ Kierunek z białej listy — trafia do SQL-a wprost.
     */
    #[Scope]
    protected function orderByName(Builder $query, string $direction = 'asc'): void
    {
        $direction = strtolower($direction) === 'desc' ? 'desc' : 'asc';

        // Nazwy od cyfry przed nazwami od litery — jak w `strnatcasecmp` (CAST dałby literom 0, czyli przód listy).
        $query->orderByRaw("(positions.name NOT REGEXP '^[0-9]') {$direction}")
            ->orderByRaw("CAST(positions.name AS UNSIGNED) {$direction}")
            ->orderByRaw("CHAR_LENGTH(positions.name) {$direction}")
            ->orderBy('positions.name', $direction);
    }
}
