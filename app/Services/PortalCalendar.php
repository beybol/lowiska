<?php

namespace App\Services;

use App\Enums\CalendarWindow;
use App\Enums\PositionAttributeType;
use App\Enums\PriceRuleKind;
use App\Enums\SaleUnavailabilityReason;
use App\Models\Fishery;
use App\Models\Position;
use App\Models\PositionAttributeValue;
use App\Models\PositionGroup;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Kalendarz portalu wędkarza — płaska siatka stanowisk na jeden tydzień (zadanie 033, portal-v3 §3).
 *
 * ⚠️ **Komórki pochodzą WYŁĄCZNIE z `SaleCalendar`, a ten pyta warstwę oferty** (ADR-015, `cennik.md`
 * §5). Ta klasa czyta stan z adresu, wybiera stanowiska po filtrach, formatuje werdykty dla wędkarza
 * i składa pas pakietów z werdyktów „zacznij wcześniej". Żadnej reguły sprzedaży tu nie ma.
 *
 * ⚠️ **Stan jest w adresie** (ADR-038): tydzień, łowiący, grupa, cechy, na telefonie doba oraz zaznaczony pobyt
 * (stanowisko, pierwsza doba, liczba dób — rozpoznaje go `PortalCalendarSelection`). Nieznane albo błędne wartości
 * spadają do domyślnych, nigdy do błędu. Nazwy parametrów zależą od języka i mają jeden dom —
 * `PortalRoutes::CALENDAR_PARAMS`. Klasa nie zna Livewire: komponent podaje jej stan i woła te same metody,
 * z których powstają adresy linków.
 *
 * Stanowiska wycofane są ukryte (033, Rozstrzygnięcie 3); stanowisko o mniejszej pojemności niż
 * wybrana liczba łowiących dostaje komunikat na cały wiersz i nie jest pytane o werdykty.
 */
final class PortalCalendar
{
    /** Stan bez zaznaczenia i bez oglądanego stanowiska — nadpisanie dla `url()` i `with()`. */
    public const NO_SELECTION = ['position' => null, 'from' => null, 'nights' => null, 'ticket' => null];

    /** @var array<string, string> */
    private array $state;

    private CarbonImmutable $week;

    private int $anglers;

    private ?string $group = null;

    /** @var list<string> */
    private array $features = [];

    private ?SaleCalendarGrid $grid = null;

    /** @var array<int, SaleCalendarRow>|null wiersze siatki po ID stanowiska */
    private ?array $gridRows = null;

    private ?SaleCalendar $saleCalendar = null;

    private ?PortalCalendarSelection $selection = null;

    private ?PortalDayTickets $dayTickets = null;

    /** Domyślny tydzień — liczony RAZ: woła go każdy link siatki przez `url()` (038, N+1). */
    private ?CarbonImmutable $defaultWeek = null;

    /** Koniec ostatniego okresu sprzedaży — `false` = jeszcze nie sprawdzono. */
    private CarbonImmutable|false|null $lastSeasonEnd = false;

    /**
     * @param  Fishery  $fishery  łowisko z relacjami z `PortalFisheryPage::load()` (stanowiska w sprzedaży,
     *                            ich grupy i wartości cech, okresy sprzedaży)
     * @param  array<string, mixed>  $query  zapytanie żądania
     * @param  FisheryRulesSummary|null  $rules  wyciąg zasad współdzielony ze stroną łowiska; `null` = własny
     */
    public function __construct(
        private readonly Fishery $fishery,
        array $query,
        private readonly string $locale,
        private ?FisheryRulesSummary $rules = null,
        ?SaleCalendar $saleCalendar = null,
    ) {
        $this->saleCalendar = $saleCalendar;
        $this->state = PortalRoutes::calendarStateFrom($query, $locale);
        $this->week = $this->resolveWeek($this->state['week'] ?? null);
        $this->anglers = $this->resolveAnglers($this->state['anglers'] ?? null);
        $this->group = $this->resolveGroup($this->state['group'] ?? null);
        $this->features = $this->resolveFeatures($this->state['features'] ?? null);
    }

    /**
     * Kalendarz ze stanu pod kluczami TECHNICZNYMI (`week`, `anglers`, … — właściwości komponentu Livewire). Wartości
     * są danymi od klienta tak samo jak zapytanie żądania i przechodzą to samo rozpoznanie.
     *
     * @param  array<string, mixed>  $state
     */
    public static function fromState(
        Fishery $fishery,
        array $state,
        string $locale,
        ?FisheryRulesSummary $rules = null,
        ?SaleCalendar $saleCalendar = null,
    ): self {
        $strings = array_filter($state, fn (mixed $value): bool => is_string($value));

        return new self($fishery, PortalRoutes::calendarQueryFor($strings, $locale), $locale, $rules, $saleCalendar);
    }

