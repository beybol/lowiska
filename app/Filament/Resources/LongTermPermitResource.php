<?php

namespace App\Filament\Resources;

use App\Enums\DayHolderEffect;
use App\Enums\PermitPurchaseStatus;
use App\Filament\Resources\LongTermPermitResource\Pages\CreateLongTermPermit;
use App\Filament\Resources\LongTermPermitResource\Pages\EditLongTermPermit;
use App\Filament\Resources\LongTermPermitResource\Pages\ListLongTermPermits;
use App\Models\Fishery;
use App\Models\LongTermPermit;
use App\Services\FisheryAccess;
use App\Services\LongTermPermitScope;
use App\Services\SharedFormComponents;
use App\Support\RowActions;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;

/**
 * Rodzaje pozwoleń długookresowych (zadanie 057, ADR-031 opcja C).
 *
 * ⚠️ Pozwolenie nie ma `fishery_id` — należy do organizacji i obejmuje zakres łowisk. Bramki dostępu
 * (`autoryzacja.md` §4 w kształcie dla zakresu N:M, R-B1): zawężenie zapytania po organizacji
 * (`getEloquentQuery()`), łowisko-kontekst weryfikowane na wejściu i przy zapisie (strony Create/Edit),
 * reguła na wartościach zakresu (`LongTermPermitScope::validate()`).
 */
class LongTermPermitResource extends Resource
{
    protected static ?string $model = LongTermPermit::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-identification';

