<?php

namespace App\Livewire\Portal;

use App\Models\Fishery;
use App\Services\FisheryRulesSummary;
use App\Services\PortalCalendar;
use App\Services\PortalFisheries;
use App\Services\PortalFisheryPage;
use App\Services\PortalRoutes;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Kalendarz strony łowiska w portalu wędkarza — komponent Livewire (zadanie 080, ADR-038).
 *
 * ⚠️ **Komponent niczego nie rozstrzyga.** Stan rozpoznaje `PortalCalendar` (te same reguły co dla adresu), zaznaczony
 * pobyt — `PortalCalendarSelection`, cenę i sprzedawalność — warstwa oferty. Akcje wołają te same metody, z których
 * widok składa `href` linków, więc klik przechwycony przez Livewire i przeładowanie bez skryptu dają ten sam widok.
 *
 * ⚠️ **Każda właściwość publiczna to dane od klienta** (`CLAUDE.md`). Stan jest tekstem pod kluczami technicznymi,
 * w adresie pod nazwami zależnymi od języka (`queryString()`, R276); błędne wartości spadają do domyślnych.
 * Łowisko to wyłącznie zablokowany identyfikator — rekord pobiera się przy KAŻDYM żądaniu z łowisk opublikowanych
 * (R278), więc wycofanie z publikacji między żądaniami kończy się 404. Publiczne są tylko akcje użytkownika;
 * nie ma settera przyjmującego nazwę pola.
 */
class FisheryCalendar extends Component
{
    /** Klucze stanu = właściwości komponentu = klucze `PortalRoutes::CALENDAR_PARAMS`. */
    private const STATE = ['week', 'anglers', 'group', 'features', 'day', 'position', 'from', 'nights', 'ticket'];

    #[Locked]
    public int $fisheryId;

    public ?string $week = '';

    public ?string $anglers = '';

    public ?string $group = '';

    public ?string $features = '';

    public ?string $day = '';

    public ?string $position = '';

    public ?string $from = '';

    public ?string $nights = '';

    /** Zaznaczony cały dzień w łowisku z dniówkami (`1`, zadanie 086). */
    public ?string $ticket = '';

    private ?Fishery $fishery = null;

    private ?FisheryRulesSummary $rules = null;

    private ?PortalCalendar $calendar = null;

    /** Pierwszy render: układ strony ma już adresy przełącznika języka z żądania. */
    private bool $firstRender = false;

    /**
     * @param  Fishery  $fishery  łowisko wczytane przez `PortalFisheryPage::load()` — to samo, z którego rysuje się strona
     * @param  FisheryRulesSummary|null  $rules  wyciąg zasad strony (wspólny z Cennikiem — liczy się raz na stronę)
     */
    public function mount(Fishery $fishery, ?FisheryRulesSummary $rules = null): void
    {
        $this->fisheryId = (int) $fishery->getKey();
        $this->fishery = $fishery;
        $this->rules = $rules;
        $this->firstRender = true;

        // Właściwości niosą od początku stan ROZPOZNANY, nie przepisany z adresu.
        $this->fillState($this->calendar()->state());
    }

    /**
     * Nazwy parametrów adresu zależą od języka i mają jeden dom — `PortalRoutes` (R276). Wartość domyślna (`''`)
     * nie trafia do adresu; każda zmiana zapisuje się w historii przeglądarki.
     *
     * @return array<string, array{as: string, except: string, history: bool}>
     */
    protected function queryString(): array
    {
        $query = [];

        foreach (self::STATE as $key) {
            $query[$key] = ['as' => PortalRoutes::calendarParam($key), 'except' => '', 'history' => true];
        }

        return $query;
    }

    public function showWeek(string $week): void
    {
        $day = $this->calendar()->parseDay($week);

        if ($day !== null) {
            $this->change($this->calendar()->weekState($day));
        }
    }

    public function setAnglers(int $count): void
    {
        $this->change(['anglers' => $count]);
    }

    public function toggleGroup(string $slug): void
    {
        $this->change($this->calendar()->groupState($slug));
    }

    public function toggleFeature(string $key): void
    {
        $this->change($this->calendar()->featureState($key));
    }

    public function resetFilters(): void
    {
        $this->change($this->calendar()->resetFiltersState());
    }

    /** Telefon: doba, dla której lista pokazuje stanowiska. */
    public function showDay(string $date): void
    {
        $this->change(['day' => $date]);
    }

    /** Klik w komórkę: pierwszy klik, zmiana przyjazdu albo wyjazdu, zdjęcie zakresu — reguła w `PortalCalendarSelection`. */
    public function selectCell(int $positionId, string $date): void
    {
        $day = $this->calendar()->parseDay($date);
        $click = $day === null ? null : $this->calendar()->selection()->click($positionId, $day);

        if ($click !== null) {
            $this->change($click['state']);
        }
    }

    /** Telefon: dotknięcie stanowiska na liście doby (R286). */
    public function openPosition(int $positionId): void
    {
        $state = $this->calendar()->selection()->tap($positionId);

        if ($state !== null) {
            $this->change($state);
        }
    }

    public function clearSelection(): void
    {
        $this->change(PortalCalendar::NO_SELECTION);
    }

    public function render(): View
    {
        $calendar = $this->calendar();

        // Klient może ustawić właściwość wprost (bez akcji) — do adresu i do następnego żądania idzie zawsze stan
        // ROZPOZNANY, nigdy przepisana wartość.
        $this->fillState($calendar->state());

        // Układ strony renderuje się tylko raz, a przełącznik języka niesie stan kalendarza — po każdej zmianie
        // komponent podaje nagłówkowi i stopce aktualne adresy (obsługa w `portal.js`).
        if (! $this->firstRender) {
            $this->dispatch('portal-language-urls', urls: $calendar->languageUrls());
        }

        return view('livewire.portal.fishery-calendar', ['calendar' => $calendar]);
    }

    /**
     * Zmiana stanu: to samo, co wejście pod adres `PortalCalendar::url($overrides)` — po niej właściwości niosą
     * wyłącznie stan rozpoznany.
     *
     * @param  array<string, string|int|null>  $overrides  klucze z `PortalCalendar`, nigdy od klienta
     */
    private function change(array $overrides): void
    {
        $this->calendar = $this->calendar()->with($overrides);
        $this->fillState($this->calendar->state());
    }

    /**
     * @param  array<string, string>  $state
     */
    private function fillState(array $state): void
    {
        foreach (self::STATE as $key) {
            $this->{$key} = $state[$key] ?? '';
        }
    }

    private function calendar(): PortalCalendar
    {
        if ($this->calendar === null) {
            $state = [];

            foreach (self::STATE as $key) {
                $state[$key] = $this->{$key};
            }

            $this->calendar = PortalCalendar::fromState($this->fishery(), $state, app()->getLocale(), $this->rules);
        }

        return $this->calendar;
    }

    /**
     * Łowisko z zakresu widoczności portalu — przy żądaniu aktualizacji pobierane od nowa po zablokowanym
     * identyfikatorze (R278). Łowisko bez adresu kanonicznego (bez województwa) nie ma strony.
     */
    private function fishery(): Fishery
    {
        if ($this->fishery === null) {
            $fishery = PortalFisheries::published()->whereKey($this->fisheryId)->first();

            abort_if($fishery === null || PortalRoutes::fisheryUrl($fishery) === null, 404);

            $this->fishery = PortalFisheryPage::loadForCalendar($fishery);
        }

        return $this->fishery;
    }
}
