<?php

namespace App\Livewire\Portal;

use App\Enums\ReservationKind;
use App\Models\Fishery;
use App\Models\User;
use App\Services\Orders\DayConfiguration;
use App\Services\Orders\DayConfigurator;
use App\Services\Orders\DayPurchaseState;
use App\Services\Orders\OnlineSale;
use App\Services\PortalRoutes;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Konfigurator dniówki albo wejściówki w portalu — komponent Livewire (zadanie 086, 086-R5), odpowiednik
 * `StayPurchase`. Dzień zmienia się polem daty, skład i pozwolenie — polami formularza; cena przelicza się po każdej
 * zmianie, bez przycisku.
 *
 * ⚠️ **Komponent niczego nie rozstrzyga i niczego nie zapisuje.** Kształt stanu pilnuje `DayPurchaseState`, podgląd —
 * `DayConfigurator`. Zamówienie tworzy wyłącznie POST „Dalej" (`DayPurchaseController::store()`), który liczy wszystko
 * od nowa (R229).
 *
 * ⚠️ **Każda właściwość publiczna to dane od klienta** (`CLAUDE.md`). Łowisko, typ i stanowisko są zablokowane;
 * łowisko pobiera się przy KAŻDYM żądaniu tym samym wyszukiwaniem co kontroler (`OnlineSale::fisheryBySlug()`), a po
 * każdym żądaniu właściwości niosą stan ROZPOZNANY (`DayConfiguration::$state`).
 */
class DayPurchase extends Component
{
    #[Locked]
    public string $fisherySlug;

    #[Locked]
    public string $kind;

    #[Locked]
    public ?int $positionId = null;

    public ?string $date = '';

    public ?string $anglers = '1';

    public ?string $companions = '0';

    public ?string $permit = '';

    private ?Fishery $fishery = null;

    /** `false` = jeszcze nie policzono w tym żądaniu. */
    private DayConfiguration|false|null $configuration = false;

    /** Pierwszy render: układ strony ma już adresy przełącznika języka z żądania. */
    private bool $firstRender = false;

    /**
     * @param  Fishery  $fishery  łowisko z `OnlineSale::fisheryBySlug()` — to samo, z którego kontroler policzył podgląd
     * @param  DayConfiguration  $configuration  podgląd policzony przez kontroler dla adresu strony
     */
    public function mount(Fishery $fishery, DayConfiguration $configuration): void
    {
        $this->fisherySlug = (string) $fishery->slug;
        $this->kind = $configuration->kind->value;
        $this->positionId = $configuration->position?->getKey();
        $this->fishery = $fishery;
        $this->configuration = $configuration;
        $this->firstRender = true;

        $this->adopt($configuration->state);
    }

    /**
     * Nazwy parametrów adresu z `PortalRoutes::DAY_PURCHASE_PARAMS`; dzień stoi w adresie zawsze, reszta tylko poza
     * wartością domyślną. Zmiany zastępują wpis historii.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function queryString(): array
    {
        $locale = app()->getLocale();
        $name = fn (string $key): string => PortalRoutes::DAY_PURCHASE_PARAMS[$key][$locale];

        return [
            'date' => ['as' => $name('date'), 'keep' => true, 'history' => false],
            'anglers' => ['as' => $name('anglers'), 'except' => '1', 'history' => false],
            'companions' => ['as' => $name('companions'), 'except' => '0', 'history' => false],
            'permit' => ['as' => $name('permit'), 'except' => '', 'history' => false],
        ];
    }

    public function render(): View
    {
        $configuration = $this->configuration();

        // Stanowisko wycofane ze sprzedaży albo stan nie do rozpoznania — jak w kontrolerze: z powrotem do kalendarza.
        if ($configuration === null) {
            $url = $this->fisheryCalendarUrl();
            $this->redirect($url);

            return view('livewire.portal.stay-purchase-gone', ['url' => $url]);
        }

        $this->adopt($configuration->state);

        if (! $this->firstRender) {
            $this->dispatch('portal-language-urls', urls: $this->languageUrls($configuration));
        }

        return view('livewire.portal.day-purchase', [
            'fishery' => $configuration->fishery,
            'configuration' => $configuration,
            'user' => $this->user(),
        ]);
    }

    private function adopt(DayPurchaseState $state): void
    {
        $this->date = (string) $state->date;
        $this->anglers = (string) $state->anglers;
        $this->companions = (string) $state->companions;
        $this->permit = $state->permit === null ? '' : (string) $state->permit;
    }

    private function configuration(): ?DayConfiguration
    {
        if ($this->configuration === false) {
            $this->configuration = DayConfigurator::configure($this->fishery(), DayPurchaseState::fromInput(ReservationKind::from($this->kind), [
                'position' => $this->positionId,
                'date' => $this->date,
                'anglers' => $this->anglers,
                'companions' => $this->companions,
                'permit' => $this->permit,
            ]), $this->user());
        }

        return $this->configuration;
    }

    /** Łowisko z zakresu widoczności zakupu online — przy żądaniu aktualizacji pobierane od nowa po zablokowanym slugu. */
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
    private function languageUrls(DayConfiguration $configuration): array
    {
        $urls = [];

        foreach (PortalRoutes::LOCALES as $locale) {
            $urls[$locale] = PortalRoutes::dayPurchaseUrl($configuration->fishery, $configuration->state, $locale);
        }

        return $urls;
    }

    private function fisheryCalendarUrl(): string
    {
        $locale = app()->getLocale();

        return (PortalRoutes::fisheryUrl($this->fishery(), $locale) ?? PortalRoutes::homeUrl($locale)).'#'.PortalRoutes::CALENDAR_ANCHOR[$locale];
    }
}
