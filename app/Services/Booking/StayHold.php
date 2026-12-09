<?php

namespace App\Services\Booking;

use App\Enums\SlotType;
use App\Models\AdditionalService;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Position;
use App\Models\Reservation;
use App\Models\ReservationServiceItem;
use App\Models\ReservationSlot;
use App\Services\DaySaleWindow;
use App\Services\FishingDay;
use App\Services\Orders\Fulfilment\OrderItemRefused;
use App\Services\PositionAvailability;
use App\Services\ServiceStock;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * JEDYNE miejsce piszące BLOKADY zasobów pobytu dla pozycji zamówienia (zadanie 074, ADR-036 opcja A): sloty
 * stanowiska i egzemplarze usług z `order_item_id` i terminem `hold_expires_at`. Wiersze rezerwacji pisze wyłącznie
 * `ReservationBooking` — te dwie klasy to cała ścieżka zapisu zajętości (`tests/Unit/ReservationWritePathTest.php`).
 *
 * ⚠️ Klasa nie otwiera transakcji i (poza `retake()`) nie zakłada blokad wierszy — woła się ją WEWNĄTRZ transakcji
 * `WriteTransaction::run()` wołającego (`ReservationBooking::hold()`, usługi `App\Services\Orders`):
 * - `place()` — po krokach 1–7 zapisu, pod blokadą wiersza stanowiska;
 * - `purgeExpired()` — pod blokadą wiersza stanowiska, zanim ścieżka zapisu zapyta o zajętość (R114): blokada po
 *   terminie nie zajmuje niczego, ale jej wiersz nadal trzyma `unique(position_id, starts_at)`;
 * - `release()`, `extend()`, `transfer()` — pod blokadą wiersza zamówienia;
 * - `retake()` — spóźniona płatność (R117): sama blokuje stanowisko i usługi i zakłada blokadę od nowa, o ile zasoby
 *   są wolne. Reguł sprzedaży NIE sprawdza — obowiązują warunki z chwili zamówienia (R1).
 */
final class StayHold
{
    /**
     * Slot na każdą dobę i egzemplarze wybranych usług na cały pobyt — należące do pozycji zamówienia, do `$until`.
     *
     * @param  array<int, int>  $quantities  id usługi → liczba egzemplarzy (z obowiązkowymi)
     */
    public static function place(OrderItem $item, BookingStay $stay, array $quantities, CarbonInterface $until): void
    {
        foreach ($stay->nights as $night) {
            ReservationSlot::query()->create([
                'order_item_id' => $item->getKey(),
                'position_id' => $stay->position->getKey(),
                'slot_type' => SlotType::FishingDay,
                'starts_at' => $night->startsAt,
                'ends_at' => $night->endsAt,
                'hold_expires_at' => $until,
            ]);
        }

        foreach ($quantities as $serviceId => $quantity) {
            ReservationServiceItem::query()->create([
                'order_item_id' => $item->getKey(),
                'additional_service_id' => $serviceId,
                'quantity' => $quantity,
                'starts_at' => $stay->startsAt(),
                'ends_at' => $stay->endsAt(),
                'hold_expires_at' => $until,
            ]);
        }
    }

    /**
     * Blokada slotu DNIOWKI dla pozycji zamówienia (zadanie 084) — po krokach 1–6 `DayBooking::hold()`, pod blokadą wiersza
     * stanowiska. Wejściówka nie ma stanowiska i niczego nie blokuje.
     */
    public static function placeDay(OrderItem $item, Position $position, DaySaleWindow $window, CarbonInterface $until): void
    {
        ReservationSlot::query()->create([
            'order_item_id' => $item->getKey(),
            'position_id' => $position->getKey(),
            'slot_type' => SlotType::DayTicket,
            'starts_at' => $window->startsAt,
            'ends_at' => $window->endsAt,
            'hold_expires_at' => $until,
        ]);
    }

