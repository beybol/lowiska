<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Enums\OrderStatus;
use App\Services\Orders\OrderNumber;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Zamówienie wędkarza w zakupie online (zadanie 074, ADR-036): jedno łowisko sprzedaży, jedno konto, pozycje
 * (najwyżej jedna rezerwacja i pozwolenia) opłacane i realizowane razem — „wszystko albo nic".
 *
 * ⚠️ **Zapis wyłącznie przez usługi z `App\Services\Orders`** (`OrderPlacement`, `OrderLifecycle`, `OrderFulfilment`) —
 * zamówienie powstaje razem z blokadą zasobów, a każda zmiana stanu zwalnia albo przejmuje blokadę w tej samej
 * transakcji. Zapis z pominięciem usług zostawiłby blokadę bez zamówienia albo zamówienie bez blokady.
 *
 * ⚠️ Zamówienie wskazuje KONTO (`user_id`), nie relację wędkarza z łowiskiem — relacja, rezerwacja i pozwolenie
 * powstają dopiero przy realizacji, więc do opłacenia łowisko nie widzi wędkarza (R52, R57).
 *
 * Dziennik zmian: osobny kanał `orders`, wyłączony z czyszczenia (R122, `dziennik-zmian.md`).
 */
class Order extends Model
{
    use LogsActivity;

    /** Kanał dziennika zmian zamówień — wyłączony z czyszczenia (`CleanActivityLogKeepingRetained`). */
    public const LOG_NAME = 'orders';

    protected $fillable = [
        'number',
        'fishery_id',
        'user_id',
        'fishery_angler_id',
        'status',
        'currency',
        'total_cents',
        'hold_expires_at',
        'hold_extended_at',
        'documents',
        'paid_at',
        'expired_at',
        'abandoned_at',
        'failed_at',
        'failure_reason',
    ];

    protected $casts = [
        'status' => OrderStatus::class,
        'total_cents' => 'integer',
        'documents' => 'array',
        'hold_expires_at' => UtcDateTime::class,
        'hold_extended_at' => UtcDateTime::class,
        'paid_at' => UtcDateTime::class,
        'expired_at' => UtcDateTime::class,
        'abandoned_at' => UtcDateTime::class,
        'failed_at' => UtcDateTime::class,
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName(self::LOG_NAME)->logOnly($this->fillable)->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Fishery, $this>
     */
    public function fishery(): BelongsTo
    {
        return $this->belongsTo(Fishery::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Relacja wędkarza z łowiskiem sprzedaży — ustawiana przy realizacji (ADR-036).
     *
     * @return BelongsTo<FisheryAngler, $this>
     */
    public function angler(): BelongsTo
    {
        return $this->belongsTo(FisheryAngler::class, 'fishery_angler_id');
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    /**
     * Zamówienia, które TRZYMAJĄ zasoby w chwili `$now`: oczekujące, z terminem blokady w przyszłości (R114).
     *
     * @param  Builder<Order>  $query
     */
    #[Scope]
    protected function holding(Builder $query, ?CarbonInterface $now = null): void
    {
        $query->where($this->qualifyColumn('status'), OrderStatus::AwaitingPayment->value)
            ->where($this->qualifyColumn('hold_expires_at'), '>', CarbonImmutable::instance($now ?? now())->utc()->format('Y-m-d H:i:s'));
    }

    /**
     * Zamówienia oczekujące po terminie blokady — do wygaszenia przez `reservations:expire`.
     *
     * @param  Builder<Order>  $query
     */
    #[Scope]
    protected function overdue(Builder $query, ?CarbonInterface $now = null): void
    {
        $query->where($this->qualifyColumn('status'), OrderStatus::AwaitingPayment->value)
            ->where($this->qualifyColumn('hold_expires_at'), '<=', CarbonImmutable::instance($now ?? now())->utc()->format('Y-m-d H:i:s'));
    }

    /** Czy zamówienie trzyma zasoby w chwili `$now` — ta sama reguła co zakres `holding()`. */
    public function isHolding(?CarbonInterface $now = null): bool
    {
        return $this->status === OrderStatus::AwaitingPayment
            && $this->hold_expires_at > CarbonImmutable::instance($now ?? now());
    }

    /** Numer w adresie: `2027-K7Q2XM` (073 R103). */
    public function routeNumber(): string
    {
        return OrderNumber::toRoute($this->number);
    }

    /** Zamówienie po numerze z adresu; nieznany albo źle zbudowany numer → `null`. */
    public static function findByRouteNumber(string $routeNumber): ?self
    {
        $number = OrderNumber::fromRoute($routeNumber);

        return $number === null ? null : self::query()->where('number', $number)->first();
    }

    /** Moment w strefie łowiska — prezentacja; w bazie UTC (073 R107). */
    public function local(?CarbonImmutable $moment): ?CarbonImmutable
    {
        return $moment?->setTimezone($this->fishery?->timezoneName() ?? Fishery::DEFAULT_TIMEZONE);
    }
}