    /**
     * Kalendarz po zmianie stanu — to samo, co wejście pod adres `url($overrides)`; z tej metody korzysta komponent
     * po akcji użytkownika.
     *
     * Siatka przechodzi do nowej instancji, gdy zmiana jej nie dotyczy (zaznaczenie, doba oglądana na telefonie) —
     * klik w komórkę nie liczy werdyktów drugi raz. Zaznaczenie, którego zmiana nie nadpisuje, przenosi się w postaci
     * z adresu: nowa instancja i tak je rozpoznaje (R288), a siatka opuszczanego tygodnia nie musi po to powstawać.
     *
     * @param  array<string, string|int|null>  $overrides
     */
    public function with(array $overrides): self
    {
        $selection = [...self::NO_SELECTION, ...array_intersect_key($this->state, self::NO_SELECTION)];
        $next = self::fromState($this->fishery, $this->compose($selection, $overrides), $this->locale, $this->rules, $this->saleCalendar);

        if ($next->week->equalTo($this->week) && $next->anglers === $this->anglers && $next->group === $this->group && $next->features === $this->features) {
            $next->grid = $this->grid;
            $next->gridRows = $this->gridRows;
        }

        return $next;
    }

    // ------------------------------------------------------------------ stan i adresy

    /**
     * Czy portal pokazuje zajętość — ustawienie łowiska (`public_availability_enabled`, zadanie 045/046).
     */
    public function showsOccupancy(): bool
    {
        return $this->fishery->showsOccupancyInPortal();
    }

    /** Wyciąg zasad nad siatką — ta sama instancja co w Cenniku, gdy podała ją strona łowiska. */
    public function rules(): FisheryRulesSummary
    {
        return $this->rules ??= new FisheryRulesSummary($this->fishery);
    }

    public function week(): CarbonImmutable
    {
        return $this->week;
    }

    /** @return array<int, CarbonImmutable> */
    public function days(): array
    {
        return array_map(fn (int $i): CarbonImmutable => $this->week->addDays($i), range(0, 6));
    }

    public function anglers(): int
    {
        return $this->anglers;
    }

    /**
     * ROZPOZNANY stan pod kluczami technicznymi, z nadpisaniami — `null` usuwa wartość. Domyślne wartości nie wchodzą
     * do stanu, żeby jeden widok nie miał wielu adresów. Zaznaczenie pochodzi z rozpoznanego zakresu: stan błędny albo
     * niewidoczny (R288) znika przy pierwszym przejściu.
     *
     * ⚠️ Z tej metody powstają i adresy linków (`url()`), i stan komponentu po akcji — link bez skryptu i kliknięcie
     * przechwycone przez Livewire prowadzą do tego samego widoku (ADR-038, reguła 4).
     *
     * @param  array<string, string|int|null>  $overrides
     * @return array<string, string>
     */
    public function state(array $overrides = []): array
    {
        return $this->compose($this->selection()->state(), $overrides);
    }

    /**
     * @param  array{position: string|null, from: string|null, nights: string|null}  $selection
     * @param  array<string, string|int|null>  $overrides
     * @return array<string, string>
     */
    private function compose(array $selection, array $overrides): array
    {
        $state = [
            'week' => $this->week->toDateString(),
            'anglers' => $this->anglers === 1 ? null : (string) $this->anglers,
            'group' => $this->group,
            'features' => $this->features === [] ? null : implode(',', $this->features),
            'day' => $this->viewedDay()?->toDateString(),
            ...$selection,
        ];

        foreach ($overrides as $key => $value) {
            $state[$key] = $value === null ? null : (string) $value;
        }

        if ($state['week'] === $this->defaultWeek()->toDateString()) {
            $state['week'] = null;
        }

        return array_filter($state, fn (?string $value): bool => $value !== null && $value !== '');
    }

    /**
     * Adres kalendarza z nadpisanym stanem — patrz `state()`.
     *
     * @param  array<string, string|int|null>  $overrides
     */
    public function url(array $overrides = [], ?string $locale = null, bool $anchor = true): string
    {
        $locale ??= $this->locale;
        $query = PortalRoutes::calendarQueryFor($this->state($overrides), $locale);
        $base = (string) PortalRoutes::fisheryUrl($this->fishery, $locale);

        return $base.($query === [] ? '' : '?'.http_build_query($query)).($anchor ? '#'.PortalRoutes::CALENDAR_ANCHOR[$locale] : '');
    }

