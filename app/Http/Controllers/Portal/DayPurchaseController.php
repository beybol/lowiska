<?php

namespace App\Http\Controllers\Portal;

use App\Enums\ReservationKind;
use App\Http\Controllers\Controller;
use App\Models\Fishery;
use App\Models\User;
use App\Services\Orders\DayConfigurator;
use App\Services\Orders\DayPurchaseState;
use App\Services\Orders\OnlineSale;
use App\Services\Orders\OrderPlacement;
use App\Services\Orders\OrderRequest;
use App\Services\Orders\PurchaseNotices;
use App\Services\PortalRoutes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Zakup dniówki albo wejściówki w portalu (zadanie 086, 086-R5) — ten sam podział co `StayPurchaseController`:
 *
 * - `show()` — GET, bez logowania; stan (stanowisko, dzień, skład, pozwolenie) żyje w adresie. **Niczego nie zapisuje** —
 *   podgląd liczy `DayConfigurator`, a przelicza na żywo komponent `App\Livewire\Portal\DayPurchase`;
 * - `signIn()` — zapisuje adres konfiguratora jako zamierzony i odsyła do logowania albo rejestracji;
 * - `store()` — POST zalogowanego konta z potwierdzonym adresem: `OrderPlacement::place()` tworzy zamówienie z pozycją
 *   dnia (i pozwoleniem spełniającym wymóg stanowiska dniówki) i przekierowuje na wspólne podsumowanie.
 *
 * Typ dnia niesie TRASA (`defaults['kind']`, `PortalRoutes::DAY_PURCHASE_PAGE`), nie adres. ⚠️ Wszystko z adresu
 * i z formularza to dane od klienta: kształt pilnuje `DayPurchaseState`, stanowisko i pozwolenie wyszukuje
 * `DayConfigurator` w zakresie łowiska, a reguły sprzedaży i cenę i tak sprawdza zamówienie pod blokadami (R229).
 */
class DayPurchaseController extends Controller
{
    public function __construct(private readonly OrderPlacement $placement) {}

    public function show(Request $request, string $fishery): View|RedirectResponse
    {
        $record = $this->fishery($fishery);
        $user = $request->user();
        $state = DayPurchaseState::fromQuery(self::kind($request), $request->query(), app()->getLocale());
        $configuration = DayConfigurator::configure($record, $state, $user instanceof User ? $user : null);

        if ($configuration === null) {
            return $this->toCalendar($record);
        }

        return view('portal.order.day', ['fishery' => $record, 'configuration' => $configuration]);
    }

    /** Wejście gościa do logowania (`?register=1` — do rejestracji) z powrotem na adres konfiguratora dnia. */
    public function signIn(Request $request, string $fishery): RedirectResponse
    {
        $locale = app()->getLocale();
        $record = $this->fishery($fishery);
        $state = DayPurchaseState::fromQuery(self::kind($request), $request->query(), $locale);

        if ($state->date === null) {
            return $this->toCalendar($record);
        }

        // Adres składany od nowa z rozpoznanego stanu — nigdy przepisany z żądania.
        $target = PortalRoutes::dayPurchaseUrl($record, $state, $locale);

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
        $requested = DayPurchaseState::fromInput(self::kind($request), $request->post());
        $configuration = DayConfigurator::configure($record, $requested, $user);

        if ($configuration === null) {
            return $this->toCalendar($record);
        }

        $back = PortalRoutes::dayPurchaseUrl($record, $configuration->state, $locale);

        // Stan inny niż rozpoznany NIE tworzy zamówienia (R229): wędkarz najpierw widzi nowy wybór i cenę.
        if ($configuration->state != $requested || ! $configuration->canOrder()) {
            return redirect()->to($back)->with('order_notice', PurchaseNotices::changed($configuration->dropped, $configuration->refusal(), $configuration->needsPermitChoice()));
        }

        $outcome = $this->placement->place(new OrderRequest($user, $record, null, $configuration->permitRequests(), $request->ip(), $configuration->dayRequest()));

        if (! $outcome->succeeded || $outcome->order === null) {
            return redirect()->to($back)->with('order_notice', PurchaseNotices::refusal($outcome, $record));
        }

        return redirect()->to(PortalRoutes::orderUrl('summary', $outcome->order->routeNumber(), $locale));
    }

    /** Typ dnia z trasy — nigdy z adresu ani z formularza. */
    private static function kind(Request $request): ReservationKind
    {
        return ReservationKind::from((string) $request->route('kind'));
    }

    /** Opublikowane łowisko z zakupem online — slug z adresu; każde inne: 404. */
    private function fishery(string $slug): Fishery
    {
        return OnlineSale::fisheryBySlug($slug) ?? abort(404);
    }

    private function toCalendar(Fishery $fishery): RedirectResponse
    {
        $locale = app()->getLocale();

        return redirect()->to((PortalRoutes::fisheryUrl($fishery, $locale) ?? PortalRoutes::homeUrl($locale)).'#'.PortalRoutes::CALENDAR_ANCHOR[$locale]);
    }
}
