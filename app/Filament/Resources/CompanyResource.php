<?php

namespace App\Filament\Resources;

use App\Enums\CompanyAccountProblem;
use App\Enums\CompanyAccountStatus;
use App\Filament\Resources\CompanyResource\Pages\CreateCompany;
use App\Filament\Resources\CompanyResource\Pages\EditCompany;
use App\Filament\Resources\CompanyResource\Pages\ListCompanies;
use App\Models\Company;
use App\Models\User;
use App\Rules\TaxId;
use App\Services\DictionaryOptions;
use App\Services\FisheryAccess;
use App\Services\OrganizationProvisioner;
use App\Services\OwnerRoleProvisioner;
use App\Services\Payments\Accounts\CompanyPaymentAccounts;
use App\Services\Payments\Accounts\CompanyVerification;
use App\Services\Permits\PermitTransferWarning;
use App\Services\SharedFormComponents;
use App\Support\RowActions;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CompanyResource extends Resource
{
    protected static ?string $model = Company::class;

    /** Pole „Owner" w `/admin` — konto, z którego zapis wyznacza organizację firmy (zadanie 056 R7). */
    public const OWNER_FIELD = 'owner_id';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-office';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([...static::formComponents(), self::paymentAccountSection()]);
    }

    /**
     * Pola formularza firmy jako lista komponentów.
     *
     * Wydzielone z `form()`, żeby kreator zakładania łowiska
     * (`FisheryResource\Pages\CreateFishery`) mógł osadzić ten sam formularz
     * w swoim kroku „nowa firma", zamiast powielać definicje pól (zadanie 012).
     *
     * ⚠️ `unique()` na `tin`/`renae` MUSI mieć jawnie podaną tabelę — bez tego
     * Filament wnioskuje ją z modelu formularza, a wewnątrz kreatora tym modelem
     * jest `Fishery`, nie `Company`. Reguła sprawdzałaby wtedy nieistniejące
     * kolumny w tabeli łowisk.
     *
     * @return array<int, mixed>
     */
    public static function formComponents(): array
    {
        return [
            ...self::newCompanyNotices(),
            self::ownerField(),
            Section::make(__('Get data from CSO'))
                ->schema([
                    Placeholder::make('Enter CSO/RENAE number below.')
                        ->content(__('Enter CSO/RENAE number below.')),
                    self::taxIdField(),
                    TextInput::make('renae')
                        ->label(__('RENAE'))
                        ->validationAttribute(__('REGON'))
                        ->unique(table: Company::class, ignoreRecord: true),
                    Actions::make([
                        Action::make('fetch_cso_data')
                            ->label(__('Get data from CSO'))
                            ->action(SharedFormComponents::fetchDataFromCSO(...)),
                    ]),
                    // ⚠️ Nazwa tego komponentu NIE MOŻE być równa kluczowi stanu,
                    // który sam odczytuje (`error`, ustawiany przez
                    // SharedFormComponents::fetchDataFromCSO). Do Filamenta 3 nazywał się
                    // `error` i działało; od Filamenta 4/5 (wspólny Schema)
                    // `$get('error')` wewnątrz zawartości komponentu o tej samej
                    // nazwie odpytuje sam siebie — rekurencja bez dna, która
                    // zjadała ponad 6 GB i wywracała proces, a nie rzucała
                    // czytelnym błędem (zadanie 009).
                    // ⚠️ `->label('')` NIE ukrywa etykiety — Filament traktuje pusty ciąg jak
                    // brak ustawienia i wypisuje nazwę komponentu („Cso error message").
                    // Do ukrycia służy `hiddenLabel()`. Dodatkowo cały komunikat pokazuje
                    // się dopiero, gdy jest co pokazać (zadanie 012).
                    // ⚠️ Treść idzie jako ZWYKŁY tekst, nie `HtmlString`. `error` to goły
                    // klucz w publicznym `$data` komponentu, więc sklejanie go w surowy
                    // HTML było self-XSS-em czekającym na pierwszą wartość spoza `__()`
                    // (audyt bezpieczeństwa, zadanie 012).
                    Placeholder::make('cso_error_message')
                        ->content(fn (Get $get) => $get('error'))
                        ->extraAttributes(['class' => 'text-danger-600'])
                        ->hiddenLabel()
                        ->visible(fn (Get $get): bool => filled($get('error'))),
                    TextInput::make('cso_response')
                        ->label(__('CSO response'))
                        ->readonly(),
                ]),
            TextInput::make('name')
                ->label(__('Company name'))
                ->required(),
            TextInput::make('street')
                ->label(__('Street'))
                ->required(),
            TextInput::make('house_number')
                ->label(__('House number'))
                ->required(),
            TextInput::make('flat_number')
                ->label(__('Flat number')),
            TextInput::make('postal_code')
                ->label(__('Postal code'))
                ->required(),
            TextInput::make('city')
                ->label(__('City'))
                ->required(),
            Select::make('state_id')
                ->label(__('State'))
                ->options(DictionaryOptions::sortStates())
                ->searchable()
                ->required(),
        ];
    }

    private static function ownerField(): Select
    {
        // Właściciela firmy wybiera admin — KONTO, a zapis wyznacza jego organizację
        // (`assignOrganization()`, zadanie 056 R7); za organizacją idą łowiska firmy (hak `updated`
        // w `Company`). Pole nie jest kolumną modelu. Bez wartości domyślnej — „zalogowany admin"
        // dawał łowiska niewidoczne dla operatora (054 R2). Lista: tylko konta z rolą właściciela,
        // ról się tu nie nadaje (054 R1).
        // ⚠️ Wyszukiwanie bez `options()`, więc Filament nie dokłada reguły `in` — przynależność
        // wartości do listy sprawdza jawna reguła niżej.
        return Select::make(self::OWNER_FIELD)
            ->required()
            ->hidden(fn () => FisheryAccess::isOwnerPanel())
            ->label(__('Owner'))
            // Nowy właściciel = łowiska firmy w innej organizacji; pozwolenia nie idą za nimi (przegląd 058–064).
            ->live()
            ->helperText(function (mixed $state, ?Company $record): ?string {
                $owner = is_numeric($state) ? self::ownerAccountsQuery()->find((int) $state) : null;

                return $record === null || ! $owner instanceof User || $owner->belongsToOrganization($record->organization_id)
                    ? null
                    : PermitTransferWarning::message(array_values($record->fisheries()->pluck('id')->map(fn ($id): int => (int) $id)->all()));
            })
            ->searchable()
            ->getSearchResultsUsing(fn (string $search): array => self::ownerAccountsQuery()
                ->where(fn (Builder $query) => $query
                    ->where('name', 'like', self::likePattern($search))
                    ->orWhere('email', 'like', self::likePattern($search)))
                ->orderBy('name')
                ->limit(50)
                ->get()
                ->mapWithKeys(fn (User $user): array => [$user->id => $user->getFilamentName()])
                ->all())
            ->getOptionLabelUsing(fn (mixed $value): ?string => self::ownerAccountsQuery()
                ->find($value)
                ?->getFilamentName())
            ->rules([
                fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_numeric($value) || ! self::ownerAccountsQuery()->whereKey((int) $value)->exists()) {
                        $fail(__('validation.exists', ['attribute' => __('Owner')]));
                    }
                },
                // Nowa firma idzie do Tpay z danymi tego konta (zadanie 089, R14).
                fn (?Model $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    $owner = is_numeric($value) ? self::ownerAccountsQuery()->find((int) $value) : null;
                    $missing = self::missingContactFields($record, $owner);

                    if ($missing !== []) {
                        $fail(__('This account can not own a new company yet — its profile has no: :fields.', ['fields' => implode(', ', $missing)]));
                    }
                },
            ]);
    }

    private static function taxIdField(): TextInput
    {
        return TextInput::make('tin')
            ->label(__('TIN'))
            ->validationAttribute(__('TIN'))
            ->required()
            // Kreski i odstępy znikają przed walidacją, unikalnością i zapisem (zadanie 089, R13).
            ->stripCharacters(['-', ' '])
            ->rules([
                new TaxId,
                // Osobą kontaktową jest zalogowany właściciel (R14); u admina sprawdza to pole „Owner".
                fn (?Model $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    $user = auth()->user();

                    if (! FisheryAccess::isAdminPanel() && $user instanceof User && self::missingContactFields($record, $user) !== []) {
                        $fail(self::incompleteProfileMessage($user));
                    }
                },
            ])
            // ⚠️ Pole wyłączone nie jest dehydratowane, więc podmieniony stan nie zmieni NIP zgłoszonej firmy.
            ->disabled(fn (?Model $record): bool => $record instanceof Company && CompanyVerification::taxIdLocked($record))
            ->helperText(fn (?Model $record): ?string => $record instanceof Company && CompanyVerification::taxIdLocked($record)
                ? __('The TIN can not be changed after the company was sent to Tpay. Contact the Fisherya administrator.')
                : null)
            ->unique(table: Company::class, ignoreRecord: true);
    }

    /**
     * Informacja przed zapisem NOWEJ firmy (zadanie 089, R12, R14) — w formularzu firmy i w kreatorze łowiska. Tylko tam,
     * gdzie weryfikacja obowiązuje: w wersji demonstracyjnej bez dostępu do Tpay żadne dane nie wychodzą.
     *
     * @return list<Callout>
     */
    private static function newCompanyNotices(): array
    {
        $isNew = fn (?Model $record): bool => ! $record instanceof Company && CompanyVerification::required();

        return [
            Callout::make(__('Payments are handled by our partner, Tpay.'))
                ->description(__('After you add the company, we will send its details and the details of the contact person to Tpay. To start selling, you will have to finish the registration there and confirm the company. You can set up the fishery right away, and publish it once the company is confirmed.'))
                ->info()
                ->columnSpanFull()
                ->visible($isNew),
            Callout::make(__('Complete your profile first'))
                ->description(function (): string {
                    $user = auth()->user();

                    return $user instanceof User ? self::incompleteProfileMessage($user) : '';
                })
                ->warning()
                ->columnSpanFull()
                ->actions([
                    Action::make('complete_profile')
                        ->label(__('Open the profile'))
                        ->url(fn (): ?string => Filament::getProfileUrl()),
                ])
                ->visible(function (?Model $record): bool {
                    $user = auth()->user();

                    return ! FisheryAccess::isAdminPanel() && $user instanceof User && self::missingContactFields($record, $user) !== [];
                }),
        ];
    }

    /**
     * Braki w profilu osoby kontaktowej — tylko przy dodawaniu firmy i tylko gdy firmy są zgłaszane do Tpay.
     * W kreatorze łowiska rekordem formularza jest łowisko, stąd `Model`.
     *
     * @return list<string>
     */
    private static function missingContactFields(?Model $record, ?User $contact): array
    {
        return $record instanceof Company || $contact === null || ! CompanyVerification::active()
            ? []
            : CompanyVerification::missingContactFields($contact);
    }

    private static function incompleteProfileMessage(User $user): string
    {
        return __('Tpay needs the details of a contact person. Add to your profile: :fields.', [
            'fields' => implode(', ', CompanyVerification::missingContactFields($user)),
        ]);
    }

    /** Stan konta firmy w Tpay — tylko do odczytu, w obu panelach (zadanie 089). */
    private static function paymentAccountSection(): Section
    {
        return Section::make(__('Company confirmation in Tpay'))
            ->visible(fn (?Model $record): bool => $record instanceof Company && CompanyVerification::required())
            ->columns(3)
            ->schema([
                TextEntry::make('payment_account_status')
                    ->label(__('Status'))
                    ->badge()
                    ->state(fn (Company $record): string => self::accountStatus($record)->label())
                    ->color(fn (Company $record): string => self::accountStatus($record)->color())
                    // Filament liczy podpis także w ukrytej sekcji formularza nowej firmy — wtedy rekordu nie ma.
                    ->helperText(fn (?Model $record): ?string => $record instanceof Company ? self::accountProblem($record)?->label() : null),
                TextEntry::make('paymentAccount.submitted_at')
                    ->label(__('Sent to Tpay'))
                    ->dateTime(timezone: (string) config('app.timezone'))
                    ->placeholder(__('Not yet')),
                TextEntry::make('paymentAccount.verified_at')
                    ->label(__('Confirmed'))
                    ->dateTime(timezone: (string) config('app.timezone'))
                    ->placeholder(__('Not yet')),
                TextEntry::make('paymentAccount.last_checked_at')
                    ->label(__('Last checked'))
                    ->dateTime(timezone: (string) config('app.timezone'))
                    ->placeholder(__('Not yet')),
                TextEntry::make('paymentAccount.email')
                    ->label(__('Email used in Tpay'))
                    ->placeholder(__('Not specified')),
                TextEntry::make('paymentAccount.provider_reference')
                    ->label(__('Tpay account identifier'))
                    ->placeholder(__('Not specified'))
                    ->hidden(fn (): bool => ! FisheryAccess::isAdminPanel()),
            ]);
    }

    private static function accountStatus(Company $company): CompanyAccountStatus
    {
        return $company->paymentAccount->status ?? CompanyAccountStatus::NotSubmitted;
    }

    /** Powód braku zgłoszenia: zapisany przy nieudanym, a przy niezgłoszonym — liczony z danych firmy. */
    private static function accountProblem(Company $company): ?CompanyAccountProblem
    {
        $account = $company->paymentAccount;

        if (self::accountStatus($company) !== CompanyAccountStatus::NotSubmitted) {
            return $account?->failure_reason;
        }

        return CompanyVerification::problem($company, app(CompanyPaymentAccounts::class)->contact($company, $account));
    }

    private static function likePattern(string $search): string
    {
        return '%'.addcslashes($search, '\\%_').'%';
    }

    /**
     * Konta, które admin może wskazać jako właściciela firmy — tylko z rolą `owner` Shielda.
     *
     * @return Builder<User>
     */
    public static function ownerAccountsQuery(): Builder
    {
        return User::query()->whereHas(
            'roles',
            fn (Builder $roles) => $roles->where('name', OwnerRoleProvisioner::ROLE),
        );
    }

    /**
     * Wyznacza `organization_id` firmy przy zapisie formularza (zadanie 056 R6, R7) — jedno miejsce dla
     * `CreateCompany`, `EditCompany` i gałęzi „nowa firma" kreatora łowiska.
     *
     * - Poza panelem admina firma trafia do organizacji ZALOGOWANEGO (tylko przy tworzeniu; edycja
     *   organizacji nie zmienia). ⚠️ Pyta `! isAdminPanel()`, nie `isOwnerPanel()` — o tym, czyje są
     *   dane, decyduje zawężenie fail-closed (`autoryzacja.md` §4).
     * - W panelu admina organizację wyznacza konto z pola „Owner"; gdy konto już należy do bieżącej
     *   organizacji firmy, firma zostaje, gdzie jest.
     * - `organization_id` przysłane w danych formularza jest zawsze odrzucane.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function assignOrganization(array $data, ?Company $record = null): array
    {
        $ownerId = $data[self::OWNER_FIELD] ?? null;
        unset($data[self::OWNER_FIELD], $data['organization_id']);

        if (! FisheryAccess::isAdminPanel()) {
            $user = auth()->user();

            if ($record === null && $user instanceof User) {
                $data['organization_id'] = OrganizationProvisioner::forOwner($user)->id;
            }

            return $data;
        }

        $owner = is_numeric($ownerId) ? self::ownerAccountsQuery()->find((int) $ownerId) : null;

        if (! $owner instanceof User
            || ($record !== null && $owner->belongsToOrganization($record->organization_id))) {
            return $data;
        }

        $data['organization_id'] = OrganizationProvisioner::forOwner($owner)->id;

        return $data;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(__('Company name'))
                    ->sortable()
                    ->searchable(),
                TextColumn::make('city')
                    ->label(__('City'))
                    ->sortable()
                    ->searchable(),
                TextColumn::make('payment_account_status')
                    ->label(__('Tpay'))
                    ->badge()
                    ->state(fn (Company $record): string => self::accountStatus($record)->label())
                    ->color(fn (Company $record): string => self::accountStatus($record)->color())
                    ->visible(fn (): bool => CompanyVerification::required()),
            ])
            ->filters([
                //
            ])
            ->recordActions([RowActions::menu([
                EditAction::make(),
            ])])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->failureNotificationTitle(self::deletionRefusal()),
                ]),
            ]);
    }

    /** Odmowa z `Company::isDeletable()` (zadanie 089, R15). */
    public static function deletionRefusal(): string
    {
        return __('A company sent to Tpay or having a published fishery can not be deleted.');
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
            'index' => ListCompanies::route('/'),
            'create' => CreateCompany::route('/create'),
            'edit' => EditCompany::route('/{record}/edit'),
        ];
    }

    public static function getNavigationSort(): ?int
    {
        return 2;
    }

    public static function getNavigationLabel(): string
    {
        return __('Companies');
    }

    public static function getPluralLabel(): ?string
    {
        return __('Companies');
    }

    public static function getModelLabel(): string
    {
        return __('company');
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        // ⚠️ `! isAdminPanel()`, nie `isOwnerPanel()` — tak samo jak w `FisheryResource`
        // i `FisheryAccess::scopeToOwnedFisheries()`. Różnica ujawnia się przy trzecim,
        // nieznanym panelu: ten zapis wtedy ZAWĘŻA. Patrz `autoryzacja.md` §4 po to,
        // czego ten zapis NIE załatwia (kontekst spoza panelu).
        if (! FisheryAccess::isAdminPanel()) {
            // ⚠️ Zawężenie typu TYLKO na potrzeby wywołania scope'u. Filament deklaruje
            // `Builder<Model>`, więc analiza statyczna nie widziała tu scope'ów modelu
            // (`forCurrentUser()` miało własny wpis w baseline). Zawężenia nie da się
            // przenieść na zwracany typ — `Builder` nie jest kowariantny po modelu.
            /** @var Builder<Company> $scopedQuery */
            $scopedQuery = $query;
            $scopedQuery->forCurrentUser();
        }

        return $query->with(['state', 'paymentAccount']);
    }
}
