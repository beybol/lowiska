<?php

namespace App\Filament\Resources;

use App\Enums\PositionAttributeType;
use App\Enums\ServiceBillingUnit;
use App\Enums\ServiceScope;
use App\Filament\Resources\AdditionalServiceResource\Pages\CreateAdditionalService;
use App\Filament\Resources\AdditionalServiceResource\Pages\EditAdditionalService;
use App\Filament\Resources\AdditionalServiceResource\Pages\ListAdditionalServices;
use App\Models\AdditionalService;
use App\Models\PositionAttribute;
use App\Rules\PermitRequirementWithoutRequiredPins;
use App\Rules\PermitsRequirableInFishery;
use App\Rules\PositionAttributesAreFlags;
use App\Services\AdditionalServiceSync;
use App\Services\FisheryAccess;
use App\Services\PermitRequirement;
use App\Services\SharedFormComponents;
use App\Support\RowActions;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class AdditionalServiceResource extends Resource
{
    protected static ?string $model = AdditionalService::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-plus';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                ...SharedFormComponents::getFisheryFields(),
                TextInput::make('name')
                    ->label(__('Additional service name'))
                    ->required()
                    ->maxLength(255),
                Toggle::make('is_active')
                    ->label(__('Is additional service active')),
                RichEditor::make('description')
                    ->label(__('Description'))
                    ->toolbarButtons(SharedFormComponents::getRichEditorOptions()),
                // ⚠️ Minimum 0,00, nie 0,01: usługa darmowa („postawienie przyczepy", O21) nadal
                // niesie deklarację wędkarza i limit egzemplarzy (zadanie 020).
                SharedFormComponents::getPriceInput('price', null, 0.00),
                ToggleButtons::make('billing_unit')
                    ->label(__('Billing unit'))
                    ->options(ServiceBillingUnit::options())
                    ->default(ServiceBillingUnit::PerNight->value)
                    ->inline()
                    ->required()
                    ->helperText(__('Per night: price × nights of the stay × quantity. Per stay: price × quantity.')),
                TextInput::make('available_count')
                    ->label(__('Available count'))
                    ->numeric()
                    ->rules(['nullable', 'integer', 'min:1'])
                    ->helperText(__('Units available on every night — a unit taken for a stay is taken on each of its nights. Leave empty for no limit.')),
                ToggleButtons::make('scope')
                    ->label(__('Available on'))
                    ->options(ServiceScope::options())
                    ->default(ServiceScope::SelectedPositions->value)
                    ->inline()
                    ->required()
                    ->live(),
                // ⚠️ Usługa „wybrane stanowiska" bez przypięć jest dostępna NIGDZIE — odpięcie
                // ostatniego stanowiska nie otwiera jej po cichu na całym łowisku.
                Callout::make(__('This service is available nowhere yet'))
                    ->description(__('Pin it to positions on the position form or with the "Pin a service" action on the positions list.'))
                    ->warning()
                    ->visible(fn (Get $get, ?AdditionalService $record): bool => self::scopeOf($get('scope')) === ServiceScope::SelectedPositions
                        && self::pinCount($record) === 0),
                // ⚠️ Zmiana zasięgu na „całe łowisko" USUWA przypięcia (hak modelu). Formularz pyta
                // o zgodę i podaje ich liczbę — bez tej zgody zapis nie przechodzi.
                Checkbox::make('confirm_unpin')
                    ->label(fn (?AdditionalService $record): string => trans_choice(
                        'I understand that the service will be unpinned from :count position|I understand that the service will be unpinned from :count positions',
                        self::pinCount($record),
                        ['count' => self::pinCount($record)],
                    ))
                    ->accepted()
                    ->dehydrated(false)
                    ->visible(fn (Get $get, ?AdditionalService $record): bool => self::scopeOf($get('scope')) === ServiceScope::WholeFishery
                        && $record?->scope === ServiceScope::SelectedPositions
                        && self::pinCount($record) > 0),
                // ⚠️ Nie `->relationship()`: zapis idzie przez bramkę
                // `AdditionalServiceSync::syncRequiredAttributes()` (tylko flagi, wpis w dzienniku
                // zmian, zachowanie wymogu cechy usuniętej miękko) — wołają ją strony zasobu.
                Select::make('required_attribute_ids')
                    ->label(__('Required position attributes'))
                    ->helperText(__('The service is unavailable on a position that lacks any of them — set to "no", not specified, or suspended by a restriction.'))
                    ->multiple()
                    ->options(fn (): array => PositionAttribute::query()
                        ->where('type', PositionAttributeType::Flag->value)
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->toArray())
                    ->rules([new PositionAttributesAreFlags]),
                ...self::permitRequirementFields(),
            ]);
    }

    /**
     * „Wymaga pozwolenia" (zadanie 059) — pusto = usługa dla każdego, inaczej wyłącznie dla posiadacza jednego
     * z wybranych pozwoleń (bez posiadaczy w systemie: niedostępna, wyjątek z powodem — R1).
     *
     * ⚠️ Nie `->relationship()`: zapis idzie przez `AdditionalServiceSync::syncRequiredPermits()` (dziennik, wiersze
     * „uśpione" zostają). Lista opcji wspólna ze stanowiskiem (`PermitRequirement`, R4); o zapisie rozstrzygają
     * reguły na wartościach, nie lista.
     *
     * @return array<int, Component>
     */
    private static function permitRequirementFields(): array
    {
        return [
            // R3: wymóg zapisany, ale żadne pozwolenie nie obejmuje już łowiska — usługa jest dla każdego.
            Callout::make(__('The permit requirement is out of date'))
                ->description(__('No required permit covers this fishery any more, so everyone can choose the service. Select a current permit or clear the requirement.'))
                ->warning()
                ->visible(fn (?AdditionalService $record): bool => $record?->exists === true && $record->hasStalePermitRequirement()),
            Select::make(self::PERMITS_FIELD)
                ->label(__('Requires a permit'))
                ->helperText(__('Only a holder of one of the selected permits can choose the service. Leave empty to offer it to everyone. Permits for a new season have to be added here.'))
                ->multiple()
                ->options(function (Get $get, ?AdditionalService $record): array {
                    $fishery = is_numeric($get('fishery_id')) ? FisheryAccess::findFishery((int) $get('fishery_id')) : null;

                    return $fishery === null ? [] : PermitRequirement::options($fishery, self::assignedPermits($record, $get('fishery_id')));
                })
                ->rules([
                    fn (Get $get, ?AdditionalService $record): PermitsRequirableInFishery => new PermitsRequirableInFishery(
                        $get('fishery_id'),
                        self::assignedPermits($record, $get('fishery_id')),
                    ),
                    fn (?AdditionalService $record): PermitRequirementWithoutRequiredPins => new PermitRequirementWithoutRequiredPins($record),
                ]),
        ];
    }

    /** Pole formularza wymogu pozwolenia — nie kolumna; strony wyjmują je przed zapisem modelu. */
    public const PERMITS_FIELD = 'required_permit_ids';

    /**
     * Wymóg zapisany na usłudze (z BAZY) — wyłącznie dla rekordu tego samego łowiska co pole `Hidden`.
     *
     * @return array<int, int>
     */
    private static function assignedPermits(?AdditionalService $record, mixed $fisheryId): array
    {
        return $record?->exists === true && (int) $record->fishery_id === (int) $fisheryId
            ? AdditionalServiceSync::requiredPermitIds($record)
            : [];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ToggleColumn::make('is_active')
                    ->label(__('Is additional service active')),
                TextColumn::make('name')
                    ->label(__('Additional service name'))
                    ->sortable()
                    ->searchable(),
                TextColumn::make('description')
                    ->label(__('Description'))
                    ->searchable()
                    ->formatStateUsing(function (string $state) {
                        return strip_tags($state);
                    })
                    ->limit(20),
                TextColumn::make('price')
                    ->label(__('Price'))
                    ->state(fn (AdditionalService $record): string => $record->priceLabel($record->fishery?->currency?->name))
                    ->sortable(),
                TextColumn::make('scope')
                    ->label(__('Available on'))
                    ->badge()
                    ->state(fn (AdditionalService $record): string => self::scopeLabel($record))
                    ->color(fn (AdditionalService $record): string => self::isAvailableNowhere($record) ? 'warning' : 'gray'),
                // Wymóg pozwolenia (059) — nazwy obowiązujących pozwoleń; wymóg nieaktualny (R3) jako ostrzeżenie.
                // Relacja i liczniki z `getEloquentQuery()` / strony łowiska — bez zapytania per wiersz.
                TextColumn::make('required_permits_label')
                    ->label(__('Requires a permit'))
                    ->badge()
                    ->state(fn (AdditionalService $record): array => $record->hasStalePermitRequirement()
                        ? [__('Requirement out of date')]
                        : $record->requiredPermits->pluck('name')->all())
                    ->color(fn (AdditionalService $record): string => $record->hasStalePermitRequirement() ? 'warning' : 'gray')
                    ->placeholder('—'),
            ])
            ->filters([
                //
            ])
            ->recordActions([RowActions::menu([
                EditAction::make(),
            ])])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /**
     * Stan pola `ToggleButtons` bywa enumem albo łańcuchem — zależnie od tego, czy przyszedł
     * z rekordu, czy z żądania.
     */
    private static function scopeOf(mixed $state): ?ServiceScope
    {
        return $state instanceof ServiceScope ? $state : ServiceScope::tryFrom((string) $state);
    }

    private static function pinCount(?AdditionalService $record): int
    {
        return $record?->exists ? $record->positions()->count() : 0;
    }

    private static function scopeLabel(AdditionalService $record): string
    {
        $scope = $record->scope ?? ServiceScope::SelectedPositions;

        if ($scope === ServiceScope::WholeFishery) {
            return $scope->label();
        }

        return self::isAvailableNowhere($record)
            ? __('Selected positions — none pinned')
            : trans_choice(':count position|:count positions', (int) $record->positions_count, ['count' => (int) $record->positions_count]);
    }

    /**
     * ⚠️ Liczy z `positions_count` (dokładają go `getEloquentQuery()` i strona łowiska), a nie
     * zapytaniem na wiersz.
     */
    private static function isAvailableNowhere(AdditionalService $record): bool
    {
        return ($record->scope ?? ServiceScope::SelectedPositions) === ServiceScope::SelectedPositions
            && (int) $record->positions_count === 0;
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAdditionalServices::route('/'),
            'create' => CreateAdditionalService::route('/create'),
            'edit' => EditAdditionalService::route('/{record}/edit'),
        ];
    }

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    /**
     * ⚠️ Zawężenie do łowisk właściciela — patrz komentarz w `PositionResource`.
     * Bez niego widoczność stała na publicznej właściwości `$fisheryId` strony listy.
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        FisheryAccess::scopeToOwnedFisheries($query);

        // ⚠️ Eager-load jest tu WYMAGANY, nie kosmetyczny: `visible()` akcji wiersza
        // pyta politykę, a ta dla właściciela sięga po `$record->fishery->organization_id` —
        // bez tego każdy wiersz tabeli dociąga własne zapytanie o łowisko. Waluta i licznik
        // przypięć idą z tego samego powodu: kolumny ceny i zasięgu czytają je na każdym wierszu.
        return $query->with(self::LIST_RELATIONS)->withCount(self::LIST_COUNTS);
    }

    /**
     * Relacje i liczniki listy usług — wspólne dla zasobu i strony łowiska (kolumny ceny, zasięgu i wymogu
     * pozwolenia czytają je na każdym wierszu).
     */
    public const LIST_RELATIONS = ['fishery.currency', 'requiredPermits'];

    public const LIST_COUNTS = ['positions', 'requiredPermits', 'storedPermitRequirement'];
}
