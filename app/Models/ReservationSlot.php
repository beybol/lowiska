<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Enums\SlotType;
use App\Models\Concerns\OccupiesForReservationOrOrder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Okno czasu zajęte na stanowisku, `[starts_at, ends_at)` w UTC (ADR-025) — przez rezerwację ALBO przez pozycję
 * zamówienia na czas płatności (blokada z terminem `hold_expires_at`; ADR-036, `OccupiesForReservationOrOrder`).
 *
 * ⚠️ **Wiersze rezerwacji pisze i usuwa wyłącznie `ReservationBooking`**, pod blokadą wiersza stanowiska; blokady
 * zamówień — wyłącznie `StayHold` (`dostepnosc.md` §6).
 * Przedział jest zamrożony — zmiana konfiguracji łowiska go nie przelicza (ADR-025 pkt 2, 10).
 * Bez dziennika zmian: historię niesie rezerwacja albo zamówienie, a slot jest czystą zajętością.
 */
class ReservationSlot extends Model
{
    use OccupiesForReservationOrOrder;

    public $timestamps = false;

    protected $fillable = [
        'reservation_id',
        'order_item_id',
        'position_id',
        'slot_type',
        'starts_at',
        'ends_at',
        'hold_expires_at',
    ];

    protected $casts = [
        'slot_type' => SlotType::class,
        'starts_at' => UtcDateTime::class,
        'ends_at' => UtcDateTime::class,
        'hold_expires_at' => UtcDateTime::class,
    ];

    /**
     * @return BelongsTo<Reservation, $this>
     */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /**
     * @return BelongsTo<Position, $this>
     */
    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }
}