    /**
     * Adresy przełącznika języka dla BIEŻĄCEGO stanu — komponent odświeża nimi nagłówek po każdej zmianie, bo układ
     * strony renderuje się tylko raz (zadanie 080).
     *
     * @return array<string, string>
     */
    public function languageUrls(): array
    {
        $urls = [];

        foreach (PortalRoutes::LOCALES as $locale) {
            $urls[$locale] = $this->url([], $locale, false);
        }

        return $urls;
    }

    /**
     * Tydzień wstecz — `null`, gdy to już bieżący. Zaznaczony pobyt PRZEŻYWA zmianę tygodnia (pobyt przez granicę
     * tygodnia, zadanie 080); doba oglądana na telefonie wraca do domyślnej.
     */
    public function previousWeek(): ?CarbonImmutable
    {
        $previous = $this->week->subWeek();

        return $previous < CalendarWindow::Week->startFor($this->today()) ? null : $previous;
    }

    /** Tydzień naprzód — `null` za końcem ostatniego okresu sprzedaży. */
    public function nextWeek(): ?CarbonImmutable
    {
        $next = $this->week->addWeek();
        $lastSeasonEnd = $this->lastSeasonEnd();

        return $lastSeasonEnd !== null && $next > $lastSeasonEnd ? null : $next;
    }

    /** @return array{week: string, day: null} */
    public function weekState(CarbonImmutable $week): array
    {
        return ['week' => $week->toDateString(), 'day' => null];
    }

    /** Grupa kliknięta ponownie się wyłącza. @return array{group: string|null} */
    public function groupState(string $slug): array
    {
        return ['group' => $this->group === $slug ? null : $slug];
    }

    /** Cecha kliknięta ponownie się wyłącza; cechy łączą się przez I. @return array{features: string|null} */
    public function featureState(string $key): array
    {
        $toggled = $this->toggledFeatures($key);

        return ['features' => $toggled === [] ? null : implode(',', $toggled)];
    }

    /** „Wszystkie" — reset grupy i cech naraz. @return array{group: null, features: null} */
    public function resetFiltersState(): array
    {
        return ['group' => null, 'features' => null];
    }

    /** @return list<string> */
    private function toggledFeatures(string $key): array
    {
        return in_array($key, $this->features, true)
            ? array_values(array_diff($this->features, [$key]))
            : [...$this->features, $key];
    }

    // ------------------------------------------------------------------ przełączniki

    /**
     * Przełącznik łowiących: 1 … największa pojemność stanowiska w sprzedaży (`maxAnglers()`).
     *
     * @return list<array{count: int, url: string, active: bool}>
     */
    public function anglerOptions(): array
    {
        $max = $this->maxAnglers();

        return array_map(fn (int $count): array => [
            'count' => $count,
            'url' => $this->url(['anglers' => $count]),
            'active' => $count === $this->anglers,
        ], range(1, $max));
    }

    /**
     * „Wszystkie" i grupy (jedna naraz). Puste, gdy łowisko nie ma ani grup, ani cech do filtrowania.
     *
     * ⚠️ **„Wszystkie" to RESET filtrów, nie „wszystkie grupy":** zawsze pokazuje liczbę WSZYSTKICH
     * stanowisk w sprzedaży, czyści naraz grupę i cechy i jest aktywne tylko bez żadnego filtra.
     * Wcześniej czyściło samą grupę, a licznik zależał od wybranych cech — przy włączonej cesze
     * kliknięcie „Wszystkie" niczego nie zmieniało (uwaga autora po 033).
     * Liczba przy GRUPIE = stanowiska tej grupy w bieżącym wyborze cech.
     *
     * @return list<array{key: string|null, label: string, count: int, url: string, active: bool}> `key` = slug grupy, `null` = „Wszystkie"
     */
    public function groupOptions(): array
    {
        $groups = $this->groups();

        if ($groups === [] && $this->featureCatalogue() === []) {
            return [];
        }

        $options = [[
            'key' => null,
            'label' => __('All'),
            'count' => $this->positions()->count(),
            'url' => $this->url($this->resetFiltersState()),
            'active' => $this->group === null && $this->features === [],
        ]];

        foreach ($groups as $slug => $group) {
            $options[] = [
                'key' => (string) $slug,
                'label' => $group->name,
                'count' => $this->matching($slug, $this->features)->count(),
                // Aktywna grupa kliknięta ponownie się wyłącza — tak samo jak cecha (uwaga autora po 033).
                'url' => $this->url($this->groupState((string) $slug)),
                'active' => $this->group === $slug,
            ];
        }

        return $options;
    }

