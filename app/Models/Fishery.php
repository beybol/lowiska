<?php

namespace App\Models;

use App\Enums\HolderPriceMode;
use App\Enums\PriceRuleKind;
use App\Enums\SaleMode;
use App\Services\FisheryImages;
use App\Services\LongTermPermitScope;
use App\Services\OrganizationAnglers;
use App\Services\PortalSlugs;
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
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class Fishery extends Model implements HasMedia
{
    use HasFactory, InteractsWithMedia, LogsActivity, SoftDeletes;

    protected $fillable = [
        'name',
        // ⚠️ Slug jest wypełnialny, żeby admin mógł go zmienić formularzem i żeby zmiana trafiła
        // do dziennika — ale pole istnieje WYŁĄCZNIE w schemacie panelu admina, więc Filament
        // nie przyjmie tej wartości od właściciela (zadanie 030).
        'slug',
        // Liczona z firmy przez hak `saving` niżej — wypełnialna tylko po to, żeby trafiała do dziennika.
        'organization_id',
        'state_id',
        'company_id',
        'town',
        'street',
        'building_number',
        'directions',
        'description',
        'zip_code',
        // Współrzędne są lokalizacją łowiska, adres — opisem (zadanie 071, `FisheryLocation`).
        'latitude',
        'longitude',
        'area',
        'avg_depth',
        'max_depth',
        'dominant_fish_id',
        'records',
        'currency_id',
        'bank_account_number',
        'sale_mode',
        'day_start_time',
        'day_end_time',
        'timezone',
        'min_nights',
        'max_nights',
        'weekend_days',
        'sale_horizon_days',
        'refund_policy',
        // Polityka zwrotu dniówek i wejściówek (zadanie 086) — pusta = bez zwrotu (086-R7).
        'day_sale_refund_policy',
        // Opłata rezerwacyjna i cena posiadacza pozwolenia — sekcje ekranu „Cennik" (zadanie 060, ADR-032).
        'reservation_fee',
        'holder_price_mode',
        'holder_discount',
        'fishing_license_required',
        'rods_included',
        'no_kill',
        'campfires_banned',
        // Wymagania dla wędkarzy przy zakupie online (zadanie 072, R21) — `AnglerDataSharing`.
        'requires_card_number',
        'requires_photo',
        // Kontakt i adresy w sieci — dane portalu (zadanie 030).
        'phone',
        'email',
        'contact_hours',
        'website_url',
        'facebook_url',
        // Ustawia wyłącznie akcja „Opublikuj" / „Wycofaj z portalu" na stronie łowiska.
        'published_at',
        // Ustawienia rezerwacji — sekcja „Rezerwacje" na „Sprzedaż i sezony" (zadanie 045).
        'manual_reservation_confirmation_required',
        'manual_reservation_hold_hours',
        'public_availability_enabled',
        // Sprzedaż dzienna — dniówki i wejściówki (zadanie 082, etap 8). Przedrostki `day_sale_` / `day_ticket_` /
        // `day_pass_`, bo gołe `day_*` znaczą DOBĘ (R295); liczy je warstwa oferty dnia (zadanie 084).
        'day_ticket_sale_enabled',
        'day_pass_sale_enabled',
        'day_sale_start_time',
        'day_sale_end_time',
        'day_sale_horizon_hours',
        'day_sale_cutoff_time',
        'day_ticket_selected_positions_only',
        'day_ticket_reservation_fee',
        // Stawki dzienne za osobę (zadanie 083): dniówka i wejściówka × łowiący i osoba towarzysząca. Czyta je `DayRates`.
        'day_ticket_angler_price',
        'day_ticket_companion_price',
        'day_pass_angler_price',
        'day_pass_companion_price',
    ];

    /** Domyślne okno potwierdzenia rezerwacji ręcznej, w godzinach (zadanie 045). */
    public const DEFAULT_HOLD_HOURS = 48;

    /** Najdłuższe okno potwierdzenia — 30 dni. */
    public const MAX_HOLD_HOURS = 720;

    protected $casts = [
        'sale_mode' => SaleMode::class,
        // Zbiór dni ISO-8601 rozpoczęcia dób składających się na weekend sprzedawany
        // w całości. Kolumna JSON, nie tabela — uzasadnienie w migracji (zadanie 017).
        'weekend_days' => 'array',
        // Progi zwrotu `{days, percent}` — kolumna JSON wzorem `weekend_days` (zadanie 021).
        // Pusta = „polityka nieustawiona"; czyta je `RefundPolicy`.
        'refund_policy' => 'array',
        // Progi zwrotu dnia — ten sam kształt; brak progów = bez zwrotu, nie „nieustawiona" (086-R7).
        'day_sale_refund_policy' => 'array',
        // ⚠️ Trzy flagi z trzecim stanem: `null` = „nie podano", nie „nie" (zadanie 021).
        // Formularz dostaje je jako 1/0 — `EditFishery::mutateFormDataBeforeFill()`.
        'fishing_license_required' => 'boolean',
        'no_kill' => 'boolean',
        'campfires_banned' => 'boolean',
        'requires_card_number' => 'boolean',
        'requires_photo' => 'boolean',
        'rods_included' => 'integer',
        'published_at' => 'datetime',
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'manual_reservation_confirmation_required' => 'boolean',
        'manual_reservation_hold_hours' => 'integer',
        'public_availability_enabled' => 'boolean',
        'reservation_fee' => 'decimal:2',
        'holder_price_mode' => HolderPriceMode::class,
        'holder_discount' => 'decimal:2',
        'day_ticket_sale_enabled' => 'boolean',
        'day_pass_sale_enabled' => 'boolean',
        'day_sale_horizon_hours' => 'integer',
        'day_ticket_selected_positions_only' => 'boolean',
        'day_ticket_reservation_fee' => 'decimal:2',
        'day_ticket_angler_price' => 'decimal:2',
        'day_ticket_companion_price' => 'decimal:2',
        'day_pass_angler_price' => 'decimal:2',
        'day_pass_companion_price' => 'decimal:2',
    ];

    /**
     * ⚠️ Slug powstaje RAZ, przy utworzeniu — zmiana nazwy go nie rusza (`PortalSlugs`).
     * Działa dla każdej ścieżki tworzenia: kreatora, panelu admina, fabryk i konsoli.
     */
    protected static function booted(): void
    {
        // ⚠️ Wymaganie numeru karty wymusza „Karta wędkarska: wymagana" (zadanie 072, R31/R96) — w modelu, nie tylko
        // zablokowanym polem formularza, bo pole zablokowane nie przychodzi z formularza. Wyłączenie niczego nie cofa.
        static::saving(function (Fishery $fishery): void {
            if ($fishery->requires_card_number) {
                $fishery->fishing_license_required = true;
            }
        });

        static::creating(function (Fishery $fishery): void {
            if (blank($fishery->slug)) {
                $fishery->slug = PortalSlugs::forFishery((string) $fishery->name);
            }
        });

        // ⚠️ Organizacja łowiska = organizacja jego firmy (zadania 054, 056). Wartość czytana z bazy
        // po `company_id`, więc `organization_id` przysłany z formularza nie ma wpływu na wynik.
        // Łowisko bez firmy (`set null` po jej usunięciu) zachowuje dotychczasową organizację.
        static::saving(function (Fishery $fishery): void {
            if ($fishery->company_id === null
                || ($fishery->exists && ! $fishery->isDirty(['company_id', 'organization_id']))) {
                return;
            }

            $organizationId = Company::query()->whereKey($fishery->company_id)->value('organization_id');

            if ($organizationId !== null) {
                $fishery->organization_id = $organizationId;
            }
        });

        // ⚠️ Łowisko, które zmieniło organizację, wypada z zakresu pozwoleń poprzedniej
        // (konfiguracja-lowiska.md §11) — zakres pozwolenia nie wychodzi poza jego organizację.
        static::updated(function (Fishery $fishery): void {
            if ($fishery->wasChanged('organization_id')) {
                LongTermPermitScope::detachFromForeignPermits($fishery);
                // Wędkarze łowiska przechodzą do osób nowej organizacji (zadanie 063, ADR-034).
                OrganizationAnglers::moveFishery($fishery);
            }
        });
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    /**
     * Czy portal pokazuje zajętość stanowisk — przełącznik „Pokazuj zajęte doby w portalu" (zadania 045/046). Jedyny
     * dom tego warunku dla kalendarza i konfiguratora; ⚠️ NIE jest warunkiem sprzedaży online (`OnlineSale`).
     */
    public function showsOccupancyInPortal(): bool
    {
        return (bool) $this->public_availability_enabled;
    }

    /**
     * Domyślne lustro wartości z bazy, żeby świeżo utworzony model miał tryb
     * sprzedaży także PRZED odświeżeniem z bazy — `create()` nie czyta z powrotem
     * kolumn wypełnionych domyślną wartością po stronie MySQL-a.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'sale_mode' => 'daily_period',
        'timezone' => self::DEFAULT_TIMEZONE,
        'manual_reservation_confirmation_required' => false,
        'public_availability_enabled' => false,
        'day_ticket_sale_enabled' => false,
        'day_pass_sale_enabled' => false,
        'day_ticket_selected_positions_only' => false,
    ];

    /**
     * Strefa łowiska, gdy kolumna jest pusta — JEDYNY literał strefy domyślnej w `app/`
     * (zadanie 024). Migracja kolumny trzyma własny, historyczny literał.
     */
    public const DEFAULT_TIMEZONE = 'Europe/Warsaw';

    /** Minimalna długość nazwy łowiska — z nazwy powstaje krótki adres (ADR-021, zadanie 031). */
    public const MIN_NAME_LENGTH = 3;

    /**
     * Strefa, w której biegną WSZYSTKIE wyliczenia sprzedaży tego łowiska (`dostepnosc.md` §1).
     *
     * ⚠️ Jedyne miejsce z fallbackiem strefy — drugi `?: 'Europe/Warsaw'` w klasie to defekt.
     * Nie akcesor `timezone`: to nazwa kolumny, a akcesor zmieniłby odczyt atrybutu także
     * w formularzu „Sprzedaż i sezony".
     */
    public function timezoneName(): string
    {
        return filled($this->timezone) ? (string) $this->timezone : self::DEFAULT_TIMEZONE;
    }

    /** Opłata rezerwacyjna za dobę w groszach — 0, gdy łowisko jej nie pobiera (zadanie 060). */
    public function reservationFeeInCents(): int
    {
        return (int) round(((float) $this->reservation_fee) * 100);
    }

    /** Wariant ceny posiadacza — rekord sprzed migracji albo bez wartości liczy się jak „pełna". */
    public function holderPriceMode(): HolderPriceMode
    {
        return $this->holder_price_mode ?? HolderPriceMode::Full;
    }

    /**
     * Czy przełącznik „jako posiadacz" w kalendarzu podglądowym ma cokolwiek do pokazania: cena posiadacza inna niż
     * „pełna" (R8 zadania 060). Drugi warunek — stanowiska z wymogiem pozwolenia — sprawdza `SaleCalendar`.
     */
    public function hasHolderPrice(): bool
    {
        return $this->holderPriceMode() !== HolderPriceMode::Full;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly($this->fillable);
    }

    /**
     * Zdjęcia łowiska w medialibrary (zadanie 036, ADR-023): galeria z kolejnością (pierwsze = okładka)
     * i jedna mapa. Rozmiary i adresy zna wyłącznie `FisheryImages`.
     */
    public function registerMediaCollections(): void
    {
        // Oryginał na dysku prywatnym, warianty na publicznym (ADR-023, aktualizacja z 01.10.2026). Jawnie na
        // kolekcji, bo plugin Filamenta bierze dysk z kolekcji przed `filament.default_filesystem_disk`.
        $this->addMediaCollection(FisheryImages::GALLERY)
            ->useDisk(FisheryImages::originalsDisk())
            ->storeConversionsOnDisk(FisheryImages::variantsDisk())
            ->acceptsMimeTypes(FisheryImages::ACCEPTED_MIME_TYPES);

        $this->addMediaCollection(FisheryImages::MAP)
            ->useDisk(FisheryImages::originalsDisk())
            ->storeConversionsOnDisk(FisheryImages::variantsDisk())
            ->singleFile()
            ->acceptsMimeTypes(FisheryImages::ACCEPTED_MIME_TYPES);
    }

    /**
     * Warianty WebP generowane przy zapisie, w żądaniu (`nonQueued()` — kolejka na Cloud Run to `sync`, ADR-004).
     *
     * ⚠️ Tylko rozmiary, które nie powiększają zdjęcia (`FisheryImages::sizesFor()`); `Fit::Max` i tak nie
     * powiększa, ale wariant „większy” byłby kopią mniejszego.
     */
    public function registerMediaConversions(?Media $media = null): void
    {
        foreach (FisheryImages::sizesFor($media) as $size) {
            // Najpierw ustawienia konwersji, na końcu operacje na obrazie — te zwracają typ sterownika obrazu.
            $this->addMediaConversion(FisheryImages::conversionName($size))
                ->performOnCollections(FisheryImages::GALLERY, FisheryImages::MAP)
                ->nonQueued()
                ->format('webp')
                ->fit(Fit::Max, $size, $size);
        }
    }

    /**
     * Właściciel łowiska (ADR-030) — zawsze organizacja jego firmy (hak `saving` wyżej).
     *
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return BelongsTo<State, $this>
     */
    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    /**
     * @return BelongsToMany<Convenience, $this>
     */
    public function conveniences(): BelongsToMany
    {
        return $this->belongsToMany(Convenience::class);
    }

    /**
     * @return BelongsToMany<FisheryType, $this>
     */
    public function fisheryTypes(): BelongsToMany
    {
        return $this->belongsToMany(FisheryType::class);
    }

    /**
     * @return BelongsToMany<FishingMethod, $this>
     */
    public function fishingMethods(): BelongsToMany
    {
        return $this->belongsToMany(FishingMethod::class);
    }

    /**
     * @return BelongsToMany<Fish, $this>
     */
    public function fish(): BelongsToMany
    {
        return $this->belongsToMany(Fish::class);
    }

    /**
     * @return BelongsTo<Fish, $this>
     */
    public function dominantFish(): BelongsTo
    {
        return $this->belongsTo(Fish::class);
    }

    /**
     * Łowiska widoczne w portalu wędkarza.
     */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->whereNotNull('published_at');
    }

    #[Scope]
    protected function forCurrentUser(Builder $query): void
    {
        // ⚠️ Fail-CLOSED. Wcześniej brak zalogowanego użytkownika oznaczał, że scope
        // nie dokłada NICZEGO — czyli prymityw, który cała reszta kodu traktuje jak
        // bramkę, przy gościu przepuszczał wszystko. Trasy paneli są za `Authenticate`,
        // więc dziś nieosiągalne, ale to nie jest powód, żeby zostawiać fail-open.
        if (! auth()->check()) {
            $query->whereRaw('0 = 1');

            return;
        }

        // Zbiór organizacji konta — jeden dom tej odpowiedzi to `User::organizationIds()` (zadanie 056).
        $user = auth()->user();
        $query->whereIn('organization_id', $user instanceof User ? $user->organizationIds() : []);
    }

    /**
     * @return BelongsTo<Currency, $this>
     */
    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    /**
     * Pozwolenia długookresowe obejmujące łowisko — przez zakres (zadanie 057, ADR-031).
     *
     * @return BelongsToMany<LongTermPermit, $this>
     */
    public function longTermPermits(): BelongsToMany
    {
        return $this->belongsToMany(LongTermPermit::class);
    }

    /**
     * @return HasMany<AdditionalService, $this>
     */
    public function additionalServices(): HasMany
    {
        return $this->hasMany(AdditionalService::class);
    }

    /**
     * @return HasMany<Position, $this>
     */
    public function positions(): HasMany
    {
        return $this->hasMany(Position::class);
    }

    /**
     * Wersje dokumentów łowiska — regulaminu i polityki prywatności (zadanie 021, ADR-017).
     *
     * @return HasMany<Document, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /**
     * @return HasMany<SalePeriod, $this>
     */
    public function salePeriods(): HasMany
    {
        return $this->hasMany(SalePeriod::class);
    }

    /**
     * @return HasMany<PositionGroup, $this>
     */
    public function positionGroups(): HasMany
    {
        return $this->hasMany(PositionGroup::class);
    }

    /**
     * @return HasMany<AvailabilityBlock, $this>
     */
    public function availabilityBlocks(): HasMany
    {
        return $this->hasMany(AvailabilityBlock::class);
    }

    /**
     * Święta sprzedawane wyłącznie w całości (zadanie 017).
     *
     * @return HasMany<WholeTermPeriod, $this>
     */
    public function wholeTermPeriods(): HasMany
    {
        return $this->hasMany(WholeTermPeriod::class);
    }

    /**
     * Cennik łowiska — jedna lista, dwa rodzaje reguł (zadanie 018, ADR-014).
     *
     * @return HasMany<PriceRule, $this>
     */
    public function priceRules(): HasMany
    {
        return $this->hasMany(PriceRule::class);
    }

    /**
     * Stawki — podzbiór cennika renderowany osobnym repeaterem.
     *
     * ⚠️ Relacja zawężona po `kind`, bo panel prowadzi dwie listy: operator myśli o stawkach
     * i dopłatach osobno. Eloquent NIE wypełnia wartości z `where()` przy tworzeniu przez
     * relację, więc `kind` ustawia się jawnie w hooku repeatera — inaczej nowy wiersz
     * zapisałby się bez rodzaju i zniknął z obu list.
     *
     * @return HasMany<PriceRule, $this>
     */
    public function rateRules(): HasMany
    {
        return $this->hasMany(PriceRule::class)->where('kind', PriceRuleKind::Rate->value);
    }

    /**
     * @return HasMany<PriceRule, $this>
     */
    public function surchargeRules(): HasMany
    {
        return $this->hasMany(PriceRule::class)->where('kind', PriceRuleKind::Surcharge->value);
    }

    /**
     * Rezerwacje łowiska (zadanie 039) — zapis wyłącznie przez `ReservationBooking`.
     *
     * @return HasMany<Reservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /**
     * Wędkarze łowiska — relacje, przez które łowisko widzi wędkarza (ADR-024).
     *
     * @return HasMany<FisheryAngler, $this>
     */
    public function anglers(): HasMany
    {
        return $this->hasMany(FisheryAngler::class);
    }

    /**
     * Pozwolenia wędkarzy sprzedane w tym łowisku (zadanie 062).
     *
     * @return HasMany<PermitPurchase, $this>
     */
    public function permitPurchases(): HasMany
    {
        return $this->hasMany(PermitPurchase::class);
    }
}
