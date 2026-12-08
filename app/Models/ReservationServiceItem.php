<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Models\Concerns\OccupiesForReservationOrOrder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Egzemplarze usługi zajęte w przedziale pobytu (ADR-025 pkt 7) — przez rezerwację ALBO przez pozycję zamówienia
 * na czas płatności (blokada z terminem `hold_expires_at`; ADR-036, `OccupiesForReservationOrOrder`).
 *
 * ⚠️ To wyłącznie ZAJĘTOŚĆ, liczona względem `available_count` usługi pod blokadą wiersza usługi.
 * Cena i opis pozycji są zamrożone w `reservation_terms.services` (albo w migawce pozycji zamówienia). Egzemplarz
 * zajmuje wszystkie doby pobytu przy obu jednostkach rozliczenia (`dostepnosc.md` §5). Wiersze rezerwacji pisze
 * wyłącznie `ReservationBooking`, blokady zamówień — wyłącznie `StayHold`.
 */
class ReservationServiceItem extends Model
{
    use OccupiesForReservationOrOrder;

    public $timestamps = false;

    protected $fillable = [
        'reservation_id',
        'order_item_id',
        'additional_service_id',
        'quantity',
        'starts_at',
        'ends_at',
        'hold_expires_at',
    ];

    protected $casts = [
        'quantity' => 'integer',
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
     * @return BelongsTo<AdditionalService, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(AdditionalService::class, 'additional_service_id')->withTrashed();
    }
}
