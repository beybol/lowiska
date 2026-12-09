<?php

namespace App\Filament\Resources\FisheryResource;

use App\Enums\ReservationKind;
use App\Filament\Resources\ReservationResource\DayFormQuote;
use App\Filament\Resources\ReservationResource\ReservationFormQuote;
use App\Models\Fishery;
use App\Models\Position;
use App\Services\ReservationCalendar;
use App\Services\ReservationCalendarRow;
use App\Services\StayDescription;
use App\Services\StayRangeSelection;
use Carbon\CarbonImmutable;

/**
 * Treść popovera zaznaczenia w kalendarzu panelu (zadania 042, 080, 085) — wydzielona z `ManageCalendar`, który jest
 * ponad progiem złożoności (085-R8), wzorem `PortalSelectionPanel`. Klasa niczego nie liczy sama: opis pobytu daje
 * `StayDescription`, cenę i odmowę doby — `ReservationFormQuote`, dniówki — `DayFormQuote` (warstwy oferty).
 *
 * **Zaznaczony dzień** (tryb dnia, łowisko z dniówkami — `StayRangeSelection::$day`): popover proponuje dniówkę na tym
 * stanowisku i dobę od godziny doby klikniętego dnia — a gdy jedna doba nie jest sprzedawalna, najkrótszy sprzedawalny
 * pobyt z komórki siatki (R1). Zajętość dnia to twarda odmowa dniówki; reguła sprzedaży — wyjątek z powodem w formularzu.
 */
final class CalendarSelectionPanel
{
    /**
     * @return array{position: Position, from: string, to: string, nights: int, stay: ?StayDescription, price: ?string, refusal: ?string, max_nights: int, day: bool, stay_nights: int, day_ticket: array{stay: ?StayDescription, price: ?string, refusal: ?string, occupied: bool}|null}
     */
    public static function resolve(Fishery $fishery, ReservationCalendar $calendar, StayRangeSelection $range, Position $position, ?ReservationCalendarRow $row): array
    {
        $position->setRelation('fishery', $fishery);
        $nights = $range->day ? self::shortestNights($row, $range->first) : $range->nights();
        $quote = self::stayQuote($fishery, $position, $range->first, $nights);

        return [
            'position' => $position,
            'from' => $range->first->toDateString(),
            'to' => $range->last->toDateString(),
            'nights' => $range->nights(),
            'stay' => $quote['stay'],
            'price' => $quote['price'],
            'refusal' => $quote['refusal'],
            'max_nights' => $calendar->freeNightsFrom($position, $range->first),
            'day' => $range->day,
            'stay_nights' => $nights,
            'day_ticket' => $range->day ? self::dayTicket($fishery, $position, $range->first) : null,
        ];
    }

    /**
     * Opis pobytu (godziny doby w strefie łowiska) i odpowiedź warstwy oferty dla zakresu — popover i arkusz telefonu.
     *
     * @return array{stay: ?StayDescription, price: ?string, refusal: ?string}
     */
    public static function stayQuote(Fishery $fishery, Position $position, CarbonImmutable $start, int $nights): array
    {
        $form = ReservationFormQuote::for($fishery, [
            'position_id' => $position->getKey(),
            'starts_on' => $start->toDateString(),
            'nights' => $nights,
            'anglers' => 1,
            'companions' => 0,
        ], loaded: $position);

        return [
            'stay' => StayDescription::forNights($fishery, $start, $nights),
            'price' => $form?->totalLabel(),
            'refusal' => $form !== null && $form->refused() ? implode(' ', $form->refusalLines) : null,
        ];
    }

    /** R1: najkrótszy sprzedawalny pobyt od dnia — z komórki oferty siatki; bez oferty — jedna doba. */
    private static function shortestNights(?ReservationCalendarRow $row, CarbonImmutable $day): int
    {
        $offer = $row?->cellOn($day)?->offer;

        return $offer !== null && $offer->sellable && $offer->nights !== null ? max(1, (int) $offer->nights) : 1;
    }

    /**
     * Dniówka na zaznaczonym dniu: godziny dnia, cena dla jednego łowiącego i odmowa (zajętość — twarda).
     *
     * @return array{stay: ?StayDescription, price: ?string, refusal: ?string, occupied: bool}
     */
    private static function dayTicket(Fishery $fishery, Position $position, CarbonImmutable $day): array
    {
        $quote = DayFormQuote::for($fishery, [
            'kind' => ReservationKind::DayTicket->value,
            'position_id' => $position->getKey(),
            'starts_on' => $day->toDateString(),
            'anglers' => 1,
            'companions' => 0,
        ], $position);
        $occupied = $quote?->occupied() ?? false;

        return [
            'stay' => $quote->day ?? StayDescription::forDay($fishery, $day, ReservationKind::DayTicket),
            'price' => $quote?->totalLabel(),
            'refusal' => match (true) {
                $occupied => (string) $quote->verdict->reason?->label(),
                $quote !== null && $quote->refused() => implode(' ', $quote->refusalLines),
                default => null,
            },
            'occupied' => $occupied,
        ];
    }
}