    /**
     * Cechy filtrowalne (łączone przez I). Liczba = stanowiska w bieżącej grupie spełniające wybrane
     * cechy i tę. ⚠️ Trzeci stan (brak wartości) nie spełnia żadnej cechy.
     *
     * @return list<array{key: string, label: string, count: int, url: string, active: bool}>
     */
    public function featureOptions(): array
    {
        $options = [];

        foreach ($this->featureCatalogue() as $key => $label) {
            $key = (string) $key;
            $active = in_array($key, $this->features, true);

            $options[] = [
                'key' => $key,
                'label' => $label,
                'count' => $this->matching($this->group, $active ? $this->features : $this->toggledFeatures($key))->count(),
                'url' => $this->url($this->featureState($key)),
                'active' => $active,
            ];
        }

        return $options;
    }

    // ------------------------------------------------------------------ siatka

    /**
     * Wiersze siatki w naturalnej kolejności etykiet.
     *
     * @return list<array{position: Position, header: array<string, mixed>, cells: list<array<string, mixed>>, bars: list<array{kind: string, column: int, span: int, starts_before: bool, ends_after: bool, text: string, title: string}>, message: string|null}>
     */
    public function rows(): array
    {
        $visible = $this->matching($this->group, $this->features);
        $today = $this->today();
        $rows = [];

        foreach ($visible->sort(fn (Position $a, Position $b): int => strnatcasecmp($a->name, $b->name)) as $position) {
            $gridRow = $this->gridRow((int) $position->id);
            $cells = $gridRow === null ? [] : array_map(fn (SaleCalendarCell $cell): array => $this->cell($cell, $today), $gridRow->cells);
            // Dniówki PRZED paskami dób: doba zajęta wyłącznie dniówką nie jest paskiem „Zajęte" (zadanie 086).
            [$cells, $dayBars] = $this->dayTickets()->mark($cells, $gridRow);
            [$cells, $bars] = $this->stayBars($cells, $gridRow);

            $rows[] = [
                'position' => $position,
                'header' => $this->header($position, $gridRow),
                'message' => $gridRow === null
                    ? trans_choice('up to :count angler — not available for :anglers anglers|up to :count anglers — not available for :anglers anglers', (int) $position->max_anglers, [
                        'count' => (int) $position->max_anglers,
                        'anglers' => $this->anglers,
                    ])
                    : null,
                'cells' => $cells,
                'bars' => [...$bars, ...$dayBars],
            ];
        }

        return $rows;
    }

    /**
     * Paski w modelu połówek (jak w kalendarzu panelu, `rezerwacje.md` §2): kolejne doby „Zajęte" albo
     * zablokowane przez łowisko to jeden pasek od połowy pierwszego dnia do połowy dnia po ostatniej dobie.
     * Komórka dostaje `morning_taken`, gdy jej pierwszą połowę zajmuje pasek doby z dnia poprzedniego — dla
     * poniedziałku to doba sprzed tygodnia (sloty wczytane przez `SaleCalendar` z zapasem doby wstecz).
     *
     * ⚠️ Prywatność (046): pasek „Zajęte" niesie WYŁĄCZNIE geometrię — kolejne zajęte doby łączą się w jeden
     * pasek bez względu na to, czy to jedna rezerwacja, czy kilka. Zajętość tylko przy `showsOccupancy()`.
     *
     * @param  list<array<string, mixed>>  $cells
     * @return array{0: list<array<string, mixed>>, 1: list<array{kind: string, column: int, span: int, starts_before: bool, ends_after: bool, text: string, title: string}>}
     */
    private function stayBars(array $cells, ?SaleCalendarRow $row): array
    {
        if ($cells === [] || $row === null) {
            return [$cells, []];
        }

        $kindOf = fn (array $cell): ?string => match (true) {
            $cell['state'] === 'occupied' => 'booked',
            $cell['state'] === 'refused' && ($cell['from_fishery'] ?? false) => 'blocked',
            default => null,
        };

        // Kolejność jak w łańcuchu dostępności: blokada przed zajętością. Blokady łowiska `PositionAvailability`
        // czyta z magazynu odczytów na żądanie (ADR-029) — jedno zapytanie na łowisko, nie na stanowisko.
        $availability = new PositionAvailability($row->position);
        $previousDay = $this->week->subDay();
        $previousKind = match (true) {
            $availability->saleBlocksOn($previousDay)->isNotEmpty() => 'blocked',
            $this->showsOccupancy() && $availability->isOccupied($previousDay) => 'booked',
            default => null,
        };

        $last = count($cells) - 1;
        $bars = [];

        // Koniec paska z poprzedniego tygodnia rano w poniedziałek — sam trójkąt.
        if ($previousKind !== null && $kindOf($cells[0]) !== $previousKind) {
            $bars[] = ['kind' => $previousKind, 'column' => 0, 'span' => 1, 'starts_before' => true, 'ends_after' => false, 'text' => '', 'title' => ''];
        }

        $start = null;

        foreach ($cells as $index => $cell) {
            $kind = $kindOf($cell);
            $cells[$index]['morning_taken'] = ($index === 0 ? $previousKind : $kindOf($cells[$index - 1])) !== null;

            if ($kind !== null && $start === null) {
                $start = $index;
            }

            $closes = $start !== null && ($index === $last || $kindOf($cells[$index + 1]) !== $kindOf($cells[$start]));

            if ($closes) {
                $bars[] = [
                    'kind' => (string) $kindOf($cells[$start]),
                    'column' => $start,
                    // Pasek sięga połowy dnia po ostatniej dobie, przycięty do tygodnia.
                    'span' => min($last, $index + 1) - $start + 1,
                    'starts_before' => $start === 0 && $previousKind === $kindOf($cells[$start]),
                    'ends_after' => $index === $last,
                    'text' => (string) ($cells[$start]['text'] ?? ''),
                    'title' => (string) ($cells[$start]['title'] ?? ''),
                ];
                $start = null;
            }
        }

        return [$cells, $bars];
    }

