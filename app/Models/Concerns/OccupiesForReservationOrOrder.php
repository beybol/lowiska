<?php

namespace App\Models\Concerns;

use App\Models\OrderItem;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Wiersz zajętości (slot stanowiska, egzemplarz usługi) należy do rezerwacji ALBO do pozycji zamówienia — dokładnie
 * jedno z dwojga (ADR-036, opcja A; w bazie pilnuje tego CHECK `*_single_owner`).
 *
 * Wiersz pozycji zamówienia to BLOKADA na czas płatności: niesie `hold_expires_at` i **po tym terminie nie zajmuje
 * niczego** — rozstrzyga czas, nie sprzątanie (R114). Każdy odczyt zajętości idzie więc przez `live()` /`isLive()`.
 *
 * ⚠️ Pułapka SQL (R112): `where('reservation_id', '!=', $id)` odrzuca wiersze z `NULL`, czyli wszystkie blokady.
 * „Wszystko poza tą rezerwacją" pisze się wyłącznie przez `exceptReservation()`.
 */
trait OccupiesForReservationOrOrder
{
    /**
     * @return BelongsTo<OrderItem, $this>
     */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    /** Blokada zamówienia (nie rezerwacja). */
    public function isHold(): bool
    {
        return $this->order_item_id !== null;
    }

    /** Czy wiersz zajmuje zasób w chwili `$now`: rezerwacja zawsze, blokada do terminu. */
    public function isLive(?CarbonInterface $now = null): bool
    {
        return $this->hold_expires_at === null || $this->hold_expires_at > CarbonImmutable::instance($now ?? now());
    }

    /**
     * Wiersze zajmujące zasób w chwili `$now` — rezerwacje i niewygasłe blokady.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function live(Builder $query, ?CarbonInterface $now = null): void
    {
        $moment = CarbonImmutable::instance($now ?? now())->utc()->format('Y-m-d H:i:s');

        $query->where(fn (Builder $live) => $live
            ->whereNull($this->qualifyColumn('hold_expires_at'))
            ->orWhere($this->qualifyColumn('hold_expires_at'), '>', $moment));
    }

    /**
     * Wszystko poza wierszami wskazanej rezerwacji — blokady zamówień (`reservation_id IS NULL`) zostają.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function exceptReservation(Builder $query, ?int $reservationId): void
    {
        if ($reservationId === null) {
            return;
        }

        $query->where(fn (Builder $others) => $others
            ->whereNull($this->qualifyColumn('reservation_id'))
            ->orWhere($this->qualifyColumn('reservation_id'), '!=', $reservationId));
    }

    /**
     * Wygasłe blokady — do usunięcia przez ścieżkę zapisu i harmonogram.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function expiredHolds(Builder $query, ?CarbonInterface $now = null): void
    {
        $query->whereNotNull($this->qualifyColumn('order_item_id'))
            ->where($this->qualifyColumn('hold_expires_at'), '<=', CarbonImmutable::instance($now ?? now())->utc()->format('Y-m-d H:i:s'));
    }
}
