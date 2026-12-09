<?php

namespace App\Filament\Resources\FisheryResource\Pages;

use App\Enums\AnglerLinkStatus;
use App\Filament\Resources\FisheryResource;
use App\Filament\Resources\FisheryResource\AnglerAdditionalDataSection;
use App\Filament\Resources\ReservationResource;
use App\Http\Controllers\AnglerPhotoController;
use App\Models\Fishery;
use App\Models\FisheryAngler;
use App\Models\PermitPurchase;
use App\Models\Reservation;
use App\Services\AnglerEmailTaken;
use App\Services\FisheryNavigation;
use App\Services\OrganizationAnglers;
use App\Support\RowActions;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRelatedRecords;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * Wędkarze jednego łowiska (zadanie 048), pozycja SUB-NAWIGACJI zaraz za „Rezerwacjami".
 *
 * ⚠️ Źródłem są WYŁĄCZNIE relacje `fishery_anglers` (ADR-024 pkt 2), nigdy `users`. `FisheryAngler` nie ma zasobu ani
 * polityki — dostęp wynika z dostępu do łowiska, tak jak przy „Rezerwacjach" (`autoryzacja.md` §5). Dane efektywne
 * liczy `FisheryAngler::effectiveContact()`; wyszukiwanie i sortowanie w SQL odwzorowuje tę samą regułę
 * (`FisheryAngler::effectiveSql()`).
 *
 * Zakładka „Z innych łowisk właściciela" (zadanie 063, R3): wędkarze innych łowisk organizacji, których łowisko jeszcze
 * nie zna (`FisheryAngler::sharedWith()`), z danymi kontaktowymi bez nadpisania telefonu i nazwą łowiska (R1) —
 * bez rezerwacji, notatek, pozwoleń i zgód tamtego łowiska. Jedyny zapis strony: „Dodaj do łowiska"
 * (`OrganizationAnglers::addToFishery()`).
 */
class ManageAnglers extends ManageRelatedRecords
{
    protected static string $resource = FisheryResource::class;

    protected static string $relationship = 'anglers';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-users';

    public static function getNavigationLabel(): string
    {
        return __('Fishery anglers');
    }

    public function getTitle(): string
    {
        return __('Fishery anglers').': '.$this->fishery()->name;
    }

    private function fishery(): Fishery
    {
        /** @var Fishery $fishery */
        $fishery = $this->getOwnerRecord();

        return $fishery;
    }

    public function getBreadcrumb(): string
    {
        return __('Fishery anglers');
    }

    /**
     * @return array<int|string, string>
     */
    public function getBreadcrumbs(): array
    {
        return FisheryNavigation::fisheryBreadcrumbs($this->fishery()->getKey(), __('Fishery anglers'));
    }

