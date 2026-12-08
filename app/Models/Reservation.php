<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Enums\BookingProblem;
use App\Enums\CancellationReason;
use App\Enums\ConfirmationSource;
use App\Enums\PaymentStatus;
use App\Enums\ReservationKind;
use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Services\StayDescription;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Rezerwacja stanowiska (zadanie 039, ADR-024…026).
 *
 * ⚠️ **Zapis wyłącznie przez `ReservationBooking`** — ta sama klasa pisze sloty, warunki i pozycje
 * usług, pod blokadą wiersza stanowiska (ADR-025 pkt 4). Utworzenie rezerwacji z pominięciem
 * serwisu nie zajmie stanowiska i ominie sprawdzenie dostępności; pilnuje tego test.
 *
 * Zmiany trafiają do dziennika zmian w osobnym kanale `reservations`, który nie podlega czyszczeniu
 * (ADR-026 pkt 4, `dziennik-zmian.md`).
 */
class Reservation extends Model
{
    use HasFactory, LogsActivity;

    /** Kanał dziennika zmian rezerwacji — wyłączony z czyszczenia (`CleanActivityLogKeepingRetained`). */
    public const LOG_NAME = 'reservations';

    protected $fillable = [
        'fishery_id',
        'position_id',
        'fishery_angler_id',
        'kind',
        'permit_purchase_id',
        'status',
        'payment_status',
        'starts_at',
        'ends_at',
        'first_night_on',
        'nights',
        'confirm_by',
        'confirmed_at',
        'confirmation_source',
        'source',
        'created_by',
        'internal_note',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
        'cancel_message',
        'expired_at',
        'needs_contact_at',
        'contacted_at',
    ];

    protected $hidden = [
        'manage_token_hash',
    ];

    /**
     * Typ domyślny także w modelu przed zapisem — kolumna ma tę samą wartość domyślną (zadanie 084).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'kind' => 'stay',
    ];

    protected $casts = [
        'kind' => ReservationKind::class,
        'status' => ReservationStatus::class,
        'payment_status' => PaymentStatus::class,
        'confirmation_source' => ConfirmationSource::class,
        'source' => ReservationSource::class,
        'cancel_reason' => CancellationReason::class,
        'first_night_on' => 'immutable_date',
        'nights' => 'integer',
        'starts_at' => UtcDateTime::class,
        'ends_at' => UtcDateTime::class,
        'confirm_by' => UtcDateTime::class,
        'confirmed_at' => UtcDateTime::class,
        'cancelled_at' => UtcDateTime::class,
        'expired_at' => UtcDateTime::class,
        'needs_contact_at' => UtcDateTime::class,
        'contacted_at' => UtcDateTime::class,
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName(self::LOG_NAME)
            ->logOnly($this->fillable)
            // Bez pustych wpisów "updated" przy zapisie tokenu zarządzania (047, H3).
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Fishery, $this>
     */
    public function fishery(): BelongsTo
    {
        return $this->belongsTo(Fishery::class);
    }

