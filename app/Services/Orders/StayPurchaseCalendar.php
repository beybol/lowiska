<?php

namespace App\Services\Orders;

use App\Enums\CalendarWindow;
use App\Services\PortalCalendar;
use App\Services\PortalFisheryPage;
use App\Services\PortalRoutes;
use Carbon\CarbonImmutable;

/**
 * Wiersz kalendarza stanowiska w konfiguratorze rezerwacji (zadanie 080, wymaganie C): ten sam tydzień w modelu
 * połówek, te same paski zajętości i ta sama reguła zaznaczania co karta stanowiska w kalendarzu strony łowiska
 * (R286) — bez drugiej implementacji. Pod spodem jest `PortalCalendar` zawężony do jednego stanowiska i jego
 * `PortalCalendarSelection`; ta klasa tłumaczy tylko wynik kliku na stan i adresy KONFIGURATORA.
 *
 * ⚠️ Niczego tu się nie liczy i nie rozstrzyga: wybieralność dób pochodzi z warstwy oferty (przez kalendarz portalu),
 * a o tym, czy pobyt wolno kupić i za ile, mówi `StayConfiguration`. Wiersz to wygoda zmiany terminu w miejscu.
 *
 * ⚠️ Prywatność (046): wiersz idzie przez `PortalCalendar`, więc zajętość pokazuje wyłącznie przy publicznej
 * dostępności (`showsOccupancy()`) i tylko jako geometrię paska, bez danych rezerwacji (R289). Konfigurator działa także
 * przy wyłączonej (`OnlineSale::availableIn()` jej nie wymaga) — wtedy wiersz zajętości nie zdradza.
 *
 * ⚠️ Liczbę łowiących kalendarz rozpoznaje w zakresie SWOJEGO przełącznika (`PortalCalendar::maxAnglers()` — stanowisko
 * bez limitu łowiących daje 1–2), a obsada konfiguratora sięga pojemności stanowiska. Linki dni i akcje niosą stan
 * KONFIGURATORA, więc obsada w wierszu nie ginie — nie czytaj stąd liczby łowiących z kalendarza. Komórki
 * i wybieralność dób liczą się jednak dla liczby łowiących KALENDARZA: przy obsadzie spoza przełącznika i cenniku
 * z warunkiem liczby łowiących (`PriceRule::anglers_count`) wiersz może odbiegać od wyceny konfiguratora. Znane
 * ograniczenie (`TODO.md`); o tym, czy pobyt wolno kupić i za ile, rozstrzyga zawsze `StayConfiguration`.
 */
final class StayPurchaseCalendar
{
    private function __construct(
        private readonly StayConfiguration $configuration,
        private readonly PortalCalendar $calendar,
        private readonly string $locale,
    ) {}

    /**
     * @param  string|null  $week  tydzień wiersza z adresu albo z komponentu (dane od klienta); pusty, nieczytelny
     *                             albo spoza okna sprzedaży = tydzień pierwszej doby pobytu
     */
    public static function for(StayConfiguration $configuration, ?string $week, string $locale): self
    {
        // Osobna instancja łowiska: kalendarz dostaje relację `positions` zawężoną do tego jednego stanowiska.
        $fishery = PortalFisheryPage::loadForCalendar(clone $configuration->fishery, (int) $configuration->position->getKey());
        $state = $configuration->state;

        $build = fn (string $weekOf): PortalCalendar => PortalCalendar::fromState($fishery, [
            'week' => $weekOf,
            'anglers' => (string) $state->anglers,
            'position' => (string) $state->position,
            'from' => (string) $state->from,
            'nights' => (string) $state->nights,
        ], $locale);

        $calendar = $build(filled($week) ? (string) $week : (string) $state->from);
        $wanted = $calendar->parseDay($week);

        // Tydzień nieczytelny albo spoza okna spadłby do domyślnego tygodnia łowiska — tu domyślny jest tydzień pobytu.
        if (filled($week) && ($wanted === null || ! CalendarWindow::Week->startFor($wanted)->equalTo($calendar->week()))) {
            $calendar = $build((string) $state->from);
        }

        return new self($configuration, $calendar, $locale);
    }

    /** Tydzień wiersza do adresu i do stanu komponentu — `null`, gdy to tydzień pierwszej doby (wartość domyślna). */
    public function week(): ?string
    {
        return $this->calendar->week()->equalTo(CalendarWindow::Week->startFor($this->configuration->first))
            ? null
            : $this->calendar->week()->toDateString();
    }

