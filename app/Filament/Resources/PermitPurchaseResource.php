<?php

namespace App\Filament\Resources;

use App\Enums\PaymentStatus;
use App\Enums\PermitPurchaseStatus;
use App\Enums\ReservationSource;
use App\Filament\Resources\FisheryResource\Pages\ManagePermitPurchases;
use App\Filament\Resources\PermitPurchaseResource\Pages\CreatePermitPurchase;
use App\Filament\Resources\PermitPurchaseResource\Pages\ListPermitPurchases;
use App\Filament\Resources\PermitPurchaseResource\PermitPurchaseActions;
use App\Models\FisheryAngler;
use App\Models\PermitPurchase;
use App\Services\FisheryAccess;
use App\Support\RowActions;
use Filament\Actions\BulkActionGroup;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Pozwolenia wędkarzy — zasób podrzędny łowiska sprzedaży, współdzielony przez oba panele (zadanie 062).
 *
 * ⚠️ Zasób istnieje, bo polityka odpowiada zasobowi (`autoryzacja.md` §5) — Shield generuje z niego uprawnienia
 * `*:permit_purchase`. W głównej nawigacji go nie ma: operator wchodzi z sub-nawigacji łowiska („Pozwolenia
 * wędkarzy", `ManagePermitPurchases`), a samodzielna lista zostaje celem deep-linku.
 *
 * ⚠️ Zapis WYŁĄCZNIE przez `PermitSale` — formularz woła serwis zamiast `Model::create()`, akcje modalne
 * (`PermitPurchaseActions`) tak samo. Zasób nie liczy limitów ani numerów.
 */
class PermitPurchaseResource extends Resource
{
    protected static ?string $model = PermitPurchase::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-identification';

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getModelLabel(): string
    {
        return __('Angler permit');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Angler permits');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('number')
                    ->label(__('Number'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('permit_name')
                    ->label(__('Permit'))
                    ->description(fn (PermitPurchase $record): string => $record->seasonLabel())
                    ->wrap(),
                TextColumn::make('holder')
                    ->label(__('Holder'))
                    ->state(fn (PermitPurchase $record): ?string => $record->holderName())
                    // Przy pozwoleniu dla dziecka pod imieniem dziecka — opiekun; inaczej telefon wędkarza.
                    ->description(fn (PermitPurchase $record): ?string => $record->is_for_child
                        ? __('Guardian').': '.($record->angler?->effectiveContact()['name'] ?? '—')
                        : $record->angler?->effectiveContact()['phone'])
                    ->wrap()
                    // ⚠️ Wyszukiwanie wyłącznie w relacjach TEGO łowiska (ADR-024) — zapytanie tabeli jest już zawężone;
                    // dane efektywne tą samą regułą co lista wędkarzy (`matchingContact()`), plus imię dziecka.
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        /** @var Builder<PermitPurchase> $query */
                        return $query->where(fn (Builder $group) => $group
                            ->where('child_name', 'like', '%'.addcslashes($search, '\\%_').'%')
                            ->orWhereHas('angler', function (Builder $angler) use ($search): void {
                                /** @var Builder<FisheryAngler> $angler */
                                $angler->matchingContact($search);
                            }));
                    }),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (PermitPurchaseStatus $state): string => $state->label())
                    ->color(fn (PermitPurchaseStatus $state): string => $state->color())
                    // Pod statusem: płatność (087, jak w rezerwacjach), „Do kontaktu" i znacznik sprzedaży online z numerem
                    // zamówienia (078 R71, R155); anulacji w demo nie ma (R72).
                    ->description(fn (PermitPurchase $record): string => self::statusDescription($record))
                    ->tooltip(fn (PermitPurchase $record): ?string => self::onlineLockedHint($record)),
                TextColumn::make('price_cents')
                    ->label(__('Amount'))
                    ->state(fn (PermitPurchase $record): string => $record->totalLabel())
                    ->description(fn (PermitPurchase $record): ?string => $record->agreed_price_cents !== null ? __('Agreed price') : null),
                TextColumn::make('fishery.name')
                    ->label(__('Sold at'))
                    ->description(fn (PermitPurchase $record): ?string => ($count = $record->getAttribute('covered_fisheries_count') ?? $record->coveredFisheries()->count()) > 1
                        ? trans_choice('Valid at :count fishery|Valid at :count fisheries', (int) $count, ['count' => $count])
                        : null)
                    ->toggleable(),
                TextColumn::make('creator.name')
                    ->label(__('Created by'))
                    ->description(fn (PermitPurchase $record): string => $record->source->label())
                    ->toggleable(isToggledHiddenByDefault: true),
                // Zakup online (zadanie 074, R56): numer i stan zamówienia, z którego pozwolenie powstało; pod spodem
                // płatność ze znacznikiem „symulowana" dla atrapy (075).
                TextColumn::make('order')
                    ->label(__('Online purchase'))
                    ->state(fn (PermitPurchase $record): ?string => OrderResource::referenceOf($record->orderItem?->order))
                    ->description(fn (PermitPurchase $record): ?string => $record->orderItem?->order?->paymentSummary())
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Status'))
                    ->options(PermitPurchaseStatus::options()),
                // Płatność pozwolenia (087).
                SelectFilter::make('payment_status')
                    ->label(__('Payment'))
                    ->options(PaymentStatus::options()),
                SelectFilter::make('long_term_permit_id')
                    ->label(__('Permit type'))
                    ->options(fn (mixed $livewire): array => self::permitTypeOptions(
                        $livewire instanceof ManagePermitPurchases ? (int) $livewire->getOwnerRecord()->getKey() : null,
                    )),
                // Sprzedaż online (078 R71).
                SelectFilter::make('source')
                    ->label(__('Source'))
                    ->options(ReservationSource::options()),
            ])
            ->recordActions([RowActions::menu(PermitPurchaseActions::all())])
            ->toolbarActions([BulkActionGroup::make(PermitPurchaseActions::bulk())])
            ->emptyStateHeading(__('No angler permits yet'))
            ->emptyStateDescription(__('Enter a permit sold outside the system with "Add permit".'));
    }

    /** Pod statusem: płatność (087), „Do kontaktu" i znacznik sprzedaży online z numerem zamówienia (078 R71, R155). */
    public static function statusDescription(PermitPurchase $record): string
    {
        return implode(' · ', array_filter([
            __('Payment').': '.$record->payment_status->label(),
            $record->needsContact() ? __('To contact') : null,
            ReservationResource::onlineMarker($record),
        ]));
    }

    /**
     * Podpowiedź statusu: dlaczego nie ma „Anuluj" i akcji płatności (078 R72, 087) albo że aktywne nieopłacone pozwolenie
     * nie daje uprawnień (087, R77).
     */
    public static function onlineLockedHint(PermitPurchase $record): ?string
    {
        return match (true) {
            $record->isOnlinePurchase() && $record->isLive() => __('Paid online — cancelling the permit and changing its payment are not available yet.'),
            $record->awaitsPayment() => __('Unpaid — the permit gives no rights until it is paid.'),
            default => null,
        };
    }

    /**
     * Rodzaje do filtra — z pozwoleń, które użytkownik widzi (zawężenie zasobu), na stronie łowiska tylko sprzedane
     * w nim. Jeden wiersz na rodzaj (zakupy zamrażają nazwę, więc może ich być kilka — bierzemy najnowszą).
     *
     * @return array<int, string>
     */
    public static function permitTypeOptions(?int $fisheryId = null): array
    {
        $query = PermitPurchase::query();
        FisheryAccess::scopeToOwnedFisheries($query);

        return $query
            ->when($fisheryId !== null, fn (Builder $query) => $query->where('fishery_id', $fisheryId))
            ->whereNotNull('long_term_permit_id')
            ->groupBy('long_term_permit_id')
            ->selectRaw('long_term_permit_id, MAX(id) as latest_id')
            ->pluck('latest_id', 'long_term_permit_id')
            ->pipe(fn ($latest) => PermitPurchase::query()->whereKey($latest->values()->all())->orderBy('permit_name')->pluck('permit_name', 'long_term_permit_id'))
            ->all();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPermitPurchases::route('/'),
            'create' => CreatePermitPurchase::route('/create'),
        ];
    }

    /**
     * ⚠️ Zawężenie do łowisk bieżącego użytkownika — jedyna warstwa działająca przy wiązaniu rekordu w akcji
     * (`autoryzacja.md` §4, warstwa 1).
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        FisheryAccess::scopeToOwnedFisheries($query);

        return $query->with(self::eagerLoads())->withCount('coveredFisheries');
    }

    /**
     * Relacje renderowane w tabeli i w akcjach — bez tego N+1 na każdym wierszu.
     *
     * @return array<int, string>
     */
    public static function eagerLoads(): array
    {
        return ['fishery', 'angler.user', 'creator', 'orderItem.order.payments', 'orderItem.order.fishery'];
    }
}
