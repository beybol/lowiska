<?php

namespace App\Filament\Resources;

use App\Enums\OrderStatus;
use App\Filament\Resources\OrderResource\Pages\ListOrders;
use App\Filament\Resources\OrderResource\Pages\ViewOrder;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\AmountFormatter;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Zamówienia zakupu online (zadanie 074, R56, R123) — lista i szczegóły (z płatnościami i dziennikiem ich zdarzeń,
 * zadanie 075) **tylko do odczytu**, wyłącznie w panelu administratora (zasobu nie ma na liście `OwnerPanelProvider`). Tu widać także zamówienia wygasłe, porzucone i nieudane,
 * których wędkarz ani łowisko nie widzą (R57).
 *
 * ⚠️ Zasób niczego nie zapisuje i nie dostanie akcji zmieniającej stan: zamówienie żyje wyłącznie przez usługi
 * z `App\Services\Orders` (blokada zasobów i stan zmieniają się razem). Dlatego `canCreate()`, `canEdit()`
 * i `canDelete()` zwracają `false` niezależnie od uprawnień.
 */
class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shopping-cart';

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            // Lista renderuje łowisko, konto i pozycje każdego wiersza — bez eager-loadu to N+1.
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['fishery', 'fisheryWithTrashed', 'user', 'items', 'payments']))
            ->columns([
                TextColumn::make('number')
                    ->label(__('Order number'))
                    ->fontFamily('mono')
                    ->searchable(),
                TextColumn::make('fisheryWithTrashed.name')
                    ->label(__('Fishery'))
                    ->searchable(),
                TextColumn::make('user.email')
                    ->label(__('Account'))
                    ->placeholder('—')
                    ->searchable(),
                TextColumn::make('items')
                    ->label(__('Items'))
                    ->state(fn (Order $record): array => $record->items->map(fn (OrderItem $item): string => $item->title())->all())
                    ->listWithLineBreaks(),
                TextColumn::make('total_cents')
                    ->label(__('Amount'))
                    ->state(fn (Order $record): string => AmountFormatter::cents((int) $record->total_cents, $record->currency))
                    ->alignEnd(),
                // Płatność (zadanie 075): kwota, chwila opłacenia albo stan, znacznik „symulowana" dla atrapy.
                TextColumn::make('payment')
                    ->label(__('Payment'))
                    ->state(fn (Order $record): ?string => $record->paymentSummary())
                    ->placeholder('—'),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->state(fn (Order $record): string => self::statusLabel($record))
                    ->color(fn (Order $record): string => $record->status->color())
                    ->tooltip(fn (Order $record): ?string => $record->failure_reason),
                TextColumn::make('created_at')
                    ->label(__('Created at'))
                    ->state(fn (Order $record): ?string => $record->local($record->created_at?->toImmutable())?->format('d.m.Y H:i')),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Status'))
                    ->options(OrderStatus::options()),
            ]);
    }

    /** „Oczekuje na płatność · do 21:52" dla zamówienia trzymającego zasoby; w pozostałych stanach sama nazwa stanu. */
    public static function statusLabel(Order $order): string
    {
        return $order->isHolding()
            ? $order->status->label().' · '.__('until :time', ['time' => (string) $order->local($order->hold_expires_at)?->format('H:i')])
            : $order->status->label();
    }

    /** „2027-K7Q2XM · Opłacone" — numer i stan zamówienia przy rezerwacji i pozwoleniu w panelach (R56). */
    public static function referenceOf(?Order $order): ?string
    {
        return $order === null ? null : $order->number.' · '.$order->status->label();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'view' => ViewOrder::route('/{record}'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getModelLabel(): string
    {
        return __('Order');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Orders');
    }

    public static function getNavigationLabel(): string
    {
        return __('Orders');
    }

    public static function getNavigationSort(): ?int
    {
        return 4;
    }
}
