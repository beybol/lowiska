<?php

namespace App\Services\Orders;

use App\Enums\OrderItemKind;
use App\Models\Fishery;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ReservationTerms;
use App\Services\AnglerReservationView;
use App\Services\PortalRoutes;
use App\Services\RefundPolicy;
use App\Services\StayDescription;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Treść wspólnego podsumowania zamówienia w portalu (zadanie 077, makieta 073 §5) — pozycje OBU rodzajów z rozbiciem
 * i zasady zwrotu każdej z nich. Czyta WYŁĄCZNIE zamrożone migawki pozycji (`OrderItem::$snapshot`): niczego nie
 * wycenia i nie sprawdza — cena z zamówienia obowiązuje do płatności (073 R50).
 *
 * Pozycja rezerwacji niesie warunki w kształcie `reservation_terms` (`snapshot.terms`), więc rozbicie ceny liczy ta
 * sama funkcja co w „Moich rezerwacjach" (`AnglerReservationView::priceLines()`); pozycja pozwolenia — to, co zwróciło
 * `PermitSale::reserve()`. Nowy rodzaj pozycji = nowa gałąź w `line()` i `refundRule()`, bez zmian w widoku.
 */
final class OrderSummary
{
    /**
     * Pozycje zamówienia do pokazania: nagłówek, podpis, kwota i rozwinięcie rozbicia (073 R106).
     *
     * @return list<array{kind: string, title: string, subtitle: string, amount_cents: int, details: list<array{label: string, amount_cents: int}>}>
     */
    public static function lines(Order $order): array
    {
        $covered = self::coveredNames($order);

        return array_values($order->items->map(fn (OrderItem $item): array => self::line($item, $order, $covered))->all());
    }

    /** Zamówienie bez rezerwacji — „Zmień wybór" wraca wtedy do oferty pozwoleń, nie do kalendarza. */
    public static function hasOnlyPermits(Order $order): bool
    {
        return $order->items->every(fn (OrderItem $item): bool => $item->kind === OrderItemKind::Permit);
    }

    /**
     * Stan konfiguratora rezerwacji odtworzony z pozycji rezerwacji (zadanie 076) — „Zmień wybór" wraca z nim do
     * konfiguratora z tym samym pobytem, obsadą, usługami i pozwoleniem. `null` — zamówienie bez rezerwacji.
     */
    public static function configuratorState(Order $order): ?StayPurchaseState
    {
        $item = $order->items->first(fn (OrderItem $item): bool => $item->kind === OrderItemKind::Reservation);
        // Dzień wraca do konfiguratora dnia — `DayPurchaseState::ofOrder()` (zadanie 086).
        if ($item === null || $item->isDay() || $item->position_id === null || $item->first_night_on === null) {
            return null;
        }

        $snapshot = $item->snapshot ?? [];

        $services = [];

        foreach ((array) ($snapshot['terms']['services'] ?? []) as $line) {
            // Usługi obowiązkowe dochodzą same — w adresie są tylko wybrane.
            if (! ($line['is_required'] ?? false)) {
                $services[(int) $line['service_id']] = (int) $line['quantity'];
            }
        }

        return new StayPurchaseState(
            position: (int) $item->position_id,
            from: $item->first_night_on->toDateString(),
            nights: (int) $item->nights,
            anglers: (int) ($snapshot['terms']['anglers'] ?? 1),
            companions: (int) ($snapshot['terms']['companions'] ?? 0),
            services: $services,
            permit: isset($snapshot['future_permit_id']) ? (int) $snapshot['future_permit_id'] : null,
        );
    }

    /**
     * Stan konfiguratora DNIA odtworzony z pozycji dnia (zadanie 086) — odpowiednik `configuratorState()`.
     * `null` — zamówienie bez dniówki i wejściówki.
     */
    public static function dayConfiguratorState(Order $order): ?DayPurchaseState
    {
        $item = $order->items->first(fn (OrderItem $item): bool => $item->kind === OrderItemKind::Reservation && $item->isDay());
        $kind = $item?->dayKind();

        if ($item === null || $kind === null) {
            return null;
        }

        $snapshot = $item->snapshot ?? [];

        return new DayPurchaseState(
            kind: $kind,
            position: $item->position_id === null ? null : (int) $item->position_id,
            date: (string) ($snapshot['day']['date'] ?? $item->first_night_on?->toDateString()),
            anglers: (int) ($snapshot['terms']['anglers'] ?? 1),
            companions: (int) ($snapshot['terms']['companions'] ?? 0),
            permit: isset($snapshot['future_permit_id']) ? (int) $snapshot['future_permit_id'] : null,
        );
    }

    /**
     * Konfigurator z wyborem zamówienia — pobytu albo dnia (zadanie 086): „Zmień wybór" i „Sprawdź termin ponownie".
     * `null` — zamówienie bez rezerwacji albo bez łowiska.
     */
    public static function configuratorUrl(Order $order): ?string
    {
        $fishery = $order->fishery;
        $stay = self::configuratorState($order);
        $day = self::dayConfiguratorState($order);

        return match (true) {
            $fishery === null => null,
            $stay !== null => PortalRoutes::stayPurchaseUrl($fishery, $stay),
            $day !== null => PortalRoutes::dayPurchaseUrl($fishery, $day),
            default => null,
        };
    }

