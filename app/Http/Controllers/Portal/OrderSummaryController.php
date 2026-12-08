<?php

namespace App\Http\Controllers\Portal;

use App\Enums\AnglerDataField;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\User;
use App\Rules\PhoneNumber;
use App\Services\AnglerDataSharing;
use App\Services\AnglerPhotos;
use App\Services\Orders\AnglerOrders;
use App\Services\Orders\OrderCheckout;
use App\Services\Orders\OrderLifecycle;
use App\Services\Orders\OrderSummary;
use App\Services\Payments\PaymentDrivers;
use App\Services\PortalRoutes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\View\View;

/**
 * Wspólne podsumowanie zamówienia w portalu (zadanie 077, makieta 073 §5) — jeden ekran dla zamówienia z rezerwacją,
 * z pozwoleniem i z obojgiem: pozycje z rozbiciem, dane wymagane przez łowisko, obowiązki informacyjne, dokumenty,
 * telefon, termin blokady, „Przejdź do płatności" i „Zmień wybór".
 *
 * ⚠️ Numer zamówienia z adresu wyszukuje WYŁĄCZNIE `AnglerOrders::find()` — zakres konta, cudze zamówienie → 404.
 * ⚠️ **GET niczego nie zmienia.** Braki danych zapisuje `details()` (w KONCIE wędkarza — 072), zamówienie porzuca
 * `abandon()`. Płatność zaczyna `OrderPaymentController::start()` przez `OrderCheckout::pay()` — tam serwer sprawdza
 * te same warunki, które ten ekran pokazuje (`OrderCheckout` jest ich jedynym domem).
 */
class OrderSummaryController extends Controller
{
    public function __construct(
        private readonly AnglerOrders $orders,
        private readonly OrderCheckout $checkout,
        private readonly OrderLifecycle $lifecycle,
    ) {}

    public function show(Request $request, string $order): View|RedirectResponse
    {
        $user = $this->user($request);
        $found = $this->orders->find($user, $order);

        // Podsumowanie istnieje tylko dla zamówienia czekającego na „Przejdź do płatności"; resztę pokazuje strona stanu.
        if (AnglerOrders::stage($found) !== AnglerOrders::STAGE_AWAITING) {
            return $this->toStatus($found);
        }

        $found->loadMissing('fishery.company');

        return view('portal.order.summary', [
            'order' => $found,
            'user' => $user,
            'lines' => OrderSummary::lines($found),
            'refundRules' => OrderSummary::refundRules($found),
            'secondsLeft' => OrderSummary::secondsLeft($found),
            'documents' => $this->checkout->documentsToAccept($found, $user),
            'required' => $found->fishery === null ? [] : AnglerDataSharing::required($found->fishery),
            'profile' => $user->anglerProfile,
            'missing' => $this->checkout->missingData($found, $user),
            'needsPhone' => $this->checkout->needsPhone($user),
            'demo' => PaymentDrivers::isDemo(),
        ]);
    }

    /**
     * Uzupełnienie braków na podsumowaniu: telefon (073 R44) i dane dodatkowe wymagane przez łowisko (072). Zapis
     * w koncie wędkarza — łowisko dostaje je dopiero przy realizacji zamówienia. Przyjmuje WYŁĄCZNIE pola, których
     * dziś brakuje; nie jest drugim formularzem profilu.
     */
    public function details(Request $request, string $order): RedirectResponse
    {
        $user = $this->user($request);
        $found = $this->orders->find($user, $order);
        $missing = $this->checkout->missingData($found, $user);
        $needsPhone = $this->checkout->needsPhone($user);

        $data = $request->validate(array_filter([
            'phone' => $needsPhone ? ['required', 'string', 'max:30', new PhoneNumber] : null,
            'card_number' => in_array(AnglerDataField::CardNumber, $missing, true) ? ['required', 'string', 'max:'.AnglerDataSharing::CARD_NUMBER_MAX] : null,
            'photo' => in_array(AnglerDataField::Photo, $missing, true) ? ['required', ...AnglerPhotos::rules()] : null,
        ]), [
            'photo.mimetypes' => __('Choose a JPG, PNG or WebP photo.'),
            'photo.max' => __('The photo can be up to 5 MB.'),
        ]);

        if (isset($data['phone'])) {
            $user->update(['phone' => trim((string) $data['phone'])]);
        }

        if (isset($data['card_number'])) {
            AnglerDataSharing::saveCardNumber($user, (string) $data['card_number']);
        }

        $photo = $request->file('photo');

        if (isset($data['photo']) && $photo instanceof UploadedFile) {
            AnglerDataSharing::savePhoto($user, $photo);
        }

        return $this->toSummary($found)->with('order_saved', __('Your details have been saved.'));
    }

    /** „Zmień wybór" (073 R37): zamówienie porzucone, blokada zwolniona od razu; wędkarz wraca na stronę łowiska. */
    public function abandon(Request $request, string $order): RedirectResponse
    {
        $found = $this->orders->find($this->user($request), $order);
        $outcome = $this->lifecycle->abandon($found);

        if (! $outcome->succeeded) {
            return $this->toStatus($found)->with('order_notice', $outcome->message());
        }

        $state = OrderSummary::configuratorState($found);

        // Zamówienie z rezerwacją wraca do konfiguratora z zachowanym wyborem (zadanie 076).
        if ($found->fishery !== null && $state !== null) {
            return redirect()->to(PortalRoutes::stayPurchaseUrl($found->fishery, $state));
        }

        $fisheryUrl = $found->fishery === null ? null : PortalRoutes::fisheryUrl($found->fishery);

        return $fisheryUrl === null
            ? $this->toStatus($found)
            : redirect()->to($fisheryUrl.(OrderSummary::hasOnlyPermits($found) ? '#'.PortalRoutes::fisheryTabAnchor('permits') : ''));
    }

    private function toSummary(Order $order): RedirectResponse
    {
        return redirect()->to(PortalRoutes::orderUrl('summary', $order->routeNumber()));
    }

    private function toStatus(Order $order): RedirectResponse
    {
        return redirect()->to(PortalRoutes::orderUrl('status', $order->routeNumber()));
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