    /**
     * Pas „Pakiety" — z werdyktów „zacznij wcześniej" widocznych wierszy (033, Rozstrzygnięcie 4).
     * Portal tylko czyta werdykty: pakiet to doby, które warstwa oferty kazała zacząć wcześniej,
     * razem z dobą początku.
     *
     * @return list<array{from: int, to: int, label: string}> indeksy dni tygodnia (0–6) i opis
     */
    public function packages(): array
    {
        return PortalCalendarNotes::packages($this->grid(), $this->week, $this->dayLabel(...));
    }

    /**
     * Notki nad siatką: ograniczenie albo usługa obowiązkowa obejmująca WIELE widocznych stanowisk
     * (§3.1) — jedna notka z zakresem stanowisk zamiast tego samego znacznika w każdym wierszu.
     *
     * @return list<string>
     */
    public function notes(): array
    {
        return PortalCalendarNotes::notes($this->grid(), $this->currency());
    }

    /**
     * Mobile: wybrana doba (parametr `doba`, domyślnie dziś w tym tygodniu albo poniedziałek).
     */
    public function selectedDay(): CarbonImmutable
    {
        $today = $this->today();

        return $this->viewedDay() ?? ($today >= $this->week && $today <= $this->week->addDays(6) ? $today : $this->week);
    }

    /** Doba z adresu, o ile leży w widocznym tygodniu — inaczej `null` (wartość domyślna nie trafia do adresu). */
    private function viewedDay(): ?CarbonImmutable
    {
        $day = $this->parseDay($this->state['day'] ?? null);

        return $day !== null && $day >= $this->week && $day <= $this->week->addDays(6) ? $day : null;
    }

    public function dayUrl(CarbonImmutable $day): string
    {
        return $this->url(['day' => $day->toDateString()]);
    }

    // ------------------------------------------------------------------ zaznaczony pobyt

    /** Zaznaczony pobyt i reguła kliku w komórkę — jedna instancja na render. */
    public function selection(): PortalCalendarSelection
    {
        return $this->selection ??= new PortalCalendarSelection(
            $this,
            $this->state['position'] ?? null,
            $this->state['from'] ?? null,
            $this->state['nights'] ?? null,
            $this->state['ticket'] ?? null,
        );
    }

    /** Dniówki w siatce — tryb „pierwszy klik = dzień", cena dnia w komórce, prostokąty zajętości (zadanie 086). */
    public function dayTickets(): PortalDayTickets
    {
        return $this->dayTickets ??= new PortalDayTickets($this);
    }

    public function fishery(): Fishery
    {
        return $this->fishery;
    }

    public function locale(): string
    {
        return $this->locale;
    }

    /**
     * Wiersz siatki stanowiska — `null`, gdy stanowiska nie ma wśród widocznych wierszy z komórkami (filtr grupy albo
     * cechy, pojemność mniejsza niż liczba łowiących, stanowisko wycofane). Jedna reguła widoczności dla siatki
     * i dla zaznaczenia (R288).
     */
    public function gridRow(int $positionId): ?SaleCalendarRow
    {
        if ($this->gridRows === null) {
            $this->gridRows = [];

            foreach ($this->grid()->rows as $row) {
                if ($row->cells !== []) {
                    $this->gridRows[(int) $row->position->id] = $row;
                }
            }
        }

        return $this->gridRows[$positionId] ?? null;
    }

