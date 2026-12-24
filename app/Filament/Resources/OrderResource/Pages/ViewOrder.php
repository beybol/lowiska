<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Resources\OrderResource;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Services\AmountFormatter;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

/**
 * Szczegóły zamówienia — tylko do odczytu (zadanie 075): pozycje, płatności (operator, stan, znacznik „symulowana")
 * i dziennik surowych zdarzeń płatności. Wyłącznie w panelu administratora; `ViewRecord::authorizeAccess()` pyta
 * `view` polityki zamówienia — płatność i jej zdarzenia nie mają własnego zasobu ani polityki
 * (`docs/conventions/autoryzacja.md` §5).
 *
 * ⚠️ Bez akcji nagłówka: zamówienie i płatność zmieniają wyłącznie usługi (`App\Services\Orders`,
 * `App\Services\Payments`).
 */
class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    /** Relacje ekranu ładowane raz — pozycje, płatności i zdarzenia każdej płatności czytane są wierszami. */
    protected function resolveRecord(int|string $key): Model
    {
        return parent::resolveRecord($key)->loadMissing(['items', 'payments.events', 'fishery', 'fisheryWithTrashed', 'user']);
    }

    public function getTitle(): string
    {
        /** @var Order $record */
        $record = $this->getRecord();

        return __('Order').' '.$record->number;
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('Order'))->schema([
                    TextEntry::make('number')->label(__('Order number'))->fontFamily('mono'),
                    TextEntry::make('status')->label(__('Status'))->badge()
                        ->state(fn (Order $record): string => OrderResource::statusLabel($record))
                        ->color(fn (Order $record): string => $record->status->color()),
                    TextEntry::make('total')->label(__('Amount'))
                        ->state(fn (Order $record): string => AmountFormatter::cents((int) $record->total_cents, $record->currency)),
                    TextEntry::make('fisheryWithTrashed.name')->label(__('Fishery')),
                    TextEntry::make('user.email')->label(__('Account'))->placeholder('—'),
                    TextEntry::make('created')->label(__('Created at'))
                        ->state(fn (Order $record): ?string => $record->local($record->created_at?->toImmutable())?->format('d.m.Y H:i')),
                    TextEntry::make('failure_reason')->label(__('Failure reason'))
                        ->visible(fn (Order $record): bool => $record->failure_reason !== null)
                        ->columnSpanFull(),
                ])->columns(3),
                Section::make(__('Items'))->schema([
                    RepeatableEntry::make('item_list')->hiddenLabel()
                        ->state(fn (Order $record): array => $record->items->map(fn (OrderItem $item): array => [
                            'title' => $item->title(),
                            'kind' => $item->kind->label(),
                            'amount' => AmountFormatter::cents((int) $item->amount_cents, $record->currency),
                        ])->all())
                        ->schema([
                            TextEntry::make('title')->hiddenLabel(),
                            TextEntry::make('kind')->hiddenLabel(),
                            TextEntry::make('amount')->hiddenLabel(),
                        ])
                        ->columns(3),
                ]),
                Section::make(__('Payments'))->schema([
                    RepeatableEntry::make('payment_list')->hiddenLabel()
                        ->placeholder(__('No payment was started'))
                        ->state(fn (Order $record): array => $record->payments->map(fn (Payment $payment): array => self::paymentRow($record, $payment))->all())
                        ->schema([
                            TextEntry::make('amount')->label(__('Amount')),
                            TextEntry::make('driver')->label(__('Payment operator')),
                            TextEntry::make('status')->label(__('Status'))->badge()->color('gray'),
                            TextEntry::make('recipient')->label(__('Recipient'))->placeholder('—'),
                            TextEntry::make('reference')->label(__('Operator reference'))->fontFamily('mono')->placeholder('—'),
                            TextEntry::make('events')->label(__('Events'))->listWithLineBreaks()->columnSpanFull(),
                            TextEntry::make('payloads')->label(__('Event content'))->fontFamily('mono')->listWithLineBreaks()->columnSpanFull(),
                        ])
                        ->columns(5),
                ]),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function paymentRow(Order $order, Payment $payment): array
    {
        return [
            'amount' => $payment->amountLabel(),
            'driver' => $payment->driverLabel(),
            'status' => $payment->status->label(),
            'recipient' => $payment->recipient_name,
            'reference' => $payment->provider_reference,
            'events' => $payment->events->map(fn (PaymentEvent $event): string => self::eventLine($order, $payment, $event))->all(),
            'payloads' => $payment->events->map(fn (PaymentEvent $event): string => '#'.$event->getKey().' '.json_encode($event->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))->all(),
        ];
    }

    /** Dlaczego zdarzenie nie zmieniło płatności; `null`, gdy zmieniło. */
    private static function eventEffect(Payment $payment, PaymentEvent $event): ?string
    {
        return match (true) {
            $event->applied => null,
            $event->hasWrongAmount($payment) => __('wrong amount: :amount — not accepted', [
                'amount' => AmountFormatter::cents((int) $event->amount_cents, $event->currency),
            ]),
            default => __('repeated — no effect'),
        };
    }

    /** „#12 · 08.12.2027 21:22 · Powiadomienie operatora · Opłacona · powtórzone". */
    private static function eventLine(Order $order, Payment $payment, PaymentEvent $event): string
    {
        return implode(' · ', array_filter([
            '#'.$event->getKey(),
            $order->local($event->created_at->toImmutable())?->format('d.m.Y H:i:s'),
            $event->kind->label(),
            $event->reported_status?->label(),
            self::eventEffect($payment, $event),
        ]));
    }
}
