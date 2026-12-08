<?php

namespace App\Livewire\Portal;

use App\Models\Fishery;
use App\Models\User;
use App\Services\Orders\OnlineSale;
use App\Services\Orders\StayConfiguration;
use App\Services\Orders\StayConfigurator;
use App\Services\Orders\StayPurchaseCalendar;
use App\Services\Orders\StayPurchaseState;
use App\Services\PortalRoutes;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Konfigurator rezerwacji w portalu wędkarza — komponent Livewire (zadanie 080, ADR-038; ekran z zadania 076).
 * Termin zmienia się datami „Przyjazd" / „Wyjazd" albo kliknięciem w wierszu kalendarza stanowiska, a cena przelicza
 * się po każdej zmianie — bez przycisku.
 *
 * ⚠️ **Komponent niczego nie rozstrzyga i niczego nie zapisuje.** Kształt stanu pilnuje `StayPurchaseState`, podgląd
 * (sprzedawalność, pozwolenie, usługi, cena) liczy `StayConfigurator`, zaznaczanie w wierszu — `StayPurchaseCalendar`
 * na regule wspólnej z kalendarzem strony łowiska. Zamówienie tworzy wyłącznie POST „Dalej"
 * (`StayPurchaseController::store()`), który liczy wszystko od nowa (R229).
 *
 * ⚠️ **Każda właściwość publiczna to dane od klienta** (`CLAUDE.md`). Po każdym żądaniu właściwości niosą stan
 * ROZPOZNANY (`StayConfiguration::$state`) — obsada przycięta do stanowiska, usługi wyłącznie wybieralne. Łowisko
 * i stanowisko są zablokowane; łowisko pobiera się przy KAŻDYM żądaniu tym samym wyszukiwaniem co kontroler
 * (`OnlineSale::fisheryBySlug()`, R278), więc wycofanie z publikacji albo wyłączenie zakupu online kończy się 404.
 *
 * Adres (R276, R279): pierwsza doba + liczba dób i reszta wyboru pod nazwami z `PortalRoutes::STAY_PURCHASE_PARAMS`;
 * dzień wyjazdu jest wyłącznie polem formularza (`departure`) — do adresu nie trafia.
 */
class StayPurchase extends Component
{
    #[Locked]
    public string $fisherySlug;

    #[Locked]
    public int $positionId;

    public ?string $from = '';

    public ?string $nights = '1';

    public ?string $anglers = '1';

    public ?string $companions = '0';

    /** @var array<array-key, mixed> id usługi → liczba egzemplarzy */
    public array $services = [];

    public ?string $permit = '';

    /** Tydzień wiersza kalendarza; pusty = tydzień pierwszej doby pobytu. */
    public ?string $week = '';

    /** Pola „Przyjazd" i „Wyjazd" — formularz, nie stan adresu; na pobyt przelicza je `applyDates()`. */
    public ?string $arrival = '';

    public ?string $departure = '';

    /** Które pole dat klient zmienił w TYM żądaniu — z obu naraz pobyt ustala `applyDates()`. */
    private bool $arrivalEdited = false;

    private bool $departureEdited = false;

    /** Wybrany wyjazd wypadał dalej niż najdłuższy pobyt konfiguratora — widok mówi o przesunięciu daty. */
    private bool $departureShortened = false;

    private ?Fishery $fishery = null;

    /** `false` = jeszcze nie policzono w tym żądaniu. */
    private StayConfiguration|false|null $configuration = false;

    private ?StayPurchaseCalendar $calendar = null;

    /** Pierwszy render: układ strony ma już adresy przełącznika języka z żądania. */
    private bool $firstRender = false;

    /**
     * @param  Fishery  $fishery  łowisko z `OnlineSale::fisheryBySlug()` — to samo, z którego kontroler policzył podgląd
     * @param  StayConfiguration  $configuration  podgląd policzony przez kontroler dla adresu strony
     */
    public function mount(Fishery $fishery, StayConfiguration $configuration): void
    {
        $this->fisherySlug = (string) $fishery->slug;
        $this->positionId = (int) $configuration->position->getKey();
        $this->fishery = $fishery;
        $this->configuration = $configuration;
        $this->firstRender = true;

        $this->adopt($configuration->state, datesToo: true);
    }