    /**
     * Pozwolenia tworzy się i edytuje wyłącznie z poziomu łowiska (sub-nawigacja) — w obu panelach,
     * bez pozycji w menu głównym (decyzja autora, 04.12.2026).
     */
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Permit'))
                    ->description(__('The angler sees the name and description when buying.'))
                    ->schema([
                        TextInput::make('name')
                            ->label(__('Permit name'))
                            ->required()
                            ->maxLength(255)
                            ->helperText(__('Short, e.g. "Annual", "Junior", "Open RC". Entered in one language.')),
                        RichEditor::make('description')
                            ->label(__('Description'))
                            ->toolbarButtons(SharedFormComponents::getRichEditorOptions()),
                        Toggle::make('is_active')
                            ->label(__('Is active')),
                    ]),
                Section::make(__('Season and price'))
                    ->description(__('The permit is valid for the season regardless of the purchase date.'))
                    ->columns(2)
                    ->schema([
                        DatePicker::make('valid_from')
                            ->label(__('Valid from'))
                            ->required()
                            ->live(),
                        DatePicker::make('valid_to')
                            ->label(__('Valid to'))
                            ->required()
                            ->afterOrEqual('valid_from')
                            ->minDate(fn (Get $get) => $get('valid_from')),
                        SharedFormComponents::getPriceInput()
                            ->required(),
                        TextInput::make('sales_limit')
                            ->label(__('Sales limit'))
                            ->integer()
                            ->minValue(1)
                            ->nullable()
                            // Puste = bez limitu (R5): pusty tekst zapisuje się jako NULL, nie jako 0.
                            ->dehydrateStateUsing(fn (mixed $state): ?int => filled($state) ? (int) $state : null)
                            ->helperText(__('Empty = no limit. For a permit covering several fisheries the limit counts in total.')),
                    ]),
                Section::make(__('Reservation limits'))
                    ->description(__('Limits count per permit — for a permit covering several fisheries in total. They apply to new reservations.'))
                    ->columns(2)
                    ->schema([
                        self::limitInput('max_active_reservations', LongTermPermit::MAX_ACTIVE_RESERVATIONS)
                            ->label(__('Active reservations at a time'))
                            ->helperText(__('Empty = no limit. Active = pending or confirmed reservation whose stay has not ended yet; a stay in progress counts until it ends.')),
                        self::limitInput('max_nights_per_month', LongTermPermit::MAX_NIGHTS_PER_MONTH)
                            ->label(__('Nights in a calendar month'))
                            ->helperText(__('Empty = no limit. Each fishing day counts towards the month in which it starts (fishery time zone); a stay across months is split between them.')),
                    ]),
                // „Wpływ na dniówki" (zadanie 083, R14, 083-R5): wyłącznie wybór wariantu, kwoty ustala warstwa oferty
                // dnia (084). Widoczny zawsze — pozwolenie działa w każdym łowisku swojego zakresu, także w takim,
                // które dniówek jeszcze nie sprzedaje. Dniówki nie liczą się do limitów powyżej (084-R9).
                Section::make(__('Day tickets and day passes'))
                    ->description(__('How the permit changes the price of a day ticket and a day pass at every fishery it covers. Days do not count towards the reservation limits above.'))
                    ->schema([
                        Radio::make('day_sale_holder_effect')
                            ->label(__('Effect on day tickets'))
                            ->options(DayHolderEffect::options())
                            ->default(DayHolderEffect::None->value)
                            ->required(),
                    ]),
                Section::make(__('Child permit'))
                    ->schema([
                        Toggle::make('is_for_child')
                            ->label(__('Child permit'))
                            ->helperText(__('Bought by a guardian who holds their own valid permit and gives the child\'s full name. Who counts as a child is set by the fishery regulations.')),
                    ]),
                Section::make(__('Scope'))
                    ->schema(self::scopeFields()),
            ]);
    }

    /**
     * Limit rezerwacji (zadanie 058, R5) — liczba całkowita z progu albo puste = brak limitu (`NULL`, nie 0).
     */
    private static function limitInput(string $name, int $max): TextInput
    {
        return TextInput::make($name)
            ->integer()
            ->minValue(1)
            ->maxValue($max)
            ->nullable()
            ->dehydrateStateUsing(fn (mixed $state): ?int => filled($state) ? (int) $state : null);
    }

    /**
     * Pola zakresu łowisk (R6, R7, R-B1).
     *
     * ⚠️ Żadne z nich nie jest kolumną: strona składa zakres przez `LongTermPermitScope::resolve()`,
     * waliduje regułą na wartościach i zapisuje przez `LongTermPermitScope::sync()`. Opcje listy NIE są
     * zabezpieczeniem — stan komponentu da się podmienić.
     *
     * @return array<int, mixed>
     */
    private static function scopeFields(): array
    {
        return [
            Hidden::make(LongTermPermitScope::CONTEXT),
            Toggle::make(LongTermPermitScope::TOGGLE)
                ->label(__('Covers multiple fisheries'))
                ->live()
                // Właściciel z jednym łowiskiem nie ma czego dołączyć — przełącznik znika (decyzja autora, 04.12.2026).
                ->visible(fn (Get $get, ?LongTermPermit $record): bool => self::scopeOptions($get, $record) !== [])
                // R6: wyłączenie przy innych zaznaczonych łowiskach wymaga potwierdzenia — przełącznik
                // wraca do „włączony", a decyzję podejmuje akcja strony `limitScope`.
                ->afterStateUpdated(function (?bool $state, Get $get, Set $set, Component $livewire): void {
                    if (! $state && filled($get(LongTermPermitScope::FIELD)) && method_exists($livewire, 'mountAction')) {
                        $set(LongTermPermitScope::TOGGLE, true);
                        $livewire->mountAction('limitScope');
                    }
                }),
            Text::make(fn (Get $get): string => self::contextSummary($get))
                ->visible(fn (Get $get): bool => filled($get(LongTermPermitScope::CONTEXT))),
            CheckboxList::make(LongTermPermitScope::FIELD)
                ->label(__('Other fisheries'))
                ->options(fn (Get $get, ?LongTermPermit $record): array => self::scopeOptions($get, $record))
                ->helperText(__('The permit will be visible and editable in every selected fishery.'))
                ->visible(fn (Get $get): bool => (bool) $get(LongTermPermitScope::TOGGLE))
                ->columns(2),
        ];
    }

    /**
     * Organizacja, w której obrębie wybiera się zakres: pozwolenia (edycja) albo łowiska-kontekstu (tworzenie).
     */
    public static function scopeOrganizationId(Get $get, ?LongTermPermit $record): ?int
    {
        if ($record !== null) {
            return (int) $record->organization_id;
        }

        $organizationId = FisheryAccess::findFishery($get(LongTermPermitScope::CONTEXT))?->organization_id;

        return $organizationId === null ? null : (int) $organizationId;
    }

    /**
     * @return array<int, string>
     */
    public static function scopeOptions(Get $get, ?LongTermPermit $record): array
    {
        $organizationId = self::scopeOrganizationId($get, $record);

        if ($organizationId === null) {
            return [];
        }

        $context = $get(LongTermPermitScope::CONTEXT);

        return self::fisheryOptions(
            Fishery::query()
                ->where('organization_id', $organizationId)
                ->when(is_numeric($context), fn (Builder $query) => $query->whereKeyNot((int) $context)),
        );
    }

    /**
     * Łowiska z nazwą firmy — wpłata trafia do firmy łowiska, w którym sprzedano pozwolenie (makieta).
     *
     * @param  Builder<Fishery>  $query
     * @return array<int, string>
     */
    private static function fisheryOptions(Builder $query): array
    {
        return $query->with('company')
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Fishery $fishery): array => [
                (int) $fishery->getKey() => filled($fishery->company?->name)
                    ? $fishery->name.' · '.$fishery->company->name
                    : $fishery->name,
            ])
            ->all();
    }

    private static function contextSummary(Get $get): string
    {
        $name = FisheryAccess::findFishery($get(LongTermPermitScope::CONTEXT))->name ?? '';

        return $get(LongTermPermitScope::TOGGLE)
            ? __(':name — current fishery, always in the scope.', ['name' => $name])
            : __('The permit applies at fishery :name.', ['name' => $name]);
    }

    public static function table(Table $table): Table
    {
        return $table
            // `scopes()` zamiast wywołania wprost: zapytanie tabeli jest tu typowane `Builder<Model>`.
            ->defaultSort(fn (Builder $query): Builder => $query->scopes(['ordered']))
            ->columns([
                TextColumn::make('name')
                    ->label(__('Permit name'))
                    ->searchable()
                    ->sortable()
                    ->description(fn (LongTermPermit $record): ?string => $record->fisheries->count() > 1
                        ? __('Multiple fisheries')
                        : null),
                TextColumn::make('scope')
                    ->label(__('Scope'))
                    ->state(fn (LongTermPermit $record): array => $record->fisheries->pluck('name')->all())
                    ->badge()
                    ->color('gray'),
                TextColumn::make('valid_from')
                    ->label(__('Season'))
                    ->sortable()
                    ->formatStateUsing(fn (LongTermPermit $record): string => $record->valid_from?->format('d.m.Y')
                        .' – '.$record->valid_to?->format('d.m.Y')),
                TextColumn::make('price')
                    ->label(__('Price'))
                    ->sortable()
                    ->formatStateUsing(fn (LongTermPermit $record): string => $record->priceLabel(
                        $record->fisheries->first()?->currency?->name,
                    )),
                // Sprzedane / limit (062) — sprzedane to oczekujące i aktywne pozwolenia wędkarzy, z agregatu `sold_count`.
                TextColumn::make('sales_limit')
                    ->label(__('Sold / limit'))
                    ->state(fn (LongTermPermit $record): string => $record->soldLabel()),
                TextColumn::make('reservation_limits')
                    ->label(__('Reservation limit'))
                    ->state(fn (LongTermPermit $record): ?string => $record->reservationLimitsLabel())
                    ->placeholder('—'),
                // Stanowiska wymagające pozwolenia (058, R6) — licznik z `withCount` w zapytaniu listy.
                TextColumn::make('requiring_positions_count')
                    ->label(__('Positions'))
                    ->numeric(),
                IconColumn::make('is_for_child')
                    ->label(__('Child permit'))
                    ->boolean(),
                ToggleColumn::make('is_active')
                    ->label(__('Is active')),
            ])
            ->recordActions([RowActions::menu([
                // Edycja niesie łowisko-kontekst listy — obowiązkowy w obu panelach (R-B1).
                EditAction::make()
                    ->url(fn (LongTermPermit $record, Component $livewire): string => self::getUrl('edit', array_filter([
                        'record' => $record,
                        'fishery' => property_exists($livewire, 'fisheryId') ? $livewire->fisheryId : null,
                    ]))),
            ])])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLongTermPermits::route('/'),
            'create' => CreateLongTermPermit::route('/create'),
            'edit' => EditLongTermPermit::route('/{record}/edit'),
        ];
    }

    public static function getPluralLabel(): ?string
    {
        return __('Long term permits');
    }

    public static function getNavigationLabel(): string
    {
        return __('Long term permits');
    }

    /**
     * ⚠️ R-B1 warstwa 1: poza panelem admina — pozwolenia organizacji konta (`forCurrentUser()`), bez
     * `scopeToOwnedFisheries()`, bo pozwolenie nie ma `fishery_id`. Pozwolenie bez zakresu (wszystkie
     * łowiska usunięte miękko) jest ukryte wszędzie (R3).
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->scopes(['withLiveScope']);

        if (! FisheryAccess::isAdminPanel()) {
            $query->scopes(['forCurrentUser']);
        }

        // ⚠️ Eager-load wymagany: kolumny zakresu i ceny czytają łowiska i ich walutę w każdym wierszu.
        // Licznik stanowisk wymagających pozwolenia — kolumna „Stanowiska" (058, R6).
        return $query->with('fisheries.currency')->withCount(self::listCounts());
    }

    /**
     * Agregaty kolumn listy — wspólne dla zasobu i strony łowiska (`ManageLongTermPermits`).
     *
     * @return array<int|string, mixed>
     */
    public static function listCounts(): array
    {
        return [
            'requiringPositions',
            'purchases as sold_count' => fn (Builder $purchases) => $purchases->whereIn('status', PermitPurchaseStatus::liveValues()),
        ];
    }
}
