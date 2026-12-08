<?php

namespace App\Services\Permits;

use App\Enums\OrderItemKind;
use App\Models\Fishery;
use App\Models\LongTermPermit;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PermitPurchase;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * JEDYNE miejsce liczące, ile miejsc w limicie sprzedaży rodzaju pozwolenia jest zajętych (zadania 062 i 074):
 * pozwolenia oczekujące i aktywne (`PermitPurchase::live()`) PLUS pozycje zamówień, które trzymają miejsce na czas
 * płatności — zamówienie oczekujące z terminem blokady w przyszłości (`Order::holding()`, ADR-036, R114).
 *
 * ⚠️ Odczyt bez blokady jest podpowiedzią dla formularza. Gwarancję daje `PermitSale`, który liczy pod blokadą
 * wiersza rodzaju — tak przy wpisie operatora, jak przy tworzeniu zamówienia.
 */
final class PermitSalesCount
{
    /** Próg „ostatnich sztuk" w portalu (073 R46, 077 R134): tyle albo mniej wolnych miejsc — bez pokazywania liczby. */
    public const LAST_UNITS_THRESHOLD = 5;

    /** Pozwolenia sprzedane: oczekujące i aktywne. */
    public static function sold(LongTermPermit $permit): int
    {
        return $permit->purchases()->live()->count();
    }

    /**
     * Miejsca trzymane przez zakupy online w toku.
     *
     * @param  int|null  $excludingOrderId  zamówienie, które samo ze sobą się nie liczy (ponowne założenie blokady)
     */
    public static function held(LongTermPermit $permit, ?CarbonInterface $now = null, ?int $excludingOrderId = null): int
    {
        return self::holds($permit, $now, $excludingOrderId)->count();
    }

    /** Czy limit sprzedaży rodzaju jest wyczerpany — sprzedane razem z trzymanymi. Rodzaj bez limitu: nigdy. */
    public static function limitReached(LongTermPermit $permit, ?CarbonInterface $now = null, ?int $excludingOrderId = null): bool
    {
        return $permit->sales_limit !== null
            && self::sold($permit) + self::held($permit, $now, $excludingOrderId) >= $permit->sales_limit;
    }

    /**
     * Wolne miejsca w limicie sprzedaży wielu rodzajów naraz (oferta w portalu, 077 R134): limit − żywe − trzymane
     * przez zakupy online w toku. `null` = rodzaj bez limitu. Dwa zapytania na listę, nie dwa na rodzaj.
     *
     * @param  iterable<LongTermPermit>  $permits
     * @return array<int, int|null> id rodzaju → wolne miejsca
     */
    public static function remainingOf(iterable $permits, ?CarbonInterface $now = null): array
    {
        $limits = [];

        foreach ($permits as $permit) {
            $limits[(int) $permit->getKey()] = $permit->sales_limit === null ? null : (int) $permit->sales_limit;
        }

        $limited = array_keys(array_filter($limits, fn (?int $limit): bool => $limit !== null));

        if ($limited === []) {
            return $limits;
        }

        $sold = PermitPurchase::query()->live()
            ->whereIn('long_term_permit_id', $limited)
            ->selectRaw('long_term_permit_id, count(*) as taken')
            ->groupBy('long_term_permit_id')
            ->pluck('taken', 'long_term_permit_id');
        $held = OrderItem::query()
            ->where('kind', OrderItemKind::Permit->value)
            ->whereIn('long_term_permit_id', $limited)
            ->whereIn('order_id', Order::query()->holding($now)->select('id'))
            ->selectRaw('long_term_permit_id, count(*) as taken')
            ->groupBy('long_term_permit_id')
            ->pluck('taken', 'long_term_permit_id');

        foreach ($limited as $id) {
            $limits[$id] = max(0, (int) $limits[$id] - (int) ($sold[$id] ?? 0) - (int) ($held[$id] ?? 0));
        }

        return $limits;
    }

    /** „Ostatnie sztuki": miejsca jeszcze są, ale najwyżej `LAST_UNITS_THRESHOLD`. Rodzaj bez limitu — nigdy. */
    public static function isLastUnits(?int $remaining): bool
    {
        return $remaining !== null && $remaining > 0 && $remaining <= self::LAST_UNITS_THRESHOLD;
    }

    /**
     * „1 w zakupie online w toku (do 21:34)" dla operatora (R125) — `null`, gdy nikt nie trzyma miejsca.
     * Godzina w strefie łowiska sprzedaży; najpóźniejszy termin blokady.
     */
    public static function heldLabel(LongTermPermit $permit, ?Fishery $fishery, ?CarbonInterface $now = null): ?string
    {
        $until = self::holds($permit, $now)
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->max('orders.hold_expires_at');

        if ($until === null) {
            return null;
        }

        $held = self::held($permit, $now);

        return trans_choice(':count in an online purchase in progress (until :time)|:count in online purchases in progress (until :time)', $held, [
            'count' => $held,
            'time' => CarbonImmutable::parse((string) $until, 'UTC')->setTimezone($fishery?->timezoneName() ?? Fishery::DEFAULT_TIMEZONE)->format('H:i'),
        ]);
    }

    /**
     * @return Builder<OrderItem>
     */
    private static function holds(LongTermPermit $permit, ?CarbonInterface $now, ?int $excludingOrderId = null): Builder
    {
        return OrderItem::query()
            ->where('order_items.kind', OrderItemKind::Permit->value)
            ->where('order_items.long_term_permit_id', $permit->getKey())
            ->when($excludingOrderId !== null, fn (Builder $items) => $items->where('order_items.order_id', '!=', $excludingOrderId))
            ->whereIn('order_items.order_id', Order::query()->holding($now)->select('id'));
    }
}
