<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Enums\CancellationReason;
use App\Enums\ConfirmationSource;
use App\Enums\PaymentStatus;
use App\Enums\PermitPurchaseStatus;
use App\Enums\PermitSaleProblem;
use App\Enums\ReservationSource;
use App\Services\AmountFormatter;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Pozwolenie wędkarza — zakup rodzaju pozwolenia (zadanie 062, ADR-033 opcja A).
 *
 * ⚠️ Posiadacz to relacja wędkarza z ŁOWISKIEM SPRZEDAŻY (`fishery_angler_id`, ADR-024), nigdy `users`.
 * Pozwolenie dla dziecka wskazuje opiekuna (relację) i imię i nazwisko dziecka (`child_name`).
 *
 * ⚠️ Nazwa, sezon, cena, flaga „dla dziecka" i zakres łowisk (`coveredFisheries`) są ZAMROŻONE w chwili wpisu —
 * zmiana rodzaju po wpisie ich nie zmienia. Czytaj je z zakupu, nie z `permit`.
 *
 * ⚠️ Zapis WYŁĄCZNIE przez `App\Services\Permits\PermitSale` — reguły limitu, „jednego na osobę" i numeracji
 * żyją tam, pod blokadą wiersza rodzaju (`docs/conventions/pozwolenia-wedkarzy.md`). Token zarządzania nie jest
 * wypełnialny i nie trafia do dziennika zmian.
 */
class PermitPurchase extends Model
{
    use LogsActivity;

    /** Kanał dziennika wspólny z rezerwacjami — ta sama retencja (`dziennik-zmian.md`). */
    public const LOG_NAME = Reservation::LOG_NAME;

    protected $fillable = [
        'organization_id',
        'fishery_id',
        'long_term_permit_id',
        'fishery_angler_id',
        'child_name',
        'child_name_normalized',
        // Kopia zamrożona danych dodatkowych posiadacza (zadanie 072, ADR-033) — poprawka numeru w dzienniku (R98).
        'holder_card_number',
        'holder_photo_path',
        'permit_name',
        'valid_from',
        'valid_to',
        'is_for_child',
        'currency',
        'price_cents',
        'agreed_price_cents',
        'agreed_price_reason',
        'number',
        'number_year',
        'number_sequence',
        'status',
        // Płatność pozwolenia (zadanie 087) — osobny wymiar, ten sam słownik co rezerwacje; zapis wyłącznie przez `PermitSale`.
        'payment_status',
        'source',
        'created_by',
        'confirmed_at',
        'confirmation_source',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
        'cancel_message',
        'needs_contact_at',
        'contacted_at',
    ];

    protected $hidden = [
        'manage_token_hash',
    ];

