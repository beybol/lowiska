<?php

namespace App\Services;

use App\Enums\ReservationKind;
use App\Enums\SlotType;
use App\Models\Position;
use App\Models\ReservationSlot;
use Carbon\CarbonImmutable;

/**
 * Dniówki w kalendarzu portalu (zadanie 086, część A) — wydzielone z `PortalCalendar`, który jest ponad progiem
 * złożoności (`stayBars()` = 20, bez nowych gałęzi). Jedna instancja na render (`PortalCalendar::dayTickets()`).
 *
 * - **tryb „pierwszy klik = dzień"** (`enabled()`, 085-R9) — łowisko sprzedaje dniówki;
 * - **cena dnia w komórce** („dzień 120 zł", R12) — z `DayPricing` dla wybranej liczby łowiących, wyłącznie w dniu, który
 *   `DaySellability` sprzedaje (zajętość w trybie siatki: bez publicznej dostępności nie zna zajętości, 046);
 * - **zajętość dniówką** (`mark()`) — prostokąt na całą komórkę dnia zamiast połówek doby. Doba zajęta WYŁĄCZNIE
 *   przez dniówki nie tworzy paska „Zajęte" (dniówka nie jest dobą), ale pobytu od niej nie da się zacząć — to luka bez
 *   ceny doby (R11). Prostokąt niesie wyłącznie geometrię, bez danych rezerwacji (046), i tylko przy publicznej
 *   dostępności.
 *
 * ⚠️ Niczego tu się nie liczy na nowo: sprzedawalność dnia — `DaySellability`, cena — `DayPricing`, doby —
 * `FishingDayCalendar`. Sloty stanowiska przychodzą wczytane z siatki (`SaleCalendar`), więc komórki nie pytają bazy.
 */
final class PortalDayTickets
{
    /** @var array<int, DaySellability> stanowisko → sprzedawalność dnia (wczytane sloty wiersza) */
    private array $sellability = [];

    private string|false|null $priceLabel = false;

    private ?FishingDayCalendar $days = null;

    public function __construct(private readonly PortalCalendar $calendar) {}

    /** Łowisko sprzedaje dniówki — pierwszy klik w komórkę zaznacza cały dzień (085-R9). */
    public function enabled(): bool
    {
        return (bool) $this->calendar->fishery()->day_ticket_sale_enabled;
    }

    /** Czy dniówkę na tym stanowisku i w tym dniu da się kupić — `DaySellability` w trybie zajętości siatki. */
    public function verdict(int $positionId, CarbonImmutable $day): ?DaySellabilityVerdict
    {
        $row = $this->calendar->gridRow($positionId);

        if (! $this->enabled() || $row === null) {
            return null;
        }

        $this->sellability[$positionId] ??= new DaySellability($this->calendar->fishery(), $row->position, $this->calendar->showsOccupancy());

        return $this->sellability[$positionId]->verdict(ReservationKind::DayTicket, $day);
    }

    public function sellable(int $positionId, CarbonImmutable $day): bool
    {
        return $day >= $this->calendar->today() && ($this->verdict($positionId, $day)->sellable ?? false);
    }

    /** „dzień 120 zł" — cena dniówki dla wybranej liczby łowiących (bez ulgi posiadacza); `null` bez stawki łowisk. */
    public function priceLabel(): ?string
    {
        if ($this->priceLabel === false) {
            $breakdown = (new DayPricing($this->calendar->fishery()))->breakdown(ReservationKind::DayTicket, $this->calendar->anglers());

            $this->priceLabel = $breakdown->isPriced()
                ? __('day :price', ['price' => AmountFormatter::forVisitor($breakdown->totalInCents(), $this->calendar->currency())])
                : null;
        }

        return $this->priceLabel;
    }

    /**
     * Komórki wiersza z ceną dnia i prostokąty zajętości dniówką. Woła się PRZED paskami dób (`PortalCalendar::rows()`):
     * doba zajęta wyłącznie przez dniówki dostaje stan `day_taken`, więc nie wchodzi do paska „Zajęte".
     *
     * @param  list<array<string, mixed>>  $cells
     * @return array{0: list<array<string, mixed>>, 1: list<array{kind: string, column: int, span: int, starts_before: bool, ends_after: bool, text: string, title: string, day: bool}>}
     */
    public function mark(array $cells, ?SaleCalendarRow $row): array
    {
        if (! $this->enabled() || $row === null || $cells === []) {
            return [$cells, []];
        }

        $position = $row->position;
        $tickets = $this->calendar->showsOccupancy() ? $this->ticketSlots($position) : [];
        $bars = [];

        foreach ($cells as $index => $cell) {
            $day = CarbonImmutable::parse((string) $cell['date'], $this->calendar->fishery()->timezoneName())->startOfDay();

            if ($this->hasTicketOn($tickets, $day)) {
                // Prostokąt na całą komórkę: bez ukosów (`CalendarBarShape` — ani początek, ani koniec w tej kolumnie).
                $bars[] = ['kind' => 'booked', 'column' => $index, 'span' => 1, 'starts_before' => true, 'ends_after' => true, 'text' => '', 'title' => __('Booked'), 'day' => true];
            }

            if ($cell['state'] === 'occupied' && $this->onlyTickets($position, $tickets, $day)) {
                $cells[$index] = [...$cell, 'state' => 'day_taken', 'text' => '', 'title' => '', 'from_fishery' => false];
            }

            $cells[$index]['day_price'] = ! $cell['past'] && $this->sellable((int) $position->id, $day) ? $this->priceLabel() : null;
        }

        return [$cells, $bars];
    }

    /**
     * Żywe sloty dniówek stanowiska — z relacji wczytanej przez siatkę.
     *
     * @return list<ReservationSlot>
     */
    private function ticketSlots(Position $position): array
    {
        $now = CarbonImmutable::now();

        return array_values($position->reservationSlots
            ->filter(fn (ReservationSlot $slot): bool => $slot->slot_type === SlotType::DayTicket && $slot->isLive($now))
            ->all());
    }

    /**
     * @param  list<ReservationSlot>  $tickets
     */
    private function hasTicketOn(array $tickets, CarbonImmutable $day): bool
    {
        $window = $this->days()->daySaleWindowOn($day);

        foreach ($tickets as $slot) {
            if ($window !== null && $window->overlaps($slot->starts_at, $slot->ends_at)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Czy dobę od tego dnia zajmują WYŁĄCZNIE dniówki — wtedy to luka (R11), nie pasek „Zajęte".
     *
     * @param  list<ReservationSlot>  $tickets
     */
    private function onlyTickets(Position $position, array $tickets, CarbonImmutable $day): bool
    {
        $night = $this->days()->dayStartingOn($day);

        if ($night === null || $tickets === []) {
            return false;
        }

        $now = CarbonImmutable::now();
        $overlapping = $position->reservationSlots->filter(fn (ReservationSlot $slot): bool => $slot->isLive($now) && $night->overlaps($slot->starts_at, $slot->ends_at));

        return $overlapping->isNotEmpty() && $overlapping->every(fn (ReservationSlot $slot): bool => $slot->slot_type === SlotType::DayTicket);
    }

    private function days(): FishingDayCalendar
    {
        return $this->days ??= new FishingDayCalendar($this->calendar->fishery());
    }
}