    /**
     * Nazwy parametrów adresu zależą od języka i mają jeden dom — `PortalRoutes` (R276). Pierwsza doba i liczba dób
     * stoją w adresie zawsze, reszta tylko poza wartością domyślną — jak w `StayPurchaseState::toQuery()`. Zmiany
     * zastępują wpis historii: „wstecz" wraca do kalendarza, nie przez kolejne liczby łowiących.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function queryString(): array
    {
        $locale = app()->getLocale();
        $name = fn (string $key): string => PortalRoutes::STAY_PURCHASE_PARAMS[$key][$locale];

        return [
            'from' => ['as' => $name('from'), 'keep' => true, 'history' => false],
            'nights' => ['as' => $name('nights'), 'keep' => true, 'history' => false],
            'anglers' => ['as' => $name('anglers'), 'except' => '1', 'history' => false],
            'companions' => ['as' => $name('companions'), 'except' => '0', 'history' => false],
            'services' => ['as' => $name('services'), 'except' => [], 'history' => false],
            'permit' => ['as' => $name('permit'), 'except' => '', 'history' => false],
            'week' => ['as' => PortalRoutes::calendarParam('week', $locale), 'except' => '', 'history' => false],
        ];
    }

    /** Pole „Przyjazd" zmienione przez klienta — na pobyt przelicza je `applyDates()`. */
    public function updatedArrival(): void
    {
        $this->arrivalEdited = true;
    }

    /** Pole „Wyjazd" zmienione przez klienta — na pobyt przelicza je `applyDates()`. */
    public function updatedDeparture(): void
    {
        $this->departureEdited = true;
    }

    /** Klik w dzień wiersza kalendarza — ta sama reguła co w kalendarzu strony łowiska (`StayRangeSelection`). */
    public function selectDay(string $date): void
    {
        $state = $this->calendar()?->click($date);

        if ($state !== null) {
            $this->from = (string) $state->from;
            $this->nights = (string) $state->nights;
            $this->forget();
        }
    }

    /** Tydzień wiersza kalendarza — wartość rozpoznaje `StayPurchaseCalendar` (błędna = tydzień pobytu). */
    public function showWeek(string $week): void
    {
        // Zmiana dat z tego samego żądania najpierw — przesunięty przyjazd wraca do tygodnia pobytu, a akcja jest po niej.
        $this->applyDates();

        $this->week = $week;
        $this->calendar = null;
    }

    public function render(): View
    {
        $configuration = $this->configuration();
        $calendar = $this->calendar();

        // Stanowisko wycofane ze sprzedaży albo stan nie do rozpoznania — jak w kontrolerze: z powrotem do kalendarza.
        if ($configuration === null || $calendar === null) {
            $url = $this->fisheryCalendarUrl();
            $this->redirect($url);

            return view('livewire.portal.stay-purchase-gone', ['url' => $url]);
        }

        $this->adopt($configuration->state);
        $this->week = (string) $calendar->week();

        // Układ strony renderuje się tylko raz, a przełącznik języka niesie wybór — po każdej zmianie komponent
        // podaje nagłówkowi i stopce aktualne adresy (obsługa w `portal.js`, wspólna z kalendarzem).
        if (! $this->firstRender) {
            $this->dispatch('portal-language-urls', urls: $this->languageUrls($configuration));
        }

        return view('livewire.portal.stay-purchase', [
            'fishery' => $configuration->fishery,
            'configuration' => $configuration,
            'calendar' => $calendar,
            'user' => $this->user(),
            'departureShortened' => $this->departureShortened,
        ]);
    }