    /**
     * Zasady zwrotu w brzmieniu z chwili zamówienia — po jednej wypowiedzi na pozycję (obowiązek informacyjny).
     *
     * @return list<array{title: string, rules: list<string>}>
     */
    public static function refundRules(Order $order): array
    {
        return array_values($order->items->map(fn (OrderItem $item): array => [
            'title' => $item->title(),
            'rules' => self::refundRule($item),
        ])->all());
    }

    /** Ile sekund zostało do końca blokady — strona odświeża się po tym czasie i pokazuje, że termin minął. */
    public static function secondsLeft(Order $order, ?CarbonInterface $now = null): int
    {
        return max(0, (int) CarbonImmutable::instance($now ?? now())->diffInSeconds($order->hold_expires_at, false));
    }

    /**
     * Nazwy łowisk z zamrożonego zakresu pozycji pozwolenia — jedno zapytanie na zamówienie.
     *
     * @return array<int, string>
     */
    private static function coveredNames(Order $order): array
    {
        $ids = $order->items
            ->flatMap(fn (OrderItem $item): array => array_map('intval', (array) ($item->snapshot['covered_fishery_ids'] ?? [])))
            ->unique()
            ->all();

        return $ids === [] ? [] : Fishery::withTrashed()->whereKey($ids)->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * @param  array<int, string>  $names  nazwy łowisk zakresu pozwoleń (`coveredNames()`)
     * @return array{kind: string, title: string, subtitle: string, amount_cents: int, details: list<array{label: string, amount_cents: int}>}
     */
    private static function line(OrderItem $item, Order $order, array $names): array
    {
        $snapshot = $item->snapshot ?? [];

        if ($item->kind === OrderItemKind::Reservation) {
            return [
                'kind' => $item->kind->value,
                'title' => self::reservationTitle($item),
                'subtitle' => self::staySubtitle($item, $order),
                'amount_cents' => (int) $item->amount_cents,
                'details' => self::stayDetails((array) ($snapshot['terms'] ?? [])),
            ];
        }

        $covered = array_values(array_intersect_key($names, array_flip(array_map('intval', (array) ($snapshot['covered_fishery_ids'] ?? [])))));

        return [
            'kind' => $item->kind->value,
            'title' => __('Permit').' · '.$item->title(),
            'subtitle' => implode(' · ', array_filter([
                filled($item->child_name) ? __('for the child: :name', ['name' => $item->child_name]) : null,
                self::season($snapshot),
                implode(', ', $covered),
            ])),
            'amount_cents' => (int) $item->amount_cents,
            'details' => [],
        ];
    }

    /** „Rezerwacja · Stanowisko 11", „Dniówka · Stanowisko 11", „Wejściówka" (zadanie 086). */
    private static function reservationTitle(OrderItem $item): string
    {
        $day = $item->dayKind();

        if ($day === null) {
            return __('Reservation').' · '.$item->title();
        }

        return $day->hasPosition() ? $day->label().' · '.$item->title() : $day->label();
    }

    private static function staySubtitle(OrderItem $item, Order $order): string
    {
        $anglers = (int) ($item->snapshot['terms']['anglers'] ?? 1);

        return implode(' · ', [
            // Przyjazd i wyjazd z godzinami — z ZAPISANEGO przedziału pozycji, nie z bieżących godzin doby łowiska
            // (zadanie 080, R281): zmiana ustawień łowiska nie przepisuje tego, co wędkarz kupił.
            StayDescription::ofOrderItem($item, $order)?->line()
                ?? trans_choice(':count night|:count nights', (int) $item->nights, ['count' => (int) $item->nights]),
            trans_choice(':count angler|:count anglers', $anglers, ['count' => $anglers]),
        ]);
    }

    /**
     * Rozbicie pobytu: doby (suma doby) i usługi — z warunków w kształcie `reservation_terms`.
     *
     * @param  array<string, mixed>  $terms
     * @return list<array{label: string, amount_cents: int}>
     */
    private static function stayDetails(array $terms): array
    {
        if ($terms === []) {
            return [];
        }

        $price = AnglerReservationView::priceLines((new ReservationTerms)->forceFill($terms));
        $details = [];

        foreach ($price['nights'] as $night) {
            $details[] = ['label' => $night['label'], 'amount_cents' => $night['total_cents']];
        }

        return [...$details, ...$price['services']];
    }

    /**
     * @return list<string>
     */
    private static function refundRule(OrderItem $item): array
    {
        if ($item->kind === OrderItemKind::Permit) {
            // Wersja demonstracyjna: rezygnacja z pozwolenia opłaconego online wyłącznie przez łowisko (R129).
            return [__('A permit paid online can be cancelled only by the fishery, before its validity starts.')];
        }

        $terms = (array) ($item->snapshot['terms'] ?? []);

        // Brzmienie ma jeden dom; dzień bez progów to „bez zwrotu" (zadanie 086, 086-R7).
        return RefundPolicy::lines((array) ($terms['refund_policy'] ?? []), isset($terms['day']));
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private static function season(array $snapshot): ?string
    {
        if (! isset($snapshot['valid_from'], $snapshot['valid_to'])) {
            return null;
        }

        return __('season :from – :to', [
            'from' => CarbonImmutable::parse((string) $snapshot['valid_from'])->format('d.m.Y'),
            'to' => CarbonImmutable::parse((string) $snapshot['valid_to'])->format('d.m.Y'),
        ]);
    }
}
