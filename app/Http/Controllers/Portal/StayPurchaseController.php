<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Fishery;
use App\Models\User;
use App\Services\Orders\OnlineSale;
use App\Services\Orders\OrderOutcome;
use App\Services\Orders\OrderPlacement;
use App\Services\Orders\OrderRequest;
use App\Services\Orders\StayConfiguration;
use App\Services\Orders\StayConfigurator;
use App\Services\Orders\StayPurchaseState;
use App\Services\PortalRoutes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Rezerwacja przez wędkarza w portalu (zadanie 076, makieta 073 §2): konfigurator przed zamówieniem i utworzenie
 * zamówienia z pobytem (i pozwoleniem spełniającym wymóg stanowiska).
 *
 * - `show()` — GET, bez logowania (073 R36); stan (stanowisko, doby, obsada, usługi, pozwolenie) żyje w adresie.
 *   **Niczego nie zapisuje** — liczy podgląd (`StayConfigurator`) i oddaje go komponentowi Livewire
 *   `App\Livewire\Portal\StayPurchase` (zadanie 080, ADR-038), który przelicza wybór na żywo. Adres z dniem
 *   wyjazdu (formularz bez skryptu, R279) wraca do postaci kanonicznej — pierwsza doba + liczba dób;
 * - `signIn()` — zapisuje adres konfiguratora jako zamierzony i odsyła do logowania albo rejestracji (073 R101):
 *   po zalogowaniu wędkarz wraca na TEN adres, wszystko liczy się od nowa i „Dalej" klika ponownie;
 * - `store()` — POST zalogowanego konta z potwierdzonym adresem („Dalej — podsumowanie"): `OrderPlacement::place()`
 *   tworzy zamówienie razem z blokadą zasobów i przekierowuje na wspólne podsumowanie (077).
 *
 * ⚠️ Wszystko z adresu i z formularza to dane od klienta: kształt pilnuje `StayPurchaseState`, stanowisko i pozwolenie
 * wyszukuje `StayConfigurator` w zakresie łowiska, a reguły sprzedaży i cenę i tak sprawdza zamówienie pod blokadami.
 * Formularz nie ma pól wyjątków operatora ani ceny uzgodnionej — nadmiarowe pola żądania przepadają (R148).
 */
class StayPurchaseController extends Controller
{
    public function __construct(private readonly OrderPlacement $placement) {}

    public function show(Request $request, string $fishery): View|RedirectResponse
    {
        $locale = app()->getLocale();
        $record = $this->fishery($fishery);
        $user = $request->user();
        $state = StayPurchaseState::fromQuery($request->query(), $locale);

        // Dzień wyjazdu to parametr wyłącznie wejściowy (R279): stan już go przeliczył na liczbę dób, więc adres
        // wraca do jednej postaci — tej samej, którą niosą linki, powrót po logowaniu i przełącznik języka.
        $departure = $request->query(PortalRoutes::STAY_PURCHASE_PARAMS['to'][$locale]);

        if ($departure !== null && $state->position !== null && $state->from !== null) {
            $canonical = redirect()->to(PortalRoutes::stayPurchaseUrl($record, $state, $locale));

            // Wyjazd dalszy niż najdłuższy pobyt: stan dał najdłuższy — ekran mówi, że data została przesunięta.
            return StayPurchaseState::exceedsLongestStay($state->from, $departure)
                ? $canonical->with('order_notice', StayConfiguration::longestStayNotice())
                : $canonical;
        }

        $configuration = StayConfigurator::configure($record, $state, $user instanceof User ? $user : null);

        if ($configuration === null) {
            return $this->toCalendar($record);
        }

        return view('portal.order.stay', ['fishery' => $record, 'configuration' => $configuration]);
    }

    /** Wejście gościa do logowania (`?register=1` — do rejestracji) z powrotem na adres konfiguratora. */
    public function signIn(Request $request, string $fishery): RedirectResponse
    {
        $locale = app()->getLocale();
        $record = $this->fishery($fishery);
        $state = StayPurchaseState::fromQuery($request->query(), $locale);

        if ($state->position === null || $state->from === null) {
            return $this->toCalendar($record);
        }

        // Adres składany od nowa z rozpoznanego stanu — nigdy przepisany z żądania.
        $target = PortalRoutes::stayPurchaseUrl($record, $state, $locale);

        if ($request->user() !== null) {
            return redirect()->to($target);
        }

        session()->put('url.intended', $target);

        return redirect()->route($request->boolean('register') ? 'register' : 'login');
    }

    public function store(Request $request, string $fishery): RedirectResponse
    {
        $locale = app()->getLocale();
        $record = $this->fishery($fishery);
        /** @var User $user */
        $user = $request->user();
        $requested = StayPurchaseState::fromInput($request->post());
        $configuration = StayConfigurator::configure($record, $requested, $user);

        if ($configuration === null) {
            return $this->toCalendar($record);
        }

        $back = PortalRoutes::stayPurchaseUrl($record, $configuration->state, $locale);

        // Wybór różni się od wysłanego (posiadacz po zalogowaniu, pozwolenie wyprzedane, usługa zajęta w międzyczasie —
        // R146) albo czeka na decyzję: wędkarz najpierw widzi nową cenę, zamówienie powstaje dopiero z kolejnego „Dalej".
        if ($configuration->state != $requested || ! $configuration->canOrder()) {
            return redirect()->to($back)->with('order_notice', self::droppedNotice($configuration)
                ?? $configuration->refusal()
                ?? ($configuration->needsPermitChoice() ? __('This position requires a permit — choose one to go on.') : null)
                ?? __('Your choice has changed — check it and the price before you go on.'));
        }

        $outcome = $this->placement->place(new OrderRequest($user, $record, $configuration->stayRequest(), $configuration->permitRequests(), $request->ip()));

        if (! $outcome->succeeded || $outcome->order === null) {
            return redirect()->to($back)->with('order_notice', self::refusalFor($outcome, $record));
        }

        return redirect()->to(PortalRoutes::orderUrl('summary', $outcome->order->routeNumber(), $locale));
    }

    /** Komunikat o pozwoleniu, które nie weszło do zamówienia (R146) — `null`, gdy wybór się nie zmienił. */
    public static function droppedNotice(StayConfiguration $configuration): ?string
    {
        return match ($configuration->dropped) {
            StayConfiguration::DROPPED_HOLDER => __('You already have a permit for this fishery, so we removed the permit from your order. Check the price before you go on.'),
            StayConfiguration::DROPPED_UNAVAILABLE => __('The selected permit can not be bought with this stay any more. Check your choice before you go on.'),
            default => null,
        };
    }

    /**
     * Odmowa zamówienia słowami dla wędkarza: termin zajęty przez rezerwację i przez zakup innej osoby brzmi tak samo
     * (074 R54 — portal nie odróżnia blokady od rezerwacji), brzmienie z `StayConfiguration::occupiedNotice()`; reszta
     * ze słownika odmów (G11).
     */
    private static function refusalFor(OrderOutcome $outcome, Fishery $fishery): ?string
    {
        return $outcome->booking?->reason?->isOccupancy() === true
            ? StayConfiguration::occupiedNotice($fishery)
            : $outcome->message();
    }

    /** Opublikowane łowisko z zakupem online — slug z adresu; każde inne: 404. */
    private function fishery(string $slug): Fishery
    {
        return OnlineSale::fisheryBySlug($slug) ?? abort(404);
    }

    private function toCalendar(Fishery $fishery): RedirectResponse
    {
        return redirect()->to($this->calendarUrl($fishery));
    }

    /** Kalendarz na stronie łowiska — dokąd wraca adres, z którego nie da się złożyć konfiguratora. */
    private function calendarUrl(Fishery $fishery): string
    {
        return (PortalRoutes::fisheryUrl($fishery) ?? PortalRoutes::homeUrl()).'#'.PortalRoutes::CALENDAR_ANCHOR[app()->getLocale()];
    }
}
