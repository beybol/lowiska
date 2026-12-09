<?php

namespace App\Services;

use App\Services\Orders\StayPurchaseState;
use Carbon\CarbonImmutable;

/**
 * Zaznaczony pobyt w kalendarzu portalu (zadanie 080): rozpoznanie stanu z adresu, stan po kliknięciu komórki, kształt
 * paska i panel zaznaczenia. Reguła kliku jest wspólna z panelem właściciela (`StayRangeSelection`); ta klasa dokłada
 * to, co w portalu inne — pierwszy klik zaznacza najkrótszy sprzedawalny pobyt (R283), a zaznaczenie przeżywa zmianę
 * tygodnia.
 *
 * ⚠️ **Niczego tu się nie liczy** (`strona-publiczna.md` §1): „od tej doby da się zacząć pobyt", „doba może należeć
 * do pobytu" i wycena zakresu pochodzą z warstwy oferty (`SaleCalendarCell`, `StayOffer`), w trybie zajętości siatki
 * (R289) — przy wyłączonej publicznej dostępności zajęta doba jest tu wybieralna i nie daje odmowy.
 *
 * ⚠️ **Stan to dane od klienta.** Stanowisko musi być wśród widocznych wierszy siatki (R288), pierwsza doba nie może
 * być miniona, liczba dób mieści się w granicy konfiguratora. Cokolwiek innego to brak zaznaczenia, nigdy błąd.
 *
 * Stan w adresie (R279): `position` — ID stanowiska, `from` — pierwsza doba, `nights` — liczba dób, `ticket` — zaznaczony
 * cały DZIEŃ (zadanie 086).
 * - `position` + `from` + `ticket=1` — w łowisku z dniówkami pierwszy klik zaznacza dzień (085-R9); okno ma wtedy
 *   „Kup dniówkę" i „Zarezerwuj dobę" (`PortalDayPanel`), a klik w kolejny dzień tego wiersza zaznacza pobyt w połówkach;
 * - `position` + `from` + `nights` — zaznaczony zakres;
 * - `position` + `from` — pierwszy klik: długość dobiera warstwa oferty (najkrótszy pobyt albo pakiet od jego
 *   pierwszej doby);
 * - samo `position` — stanowisko oglądane na telefonie (karta z wierszem tygodnia), bez zaznaczenia.
 */
final class PortalCalendarSelection
{
    private bool $resolved = false;

    private ?StayRangeSelection $current = null;

    private StayOffer|false|null $offer = false;

    private PortalSelectionPanel|false|null $panel = false;

    /** @var array<string, bool> doba (data ISO) → czy może należeć do pobytu; liczone raz na render (R287) */
    private array $joinable = [];

    public function __construct(
        private readonly PortalCalendar $calendar,
        private readonly ?string $position,
        private readonly ?string $from,
        private readonly ?string $nights,
        private readonly ?string $ticket = null,
    ) {}

    /** Stanowisko z adresu — wyłącznie ID widocznego wiersza siatki; inaczej `null`. */
    public function positionId(): ?int
    {
        $id = self::number($this->position, PHP_INT_MAX);

        return $id !== null && $this->calendar->gridRow($id) !== null ? $id : null;
    }

    public function current(): ?StayRangeSelection
    {
        if (! $this->resolved) {
            $this->current = $this->resolve();
            $this->resolved = true;
        }

        return $this->current;
    }

    /**
     * ROZPOZNANY stan zaznaczenia pod kluczami technicznymi — z niego powstają adresy i stan komponentu.
     *
     * @return array{position: string|null, from: string|null, nights: string|null, ticket: string|null}
     */
    public function state(): array
    {
        $current = $this->current();
        $positionId = $this->positionId();

        return $current !== null
            ? self::stateOf($current)
            : self::viewing($positionId);
    }

