<?php

namespace App\Mail;

use App\Models\Order;
use App\Services\AmountFormatter;
use App\Services\FisheryLocation;
use App\Services\Orders\OrderConfirmation;
use App\Services\Orders\OrderSummary;
use App\Services\PortalRoutes;

/**
 * Do WĘDKARZA (zadanie 078, R67, R70): potwierdzenie opłaconego zamówienia — jeden mail na zamówienie, ze wszystkimi
 * pozycjami. Treść z danych zamrożonych w zamówieniu (`OrderConfirmation`): kwoty pozycji bez rozbicia na doby,
 * zasady zwrotu w brzmieniu z chwili zakupu, wersje dokumentów jako linki, dane łowiska. Bez załączników i bez
 * dopisku o płatności symulowanej (075 R63).
 *
 * Wysyła słuchacz `OrderPaid` (`OrderPaidMails`) — raz, po zatwierdzeniu realizacji (R151); język konta (R153).
 */
class OrderPaidMail extends PortalMailable
{
    public function __construct(public readonly Order $order, ?string $mailLocale = null)
    {
        parent::__construct($order->fishery, $mailLocale);
    }

    public static function key(): string
    {
        return 'order-paid';
    }

    protected function subjectLine(): string
    {
        return __('Purchase confirmation :number', ['number' => $this->order->number]);
    }

    protected function htmlView(): string
    {
        return 'emails.order-paid';
    }

    protected function textView(): string
    {
        return 'emails.order-paid-text';
    }

    protected function viewData(): array
    {
        $order = $this->order;
        $fishery = $order->fishery;
        $currency = $order->currency;

        return [
            'greeting' => __('Thank you for your purchase, :name.', ['name' => $order->user->name ?? '']),
            'fisheryName' => $fishery->name ?? '',
            'lines' => array_map(fn (array $line): array => [
                ...$line,
                'amount' => AmountFormatter::forVisitor($line['amount_cents'], $currency),
            ], OrderConfirmation::lines($order)),
            'total' => AmountFormatter::forVisitor((int) $order->total_cents, $currency),
            'refundRules' => OrderSummary::refundRules($order),
            'documents' => OrderConfirmation::documents($order, $this->locale),
            'accountUrl' => PortalRoutes::accountUrl(OrderConfirmation::hasReservation($order) ? 'reservations' : 'permits', $this->locale),
            'fisheryDetails' => $fishery === null ? [] : [
                __('Fishery') => $fishery->name,
                __('Address') => FisheryLocation::addressLine($fishery->street, $fishery->building_number, $fishery->zip_code, $fishery->town, $fishery->state?->name),
                __('Phone') => $fishery->phone,
                __('Email') => $fishery->email,
            ],
        ];
    }
}
