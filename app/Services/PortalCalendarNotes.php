<?php

namespace App\Services;

use App\Models\AvailabilityBlock;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Str;

/**
 * To, co kalendarz portalu pokazuje NAD siatką tygodnia: pas „Pakiety" i notki o ograniczeniach oraz usługach
 * obowiązkowych wspólnych dla wielu stanowisk — plus brzmienie zawieszenia cechy, wspólne z nagłówkiem wiersza.
 *
 * Wydzielone z `PortalCalendar` (zadanie 080), żeby dokładanie zaznaczenia zakresu nie podnosiło jego złożoności.
 * Klasa niczego nie rozstrzyga: czyta siatkę `SaleCalendar` (werdykty „zacznij wcześniej", zawieszenia, stany usług)
 * i składa z niej tekst — reguły sprzedaży zostają w warstwie oferty (`strona-publiczna.md` §1).
 */
final class PortalCalendarNotes
{
    /**
     * Pas „Pakiety" — z werdyktów „zacznij wcześniej" widocznych wierszy (033, Rozstrzygnięcie 4).
     * Portal tylko czyta werdykty: pakiet to doby, które warstwa oferty kazała zacząć wcześniej,
     * razem z dobą początku.
     *
     * @param  Closure(CarbonImmutable): string  $dayLabel  etykieta dnia w języku kalendarza
     * @return list<array{from: int, to: int, label: string}> indeksy dni tygodnia (0–6) i opis
     */
    public static function packages(SaleCalendarGrid $grid, CarbonImmutable $week, Closure $dayLabel): array
    {
        $bands = [];
        $weekEnd = $week->addDays(6);

        foreach (self::packageRanges($grid) as $range) {
            $start = $range['start'];
            $last = $range['last'];

            $bands[] = [
                'from' => (int) $week->diffInDays($start < $week ? $week : $start),
                'to' => (int) $week->diffInDays(min($last, $weekEnd)),
                'label' => $start < $week
                    ? __('bundle from :start', ['start' => $dayLabel($start)])
                    : __('bundle :start – :end', ['start' => $dayLabel($start), 'end' => $dayLabel($last->addDay())]),
            ];
        }

        usort($bands, fn (array $a, array $b): int => $a['from'] <=> $b['from']);

        return $bands;
    }

    /**
     * Notki nad siatką: ograniczenie albo usługa obowiązkowa obejmująca WIELE widocznych stanowisk
     * (§3.1) — jedna notka z zakresem stanowisk zamiast tego samego znacznika w każdym wierszu.
     *
     * @return list<string>
     */
    public static function notes(SaleCalendarGrid $grid, ?string $currency): array
    {
        $blocks = [];
        $services = [];

        foreach ($grid->rows as $row) {
            foreach ($row->suspensions as $block) {
                $blocks[(int) $block->id]['block'] = $block;
                $blocks[(int) $block->id]['labels'][] = $row->position->name;
            }

            foreach ($row->services as $status) {
                if ($status->isRequired) {
                    $services[(int) $status->service->id]['service'] = $status->service;
                    $services[(int) $status->service->id]['labels'][] = $row->position->name;
                }
            }
        }

        $notes = [];

        foreach (self::shared($blocks) as $entry) {
            $notes[] = self::positionsText($entry['labels']).': '.self::suspensionText($entry['block']);
        }

        foreach (self::shared($services) as $entry) {
            $notes[] = self::positionsText($entry['labels']).': + '.$entry['service']->priceLabelForVisitor($currency)
                .' '.$entry['service']->name.' ('.__('mandatory').')';
        }

        return $notes;
    }

    /** „brak prądu — do 20.05" albo powód podany przez łowisko, gdy jest widoczny dla wędkarzy. */
    public static function suspensionText(AvailabilityBlock $block): string
    {
        $text = $block->reason_visible && filled($block->reason)
            ? (string) $block->reason
            : __('no :feature', ['feature' => Str::lower((string) $block->attribute?->name)]);

        return $text.' — '.($block->ends_on === null
            ? __('until further notice')
            : __('until :date', ['date' => $block->ends_on->format('d.m')]));
    }

    /**
     * Pakiety widoczne w siatce: doba początku i ostatnia doba, którą warstwa oferty do niego przypisała.
     *
     * @return array<string, array{start: CarbonImmutable, last: CarbonImmutable}>
     */
    private static function packageRanges(SaleCalendarGrid $grid): array
    {
        $ranges = [];

        foreach ($grid->rows as $row) {
            foreach ($row->cells as $cell) {
                if ($cell->startEarlierOn === null) {
                    continue;
                }

                $key = $cell->startEarlierOn->toDateString();
                $ranges[$key] = [
                    'start' => $cell->startEarlierOn,
                    'last' => max($ranges[$key]['last'] ?? $cell->night, $cell->night),
                ];
            }
        }

        return $ranges;
    }

    /**
     * Tylko wpisy wspólne dla więcej niż jednego stanowiska — pojedyncze zostają znacznikiem w wierszu.
     *
     * @template T of array{labels: list<string>}
     *
     * @param  array<int, T>  $entries
     * @return list<T>
     */
    private static function shared(array $entries): array
    {
        return array_values(array_filter($entries, fn (array $entry): bool => count($entry['labels']) > 1));
    }

    /**
     * „St. 22–40" dla ciągłego zakresu etykiet liczbowych, inaczej lista.
     *
     * @param  list<string>  $labels
     */
    private static function positionsText(array $labels): string
    {
        usort($labels, 'strnatcasecmp');

        return __('pos. :label', ['label' => count($labels) > 3
            ? $labels[0].'–'.$labels[count($labels) - 1]
            : implode(', ', $labels)]);
    }
}