    protected $casts = [
        'status' => PermitPurchaseStatus::class,
        'payment_status' => PaymentStatus::class,
        'source' => ReservationSource::class,
        'confirmation_source' => ConfirmationSource::class,
        'cancel_reason' => CancellationReason::class,
        'valid_from' => 'date',
        'valid_to' => 'date',
        'is_for_child' => 'boolean',
        'price_cents' => 'integer',
        'agreed_price_cents' => 'integer',
        'number_year' => 'integer',
        'number_sequence' => 'integer',
        'confirmed_at' => UtcDateTime::class,
        'cancelled_at' => UtcDateTime::class,
        'needs_contact_at' => UtcDateTime::class,
        'contacted_at' => UtcDateTime::class,
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName(self::LOG_NAME)->logOnly($this->fillable)->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * Jedyne miejsce normalizacji imienia i nazwiska dziecka — klucz reguły „jedno na osobę" (ADR-033).
     */
    public static function normalizeChildName(?string $name): ?string
    {
        $name = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $name)));

        return $name === '' ? null : $name;
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * Łowisko sprzedaży.
     *
     * @return BelongsTo<Fishery, $this>
     */
    public function fishery(): BelongsTo
    {
        return $this->belongsTo(Fishery::class);
    }

    /**
     * Rodzaj pozwolenia — także usunięty miękko: zakup zostaje w historii.
     *
     * @return BelongsTo<LongTermPermit, $this>
     */
    public function permit(): BelongsTo
    {
        return $this->belongsTo(LongTermPermit::class, 'long_term_permit_id')->withTrashed();
    }

    /**
     * Posiadacz (albo opiekun przy pozwoleniu dla dziecka) — relacja z łowiskiem sprzedaży.
     *
     * @return BelongsTo<FisheryAngler, $this>
     */
    public function angler(): BelongsTo
    {
        return $this->belongsTo(FisheryAngler::class, 'fishery_angler_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Pozycja zamówienia, z której pozwolenie powstało (zakup online, zadanie 074 R120) — `null` przy wpisie operatora.
     *
     * @return HasOne<OrderItem, $this>
     */
    public function orderItem(): HasOne
    {
        return $this->hasOne(OrderItem::class);
    }

    /**
     * Zamrożony zakres łowisk.
     *
     * @return BelongsToMany<Fishery, $this>
     */
    public function coveredFisheries(): BelongsToMany
    {
        return $this->belongsToMany(Fishery::class, 'permit_purchase_fishery');
    }

    /**
     * Rezerwacje zapisane na tym pozwoleniu (zadanie 064) — po nich liczą się limity rodzaju.
     *
     * @return HasMany<Reservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /**
     * Oczekujące i potwierdzone rezerwacje na tym pozwoleniu, od najwcześniejszej — dla `reservationsNotice()`.
     * Lista wierszy wczytuje je z góry (`with('activeReservations')`), bez N+1.
     *
     * @return HasMany<Reservation, $this>
     */
    public function activeReservations(): HasMany
    {
        return $this->hasMany(Reservation::class)->active()->with(['position', 'fishery'])->orderBy('starts_at');
    }

    /**
     * Ostrzeżenie przy anulacji, zwrocie i na liście „Do kontaktu" (zadanie 064, R3): rezerwacje oczekujące
     * i potwierdzone zapisane na tym pozwoleniu. Zostają z zamrożonymi warunkami — operator decyduje o nich sam.
     * `null` = takich rezerwacji nie ma.
     */
    public function reservationsNotice(): ?string
    {
        $reservations = $this->activeReservations;

        if ($reservations->isEmpty()) {
            return null;
        }

        return __('Reservations on this permit keep their terms: :list.', [
            'list' => $reservations->map(fn (Reservation $reservation): string => ($reservation->position->name ?? '#'.$reservation->getKey()).' '.$reservation->stayLabel())->implode('; '),
        ]);
    }

    /**
     * Pozwolenia „wpłacone” — opłacone albo płatne na miejscu (zadanie 087, R80). Uprawnienia daje wyłącznie pozwolenie
     * aktywne i wpłacone (`PermitEntitlements`); limit sprzedaży i „jedno na osobę” płatności NIE patrzą.
     */
    #[Scope]
    protected function settled(Builder $query): void
    {
        $query->whereIn($this->qualifyColumn('payment_status'), PaymentStatus::settledValues());
    }

    /** Pozwolenia zajmujące miejsce w limicie: oczekujące i aktywne. */
    #[Scope]
    protected function live(Builder $query): void
    {
        $query->whereIn($this->qualifyColumn('status'), PermitPurchaseStatus::liveValues());
    }

    /**
     * Pozwolenia OSOBY wędkarza w organizacji (ADR-034) — kupione przez dowolną jej relację, także dla dzieci,
     * których jest opiekunem. Jedna definicja „osoby" dla sprzedaży, statusu posiadacza i rezerwacji.
     */
    #[Scope]
    protected function ofPerson(Builder $query, ?int $personId): void
    {
        $query->whereHas('angler', fn (Builder $anglers) => $anglers->where('organization_angler_id', $personId));
    }

    /** Pozwolenia, których ZAMROŻONY zakres obejmuje łowisko (ADR-031, ADR-033). */
    #[Scope]
    protected function coveringFishery(Builder $query, int $fisheryId): void
    {
        $query->whereHas('coveredFisheries', fn (Builder $fisheries) => $fisheries->whereKey($fisheryId));
    }

    /** Pozwolenia z sezonem nakładającym się na dni `$from`–`$to` (włącznie). */
    #[Scope]
    protected function overlapping(Builder $query, CarbonInterface|string $from, CarbonInterface|string $to): void
    {
        $query->whereDate($this->qualifyColumn('valid_from'), '<=', $to)
            ->whereDate($this->qualifyColumn('valid_to'), '>=', $from);
    }

    /** Lista „Do kontaktu" — wspólna z rezerwacjami (062, R5). */
    #[Scope]
    protected function toContact(Builder $query): void
    {
        $query->whereNotNull($this->qualifyColumn('needs_contact_at'))->whereNull($this->qualifyColumn('contacted_at'));
    }

    public function isLive(): bool
    {
        return $this->status->isLive();
    }

    /** Pozwolenie z zakupu online (zadanie 077) — anulacji i zwrotu w wersji demonstracyjnej nie ma (078 R72). */
    public function isOnlinePurchase(): bool
    {
        return $this->source === ReservationSource::Online;
    }

    /** Wpłacone — opłacone albo płatne na miejscu (087, R80, R84). */
    public function isSettled(): bool
    {
        return $this->payment_status->isSettled();
    }

    /**
     * Pozwolenie aktywne, ale niewpłacone — istnieje, a uprawnień nie daje do czasu opłacenia w łowisku (087, R77).
     */
    public function awaitsPayment(): bool
    {
        return $this->status === PermitPurchaseStatus::Active && ! $this->isSettled();
    }

    /**
     * Dlaczego łowisko nie może ręcznie ustawić płatności `$status` — `null`, gdy może. Jedna reguła dla
     * `PermitSale::setPaymentStatus()` i widoczności akcji (wzór `Reservation::manualPaymentProblem()`): pozwolenie
     * z zakupu online opłaciło zamówienie, pozwolenie nieżywe ma płatność rozliczoną anulacją, a „do zwrotu” ustawia
     * wyłącznie anulacja.
     */
    public function manualPaymentProblem(PaymentStatus $status): ?PermitSaleProblem
    {
        return match (true) {
            $this->isOnlinePurchase() => PermitSaleProblem::PaidOnline,
            ! $this->isLive(), $status === PaymentStatus::Refund => PermitSaleProblem::NotLive,
            default => null,
        };
    }

    public function needsContact(): bool
    {
        return $this->needs_contact_at !== null && $this->contacted_at === null;
    }

    /**
     * Anulacja, zwrot i rezygnacja wędkarza — wyłącznie przed dniem rozpoczęcia ważności, w strefie łowiska
     * sprzedaży (062). Dzień `valid_from` już się nie kwalifikuje.
     */
    public function beforeValidity(?CarbonImmutable $now = null): bool
    {
        $today = CarbonImmutable::instance($now ?? now())
            ->setTimezone($this->fishery?->timezoneName() ?? Fishery::DEFAULT_TIMEZONE)
            ->toDateString();

        return $today < $this->valid_from->toDateString();
    }

    /**
     * Czy wędkarz może zrezygnować z pozwolenia — `null` = może; inaczej powód odmowy. JEDYNY dom tej reguły dla obu
     * wejść (konto i link z maila, zadanie 068, R84/R85): pozwolenie żywe, przed dniem rozpoczęcia ważności, nie
     * opłacone online i bez oczekujących ani potwierdzonych rezerwacji zapisanych na nim. `PermitSale::resignByAngler()`
     * pyta o nią ponownie na zablokowanym wierszu. Anulacja przez operatora tej blokady nie ma (§5 konwencji).
     */
    public function anglerResignProblem(?CarbonImmutable $now = null): ?PermitSaleProblem
    {
        return match (true) {
            ! $this->isLive() => PermitSaleProblem::NotLive,
            ! $this->beforeValidity($now) => PermitSaleProblem::ValidityStarted,
            $this->source === ReservationSource::Online => PermitSaleProblem::PaidOnline,
            $this->reservations()->active()->exists() => PermitSaleProblem::HasReservations,
            default => null,
        };
    }

    /** Kto jest posiadaczem — dziecko albo wędkarz (dane efektywne relacji). */
    public function holderName(): ?string
    {
        return $this->is_for_child ? $this->child_name : $this->angler?->effectiveContact()['name'];
    }

    public function seasonLabel(): string
    {
        return $this->valid_from->format('d.m.Y').' – '.$this->valid_to->format('d.m.Y');
    }

    /** Kwota do zapłaty: cena uzgodniona, a bez niej zamrożona cena rodzaju. */
    public function totalCents(): ?int
    {
        return $this->agreed_price_cents ?? $this->price_cents;
    }

    public function totalLabel(): string
    {
        $cents = $this->totalCents();

        return $cents === null ? '—' : AmountFormatter::cents($cents, $this->currency);
    }
}
