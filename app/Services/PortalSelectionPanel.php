<?php

namespace App\Services;

use App\Services\Orders\OnlineSale;
use App\Services\Orders\StayPurchaseState;

/**
 * Panel zaznaczenia w kalendarzu portalu (zadanie 080): opis pobytu z godzinami doby, rozbicie ceny CAŁEGO zakresu
 * albo odmowa z powodem dla wędkarza, usługi obowiązkowe i wejście do konfiguratora. Na komputerze to dymek przy
 * zaznaczeniu, na telefonie pas u dołu — jeden widok częściowy (R285).
 *
 * ⚠️ Tylko dane i ich format: werdykt i kwoty pochodzą z warstwy oferty (`StayOffer::offer()`), brzmienie składników
 * ceny z `StayPriceExplanation` (R290), opis pobytu ze `StayDescription`. Werdykt liczony jest w trybie zajętości
 * siatki (R289) — przy wyłączonej publicznej dostępności panel nie zna odmowy „zajęte".
 *
 * ⚠️ Prywatność (046): odmowa zajętości mówi wyłącznie „zarezerwowana" i którą dobę — żadnych danych rezerwacji.
 */
final readonly class PortalSelectionPanel
{
    /**
     * @param  list<array{label: string, amount: string}>  $lines  składniki ceny pobytu
     * @param  list<string>  $services  usługi obowiązkowe stanowiska — obok ceny, nie w sumie
     */
    private function __construct(
        public string $position,
        public ?StayDescription $stay,
        public string $nights,
        public array $lines,
        public ?string $discount,
        public ?string $total,
        public array $services,
        public ?string $refusal,
        public ?string $bookUrl,
    ) {}

    public static function for(PortalCalendar $calendar, StayRangeSelection $selection, StayOffer $offer): self
    {
        $nights = $selection->nights();
        $verdict = $offer->offer($selection->first, $nights, $calendar->anglers());
        $currency = $calendar->currency();
        $explanation = $verdict->available && $verdict->breakdown !== null ? StayPriceExplanation::of($verdict->breakdown) : null;
        $discount = (int) $explanation?->discountInCents;
        $services = [];

        foreach ($calendar->gridRow($selection->positionId)->services ?? [] as $status) {
            if ($status->isRequired) {
                $services[] = '+ '.$status->service->priceLabelForVisitor($currency).' '.$status->service->name.' ('.__('mandatory').')';
            }
        }

        return new self(
            position: (string) $calendar->gridRow($selection->positionId)?->position->name,
            stay: StayDescription::forNights($calendar->fishery(), $selection->first, $nights),
            nights: trans_choice(':count night|:count nights', $nights, ['count' => $nights]),
            lines: array_map(fn (array $line): array => [
                'label' => $line['label'],
                'amount' => AmountFormatter::forVisitor($line['cents'], $currency),
            ], $explanation->stayLines ?? []),
            discount: $discount > 0 ? '−'.AmountFormatter::forVisitor($discount, $currency) : null,
            total: $explanation === null ? null : AmountFormatter::forVisitor($explanation->stayTotalInCents, $currency),
            services: $services,
            refusal: self::refusal($calendar, $verdict),
            // „Rezerwuj" tylko dla pobytu, który warstwa oferty sprzedaje, i tylko tam, gdzie działa zakup online.
            bookUrl: $explanation === null ? null : OnlineSale::stayUrl(
                $calendar->fishery(),
                new StayPurchaseState($selection->positionId, $selection->first->toDateString(), $nights, $calendar->anglers()),
                $calendar->locale(),
            ),
        );
    }

    /**
     * Odmowa dla wędkarza — brzmienie ze słownika powodów (ten sam co w panelu); przy odmowie konkretnej doby
     * z dopiskiem, o którą dobę chodzi (zajęta doba w środku zakresu).
     */
    private static function refusal(PortalCalendar $calendar, StayOfferVerdict $verdict): ?string
    {
        if ($verdict->available) {
            return null;
        }

        $reason = $verdict->reason;
        $night = $verdict->sellability?->day?->startsOn;
        $day = $night === null ? null : $calendar->dayLabel($night);

        return match (true) {
            $reason === null => __('This stay is not available.'),
            $reason->isOccupancy() => $day === null
                ? __('Part of this stay is already booked. Choose a shorter stay or another term.')
                : __('The night of :day is already booked. Choose a shorter stay or another term.', ['day' => $day]),
            default => $reason->label().($day === null ? '' : ' ('.$day.')'),
        };
    }
}