    /**
     * Dane widoku częściowego `portal.partials.calendar-week-row` — `null`, gdy stanowisko nie ma wiersza w siatce
     * (nie mieści wybranej liczby łowiących). Każdy klikalny dzień niesie adres konfiguratora PO kliknięciu i akcję
     * komponentu prowadzącą do tego samego stanu (R287).
     *
     * @return array{days: array<int, CarbonImmutable>, cells: list<array<string, mixed>>, bars: list<array<string, mixed>>, selectionBar: array<string, mixed>|null, links: list<array{href: string, action: string, label: string, pending: array<string, mixed>|null}|null>, previous: array{href: string, action: string}|null, next: array{href: string, action: string}|null}|null
     */
    public function row(): ?array
    {
        $row = $this->calendar->rows()[0] ?? null;

        if ($row === null || $row['cells'] === []) {
            return null;
        }

        $links = [];

        foreach ($row['cells'] as $cell) {
            $click = $this->clickOn((string) $cell['date']);

            $links[] = $click === null ? null : [
                'href' => $this->url($click['state'], $this->week()),
                'action' => "selectDay('".$cell['date']."')",
                'label' => $this->calendar->dayLabel($this->calendar->parseDay($cell['date']) ?? $this->calendar->week()),
                'pending' => $click['pending'],
            ];
        }

        return [
            'days' => $this->calendar->days(),
            'cells' => $row['cells'],
            'bars' => $row['bars'],
            'selectionBar' => $this->calendar->selection()->bar((int) $this->configuration->position->getKey()),
            'links' => $links,
            'previous' => $this->weekLink($this->calendar->previousWeek()),
            'next' => $this->weekLink($this->calendar->nextWeek()),
        ];
    }

    /**
     * Stan konfiguratora po kliknięciu dnia w wierszu — `null`, gdy dzień nie reaguje. Obsada, usługi i pozwolenie
     * zostają; zmienia się wyłącznie termin.
     */
    public function click(mixed $date): ?StayPurchaseState
    {
        return $this->clickOn($date)['state'] ?? null;
    }

    /**
     * „Zmień termin" (R293): kalendarz strony łowiska z tygodniem pierwszej doby, stanowiskiem, liczbą łowiących
     * i zaznaczeniem. Osoby towarzyszące, usługi i pozwolenie nie wracają do kalendarza — wybór stamtąd to nowy zakup.
     *
     * Adres składa `PortalCalendar::url()` — jedyny dom adresów kalendarza: ten sam widok ma jeden adres (tydzień
     * domyślny do niego nie trafia), także gdy prowadzi do niego konfigurator. ⚠️ Liczba łowiących idzie taka, jaką
     * wybrał wędkarz; kalendarz strony przyjmie ją, o ile mieści się w jego przełączniku (`PortalCalendar::maxAnglers()`
     * po wszystkich stanowiskach) — wartość spoza zakresu spada tam do jednego łowiącego jak każda inna błędna.
     */
    public function changeDatesUrl(): string
    {
        $state = $this->configuration->state;

        return $this->calendar->url([
            'week' => CalendarWindow::Week->startFor($this->configuration->first)->toDateString(),
            'anglers' => $state->anglers === 1 ? null : $state->anglers,
            'position' => $state->position,
            'from' => $state->from,
            'nights' => $state->nights,
        ]);
    }

    /**
     * @return array{state: StayPurchaseState, pending: array<string, mixed>|null}|null
     */
    private function clickOn(mixed $date): ?array
    {
        $day = $this->calendar->parseDay($date);
        $click = $day === null ? null : $this->calendar->selection()->click((int) $this->configuration->position->getKey(), $day);

        if ($click === null) {
            return null;
        }

        // Klik bez liczby dób to pierwszy klik (pobyt z adresu nie był zaznaczeniem — np. miniona pierwsza doba):
        // długość dobiera warstwa oferty, tak jak w kalendarzu strony łowiska (R283).
        $next = $click['state']['nights'] !== null
            ? $click['state']
            : $this->calendar->with($click['state'])->selection()->state();

        // Klik w dzień przyjazdu zdjąłby zaznaczenie — konfigurator zawsze ma termin, więc ten dzień nie reaguje.
        if ($next['from'] === null || $next['nights'] === null) {
            return null;
        }

        return [
            'state' => $this->configuration->state->withStay($next['from'], (int) $next['nights']),
            'pending' => $click['pending'],
        ];
    }

    /**
     * @return array{href: string, action: string}|null
     */
    private function weekLink(?CarbonImmutable $week): ?array
    {
        if ($week === null) {
            return null;
        }

        $ofStay = $week->equalTo(CalendarWindow::Week->startFor($this->configuration->first));

        return [
            'href' => $this->url($this->configuration->state, $ofStay ? null : $week->toDateString()),
            'action' => "showWeek('".$week->toDateString()."')",
        ];
    }

    private function url(StayPurchaseState $state, ?string $week): string
    {
        return PortalRoutes::stayPurchaseUrl($this->configuration->fishery, $state, $this->locale, $week);
    }
}
