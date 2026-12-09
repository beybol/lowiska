<?php

namespace App\Services;

use App\Enums\ReservationKind;
use App\Models\Fishery;
use App\Models\Position;
use Carbon\CarbonImmutable;

/**
 * Cena dniówki w komórce kalendarza — „dzień 60 zł" pod ceną doby. Jeden dom dla kalendarza portalu
 * (`PortalDayTickets`, zadanie 086, R12) i kalendarza panelu (warstwa „Rezerwacje"), żeby oba pokazywały ten sam napis
 * w tych samych dniach.
 *
 * Napis stoi wyłącznie w dniu nieminionym, który `DaySellability` sprzedaje na tym stanowisku; kwota z `DayPricing`
 * dla podanej liczby łowiących, bez ulgi posiadacza (rozbicie z ulgą — w oknie dnia i w konfiguratorze). Kanały różnią
 * się tylko trybem werdyktu: portal — zajętość wg publicznej dostępności i z wyprzedzeniem sprzedaży, panel — z zajętością
 * i bez wyprzedzenia (wiąże wyłącznie kanał wędkarza, `dniowki.md` §3).
 *
 * ⚠️ Pytanie nie dokłada zapytań na komórkę: stanowisko przychodzi z wczytanymi slotami siatki, a okresy sprzedaży
 * i blokady idą przez `FisheryReadCache`. Jedna instancja na render.
 */
final class DayTicketCellPrice
{
    /** @var array<int, DaySellability> stanowisko → sprzedawalność dnia */
    private array $sellability = [];

    private string|false|null $label = false;

    public function __construct(
        private readonly Fishery $fishery,
        private readonly int $anglers = 1,
        private readonly bool $includeOccupancy = true,
        private readonly bool $withHorizon = true,
    ) {}

    public function enabled(): bool
    {
        return (bool) $this->fishery->day_ticket_sale_enabled;
    }

    /** Czy dniówkę na tym stanowisku da się sprzedać w tym (nieminionym) dniu. */
    public function sellable(Position $position, CarbonImmutable $day, CarbonImmutable $today): bool
    {
        if (! $this->enabled() || $day < $today) {
            return false;
        }

        $this->sellability[(int) $position->getKey()] ??= new DaySellability($this->fishery, $position, $this->includeOccupancy, $this->withHorizon);

        return $this->sellability[(int) $position->getKey()]->verdict(ReservationKind::DayTicket, $day)->sellable;
    }

    /** „dzień 60 zł" w dniu, który sprzedaje dniówkę — inaczej `null`. */
    public function labelOn(Position $position, CarbonImmutable $day, CarbonImmutable $today): ?string
    {
        return $this->sellable($position, $day, $today) ? $this->label() : null;
    }

    /** „dzień 60 zł" — `null`, gdy łowisko nie ma stawki dniówki dla łowiącego. */
    public function label(): ?string
    {
        if ($this->label === false) {
            $breakdown = (new DayPricing($this->fishery))->breakdown(ReservationKind::DayTicket, $this->anglers);

            $this->label = $breakdown->isPriced()
                ? __('day :price', ['price' => AmountFormatter::forVisitor($breakdown->totalInCents(), $this->fishery->currency?->name)])
                : null;
        }

        return $this->label;
    }
}
