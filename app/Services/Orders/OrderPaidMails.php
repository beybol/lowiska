<?php

namespace App\Services\Orders;

use App\Enums\OrderItemKind;
use App\Events\OrderPaid;
use App\Filament\Resources\FisheryResource;
use App\Filament\Resources\ReservationResource;
use App\Mail\OrderPaidMail;
use App\Mail\OrderSoldMail;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\MailLocale;
use App\Services\PortalRoutes;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Maile o opłaconym zamówieniu (zadanie 078) — słuchacz zdarzenia `OrderPaid`, rejestrowany w `AppServiceProvider`.
 *
 * - **Wędkarz** (R67, R70): jeden mail na zamówienie, na adres konta, w języku konta (`MailLocale::forUser()`, R153).
 * - **Łowisko** (R68, R69): mail na adres z sekcji „Kontakt" łowiska sprzedaży, w języku domyślnym portalu;
 *   brak adresu — tylko panel.
 *
 * ⚠️ **Raz, po zatwierdzeniu realizacji** (R151): zdarzenie rozgłasza `PaymentNotifications::handle()` wyłącznie
 * przy przejściu zamówienia na `paid` — powtórzone powiadomienie i powrót klienta maili nie wywołują, więc nie ma
 * znacznika wysłania. **Błąd maila nie cofa realizacji** — tylko `report()`, i obejmuje CAŁY mail (budowa, adres
 * panelu, wysyłka), każdy z osobna.
 *
 * ⚠️ Maile zakupu **nie podlegają limitom próśb** `AnglerLinking::recordSend()` i ich nie zużywają (R152) — to
 * potwierdzenia czynności samego adresata, nie prośby wysyłane przez łowisko na cudzy adres.
 */
final class OrderPaidMails
{
    public function handle(OrderPaid $event): void
    {
        $order = $this->safely(fn (): ?Order => Order::query()->with(OrderConfirmation::RELATIONS)->find($event->order->getKey()));

        if (! $order instanceof Order) {
            return;
        }

        // Każdy mail osobno i w całości (budowa wiadomości, adres panelu, wysyłka): błąd jednego nie pomija drugiego
        // i nie wraca wyjątkiem do obsługi powiadomienia o płatności — zamówienie jest już zrealizowane.
        $this->safely(fn () => $this->toAngler($order));
        $this->safely(fn () => $this->toFishery($order));
    }

    /**
     * @template T
     *
     * @param  callable(): T  $step
     * @return T|null
     */
    private function safely(callable $step): mixed
    {
        try {
            return $step();
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    private function toAngler(Order $order): void
    {
        $email = $order->user?->email;

        if (blank($email)) {
            return;
        }

        Mail::to((string) $email)->send(new OrderPaidMail($order, MailLocale::forUser($order->user)));
    }

    private function toFishery(Order $order): void
    {
        $email = $order->fishery?->email;

        if (blank($email)) {
            return;
        }

        Mail::to((string) $email)->send(new OrderSoldMail($order, self::panelUrl($order), PortalRoutes::DEFAULT_LOCALE));
    }

    /** Szczegóły rezerwacji w panelu łowiska, a dla zamówienia z samymi pozwoleniami — „Pozwolenia wędkarzy". */
    private static function panelUrl(Order $order): string
    {
        $reservationId = $order->items->first(fn (OrderItem $item): bool => $item->kind === OrderItemKind::Reservation)?->reservation_id;

        return $reservationId !== null
            ? ReservationResource::getUrl('view', ['record' => $reservationId], panel: 'owner')
            : FisheryResource::getUrl('angler-permits', ['record' => $order->fishery_id], panel: 'owner');
    }
}