    /** Zakładka wędkarzy innych łowisk organizacji (R3). */
    public const TAB_ORGANIZATION = 'organization';

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return [
            'fishery' => Tab::make(__('Anglers of this fishery')),
            self::TAB_ORGANIZATION => Tab::make(__('From other fisheries of the owner')),
        ];
    }

    private function organizationTab(): bool
    {
        return $this->activeTab === self::TAB_ORGANIZATION;
    }

    public function table(Table $table): Table
    {
        return $table
            // ⚠️ Zakładka organizacji ma własne zapytanie (pierwszeństwo przed relacją strony): wyłącznie `sharedWith()`
            // łowiska strony — wiersze i rekordy akcji rozwiązują się z niego, więc spoza organizacji nic nie wejdzie.
            ->query(fn (): ?Builder => $this->organizationTab()
                ? FisheryAngler::query()->with(['user', 'fishery'])->sharedWith($this->fishery())
                : null)
            ->modifyQueryUsing(fn (Builder $query): Builder => $this->organizationTab() ? $query : $this->withAggregates($query))
            ->defaultSort(fn (Builder $query): Builder => $this->defaultOrder($query))
            ->columns($this->columns())
            ->filters($this->filters())
            ->recordActions([RowActions::menu([
                ViewAction::make('preview')
                    ->label(__('View'))
                    ->modalHeading(fn (FisheryAngler $record): string => $record->effectiveContact()['name'] ?? __('Access revoked'))
                    ->slideOver()
                    ->modalWidth('3xl')
                    // ⚠️ Bez domyślnego `attributesToArray()`: pola `given_*` trafiłyby do stanu Livewire w przeglądarce,
                    // także przy cofniętym dostępie. Schemat ma jawne `state()` z `effectiveContact()`.
                    ->fillForm(fn (): array => [])
                    ->schema(fn (): array => $this->previewSchema())
                    ->hidden(fn (): bool => $this->organizationTab()),
                $this->addToFisheryAction(),
            ])])
            ->emptyStateHeading(fn (): string => $this->organizationTab() ? __('No anglers in other fisheries') : __('No anglers yet'))
            ->emptyStateDescription(fn (): string => $this->organizationTab()
                ? __('Anglers of other fisheries of the owner appear here until this fishery knows them.')
                : __('Anglers appear here after the first reservation made for them.'));
    }

    /**
     * ⚠️ Strona jedzie po relacji `ownerRecord`, więc eager-load i agregaty dokładamy sami: liczba aktywnych rezerwacji
     * i najbliższy pobyt to agregaty, nie zapytania na wiersz. Wyłącznie zakładka własnych wędkarzy.
     *
     * @param  Builder<FisheryAngler>  $query
     * @return Builder<FisheryAngler>
     */
    private function withAggregates(Builder $query): Builder
    {
        return $query
            ->with('user')
            ->withCount(['reservations as active_reservations_count' => function (Builder $reservations): void {
                /** @var Builder<Reservation> $reservations */
                $reservations->active();
            }])
            ->withMin(['reservations as next_stay_at' => function (Builder $reservations): void {
                /** @var Builder<Reservation> $reservations */
                $reservations->active()->where('starts_at', '>', self::now());
            }], 'starts_at');
    }

    /**
     * @param  Builder<FisheryAngler>  $query
     * @return Builder<FisheryAngler>
     */
    private function defaultOrder(Builder $query): Builder
    {
        if (! $this->organizationTab()) {
            $query->orderByRaw('next_stay_at is null')->orderBy('next_stay_at');
        }

        return $query->orderByRaw(FisheryAngler::effectiveSql('name'));
    }

    private static function now(): string
    {
        return CarbonImmutable::now('UTC')->format('Y-m-d H:i:s');
    }

    /**
     * Filtry dotyczą rezerwacji i statusu relacji TEGO łowiska — na zakładce organizacji nie działają (R1).
     *
     * @param  Builder<FisheryAngler>  $query
     * @return Builder<FisheryAngler>
     */
    private function ownOnly(Builder $query, Closure $filter): Builder
    {
        return $this->organizationTab() ? $query : $filter($query);
    }

    /**
     * @return array<int, TextColumn>
     */
    private function columns(): array
    {
        return [
            TextColumn::make('given_name')
                ->label(__('Name'))
                ->state(fn (FisheryAngler $record): ?string => $this->contact($record)['name'])
                ->placeholder(fn (FisheryAngler $record): string => $record->status === AnglerLinkStatus::Revoked && ! $this->organizationTab() ? __('Access revoked') : __('Not provided'))
                // Stan danych: ikona, a słownie pod nazwiskiem — kolumna „Dane wędkarza" nie zajmuje osobnego miejsca.
                // ⚠️ Na zakładce organizacji bez statusu połączenia — to dane relacji innego łowiska (063, R1).
                ->icon(fn (FisheryAngler $record): ?string => match (true) {
                    $this->organizationTab() => null,
                    $record->status === AnglerLinkStatus::Linked => 'heroicon-m-check-badge',
                    $record->isLinkRejected() => 'heroicon-m-x-circle',
                    default => 'heroicon-m-pencil-square',
                })
                ->iconColor(fn (FisheryAngler $record): ?string => $this->organizationTab() ? null : $record->accountColor())
                ->description(fn (FisheryAngler $record): ?string => $this->organizationTab() ? null : $record->accountLabel())
                ->wrap()
                ->searchable(query: function (Builder $query, string $search): Builder {
                    /** @var Builder<FisheryAngler> $query */
                    // Na zakładce organizacji — po danych widocznych dla tego łowiska, bez nadpisanego telefonu (R1).
                    return $query->matchingContact($search, ! $this->organizationTab());
                })
                ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderByRaw(FisheryAngler::effectiveSql('name').' '.$direction)),
            TextColumn::make('given_email')
                ->label(__('Contact'))
                ->state(fn (FisheryAngler $record): ?string => $this->contact($record)['email'])
                ->description(fn (FisheryAngler $record): ?string => $this->contact($record)['phone'])
                ->placeholder('—')
                ->wrap(),
            TextColumn::make('fishery.name')
                ->label(__('Fishery'))
                ->visible(fn (): bool => $this->organizationTab()),
            TextColumn::make('active_reservations_count')
                ->hidden(fn (): bool => $this->organizationTab())
                ->label(__('Active reservations'))
                ->numeric()
                // Najbliższy pobyt pod liczbą; po nim domyślnie sortuje cała lista (`defaultSort`).
                ->description(fn (FisheryAngler $record): ?string => ($next = $this->localMoment($record->getAttribute('next_stay_at'))) !== null
                    ? __('Next stay').': '.$next->format('d.m.Y H:i')
                    : null)
                ->sortable(),
        ];
    }

    /**
     * @return array<int, Filter|SelectFilter>
     */
    private function filters(): array
    {
        return [
            SelectFilter::make('data_state')
                ->label(__('Angler data'))
                ->options([
                    'provided' => AnglerLinkStatus::Unlinked->accountLabel(),
                    AnglerLinkStatus::Linked->value => AnglerLinkStatus::Linked->accountLabel(),
                    'rejected' => __('Rejected by the address owner'),
                    AnglerLinkStatus::Revoked->value => AnglerLinkStatus::Revoked->accountLabel(),
                ])
                ->hidden(fn (): bool => $this->organizationTab())
                ->query(fn (Builder $query, array $data): Builder => $this->ownOnly($query, fn (Builder $query): Builder => match ($data['value'] ?? null) {
                    'provided' => $query->whereIn('status', [AnglerLinkStatus::Unlinked->value, AnglerLinkStatus::Pending->value])->whereNull('link_rejected_at'),
                    // „Odrzucone" (067, R77) — relacja niepowiązana z momentem odrzucenia (`FisheryAngler::isLinkRejected()`).
                    'rejected' => $query->where('status', AnglerLinkStatus::Unlinked->value)->whereNotNull('link_rejected_at'),
                    AnglerLinkStatus::Linked->value => $query->where('status', AnglerLinkStatus::Linked->value),
                    AnglerLinkStatus::Revoked->value => $query->where('status', AnglerLinkStatus::Revoked->value),
                    default => $query,
                })),
            Filter::make('has_upcoming')
                ->label(__('Has an upcoming reservation'))
                ->toggle()
                ->hidden(fn (): bool => $this->organizationTab())
                ->query(fn (Builder $query): Builder => $this->ownOnly($query, fn (Builder $query): Builder => $query->whereHas('reservations', function (Builder $reservations): void {
                    /** @var Builder<Reservation> $reservations */
                    $reservations->active()->where('starts_at', '>', self::now());
                }))),
            // „Do kontaktu" obejmuje rezerwacje i pozwolenia wędkarza (wspólna kolejka, zadanie 062).
            Filter::make('to_contact')
                ->label(__('To contact'))
                ->toggle()
                ->hidden(fn (): bool => $this->organizationTab())
                ->query(fn (Builder $query): Builder => $this->ownOnly($query, fn (Builder $query): Builder => $query->where(fn (Builder $group) => $group
                    ->whereHas('reservations', function (Builder $reservations): void {
                        /** @var Builder<Reservation> $reservations */
                        $reservations->toContact();
                    })
                    ->orWhereHas('permitPurchases', function (Builder $purchases): void {
                        /** @var Builder<PermitPurchase> $purchases */
                        $purchases->toContact();
                    })))),
        ];
    }

    /**
     * „Dodaj do łowiska" (R3): relacja osoby z TYM łowiskiem z danymi widocznymi na liście (R1, R2). Rekord pochodzi
     * z zapytania zakładki organizacji (`sharedWith()`); zapisuje kto może edytować łowisko.
     */
    private function addToFisheryAction(): Action
    {
        return Action::make('addToFishery')
            ->label(__('Add to this fishery'))
            ->icon('heroicon-o-user-plus')
            ->visible(fn (): bool => $this->organizationTab() && Gate::allows('update', $this->fishery()))
            ->requiresConfirmation()
            ->modalDescription(__('The angler becomes an angler of this fishery with the contact details shown on the list. Notes and the history of the other fishery stay there.'))
            ->action(function (FisheryAngler $record): void {
                Gate::authorize('update', $this->fishery());

                try {
                    OrganizationAnglers::addToFishery($record, $this->fishery());
                } catch (AnglerEmailTaken) {
                    Notification::make()->danger()->title(__('Another angler of this fishery already uses this email address'))->send();

                    return;
                }

                Notification::make()->success()->title(__('The angler was added to this fishery'))->send();
            });
    }

    /**
     * Dane, które widzi operator: własna relacja — dane efektywne; wędkarz innego łowiska — bez nadpisanego telefonu (R1).
     *
     * @return array{name: ?string, email: ?string, phone: ?string}
     */
    private function contact(FisheryAngler $record): array
    {
        return (int) $record->fishery_id === (int) $this->fishery()->getKey() ? $record->effectiveContact() : $record->sharedContact();
    }

    /**
     * Podgląd wędkarza: dane efektywne, status relacji i rezerwacje z TEGO łowiska (ADR-024 pkt 2).
     *
     * @return array<int, mixed>
     */
    private function previewSchema(): array
    {
        return [
            Section::make(__('Angler'))->schema([
                Grid::make(['default' => 1, 'sm' => 3])->schema([
                    TextEntry::make('given_name')->label(__('Name'))
                        ->state(fn (FisheryAngler $record): ?string => $record->effectiveContact()['name'])
                        ->placeholder(fn (FisheryAngler $record): string => $this->missingLabel($record)),
                    TextEntry::make('given_email')->label(__('Email'))
                        ->state(fn (FisheryAngler $record): ?string => $record->effectiveContact()['email'])
                        ->placeholder(fn (FisheryAngler $record): string => $this->missingLabel($record)),
                    TextEntry::make('given_phone')->label(__('Phone'))
                        ->state(fn (FisheryAngler $record): ?string => $record->effectiveContact()['phone'])
                        ->placeholder(fn (FisheryAngler $record): string => $this->missingLabel($record)),
                    TextEntry::make('status')->label(__('Angler data'))
                        ->state(fn (FisheryAngler $record): string => $record->accountLabel())
                        ->badge()
                        ->color(fn (FisheryAngler $record): string => $record->accountColor()),
                    TextEntry::make('link_status')->label(__('Account link'))
                        ->state(fn (FisheryAngler $record): string => $this->linkDetail($record)),
                ]),
                TextEntry::make('notes')->label(__('Notes'))
                    ->state(fn (FisheryAngler $record): ?string => $record->notes)
                    ->placeholder(__('Not provided'))->columnSpanFull(),
            ]),
            AnglerAdditionalDataSection::make($this->fishery()->timezoneName()),
            Section::make(__('Reservations'))->schema([
                // Stan z relacji — formularz akcji jest pusty (`fillForm`), każdy wpis ma jawny `state()`.
                RepeatableEntry::make('reservationHistory')
                    ->state(fn (FisheryAngler $record): array => $record->reservationHistory->all())
                    ->hiddenLabel()
                    ->placeholder(__('No reservations'))
                    ->schema([
                        Grid::make(['default' => 1, 'sm' => 5])->schema([
                            TextEntry::make('id')->label(__('Reservation'))
                                ->formatStateUsing(fn (int $state): string => '#'.$state)
                                ->url(fn (Reservation $record): ?string => Gate::allows('view', $record)
                                    ? ReservationResource::getUrl('view', ['record' => $record])
                                    : null),
                            TextEntry::make('stay')->label(__('Stay'))
                                ->state(fn (Reservation $record): string => $record->stayLabel()),
                            TextEntry::make('position.name')->label(__('Position')),
                            TextEntry::make('status')->label(__('Status'))
                                ->badge()
                                ->formatStateUsing(fn ($state, Reservation $record): string => ReservationResource::statusLabel($record))
                                ->color(fn ($state, Reservation $record): string => ReservationResource::statusColor($record->status)),
                            TextEntry::make('payment_status')->label(__('Payment'))
                                ->formatStateUsing(fn ($state): string => $state->label()),
                        ]),
                    ]),
            ]),
            // Pozwolenia osoby obejmujące TO łowisko — sprzedane tu albo w innym łowisku organizacji, także dla dzieci,
            // których jest opiekunem (zadania 062, 063). Zakres to zamrożony zakres zakupu.
            Section::make(__('Angler permits'))->schema([
                RepeatableEntry::make('permitHistory')
                    ->state(fn (FisheryAngler $record): array => $record->permitsCoveringFishery()->with('fishery')->orderByDesc('valid_from')->orderByDesc('id')->get()->all())
                    ->hiddenLabel()
                    ->placeholder(__('No permits'))
                    ->schema([
                        Grid::make(['default' => 1, 'sm' => 6])->schema([
                            TextEntry::make('number')->label(__('Number')),
                            TextEntry::make('fishery.name')->label(__('Sold at')),
                            TextEntry::make('permit_name')->label(__('Permit'))
                                ->state(fn (PermitPurchase $record): string => $record->permit_name
                                    .($record->is_for_child ? ' · '.__('for :name', ['name' => $record->child_name]) : '')),
                            TextEntry::make('season')->label(__('Season'))
                                ->state(fn (PermitPurchase $record): string => $record->seasonLabel()),
                            TextEntry::make('status')->label(__('Status'))
                                ->badge()
                                ->formatStateUsing(fn ($state): string => $state->label())
                                ->color(fn ($state): string => $state->color())
                                // Płatność pozwolenia (087) — nieopłacone nie daje uprawnień.
                                ->helperText(fn (PermitPurchase $record): string => __('Payment').': '.$record->payment_status->label()),
                            // Kopia zamrożona przy pozwoleniu (zadanie 072) — widzi ją każde łowisko zakresu (R33).
                            TextEntry::make('holder_card_number')->label(__('Fishing card number'))
                                ->placeholder('—')
                                ->url(fn (PermitPurchase $record): ?string => $record->holder_photo_path !== null ? AnglerPhotoController::permitUrl($record) : null, shouldOpenInNewTab: true),
                        ]),
                    ]),
            ]),
        ];
    }

    /** Pusta wartość: przy cofniętym dostępie strona mówi to wprost, a nie „nie podano". */
    private function missingLabel(FisheryAngler $record): string
    {
        return $record->status === AnglerLinkStatus::Revoked ? __('Access revoked') : __('Not provided');
    }

    /** Szczegółowy status relacji: prośba z ważnością linku, powiązanie z datą (strefa łowiska). */
    private function linkDetail(FisheryAngler $record): string
    {
        $label = $record->status->label();

        return match ($record->status) {
            AnglerLinkStatus::Pending => $record->link_expires_at !== null
                ? $label.' · '.__('link valid until :date', ['date' => $this->localMoment($record->link_expires_at)?->format('d.m.Y H:i')])
                : $label,
            AnglerLinkStatus::Linked => $record->linked_at !== null
                ? $label.' · '.__('since :date', ['date' => $this->localMoment($record->linked_at)?->format('d.m.Y H:i')])
                : $label,
            // Podpowiedź przy „odrzucone" (067, R76): nowa prośba idzie po poprawie adresu albo kolejnym wpisie.
            default => $record->isLinkRejected()
                ? __('The address owner does not recognise the records (:date). Correct the email address or enter a new reservation or permit to send a new request.', ['date' => $this->localMoment($record->link_rejected_at)?->format('d.m.Y H:i')])
                : $label,
        };
    }

    /** Moment z bazy (UTC) w strefie łowiska — prezentacja. */
    private function localMoment(CarbonImmutable|string|null $moment): ?CarbonImmutable
    {
        if ($moment === null) {
            return null;
        }

        $moment = $moment instanceof CarbonImmutable ? $moment : CarbonImmutable::parse($moment, 'UTC');

        return $moment->setTimezone($this->fishery()->timezoneName());
    }
}