    /**
     * Kliknięcie komórki widocznego tygodnia: stan PO kliknięciu i kształt przyszłego paska (ślad kliku na czas
     * żądania). `null` — komórka nie reaguje. Z tego samego wyniku powstaje `href` komórki i akcja komponentu (R287).
     *
     * @return array{state: array{position: string|null, from: string|null, nights: string|null, ticket: string|null}, pending: array{column: int, span: int, starts_before: bool, ends_after: bool}|null}|null
     */
    public function click(int $positionId, CarbonImmutable $day): ?array
    {
        $cell = $this->calendar->gridCell($positionId, $day);

        if ($cell === null) {
            return null;
        }

        $current = $this->current();

        if ($current !== null && $current->positionId === $positionId) {
            // Łowisko z dniówkami (zadanie 086): klik poza zakresem, od którego pobytu nie da się wydłużyć, zaznacza dzień.
            $next = StayRangeSelection::click(
                $current,
                $positionId,
                $day,
                fn (CarbonImmutable $night): bool => $this->canJoin($night),
                dayMode: $this->dayMode(),
                dayFree: fn (CarbonImmutable $date): bool => $this->dayClickable($positionId, $date),
            );

            return match (true) {
                // Klik w dzień przyjazdu zdejmuje zakres; stanowisko zostaje oglądane (karta na telefonie się nie zamyka).
                $next === null => ['state' => self::viewing($positionId), 'pending' => null],
                // Bez zmiany albo ponad najdłuższy pobyt, jaki przyjmuje konfigurator — komórka nie reaguje.
                $next->equals($current), $next->nights() > StayPurchaseState::MAX_NIGHTS => null,
                default => ['state' => self::stateOf($next), 'pending' => $this->barOf($next)],
            };
        }

        // Łowisko z dniówkami: pierwszy klik zaznacza cały dzień (zadanie 086, 085-R9).
        if ($this->dayMode()) {
            $whole = new StayRangeSelection($positionId, $day, $day, true);

            return $this->dayClickable($positionId, $day) || ($cell->canStartStay() && $day >= $this->calendar->today())
                ? ['state' => self::stateOf($whole), 'pending' => $this->barOf($whole)]
                : null;
        }

        // Pierwszy klik w tym wierszu: adres niesie stanowisko i dobę, długość dobierze warstwa oferty (R283).
        if ($day < $this->calendar->today() || ! $cell->canStartStay()) {
            return null;
        }

        return [
            'state' => ['position' => (string) $positionId, 'from' => $day->toDateString(), 'nights' => null, 'ticket' => null],
            'pending' => $cell->sellable && $cell->nights !== null
                ? $this->barOf(StayRangeSelection::of($positionId, $day, $cell->nights))
                : null,
        ];
    }

    /**
     * Dotknięcie stanowiska na liście doby (telefon, R286): pierwszy klik w wybraną dobę; gdy od niej nie da się
     * zacząć pobytu — sama karta z wierszem tygodnia. Ponowne dotknięcie stanowiska bez zaznaczenia zamyka kartę;
     * z zaznaczeniem nie robi nic (`null`) — zakres zdejmuje ✕ panelu zaznaczenia.
     *
     * @return array{position: string|null, from: string|null, nights: string|null, ticket: string|null}|null
     */
    public function tap(int $positionId): ?array
    {
        if ($this->calendar->gridRow($positionId) === null) {
            return null;
        }

        if ($this->positionId() === $positionId) {
            return $this->current() !== null ? null : self::viewing(null);
        }

        return $this->click($positionId, $this->calendar->selectedDay())['state'] ?? self::viewing($positionId);
    }

    /**
     * Pasek zaznaczenia w wierszu stanowiska (model połówek: od połowy dnia przyjazdu do połowy dnia wyjazdu),
     * przycięty do widocznego tygodnia — `null`, gdy to nie ten wiersz albo żadna doba pobytu nie leży w tygodniu.
     *
     * @return array{column: int, span: int, starts_before: bool, ends_after: bool}|null
     */
    public function bar(int $positionId): ?array
    {
        $current = $this->current();

        return $current !== null && $current->positionId === $positionId ? $this->barOf($current) : null;
    }

