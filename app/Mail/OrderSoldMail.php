<?php

namespace App\Mail;

use App\Models\Order;
use App\Services\AmountFormatter;
use App\Services\Orders\OrderConfirmation;

/**
 * Do ŁOWISKA (zadanie 078, R68, R69): nowa sprzedaż online — przy każdym opłaconym zamówieniu, na adres z sekcji
 * „Kontakt" łowiska; brak adresu = tylko panel. Krótki: kto kupił, co i za ile, link do panelu — szczegóły są w panelu.
 *
 * Wiadomość OD portalu, nie od łowiska — bez `fishery` w layoucie (wzorem `AnglerLinkRejectedMail`, `integracje.md` §2);
 * język domyślny portalu (R153).
 */
class OrderSoldMail extends PortalMailable
{
    public function __construct(
        public readonly Order $order,
        public readonly string $panelUrl,
        ?string $mailLocale = null,
    ) {
        parent::__construct(null, $mailLocale);
    }

    public static function key(): string
    {
        return 'order-sold';
    }

    protected function subjectLine(): string
    {
        $position = OrderConfirmation::positionName($this->order);

        return $position === null
            ? __('New online sale at :fishery', ['fishery' => $this->order->fishery->name ?? ''])
            : __('New online sale at :fishery: :position', ['fishery' => $this->order->fishery->name ?? '', 'position' => $position]);
    }

    protected function htmlView(): string
    {
        return 'emails.order-sold';
    }

    protected function textView(): string
    {
        return 'emails.order-sold-text';
    }

    protected function reason(): string
    {
        return __('You are receiving this message because this address is the contact address of the fishery on Fisherya.');
    }

    protected function viewData(): array
    {
        $order = $this->order;
        $contact = $order->angler?->effectiveContact() ?? [];

        return [
            'fisheryName' => $order->fishery->name ?? '',
            'details' => [
                __('Purchasing angler') => collect([$contact['name'] ?? $order->user?->name, $contact['phone'] ?? $order->user?->phone])->filter()->implode(' · '),
                __('Order') => $order->number,
            ],
            'lines' => array_map(fn (array $line): array => [
                ...$line,
                'amount' => AmountFormatter::cents($line['amount_cents'], $order->currency),
            ], OrderConfirmation::lines($order)),
            'total' => AmountFormatter::cents((int) $order->total_cents, $order->currency),
        ];
    }
}
