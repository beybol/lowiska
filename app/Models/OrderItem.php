<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Enums\OrderItemKind;
use App\Enums\ReservationKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Pozycja zamówienia (zadanie 074, ADR-036) — rezerwacja albo pozwolenie, z ZAMROŻONĄ migawką warunków z chwili
 * zamówienia (`snapshot`) i kwotą w groszach. Realizacja po płatności czyta wyłącznie migawkę: nie wycenia ponownie
 * i nie sprawdza ponownie reguł sprzedaży ani limitów (R1).
 *
 * - pozycja rezerwacji trzyma sloty stanowiska i egzemplarze usług (`slots()`, `serviceItems()`), a kolumny
 *   `position_id`, `first_night_on`, `nights`, `starts_at`, `ends_at` powtarzają przedział pobytu dla kalendarza;
 * - pozycja pozwolenia trzyma miejsce w limicie sprzedaży rodzaju (`long_term_permit_id`) — bez osobnych wierszy,
 *   liczy ją `PermitSalesCount`.
 *
 * Po realizacji pozycja wskazuje wynik: `reservation_id` albo `permit_purchase_id` (R120).
 *
 * ⚠️ Zapis wyłącznie przez usługi z `App\Services\Orders`.
 */
class OrderItem extends Model
{
    use LogsActivity;

    /**
     * Wersja kształtu `snapshot` — zmiana kształtu podnosi wersję (jak `ReservationTerms::SCHEMA_VERSION`).
     * 2 — pozycja dnia (zadanie 086): klucz `day` (typ i data) i `terms.day`; pobyt i pozwolenie bez zmian.
     */
    public const SNAPSHOT_VERSION = 2;

    protected $fillable = [
        'order_id',
        'kind',
        'position_id',
        'first_night_on',
        'nights',
        'starts_at',
        'ends_at',
        'long_term_permit_id',
        'child_name',
        'amount_cents',
        'snapshot',
        'reservation_id',
        'permit_purchase_id',
    ];

    protected $casts = [
        'kind' => OrderItemKind::class,
        'first_night_on' => 'immutable_date',
        'nights' => 'integer',
        'starts_at' => UtcDateTime::class,
        'ends_at' => UtcDateTime::class,
        'amount_cents' => 'integer',
        'snapshot' => 'array',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName(Order::LOG_NAME)->logOnly($this->fillable)->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<Position, $this>
     */
    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class)->withTrashed();
    }

    /**
     * @return BelongsTo<LongTermPermit, $this>
     */
    public function permit(): BelongsTo
    {
        return $this->belongsTo(LongTermPermit::class, 'long_term_permit_id');
    }

    /**
     * @return BelongsTo<Reservation, $this>
     */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /**
     * @return BelongsTo<PermitPurchase, $this>
     */
    public function permitPurchase(): BelongsTo
    {
        return $this->belongsTo(PermitPurchase::class);
    }

    /**
     * Sloty stanowiska trzymane przez pozycję na czas płatności (ADR-036) — pisze je wyłącznie `StayHold`.
     *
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

    /** Zrealizowana — wskazuje rezerwację albo pozwolenie, które z niej powstało. */
    public function isFulfilled(): bool
    {
        return $this->reservation_id !== null || $this->permit_purchase_id !== null;
    }

    /** Typ dnia pozycji rezerwacji — dniówka albo wejściówka (zadanie 086); `null` dla pobytu i pozwolenia. */
    public function dayKind(): ?ReservationKind
    {
        return ReservationKind::tryFrom((string) ($this->snapshot['day']['kind'] ?? ''));
    }

    public function isDay(): bool
    {
        return $this->dayKind() !== null;
    }

    /** Krótki opis pozycji dla list i dziennika: nazwa stanowiska albo rodzaju pozwolenia z migawki. */
    public function title(): string
    {
        $snapshot = $this->snapshot ?? [];

        return (string) ($this->kind === OrderItemKind::Reservation
            // Wejściówka nie ma stanowiska — nazwą pozycji jest typ (zadanie 086).
            ? ($snapshot['terms']['position_snapshot']['name'] ?? $this->dayKind()?->label() ?? $this->kind->label())
            : ($snapshot['permit_name'] ?? $this->kind->label()));
    }
}