    /**
     * Kolumna (0–6), przy której staje dymek zaznaczenia na komputerze — widoczna część paska. `null` = zaznaczenie
     * jest poza widocznym tygodniem: dymek zaczepia się wtedy o etykietę wiersza stanowiska (R285).
     */
    public function anchorColumn(): ?int
    {
        $current = $this->current();

        return $current === null ? null : ($this->barOf($current)['column'] ?? null);
    }

    /** Panel zaznaczenia — opis pobytu, wycena albo odmowa z warstwy oferty; `null` bez zaznaczenia i dla dnia. */
    public function panel(): ?PortalSelectionPanel
    {
        if ($this->panel === false) {
            $current = $this->current();
            $offer = $this->offer();

            $this->panel = $current === null || $current->day || $offer === null
                ? null
                : PortalSelectionPanel::for($this->calendar, $current, $offer);
        }

        return $this->panel;
    }

    /** Okno zaznaczonego dnia — „Kup dniówkę" i „Zarezerwuj dobę" (zadanie 086); `null`, gdy zaznaczony nie jest dzień. */
    public function dayPanel(): ?PortalDayPanel
    {
        $current = $this->current();

        return $current !== null && $current->day ? PortalDayPanel::for($this->calendar, $current) : null;
    }

    // ------------------------------------------------------------------ wnętrze

    private function resolve(): ?StayRangeSelection
    {
        $positionId = $this->positionId();
        $first = $this->calendar->parseDay($this->from);

        if ($positionId === null || $first === null || $first < $this->calendar->today()) {
            return null;
        }

        // Zaznaczony dzień (zadanie 086) — tylko w łowisku, które sprzedaje dniówki.
        if ($this->ticket === '1' && $this->nights === null) {
            return $this->dayMode() ? new StayRangeSelection($positionId, $first, $first, true) : null;
        }

        if ($this->nights === null) {
            return $this->firstClick($positionId, $first);
        }

        $nights = self::number($this->nights, StayPurchaseState::MAX_NIGHTS);

        return $nights === null ? null : StayRangeSelection::of($positionId, $first, $nights);
    }

    /**
     * Pierwszy klik (R283): komórka sprzedawalna → jej najkrótszy pobyt; „zacznij wcześniej" → pakiet od jego
     * pierwszej doby (może leżeć w poprzednim tygodniu); inaczej nic.
     */
    private function firstClick(int $positionId, CarbonImmutable $night): ?StayRangeSelection
    {
        [$nights, $earlier] = $this->shortestFrom($positionId, $night);

        if ($nights !== null) {
            return StayRangeSelection::of($positionId, $night, $nights);
        }

        if ($earlier === null || $earlier < $this->calendar->today()) {
            return null;
        }

        [$bundleNights] = $this->shortestFrom($positionId, $earlier);

        return $bundleNights === null ? null : StayRangeSelection::of($positionId, $earlier, $bundleNights);
    }

    /** Łowisko sprzedaje dniówki — pierwszy klik zaznacza dzień (zadanie 086). */
    private function dayMode(): bool
    {
        return $this->calendar->dayTickets()->enabled();
    }

    /** Dzień, który da się zaznaczyć jako sam dzień — dniówka sprzedawalna (zajętość w trybie siatki). */
    private function dayClickable(int $positionId, CarbonImmutable $day): bool
    {
        return $this->calendar->dayTickets()->sellable($positionId, $day);
    }

