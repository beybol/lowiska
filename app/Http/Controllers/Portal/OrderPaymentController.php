<?php

namespace App\Http\Controllers\Portal;

use App\Enums\OrderStatus;
use App\Enums\PaymentState;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Orders\AnglerOrders;
use App\Services\Orders\OrderCheckout;
use App\Services\Orders\OrderConfirmation;
use App\Services\Payments\FakePaymentDriver;
use App\Services\Payments\PaymentDrivers;
use App\Services\Payments\PaymentNotifications;
use App\Services\PortalRoutes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Płatność zamówienia w portalu (zadanie 075, ADR-037): „Przejdź do płatności", strona atrapy płatności (tryb
 * demonstracyjny) i strona stanu zamówienia — adres powrotu z płatności.
 *
 * ⚠️ Numer zamówienia z adresu wyszukuje WYŁĄCZNIE `AnglerOrders::find()` — zakres konta, cudze zamówienie → 404.
 *
 * ⚠️ **GET niczego nie zmienia** — także powrót klienta z płatności (`status()`): pokazuje stan zapisany przez
 * obsługę powiadomienia. Zamówienie opłaca wyłącznie `PaymentNotifications::handle()`.
 *
 * ⚠️ `start()` jest wejściem do płatności dla podsumowania zakupu (zadanie 077). Płatność zaczyna WYŁĄCZNIE
 * `OrderCheckout::pay()`: telefon, dane wymagane przez łowisko i akceptację dokumentów sprawdza serwer — bezpośredni
 * POST bez nich wraca na podsumowanie z komunikatami i niczego nie zaczyna (R202). Nie wołaj stąd
 * `PaymentCheckout::begin()`.
 */
class OrderPaymentController extends Controller
{
    public function __construct(
        private readonly AnglerOrders $orders,
        private readonly OrderCheckout $checkout,
        private readonly PaymentNotifications $notifications,
    ) {}

    /** „Przejdź do płatności" — POST z CSRF; przekierowuje pod adres podany przez sterownik płatności. */
    public function start(Request $request, string $order): RedirectResponse
    {
        $user = $this->user($request);
        $found = $this->orders->find($user, $order);
        $outcome = $this->checkout->pay($found, $user, (array) $request->input('consents', []), $request->ip());

        if ($outcome->blocked()) {
            return redirect()->to(PortalRoutes::orderUrl('summary', $found->routeNumber()))->withErrors($outcome->errors);
        }

        if ($outcome->payment === null || ! $outcome->payment->succeeded || $outcome->payment->redirectUrl === null) {
            return $this->toStatus($found)->with('order_notice', $outcome->payment?->message());
        }

        return redirect()->away($outcome->payment->redirectUrl);
    }

    /**
     * Strona stanu zamówienia, adres powrotu z płatności i ekran potwierdzenia zakupu (075 R163, 078 R156) — tylko
     * odczyt: „opłacone" dopiero po powiadomieniu operatora, do tego czasu „płatność w toku" (073 R104).
     */
    public function status(Request $request, string $order): View
    {
        $user = $this->user($request);
        $found = $this->orders->find($user, $order);

        return view('portal.order.status', [
            'order' => $found,
            'stage' => AnglerOrders::stage($found),
            'payment' => $found->shownPayment(),
            'lines' => OrderConfirmation::lines($found),
            'email' => $user->email,
        ]);
    }

    /** Strona atrapy płatności (R160) — wyłącznie w trybie demonstracyjnym i dla zamówienia czekającego na płatność. */
    public function demo(Request $request, string $order): View|RedirectResponse
    {
        $found = $this->orders->find($this->user($request), $order);
        $payment = $this->demoPaymentOf($found);

        if ($payment === null) {
            return $this->toStatus($found);
        }

        return view('portal.order.demo-payment', [
            'order' => $found,
            'payment' => $payment,
            // Po terminie blokady — komunikat zamiast przycisku (R160).
            'expired' => ! $found->isHolding(),
        ]);
    }

    /**
     * „Zapłać" na stronie atrapy — POST z CSRF. Atrapa od razu, synchronicznie zgłasza powiadomienie „opłacona"
     * tym samym kodem obsługi, co prawdziwy operator (R61), a klient wraca na stronę stanu zamówienia.
     */
    public function demoPay(Request $request, string $order): RedirectResponse
    {
        $found = $this->orders->find($this->user($request), $order);
        $payment = $this->demoPaymentOf($found);

        if ($payment === null) {
            return $this->toStatus($found);
        }

        if (! $found->isHolding()) {
            return redirect()->to(PortalRoutes::orderUrl('demo-payment', $found->routeNumber()));
        }

        $driver = app(FakePaymentDriver::class);
        $this->notifications->handle($driver, $driver->paidNotification($payment));

        return $this->toStatus($found);
    }

    /**
     * Rozpoczęta płatność atrapy tego zamówienia — `null`, gdy zamówienie nie czeka już na płatność albo płatności
     * nie rozpoczęto. Poza trybem demonstracyjnym strony atrapy nie ma (404).
     */
    private function demoPaymentOf(Order $order): ?Payment
    {
        abort_unless(PaymentDrivers::isDemo(), 404);

        if ($order->status !== OrderStatus::AwaitingPayment) {
            return null;
        }

        return $order->payments->first(fn (Payment $payment): bool => $payment->isSimulated()
            && $payment->status === PaymentState::Started
            && $payment->provider_reference !== null);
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
