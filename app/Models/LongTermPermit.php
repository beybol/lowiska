<?php

namespace App\Models;

use App\Enums\DayHolderEffect;
use App\Services\AmountFormatter;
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

/**
 * Rodzaj pozwolenia długookresowego (zadanie 057, ADR-031 opcja C).
 *
 * Należy do organizacji (`organization_id`) i obejmuje ZAKRES łowisk tej organizacji
 * (`fishery_long_term_permit`) — pozwolenie zwykłe ma jedno łowisko, pozwolenie na wiele łowisk kilka.
 * Niezmienniki zakresu: `docs/conventions/konfiguracja-lowiska.md` §11.
 */
class LongTermPermit extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    protected $fillable = [
        'organization_id',
        'name',
        'is_active',
        'description',
        'valid_from',
        'valid_to',
        'price',
        'sales_limit',
        'max_active_reservations',
        'max_nights_per_month',
        'day_sale_holder_effect',
        'is_for_child',
    ];

    protected $casts = [
        'valid_from' => 'date',
        'valid_to' => 'date',
        'is_active' => 'boolean',
        'is_for_child' => 'boolean',
        'price' => 'decimal:2',
        'sales_limit' => 'integer',
        'max_active_reservations' => 'integer',
        'max_nights_per_month' => 'integer',
        'day_sale_holder_effect' => DayHolderEffect::class,
    ];

    /** Granice limitów rezerwacji (zadanie 058, R5). `NULL` = bez limitu. */
    public const MAX_ACTIVE_RESERVATIONS = 99;

    public const MAX_NIGHTS_PER_MONTH = 31;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly($this->fillable);
    }

    /**
     * „Wpływ na dniówki" (zadanie 083) — rekord sprzed migracji albo bez wartości liczy się jak „brak": posiadacz
     * płaci pełną cenę dnia. Dotyczy dniówki i wejściówki, w każdym łowisku zakresu.
     */
    public function dayHolderEffect(): DayHolderEffect
    {
        return $this->day_sale_holder_effect ?? DayHolderEffect::None;
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * Zakres łowisk.
     *
     * ⚠️ Łowiska usunięte miękko odpadają tu same (globalny zakres `SoftDeletes` łowiska), choć ich
     * wiersze zakresu zostają — „zakres" to łowiska nieusunięte, a po przywróceniu łowiska wraca (R3).
     * Pełny zbiór wierszy, z usuniętymi, daje `LongTermPermitScope::storedFisheryIds()`.
     *
     * @return BelongsToMany<Fishery, $this>
     */
    public function fisheries(): BelongsToMany
    {
        return $this->belongsToMany(Fishery::class);
    }

    /**
     * Pozwolenia wędkarzy tego rodzaju (zadanie 062).
     *
     * @return HasMany<PermitPurchase, $this>
     */
    public function purchases(): HasMany
    {
        return $this->hasMany(PermitPurchase::class);
    }

    /**
     * „Sprzedane / limit" dla operatora — sprzedane to oczekujące i aktywne (062). Liczba z agregatu
     * `sold_count` (`withCount`), bez zapytania na wiersz; bez agregatu liczy sama.
     */
    public function soldLabel(): string
    {
        $sold = $this->getAttribute('sold_count') ?? $this->purchases()->live()->count();

        return $this->sales_limit === null ? (string) $sold : $sold.' / '.$this->sales_limit;
    }

    /**
     * Stanowiska, które wymagają tego pozwolenia (zadanie 058) — wyłącznie w łowiskach zakresu: stanowisko
     * łowiska, które wypadło z zakresu, odpada tu samo, choć wiersz zostaje. Odwrotna strona
     * `Position::requiredPermits()`, ten sam warunek.
     *
     * @return BelongsToMany<Position, $this>
     */
    public function requiringPositions(): BelongsToMany
    {
        return $this->belongsToMany(Position::class)
            ->where(fn ($query) => PermitRequirement::constrainToCovering(
                $query,
                'long_term_permit_position.long_term_permit_id',
                'positions',
                'positions.id',
            ));
    }

    /**
     * Usługi dodatkowe, które wymagają tego pozwolenia (zadanie 059) — wyłącznie w łowiskach zakresu. Odwrotna
     * strona `AdditionalService::requiredPermits()`, ten sam warunek.
     *
     * @return BelongsToMany<AdditionalService, $this>
     */
    public function requiringServices(): BelongsToMany
    {
        return $this->belongsToMany(AdditionalService::class, 'additional_service_long_term_permit')
            ->where(fn ($query) => PermitRequirement::constrainToCovering(
                $query,
                'additional_service_long_term_permit.long_term_permit_id',
                'additional_services',
                'additional_services.id',
            ));
    }

    /**
     * Limity rezerwacji jako tekst dla operatora — `null`, gdy pozwolenie żadnego nie ma.
     */
    public function reservationLimitsLabel(): ?string
    {
        $parts = array_filter([
            $this->max_active_reservations === null ? null : trans_choice(
                ':count at a time|:count at a time',
                $this->max_active_reservations,
                ['count' => $this->max_active_reservations],
            ),
            $this->max_nights_per_month === null ? null : trans_choice(
                ':count night a month|:count nights a month',
                $this->max_nights_per_month,
                ['count' => $this->max_nights_per_month],
            ),
        ]);

        return $parts === [] ? null : implode(' · ', $parts);
    }

    /**
     * Cena w groszach.
     */
    public function priceInCents(): ?int
    {
        $raw = $this->attributes['price'] ?? null;

        return $raw === null ? null : (int) round((float) $raw * 100);
    }

    /**
     * Cena jako tekst dla operatora — przez `AmountFormatter`, jedyny dom formatu kwoty (R1).
     */
    public function priceLabel(?string $currency = null): string
    {
        $cents = $this->priceInCents();

        return $cents === null ? '—' : AmountFormatter::cents($cents, $currency);
    }

    /**
     * Pozwolenia organizacji zalogowanego konta — zawężenie zasobu poza panelem admina (R-B1, warstwa 1).
     *
     * Fail-closed jak `Fishery::forCurrentUser()`; zbiór organizacji z `User::organizationIds()`.
     */
    #[Scope]
    protected function forCurrentUser(Builder $query): void
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            $query->whereRaw('0 = 1');

            return;
        }

        $query->whereIn('organization_id', $user->organizationIds());
    }

    /**
     * Pozwolenia z niepustym zakresem — co najmniej jednym łowiskiem nieusuniętym.
     *
     * ⚠️ Jedyny dom reguły „pozwolenie bez zakresu jest nieaktywne i ukryte" (R3): stan jest liczony,
     * nie zapisywany, więc każda lista i licznik pozwoleń idzie przez ten zakres (albo przez `isActive()`).
     */
    #[Scope]
    protected function withLiveScope(Builder $query): void
    {
        $query->whereHas('fisheries');
    }

    /**
     * Pozwolenia obejmujące łowisko.
     */
    #[Scope]
    protected function forFishery(Builder $query, int $fisheryId): void
    {
        $query->whereHas('fisheries', fn (Builder $fisheries) => $fisheries->whereKey($fisheryId));
    }

    /**
     * Pozwolenia aktywne: włączone ręcznie (R4) i z niepustym zakresem (R3).
     */
    #[Scope]
    protected function isActive(Builder $query): void
    {
        $query->where('is_active', true)->whereHas('fisheries');
    }

    /**
     * Kolejność list: aktywne przed nieaktywnymi, początek sezonu malejąco, nazwa (R4).
     */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $table = $this->getTable();

        $query->orderByDesc("{$table}.is_active")
            ->orderByDesc("{$table}.valid_from")
            ->orderBy("{$table}.name");
    }
}