    /**
     * Stanowisko rezerwacji — `null` przy wejściówce (zadanie 084, ADR-039: dzień bez stanowiska).
     *
     * @return BelongsTo<Position, $this>
     */
    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class)->withTrashed();
    }

    /**
     * @return BelongsTo<FisheryAngler, $this>
     */
    public function angler(): BelongsTo
    {
        return $this->belongsTo(FisheryAngler::class, 'fishery_angler_id');
    }

    /**
     * Pozwolenie długookresowe użyte w rezerwacji (zadanie 064) — `null` = rezerwacja bez pozwolenia. Limity
     * rodzaju liczą się po tym wskazaniu; nazwa i numer z chwili rezerwacji są w warunkach (`terms.permit`).
     *
     * @return BelongsTo<PermitPurchase, $this>
     */
    public function permitPurchase(): BelongsTo
    {
        return $this->belongsTo(PermitPurchase::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /**
     * @return HasMany<ReservationSlot, $this>
     */
    public function slots(): HasMany
    {
        return $this->hasMany(ReservationSlot::class);
    }

    /**
     * @return HasMany<ReservationServiceItem, $this>
     */
    public function serviceItems(): HasMany
    {
        return $this->hasMany(ReservationServiceItem::class);
    }

    /**
     * Pozycja zamówienia, z której rezerwacja powstała (zakup online, zadanie 074 R120) — `null` przy wpisie operatora.
     *
     * @return HasOne<OrderItem, $this>
     */
    public function orderItem(): HasOne
    {
        return $this->hasOne(OrderItem::class);
    }

    /**
     * @return HasOne<ReservationTerms, $this>
     */
    public function terms(): HasOne
    {
        return $this->hasOne(ReservationTerms::class);
    }

    /**
     * @param  Builder<Reservation>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereIn('status', array_map(fn (ReservationStatus $s): string => $s->value, ReservationStatus::active()));
    }

    public function isActive(): bool
    {
        return $this->status->isActive();
    }

    /** Rezerwacja z zakupu online wędkarza — jej status płatności ustawia płatność zamówienia (075 R64). */
    public function isOnlinePurchase(): bool
    {
        return $this->source === ReservationSource::Online;
    }

    /**
     * Dlaczego operator nie może ręcznie ustawić tego statusu płatności — `null`, gdy może. Jedna reguła dla
     * `ReservationBooking::setPaymentStatus()` i dla widoczności akcji w panelu.
     */
    public function manualPaymentProblem(PaymentStatus $status): ?BookingProblem
    {
        return match (true) {
            $this->isOnlinePurchase() => BookingProblem::PaidOnline,
            ! $this->isActive(), $status === PaymentStatus::Refund => BookingProblem::NotActive,
            default => null,
        };
    }

    /**
     * Dlaczego łowisko nie może anulować rezerwacji ani zmienić jej warunków (termin, stanowisko, obsada, usługi, cena) —
     * `null`, gdy może. Jedna reguła dla `ReservationBooking::cancel()` / `rebook()` i dla widoczności akcji w panelu:
     * rezerwacja opłacona online jest w wersji demonstracyjnej zablokowana, bo zmiana ruszyłaby zapłaconą kwotę
     * (078 R72, R73, R150). Uwagi i kontakt zmienia nadal `ReservationBooking::updateContact()`.
     */
    public function operatorChangeProblem(): ?BookingProblem
    {
        return match (true) {
            ! $this->isActive() => BookingProblem::NotActive,
            $this->isOnlinePurchase() => BookingProblem::OnlinePurchaseLocked,
            default => null,
        };
    }

    /** Pobyt już się rozpoczął, a jeszcze nie skończył — wyliczenie, nie stan (zadanie 039). */
    public function isInProgress(?CarbonInterface $now = null): bool
    {
        $now = CarbonImmutable::instance($now ?? now());

        return $this->isActive() && $this->starts_at <= $now && $this->ends_at > $now;
    }

    public function hasStarted(?CarbonInterface $now = null): bool
    {
        return $this->starts_at <= CarbonImmutable::instance($now ?? now());
    }

    /** Na liście „Do kontaktu": wędkarza trzeba powiadomić inną drogą, a nikt tego jeszcze nie odhaczył. */
    public function needsContact(): bool
    {
        return $this->needs_contact_at !== null && $this->contacted_at === null;
    }

    /**
     * @param  Builder<Reservation>  $query
     */
    #[Scope]
    protected function toContact(Builder $query): void
    {
        $query->whereNotNull('needs_contact_at')->whereNull('contacted_at');
    }

    /**
     * Niepotwierdzone, którym termin potwierdzenia mija w ciągu `$hours` godzin (albo już minął).
     *
     * @param  Builder<Reservation>  $query
     */
    #[Scope]
    protected function expiringWithin(Builder $query, int $hours = 24): void
    {
        $query->where('status', ReservationStatus::Pending->value)
            ->whereNotNull('confirm_by')
            ->where('confirm_by', '<=', CarbonImmutable::now('UTC')->addHours($hours)->format('Y-m-d H:i:s'));
    }

    /** Moment w strefie łowiska — prezentacja; w bazie UTC (`UtcDateTime`). */
    public function local(?CarbonImmutable $moment): ?CarbonImmutable
    {
        return $moment?->setTimezone($this->fishery?->timezoneName() ?? Fishery::DEFAULT_TIMEZONE);
    }

    /** Dniówka albo wejściówka — termin to dzień łowiska, nie doby (zadanie 084). */
    public function isDay(): bool
    {
        return $this->kind->isDay();
    }

    /**
     * „13.05.2026 15:00 → 15.05.2026 15:00 · 2 doby" — w strefie łowiska; dniówka i wejściówka — opis dnia
     * („pt 11.12.2026 od 5:00 do 22:00", `StayDescription`, zadanie 084).
     */
    public function stayLabel(): string
    {
        if ($this->isDay()) {
            return (string) StayDescription::ofReservation($this)?->line();
        }

        return sprintf(
            '%s → %s · %s',
            $this->local($this->starts_at)?->format('d.m.Y H:i'),
            $this->local($this->ends_at)?->format('d.m.Y H:i'),
            trans_choice(':count night|:count nights', $this->nights, ['count' => $this->nights]),
        );
    }
}