    /**
     * Pola „Przyjazd" i „Wyjazd" → pobyt. Liczy się RAZ na żądanie, po wszystkich aktualizacjach właściwości: jedno
     * żądanie może nieść zmianę obu pól, a kolejność, w jakiej Livewire je przypisuje, nie może zmieniać wyniku.
     *
     * - „Przyjazd" przesuwa pobyt — liczba dób zostaje. Data niepełna (pole w trakcie pisania) albo miniona niczego
     *   nie zmienia; wiersz kalendarza wraca do tygodnia pobytu.
     * - „Wyjazd" zmienia liczbę dób, liczoną od przyjazdu PO jego zmianie. Dzień nie po przyjeździe (albo data
     *   niepełna) niczego nie zmienia; dzień dalszy niż najdłuższy pobyt konfiguratora daje ten najdłuższy.
     */
    private function applyDates(): void
    {
        if ($this->arrivalEdited) {
            $day = StayPurchaseState::fromInput(['from' => $this->arrival])->from;

            if ($day !== null && $day >= CarbonImmutable::now($this->fishery()->timezoneName())->toDateString()) {
                $this->from = $day;
                $this->week = '';
            }
        }

        if ($this->departureEdited) {
            $nights = StayPurchaseState::nightsUntil($this->from, $this->departure);

            if ($nights !== null) {
                $this->nights = (string) $nights;
                $this->departureShortened = StayPurchaseState::exceedsLongestStay($this->from, $this->departure);
            }
        }

        $this->arrivalEdited = false;
        $this->departureEdited = false;
    }

    /**
     * Właściwości = stan rozpoznany. Pola dat idą za pobytem, chyba że wędkarz właśnie je edytuje (wartość
     * niepełna) — nie nadpisujemy pola w trakcie pisania.
     */
    private function adopt(StayPurchaseState $state, bool $datesToo = false): void
    {
        $this->from = (string) $state->from;
        $this->nights = (string) $state->nights;
        $this->anglers = (string) $state->anglers;
        $this->companions = (string) $state->companions;
        $this->services = $state->services;
        $this->permit = $state->permit === null ? '' : (string) $state->permit;

        if ($datesToo || self::isDate($this->arrival)) {
            $this->arrival = (string) $state->from;
        }

        if ($datesToo || self::isDate($this->departure)) {
            $this->departure = CarbonImmutable::parse((string) $state->from, 'UTC')->addDays($state->nights)->toDateString();
        }
    }

    private static function isDate(mixed $value): bool
    {
        return StayPurchaseState::fromInput(['from' => $value])->from !== null;
    }

    /** Po zmianie terminu przez akcję podgląd i wiersz liczą się od nowa. */
    private function forget(): void
    {
        $this->configuration = false;
        $this->calendar = null;
    }

    private function configuration(): ?StayConfiguration
    {
        // Każdy, kto czyta pobyt (akcja albo render), dostaje go już po zmianie dat z tego żądania.
        $this->applyDates();

        if ($this->configuration === false) {
            $this->configuration = StayConfigurator::configure($this->fishery(), StayPurchaseState::fromInput([
                'position' => $this->positionId,
                'from' => $this->from,
                'nights' => $this->nights,
                'anglers' => $this->anglers,
                'companions' => $this->companions,
                'services' => $this->services,
                'permit' => $this->permit,
            ]), $this->user());
        }

        return $this->configuration;
    }

    private function calendar(): ?StayPurchaseCalendar
    {
        $configuration = $this->configuration();

        if ($configuration === null) {
            return null;
        }

        return $this->calendar ??= StayPurchaseCalendar::for($configuration, $this->week, app()->getLocale());
    }

    /**
     * Łowisko z zakresu widoczności zakupu online — przy żądaniu aktualizacji pobierane od nowa po zablokowanym
     * slugu (R278), tym samym wyszukiwaniem co w `StayPurchaseController`.
     */
    private function fishery(): Fishery
    {
        return $this->fishery ??= OnlineSale::fisheryBySlug($this->fisherySlug) ?? abort(404);
    }

    private function user(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }

    /**
     * @return array<string, string>
     */
    private function languageUrls(StayConfiguration $configuration): array
    {
        $urls = [];

        foreach (PortalRoutes::LOCALES as $locale) {
            $urls[$locale] = PortalRoutes::stayPurchaseUrl($configuration->fishery, $configuration->state, $locale);
        }

        return $urls;
    }

    private function fisheryCalendarUrl(): string
    {
        $locale = app()->getLocale();

        return (PortalRoutes::fisheryUrl($this->fishery(), $locale) ?? PortalRoutes::homeUrl($locale)).'#'.PortalRoutes::CALENDAR_ANCHOR[$locale];
    }
}
