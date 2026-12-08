<?php

namespace App\Services\Orders;

use App\Enums\OrderItemKind;
use App\Models\Document;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\PortalRoutes;

/**
 * Treść potwierdzenia opłaconego zamówienia (zadanie 078) — wspólna dla ekranu potwierdzenia w portalu, maila do
 * wędkarza i maila do łowiska. Pozycje i zasady zwrotu pochodzą z ZAMROŻONYCH migawek (`OrderSummary`), więc wędkarz
 * dostaje to samo, co widział na podsumowaniu; po realizacji dochodzi numer i stan rezerwacji albo pozwolenia, które
 * z pozycji powstały (relacje `items.reservation`, `items.permitPurchase` — wołający ładuje je z góry, R155).
 *
 * ⚠️ Bez rozbicia na doby (R70) — pełne rozbicie jest w koncie. Niczego nie wycenia i niczego nie zapisuje.
 */
final class OrderConfirmation
{
    /** Relacje, których potrzebuje potwierdzenie — jeden dom listy dla ekranu i słuchacza maili. */
    public const RELATIONS = ['fishery.state', 'user', 'angler', 'items.reservation', 'items.permitPurchase'];

    /**
     * Pozycje: nagłówek, podpis, kwota, numer i stan tego, co powstało przy realizacji (przed realizacją — `null`).
     *
     * @return list<array{kind: string, title: string, subtitle: string, amount_cents: int, reference: string|null, status: string|null}>
     */
    public static function lines(Order $order): array
    {
        $lines = [];
        $items = $order->items->values();

        foreach (OrderSummary::lines($order) as $index => $line) {
            $item = $items[$index];
            unset($line['details']);

            $lines[] = [...$line, 'reference' => self::reference($item), 'status' => self::status($item)];
        }

        return $lines;
    }

    /** Czy zamówienie ma pozycję rezerwacji — nagłówek ekranu i adres „Zobacz w koncie". */
    public static function hasReservation(Order $order): bool
    {
        return $order->items->contains(fn (OrderItem $item): bool => $item->kind === OrderItemKind::Reservation);
    }

    /** „Stanowisko 11" — nazwa stanowiska rezerwacji z migawki; `null` dla zamówienia z samymi pozwoleniami. */
    public static function positionName(Order $order): ?string
    {
        $item = $order->items->first(fn (OrderItem $item): bool => $item->kind === OrderItemKind::Reservation);

        return $item?->title();
    }

    /**
     * Wersje dokumentów zaakceptowane przy zakupie (`orders.documents`, 077 R137) — linki przez
     * `PortalRoutes::documentUrl()` i data wersji (R154). Kolejność jak w koncie: po rodzaju.
     *
     * @return list<array{title: string, url: string|null, version: string|null}>
     */
    public static function documents(Order $order, ?string $locale = null): array
    {
        $ids = array_values(array_filter(array_map('intval', (array) ($order->documents ?? []))));

        if ($ids === []) {
            return [];
        }

        $locale ??= app()->getLocale();

        return array_values(Document::query()->with(['fishery.state', 'translations'])->whereKey($ids)->orderBy('type')->get()
            ->map(fn (Document $document): array => [
                'title' => $document->variantFor($locale)['title'],
                'url' => PortalRoutes::documentUrl($document, $locale),
                'version' => $document->effective_from->format('d.m.Y'),
            ])->all());
    }

    /** „Rezerwacja nr 4182", „Pozwolenie nr 2027/0241" — dopiero po realizacji pozycji. */
    private static function reference(OrderItem $item): ?string
    {
        if ($item->kind === OrderItemKind::Reservation) {
            $id = $item->reservation?->getKey();

            return $id === null ? null : __('reservation no. :number', ['number' => $id]);
        }

        $number = $item->permitPurchase?->number;

        return blank($number) ? null : __('permit no. :number', ['number' => $number]);
    }

    private static function status(OrderItem $item): ?string
    {
        return $item->kind === OrderItemKind::Reservation
            ? $item->reservation?->status->label()
            : $item->permitPurchase?->status->label();
    }
}
