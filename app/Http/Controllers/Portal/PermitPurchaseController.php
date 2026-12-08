<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Fishery;
use App\Models\User;
use App\Services\Orders\OnlineSale;
use App\Services\Orders\OrderPermitRequest;
use App\Services\Orders\OrderPlacement;
use App\Services\Orders\OrderRequest;
use App\Services\Permits\PermitOffer;
use App\Services\Permits\PermitOfferCard;
use App\Services\PortalRoutes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Zakup samego pozwolenia w portalu (zadanie 077, makieta 073 §3): strona wyboru przed zamówieniem i utworzenie
 * zamówienia.
 *
 * - `show()` — GET, bez logowania; stan (kupowany rodzaj, pozwolenie opiekuna dokładane do zamówienia) żyje w adresie
 *   (ADR-022). **Niczego nie zapisuje.** Gość widzi wybór i wejście do logowania albo rejestracji;
 * - `signIn()` — zapisuje adres strony zakupu jako zamierzony i odsyła do logowania albo rejestracji (073 R101):
 *   po zalogowaniu (hasło, Google, 2FA, potwierdzenie adresu) wędkarz wraca na TEN adres;
 * - `store()` — POST zalogowanego konta z potwierdzonym adresem: `OrderPlacement::place()` tworzy zamówienie razem
 *   z miejscem w limicie sprzedaży; odmowa reguł sprzedaży wraca komunikatem na stronę zakupu.
 *
 * ⚠️ Id rodzaju z adresu i z formularza to dane od klienta: rodzaj wyszukuje WYŁĄCZNIE `PermitOffer::card()` (oferta
 * łowiska), a reguły sprzedaży i tak sprawdza `PermitSale::reserve()` pod blokadą. Kontroler niczego nie rozstrzyga.
 */
class PermitPurchaseController extends Controller
{
    public function __construct(private readonly OrderPlacement $placement) {}

    public function show(Request $request, string $fishery): View|RedirectResponse
    {
        $locale = app()->getLocale();
        $record = $this->fishery($fishery);
        $user = $request->user();
        $state = PortalRoutes::permitPurchaseStateFrom($request->query(), $locale);
        $cards = PermitOffer::for($record, $user instanceof User ? $user : null);
        $card = $this->cardOf($cards, $state['permit']);

        if ($card === null) {
            return $this->toOffer($record);
        }

        $forChild = (bool) $card->permit->is_for_child;
        $choices = $forChild ? PermitOffer::guardianChoices($cards, $card->permit) : [];
        $guardianPermit = $forChild && $user instanceof User ? PermitOffer::guardianPermit($user, $record, $card->permit) : null;

        return view('portal.order.permit', [
            'fishery' => $record,
            'card' => $card,
            'user' => $user instanceof User ? $user : null,
            'guardianPermit' => $guardianPermit,
            'guardianChoices' => $guardianPermit === null ? $choices : [],
            'guardian' => $guardianPermit === null ? $this->cardOf($choices, $state['guardian']) : null,
            'offerUrl' => $this->offerUrl($record),
        ]);
    }

    /** Wejście gościa do logowania (`?register=1` — do rejestracji) z powrotem na stronę zakupu. */
    public function signIn(Request $request, string $fishery): RedirectResponse
    {
        $locale = app()->getLocale();
        $record = $this->fishery($fishery);
        $state = PortalRoutes::permitPurchaseStateFrom($request->query(), $locale);

        if ($state['permit'] === null) {
            return $this->toOffer($record);
        }

        // Adres składany od nowa z rozpoznanego stanu — nigdy przepisany z żądania.
        $target = PortalRoutes::permitPurchaseUrl($record, $state['permit'], $state['guardian'], $locale);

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

        $data = $request->validate([
            'permit' => ['required', 'integer', 'min:1'],
            'guardian' => ['nullable', 'integer', 'min:1'],
            'child_name' => ['nullable', 'string', 'max:255'],
        ]);

        $cards = PermitOffer::for($record, $user);
        $card = $this->cardOf($cards, (int) $data['permit']);

        if ($card === null) {
            return $this->toOffer($record);
        }

        $guardian = $this->cardOf($cards, isset($data['guardian']) ? (int) $data['guardian'] : null);
        $back = PortalRoutes::permitPurchaseUrl($record, (int) $card->permit->getKey(), $guardian?->permit->getKey(), $locale);
        $forChild = (bool) $card->permit->is_for_child;

        $permits = [new OrderPermitRequest($card->permit, $forChild ? trim((string) ($data['child_name'] ?? '')) : null)];

        // Pozwolenie opiekuna dokładane do tego samego zamówienia (073 R42) — tylko przy pozwoleniu dla dziecka.
        if ($forChild && $guardian !== null && ! $guardian->permit->is_for_child) {
            $permits[] = new OrderPermitRequest($guardian->permit);
        }

        $outcome = $this->placement->place(new OrderRequest($user, $record, null, $permits));

        if (! $outcome->succeeded || $outcome->order === null) {
            return redirect()->to($back)->withInput()->with('order_notice', $outcome->message());
        }

        return redirect()->to(PortalRoutes::orderUrl('summary', $outcome->order->routeNumber(), $locale));
    }

    /** Opublikowane łowisko z zakupem online — slug z adresu; każde inne: 404. */
    private function fishery(string $slug): Fishery
    {
        $record = Fishery::query()->published()->with(['state', 'currency'])->where('slug', $slug)->first();

        if ($record === null || ! OnlineSale::availableIn($record)) {
            abort(404);
        }

        return $record;
    }

    /**
     * @param  list<PermitOfferCard>  $cards
     */
    private function cardOf(array $cards, ?int $permitId): ?PermitOfferCard
    {
        foreach ($cards as $card) {
            if ($permitId !== null && (int) $card->permit->getKey() === $permitId) {
                return $card;
            }
        }

        return null;
    }

    private function toOffer(Fishery $fishery): RedirectResponse
    {
        return redirect()->to($this->offerUrl($fishery));
    }

    /** Zakładka „Pozwolenia" strony łowiska. */
    private function offerUrl(Fishery $fishery): string
    {
        return (PortalRoutes::fisheryUrl($fishery) ?? PortalRoutes::homeUrl()).'#'.PortalRoutes::fisheryTabAnchor('permits');
    }
}