    /** Zwolnienie blokady zamówienia: sloty i egzemplarze usług jego pozycji znikają, zamówienie zostaje. */
    public static function release(Order $order): void
    {
        $itemIds = $order->items()->pluck('id')->all();

        if ($itemIds === []) {
            return;
        }

        ReservationSlot::query()->whereIn('order_item_id', $itemIds)->delete();
        ReservationServiceItem::query()->whereIn('order_item_id', $itemIds)->delete();
    }

    /**
     * Nowy termin blokady na wierszach zajętości — razem ze zmianą `orders.hold_expires_at` (R116).
     *
     * @return int liczba przesuniętych slotów; zero przy zamówieniu z pobytem znaczy, że blokadę usunął już inny zapis
     */
    public static function extend(Order $order, CarbonInterface $until): int
    {
        $itemIds = $order->items()->pluck('id')->all();

        if ($itemIds === []) {
            return 0;
        }

        $slots = ReservationSlot::query()->whereIn('order_item_id', $itemIds)->update(['hold_expires_at' => $until]);

        // Egzemplarze usług istnieją tylko obok slotów pobytu — bez slotów nie ma czego przedłużać (i nie wolno:
        // wołający odmówi, a przesunięty termin samych usług trzymałby je bez zamówienia).
        if ($slots > 0) {
            ReservationServiceItem::query()->whereIn('order_item_id', $itemIds)->update(['hold_expires_at' => $until]);
        }

        return $slots;
    }

    /**
     * Usunięcie wygasłych blokad stanowisk — pod blokadą wiersza stanowiska, przed pytaniem o zajętość (R114).
     *
     * @param  array<int, int>  $positionIds
     */
    public static function purgeExpired(array $positionIds, ?CarbonInterface $now = null): void
    {
        if ($positionIds === []) {
            return;
        }

        ReservationSlot::query()->whereIn('position_id', $positionIds)->expiredHolds($now)->delete();
    }

    /**
     * Przejęcie blokady przez rezerwację przy realizacji (ADR-036): sloty i egzemplarze pozycji stają się wierszami
     * rezerwacji, bez terminu. Woła realizator pozycji rezerwacji, gdy blokada trwa albo po udanym `retake()`.
     *
     * @return int liczba przejętych slotów — wołający porównuje ją z liczbą dób z migawki pozycji
     */
    public static function transfer(OrderItem $item, Reservation $reservation): int
    {
        $owner = ['reservation_id' => $reservation->getKey(), 'order_item_id' => null, 'hold_expires_at' => null];

        $slots = ReservationSlot::query()->where('order_item_id', $item->getKey())->update($owner);
        ReservationServiceItem::query()->where('order_item_id', $item->getKey())->update($owner);

        return $slots;
    }

    /**
     * Przejęcie blokady z kontrolą kompletu — woła `ReservationBooking::fulfil()`. Blokada, której wiersze usunął
     * w międzyczasie inny zapis (wygasła tuż przed realizacją), nie może dać rezerwacji bez slotów: liczba przejętych
     * slotów różna od liczby dób z migawki pozycji to odmowa pozycji, a więc wycofanie całej realizacji (R118).
     *
     * @throws OrderItemRefused
     */
    public static function takeOver(OrderItem $item, Reservation $reservation): void
    {
        if (self::transfer($item, $reservation) !== count((array) ($item->snapshot['slots'] ?? []))) {
            throw new OrderItemRefused('the hold of the stay was lost before the reservation could take it over');
        }
    }

