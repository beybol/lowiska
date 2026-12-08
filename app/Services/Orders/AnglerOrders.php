<?php

namespace App\Services\Orders;

use App\Enums\OrderStatus;
use App\Enums\PaymentState;
use App\Models\Order;
use App\Models\User;
use Carbon\CarbonInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Zamówienia widziane przez KONTO wędkarza (zadanie 075) — jedyny dom zakresu odczytu stron zamówienia w portalu
 * (strona stanu, strona atrapy płatności, rozpoczęcie płatności).
 *
 * ⚠️ Numer zamówienia z adresu to dane od klienta: zamówienie wyszukuje WYŁĄCZNIE `find()`, w zakresie `user_id`
 * zalogowanego konta. Cudze zamówienie, nieznany numer i numer o złym kształcie dają **404**, nie 403 — strona nie
 * zdradza, że numer istnieje (ta sama reguła co `AnglerAccount::find()`).
 */
final class AnglerOrders
{
    /** Etapy strony stanu zamówienia — to, co widzi wędkarz (073 R104, 075 R163). */
    public const STAGE_PAID = 'paid';

    public const STAGE_FAILED = 'failed';

    public const STAGE_ABANDONED = 'abandoned';

    public const STAGE_EXPIRED = 'expired';

    /** Płatność rozpoczęta, wynik jeszcze nie przyszedł — „płatność w toku". */
    public const STAGE_PROCESSING = 'processing';

    public const STAGE_AWAITING = 'awaiting';

    /** Zamówienie konta po numerze z adresu — spoza zakresu konta: 404. */
    public function find(User $user, string $routeNumber): Order
    {
        $number = OrderNumber::fromRoute($routeNumber);

        $order = $number === null ? null : Order::query()
            // Relacje potwierdzenia mają jeden dom (`OrderConfirmation::RELATIONS`: pozycje z tym, co z nich powstało —
            // 078, R155); strony zamówienia dokładają płatności.
            ->with([...OrderConfirmation::RELATIONS, 'payments'])
            ->where('user_id', $user->getKey())
            ->where('number', $number)
            ->first();

        return $order ?? throw new NotFoundHttpException;
    }

    /**
     * Etap zamówienia dla wędkarza. O wygaśnięciu rozstrzyga CZAS (R114): zamówienie oczekujące po terminie blokady
     * jest „wygasłe" także wtedy, gdy harmonogram nie zdążył zmienić stanu.
     */
    public static function stage(Order $order, ?CarbonInterface $now = null): string
    {
        return match (true) {
            $order->status === OrderStatus::Paid => self::STAGE_PAID,
            $order->status === OrderStatus::Failed => self::STAGE_FAILED,
            $order->status === OrderStatus::Abandoned => self::STAGE_ABANDONED,
            ! $order->isHolding($now) => self::STAGE_EXPIRED,
            // Rozpoczęta albo już opłacona, ale zamówienie jeszcze czeka na realizację.
            in_array($order->shownPayment()?->status, [PaymentState::Started, PaymentState::Paid], true) => self::STAGE_PROCESSING,
            default => self::STAGE_AWAITING,
        };
    }
}
