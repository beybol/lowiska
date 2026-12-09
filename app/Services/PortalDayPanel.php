<?php

namespace App\Services;

use App\Enums\ReservationKind;
use App\Services\Orders\DayPurchaseState;
use App\Services\Orders\OnlineSale;
use App\Services\Orders\StayPurchaseState;

/**
 * Okno zaznaczonego DNIA w kalendarzu portalu (zadanie 086) — pierwszy klik w łowisku z dniówkami. Dwa wyjścia,
 * każde z ceną:
 *
 * - **„Kup dniówkę"** — werdykt dnia (`DayOffer`, tryb zajętości siatki); niedostępna — przycisk wyłączony z powodem
 *   ze słownika odmów (R2);
 * - **„Zarezerwuj dobę"** — jedna doba od godziny doby klikniętego dnia, a gdy jednej doby nie da się kupić —
 *   najkrótszy sprzedawalny pobyt (R1, `StayOffer::shortestOffer()`); bez pobytu — informacja, że wolna jest tylko
 *   dniówka.
 *
 * ⚠️ Tylko dane i format — werdykty i kwoty z warstwy oferty, opis dnia ze `StayDescription`. Przyciski prowadzą do
 * konfiguratorów zakupu i są wyłącznie tam, gdzie działa zakup online (`OnlineSale`).
 */
final readonly class PortalDayPanel
{
    private function __construct(
        public string $position,
        public ?StayDescription $day,
        public ?string $ticketPrice,
        public ?string $ticketRefusal,
        public ?string $ticketUrl,
        public ?string $stayPrice,
        public ?string $stayNights,
        public ?string $stayUrl,
    ) {}

    public static function for(PortalCalendar $calendar, StayRangeSelection $selection): self
    {
        $fishery = $calendar->fishery();
        $row = $calendar->gridRow($selection->positionId);
        $currency = $calendar->currency();
        $anglers = $calendar->anglers();
        $ticket = $row === null
            ? null
            : (new DayOffer($fishery, $row->position, includeOccupancy: $calendar->showsOccupancy()))->offer(ReservationKind::DayTicket, $selection->first, $anglers);
        $stay = $calendar->offerFor($selection->positionId)?->shortestOffer($selection->first, $anglers);
        $stayAvailable = $stay?->available === true && $stay->nights !== null;
        $ticketTotal = $ticket?->totalInCents();

        return new self(
            position: (string) $row?->position->name,
            day: StayDescription::forDay($fishery, $selection->first, ReservationKind::DayTicket),
            ticketPrice: $ticketTotal === null ? null : AmountFormatter::forVisitor($ticketTotal, $currency),
            ticketRefusal: $ticketTotal === null ? ($ticket?->refusalReason()?->label() ?? __('A day ticket is not available on this day.')) : null,
            ticketUrl: $ticketTotal === null ? null : OnlineSale::dayUrl(
                $fishery,
                new DayPurchaseState(ReservationKind::DayTicket, $selection->positionId, $selection->first->toDateString(), $anglers),
                $calendar->locale(),
            ),
            stayPrice: $stayAvailable ? AmountFormatter::forVisitor((int) $stay->breakdown?->totalInCents(), $currency) : null,
            stayNights: $stayAvailable ? trans_choice(':count night|:count nights', (int) $stay->nights, ['count' => (int) $stay->nights]) : null,
            stayUrl: $stayAvailable ? OnlineSale::stayUrl(
                $fishery,
                new StayPurchaseState($selection->positionId, $selection->first->toDateString(), (int) $stay->nights, $anglers),
                $calendar->locale(),
            ) : null,
        );
    }
}