    /** Komórka oferty doby z widocznego tygodnia — `null` poza tygodniem i poza widocznymi wierszami. */
    public function gridCell(int $positionId, CarbonImmutable $night): ?SaleCalendarCell
    {
        if ($night < $this->week || $night > $this->week->addDays(6)) {
            return null;
        }

        return $this->gridRow($positionId)->cells[(int) $this->week->diffInDays($night)] ?? null;
    }

    /**
     * Warstwa oferty jednego widocznego stanowiska w trybie zajętości siatki (R289) — dla pytań o zaznaczony pobyt
     * i o doby spoza widocznego tygodnia. `null` dla stanowiska spoza widocznych wierszy.
     */
    public function offerFor(int $positionId): ?StayOffer
    {
        // Stanowisko z relacji łowiska, nie z wiersza siatki: wiersz ma sloty wczytane tylko od okna w przód.
        $position = $this->gridRow($positionId) === null ? null : $this->positions()->firstWhere('id', $positionId);

        return $position === null ? null : $this->saleCalendar()->offerFor($position, $this->showsOccupancy());
    }

    /** Indeks wybranej doby w tygodniu (0–6) — do odczytu komórki wiersza na telefonie. */
    public function selectedDayIndex(): int
    {
        return (int) $this->week->diffInDays($this->selectedDay());
    }

    public function dayLabel(CarbonImmutable $day): string
    {
        return $day->locale($this->locale)->isoFormat('dd D.MM');
    }