    /**
     * Ponowne założenie blokady pozycji rezerwacji po jej wygaśnięciu (R117) — `false`, gdy stanowisko albo
     * egzemplarze usług zajął w międzyczasie ktoś inny. Kolejność blokad jak w zapisie: stanowisko, potem usługi.
     */
    public static function retake(OrderItem $item, CarbonInterface $until): bool
    {
        if ($item->isDay()) {
            return self::retakeDay($item, $until);
        }

        $position = Position::query()->whereKey($item->position_id)->lockForUpdate()->first();
        $stay = $position === null ? null : self::stayOf($item, $position);

        if ($stay === null) {
            return false;
        }

        // Własne resztki (blokada po terminie, której nikt jeszcze nie sprzątnął) nie kolidują same ze sobą.
        ReservationSlot::query()->where('order_item_id', $item->getKey())->delete();
        ReservationServiceItem::query()->where('order_item_id', $item->getKey())->delete();
        self::purgeExpired([(int) $position->getKey()]);

        $quantities = self::quantitiesOf($item);

        if (BookingOccupancy::refusal($stay) !== null || ! self::stockAllows($quantities, $stay)) {
            return false;
        }

        self::place($item, $stay, $quantities, $until);

        return true;
    }

    /**
     * Ponowne założenie blokady pozycji DNIA (zadanie 086) — dniówka odzyskuje slot dnia z migawki, jeśli stanowisko
     * jest nadal wolne w godzinach dnia; wejściówka nie trzyma zasobów, więc nie ma czego odzyskiwać.
     */
    private static function retakeDay(OrderItem $item, CarbonInterface $until): bool
    {
        if ($item->position_id === null) {
            return true;
        }

        $position = Position::query()->whereKey($item->position_id)->lockForUpdate()->first();
        $slot = $item->snapshot['slots'][0] ?? null;

        if ($position === null || $slot === null || $position->fishery === null) {
            return false;
        }

        $timezone = $position->fishery->timezoneName();
        $startsAt = CarbonImmutable::parse($slot['starts_at'])->setTimezone($timezone);
        $window = new DaySaleWindow($startsAt->startOfDay(), $startsAt, CarbonImmutable::parse($slot['ends_at'])->setTimezone($timezone));

        ReservationSlot::query()->where('order_item_id', $item->getKey())->delete();
        self::purgeExpired([(int) $position->getKey()]);

        if ((new PositionAvailability($position))->occupancyReason($window) !== null) {
            return false;
        }

        self::placeDay($item, $position, $window, $until);

        return true;
    }

    /**
     * Pobyt pozycji odtworzony z migawki — przedziały dób z chwili zamówienia, bez liczenia ich od nowa.
     */
    private static function stayOf(OrderItem $item, Position $position): ?BookingStay
    {
        $position->load('fishery');
        $fishery = $position->fishery;
        $slots = $item->snapshot['slots'] ?? [];

        if ($fishery === null || $slots === []) {
            return null;
        }

        $timezone = $fishery->timezoneName();
        $nights = [];

        foreach ($slots as $slot) {
            $startsAt = CarbonImmutable::parse($slot['starts_at'])->setTimezone($timezone);

            $nights[] = new FishingDay($startsAt->startOfDay(), $startsAt, CarbonImmutable::parse($slot['ends_at'])->setTimezone($timezone));
        }

        return new BookingStay($position, $nights[0]->startsOn, $nights);
    }

    /**
     * @return array<int, int>
     */
    private static function quantitiesOf(OrderItem $item): array
    {
        $quantities = [];

        foreach ($item->snapshot['terms']['services'] ?? [] as $line) {
            $quantities[(int) $line['service_id']] = (int) $line['quantity'];
        }

        ksort($quantities);

        return $quantities;
    }

    /**
     * Limit egzemplarzy pod blokadą wiersza każdej usługi (rosnąco po id), ponowne liczenie po blokadzie.
     *
     * @param  array<int, int>  $quantities
     */
    private static function stockAllows(array $quantities, BookingStay $stay): bool
    {
        if ($quantities === []) {
            return true;
        }

        $services = AdditionalService::query()->whereKey(array_keys($quantities))->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        foreach ($quantities as $serviceId => $quantity) {
            $service = $services->get($serviceId);
            $remaining = $service === null ? 0 : ServiceStock::remaining($service, $stay->nights);

            if ($remaining !== null && $quantity > $remaining) {
                return false;
            }
        }

        return true;
    }
}