    /**
     * Najkrótszy pobyt od tej doby: z komórki siatki, a poza widocznym tygodniem — z warstwy oferty stanowiska.
     *
     * @return array{0: int|null, 1: CarbonImmutable|null} liczba dób (`null` = od tej doby nie da się zacząć) i początek pakietu
     */
    private function shortestFrom(int $positionId, CarbonImmutable $night): array
    {
        $cell = $this->calendar->gridCell($positionId, $night);

        if ($cell !== null) {
            return [$cell->sellable ? $cell->nights : null, $cell->startEarlierOn];
        }

        $verdict = $this->offer()?->shortestOffer($night, $this->calendar->anglers());

        return [$verdict?->available === true ? $verdict->nights : null, $verdict?->startEarlierOn];
    }

    /**
     * Czy doba może należeć do zaznaczanego pobytu (R282) — pytanie do warstwy oferty stanowiska zaznaczenia, raz na
     * dobę i render, także dla dób spoza widocznego tygodnia. Doby minione i dalsze od pierwszej doby niż najdłuższy
     * pobyt konfiguratora nie są wybieralne (zaznaczenie nie rośnie bez końca).
     */
    private function canJoin(CarbonImmutable $night): bool
    {
        $current = $this->current();

        if ($current === null
            || $night < $this->calendar->today()
            || abs((int) $current->first->diffInDays($night)) >= StayPurchaseState::MAX_NIGHTS) {
            return false;
        }

        return $this->joinable[$night->toDateString()]
            ??= $this->offer()?->nightCanJoinStay($night, $this->calendar->anglers()) ?? false;
    }

    /** Warstwa oferty stanowiska z adresu — jedna instancja na render. */
    private function offer(): ?StayOffer
    {
        if ($this->offer === false) {
            $positionId = $this->positionId();
            $this->offer = $positionId === null ? null : $this->calendar->offerFor($positionId);
        }

        return $this->offer;
    }

    /**
     * @return array{column: int, span: int, starts_before: bool, ends_after: bool}|null
     */
    private function barOf(StayRangeSelection $selection): ?array
    {
        $week = $this->calendar->week();
        $weekEnd = $week->addDays(6);

        // Zaznaczony dzień: prostokąt jednej komórki, bez ukosów (zadanie 086).
        if ($selection->day) {
            return $selection->first < $week || $selection->first > $weekEnd
                ? null
                : ['column' => (int) $week->diffInDays($selection->first), 'span' => 1, 'starts_before' => true, 'ends_after' => true];
        }
        $departure = $selection->departure();

        if ($departure < $week || $selection->first > $weekEnd) {
            return null;
        }

        $from = $selection->first < $week ? $week : $selection->first;
        $to = $departure > $weekEnd ? $weekEnd : $departure;

        return [
            'column' => (int) $week->diffInDays($from),
            // Pasek dotyka dnia wyjazdu (jego pierwszej połowy), więc liczy dni, nie doby.
            'span' => (int) $from->diffInDays($to) + 1,
            'starts_before' => $selection->first < $week,
            'ends_after' => $departure > $weekEnd,
        ];
    }

    /**
     * @return array{position: string, from: string, nights: string|null, ticket: string|null}
     */
    private static function stateOf(StayRangeSelection $selection): array
    {
        return [
            'position' => (string) $selection->positionId,
            'from' => $selection->first->toDateString(),
            'nights' => $selection->day ? null : (string) $selection->nights(),
            'ticket' => $selection->day ? '1' : null,
        ];
    }

    /**
     * Stanowisko oglądane bez zaznaczenia (karta na telefonie) — albo nic, gdy `null`.
     *
     * @return array{position: string|null, from: null, nights: null, ticket: null}
     */
    private static function viewing(?int $positionId): array
    {
        return ['position' => $positionId === null ? null : (string) $positionId, 'from' => null, 'nights' => null, 'ticket' => null];
    }

    /** Dodatnia liczba całkowita z adresu, nie większa niż `$max` — inaczej `null`. */
    private static function number(?string $raw, int $max): ?int
    {
        if ($raw === null || preg_match('/^[1-9][0-9]{0,9}$/', $raw) !== 1) {
            return null;
        }

        return (int) $raw <= $max ? (int) $raw : null;
    }
}