    /** Data z adresu albo z akcji komponentu (dane od klienta) w strefie łowiska — `null` dla wartości nieczytelnej. */
    public function parseDay(mixed $raw): ?CarbonImmutable
    {
        if (! is_string($raw) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m) !== 1 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return CarbonImmutable::parse($raw, $this->fishery->timezoneName())->startOfDay();
    }

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->fishery->timezoneName())->startOfDay();
    }

    public function currency(): ?string
    {
        return $this->fishery->currency?->name;
    }

    // ------------------------------------------------------------------ wnętrze

    /**
     * Siatka JEDNA na render (wiersze, pakiety, notki czytają tę samą) — wyłącznie dla stanowisk
     * widocznych po filtrach i mieszczących wybraną liczbę łowiących.
     */
    private function grid(): SaleCalendarGrid
    {
        if ($this->grid === null) {
            $ids = $this->matching($this->group, $this->features)
                ->filter(fn (Position $p): bool => $p->max_anglers === null || (int) $p->max_anglers >= $this->anglers)
                ->pluck('id')->all();

            // ⚠️ Zajętość tylko przy włączonej publicznej dostępności (zadanie 046). Wyłączona = portal jak
            // przed etapem 3: zarezerwowana doba wygląda na wolną, a łowisko potwierdza terminy telefonicznie.
            $this->grid = $this->saleCalendar()
                ->grid($this->week, CalendarWindow::Week, $this->anglers, 0, null, $ids, $this->showsOccupancy());
        }

        return $this->grid;
    }

    /** Jedna instancja na render — wspólny cennik dla siatki i dla pytań o zaznaczony pobyt. */
    private function saleCalendar(): SaleCalendar
    {
        return $this->saleCalendar ??= new SaleCalendar($this->fishery);
    }

    /**
     * @return array<string, mixed>
     */
    private function header(Position $position, ?SaleCalendarRow $row): array
    {
        $required = [];
        $suspended = [];

        foreach ($row->services ?? [] as $status) {
            if ($status->isRequired) {
                $required[] = '+ '.$status->service->priceLabelForVisitor($this->currency()).' '.$status->service->name;
            }
        }

        foreach ($row->suspensions ?? [] as $block) {
            $suspended[] = PortalCalendarNotes::suspensionText($block);
        }

        $blocked = false;

        foreach ($row->cells ?? [] as $cell) {
            if ($cell->reason === SaleUnavailabilityReason::SaleBlocked) {
                $blocked = true;
            }
        }

        return [
            'label' => $position->name,
            'groups' => $position->groups->pluck('name')->sort(SORT_NATURAL | SORT_FLAG_CASE)->implode(', '),
            'capacity' => $position->max_anglers !== null ? __('up to :count', ['count' => $position->max_anglers]) : null,
            'features' => array_values(array_intersect_key($this->featureCatalogue(), array_flip($this->featuresOf($position)))),
            'restrictions' => $suspended,
            'services' => $required,
            'blocked' => $blocked,
        ];
    }

    /**
     * Komórka dla wędkarza — treść i stan. Nic tu nie jest liczone: wszystko pochodzi z werdyktu warstwy oferty
     * niesionego przez `SaleCalendarCell`. Rozbicie ceny pokazuje panel zaznaczenia (`PortalSelectionPanel`, R284).
     *
     * @return array<string, mixed>
     */
    private function cell(SaleCalendarCell $cell, CarbonImmutable $today): array
    {
        // Wspólne dla każdego stanu: dzień komórki (klik) i przeszłość — doby minionej nie da się zaznaczyć (R282).
        return ['date' => $cell->night->toDateString(), 'past' => $cell->night < $today, ...$this->cellContent($cell)];
    }

    /**
     * @return array<string, mixed>
     */
    private function cellContent(SaleCalendarCell $cell): array
    {
        if ($cell->sellable && $cell->totalInCents !== null && $cell->nights !== null) {
            $surcharge = false;

            foreach ($cell->breakdown?->items() ?? [] as $item) {
                if ($item->kind === PriceRuleKind::Surcharge) {
                    $surcharge = true;
                }
            }

            return [
                'state' => 'sellable',
                'price' => AmountFormatter::forVisitor($cell->totalInCents, $this->currency()),
                'nights' => trans_choice(':count night|:count nights', $cell->nights, ['count' => $cell->nights]),
                'surcharge' => $surcharge,
            ];
        }

        if ($cell->startEarlierOn !== null) {
            return [
                'state' => 'bundle',
                'text' => __('start :day', ['day' => $this->dayLabel($cell->startEarlierOn)]),
                'title' => __('This night is inside a bundle sold whole — it starts on :day.', ['day' => $this->dayLabel($cell->startEarlierOn)]),
            ];
        }

        // „Zajęte" — neutralnie, bez powodu i BEZ ŻADNYCH danych rezerwacji (zadanie 046, W10): ani kto,
        // ani numer, ani czy potwierdzona. Niepotwierdzona rezerwacja też jest zajęta. Termin trzymany przez zakup
        // online innego wędkarza wygląda tak samo — bez odróżnienia (zadanie 074, R54).
        if ($cell->reason?->isOccupancy()) {
            return [
                'state' => 'occupied',
                'text' => __('Booked'),
                'title' => __('Booked'),
            ];
        }

        return [
            'state' => 'refused',
            'text' => $this->refusalShort($cell),
            'title' => $cell->reason?->label() ?? '',
            'from_fishery' => $cell->reason === SaleUnavailabilityReason::SaleBlocked,
        ];
    }

    /** Krótki powód dla wędkarza — pełny tekst ze słownika idzie do podpowiedzi. */
    private function refusalShort(SaleCalendarCell $cell): string
    {
        return match ($cell->reason) {
            SaleUnavailabilityReason::SaleBlocked => $cell->blockPublicReason ?? __('not available'),
            SaleUnavailabilityReason::BeyondSaleHorizon => __('not on sale yet'),
            SaleUnavailabilityReason::NoPriceDefined, SaleUnavailabilityReason::NoCompanionPrice => __('no price'),
            SaleUnavailabilityReason::StayTooLong, SaleUnavailabilityReason::StayTooShort,
            SaleUnavailabilityReason::WeekendBroken, SaleUnavailabilityReason::WholeTermBroken,
            SaleUnavailabilityReason::BelowPresaleMinimum => __('not available'),
            SaleUnavailabilityReason::PositionWithdrawn => __('withdrawn'),
            default => __('off season'),
        };
    }

    /**
     * Stanowiska w sprzedaży z wybranej grupy, spełniające wszystkie wybrane cechy.
     *
     * @param  list<string>  $features
     * @return Collection<int, Position>
     */
    private function matching(?string $group, array $features): Collection
    {
        return $this->positions()->filter(function (Position $position) use ($group, $features): bool {
            if ($group !== null && ! $position->groups->contains(fn (PositionGroup $g): bool => Str::slug($g->name) === $group)) {
                return false;
            }

            return array_diff($features, $this->featuresOf($position)) === [];
        })->values();
    }

    /** @return Collection<int, Position> */
    private function positions(): Collection
    {
        return $this->fishery->positions;
    }

    /** @return array<string, PositionGroup> slug → grupa, tylko grupy ze stanowiskiem w sprzedaży */
    private function groups(): array
    {
        $groups = [];

        foreach ($this->positions() as $position) {
            foreach ($position->groups as $group) {
                $groups[Str::slug($group->name)] = $group;
            }
        }

        uasort($groups, fn (PositionGroup $a, PositionGroup $b): int => strnatcasecmp($a->name, $b->name));

        return $groups;
    }

    /**
     * Katalog cech filtrowalnych z wypowiedzianą wartością na stanowiskach w sprzedaży:
     * flaga „tak" → `slug-cechy`, wybór → `slug-cechy:slug-opcji`. Liczby nie są przełącznikiem.
     *
     * @return array<string, string> klucz → etykieta
     */
    private function featureCatalogue(): array
    {
        $catalogue = [];

        foreach ($this->positions() as $position) {
            foreach ($position->attributeValues as $value) {
                [$key, $label] = $this->featureKey($value) ?? [null, null];

                if ($key !== null) {
                    $catalogue[$key] = $label;
                }
            }
        }

        asort($catalogue, SORT_NATURAL | SORT_FLAG_CASE);

        return $catalogue;
    }

    /** @return list<string> */
    private function featuresOf(Position $position): array
    {
        $keys = [];

        foreach ($position->attributeValues as $value) {
            $key = $this->featureKey($value)[0] ?? null;

            if ($key !== null) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /** @return array{0: string, 1: string}|null */
    private function featureKey(PositionAttributeValue $value): ?array
    {
        $attribute = $value->attribute;

        if ($attribute === null || ! $attribute->is_filterable) {
            return null;
        }

        return match ($attribute->type) {
            PositionAttributeType::Flag => $value->value_flag ? [Str::slug($attribute->name), $attribute->name] : null,
            PositionAttributeType::Choice => $value->option !== null
                ? [Str::slug($attribute->name).':'.Str::slug($value->option->name), $attribute->name.': '.$value->option->name]
                : null,
            PositionAttributeType::Number => null,
        };
    }

    /**
     * ⚠️ Tydzień spoza okna, do którego prowadzą linki („wcześniej" — od bieżącego tygodnia, „później" —
     * do końca ostatniego okresu sprzedaży), spada do domyślnego: błędne wartości parametrów spadają do
     * domyślnych (`strona-publiczna.md` §6), a adresów nie przybywa w nieskończoność (038).
     */
    private function resolveWeek(?string $raw): CarbonImmutable
    {
        $day = $this->parseDay($raw);

        if ($day === null) {
            return $this->defaultWeek();
        }

        $week = CalendarWindow::Week->startFor($day);
        $lastSeasonEnd = $this->lastSeasonEnd();

        if ($week < CalendarWindow::Week->startFor($this->today()) || ($lastSeasonEnd !== null && $week > $lastSeasonEnd)) {
            return $this->defaultWeek();
        }

        return $week;
    }

    private function defaultWeek(): CarbonImmutable
    {
        return $this->defaultWeek ??= CalendarWindow::Week->startFor(
            $this->saleCalendar()->anchor() ?? $this->today()
        );
    }

    private function lastSeasonEnd(): ?CarbonImmutable
    {
        if ($this->lastSeasonEnd === false) {
            $end = $this->fishery->relationLoaded('salePeriods')
                ? $this->fishery->salePeriods->max(fn ($period): string => $period->ends_on->toDateString())
                : $this->fishery->salePeriods()->max('ends_on');
            $this->lastSeasonEnd = $end !== null ? CarbonImmutable::parse((string) $end, $this->fishery->timezoneName()) : null;
        }

        return $this->lastSeasonEnd;
    }

    private function resolveAnglers(?string $raw): int
    {
        $max = $this->maxAnglers();
        $value = filter_var($raw, FILTER_VALIDATE_INT);

        return is_int($value) && $value >= 1 && $value <= $max ? $value : 1;
    }

    /**
     * Górna granica przełącznika łowiących. Pojemność stanowiska jest opcjonalna, a brak znaczy „bez
     * limitu" — stanowisko bez pojemności podnosi więc granicę co najmniej do 2, żeby przełącznik nie
     * zostawał z samą „1".
     */
    private function maxAnglers(): int
    {
        $capacities = $this->positions()->pluck('max_anglers');
        $max = max(1, (int) $capacities->filter(fn ($value): bool => $value !== null)->max());

        return $capacities->contains(fn ($value): bool => $value === null) ? max(2, $max) : $max;
    }

    private function resolveGroup(?string $raw): ?string
    {
        return $raw !== null && array_key_exists($raw, $this->groups()) ? $raw : null;
    }

    /** @return list<string> */
    private function resolveFeatures(?string $raw): array
    {
        if ($raw === null) {
            return [];
        }

        $known = $this->featureCatalogue();

        return array_values(array_unique(array_filter(
            explode(',', $raw),
            fn (string $key): bool => array_key_exists($key, $known),
        )));
    }
}
