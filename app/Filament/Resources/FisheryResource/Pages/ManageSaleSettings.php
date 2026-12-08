<?php

namespace App\Filament\Resources\FisheryResource\Pages;

use App\Enums\SaleMode;
use App\Filament\Resources\FisheryResource;
use App\Models\Fishery;
use App\Models\Position;
use App\Rules\DayCutoffIsNotAfterTheDayEnds;
use App\Rules\DayEndsAfterItStarts;
use App\Rules\PresaleDiscountIsPercentage;
use App\Rules\PresaleWindowsAreOrdered;
use App\Rules\RecordsBelongToFishery;
use App\Rules\SalePeriodsDoNotOverlap;
use App\Services\DayTicketPositions;
use App\Services\FisheryNavigation;
use App\Services\FishingDayCalendar;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/**
 * Ekran „Sprzedaż i sezony": tryb sprzedaży, godziny doby i okresy sprzedaży
 * w jednym formularzu, z jednym „Zapisz".
 *
 * ⚠️ To jest ZAKŁADKA KONFIGURACYJNA, nie lista rekordów podrzędnych — dlatego
 * jest stroną ustawień, a nie RelationManagerem (ADR-006, aktualizacja z zadania
 * 015). Granica: lista rekordów mających własne strony → RelationManager;
 * konfiguracja łowiska zapisywana jednym przyciskiem → strona taka jak ta.
 *
 * ⚠️ Nie mylić z `ManageFishery` — tamta strona jest hubem i celowo NIE zawiera
 * formularza edycji łowiska (ADR-006). Ta jest formularzem i nie jest hubem.
 *
 * Okresy sprzedaży renderuje `Repeater`, bo `SalePeriod` świadomie nie ma własnego
 * zasobu: ma dwie daty i nazwę, więc trzy strony CRUD byłyby kosztem bez pokrycia.
 * Konsekwencja dla autoryzacji: model nie ma własnej polityki, dostępu pilnuje
 * `FisheryPolicy` przez `EditRecord::authorizeAccess()` — patrz
 * `docs/conventions/autoryzacja.md` §5.
 */
class ManageSaleSettings extends EditRecord
{
    protected static string $resource = FisheryResource::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    /**
     * Przełącznik przedsprzedaży jest POLEM FORMULARZA, nie kolumną — stan wynika
     * z wypełnienia obu dat okna (`panel-wlasciciela.md` §6). Kolumny
     * `presale_enabled` nie ma i mieć nie ma: dwie prawdy o tym samym rozjechałyby
     * się przy pierwszym zapisie z pominięciem formularza.
     */
    private const PRESALE_TOGGLE = 'presale_enabled';

    /**
     * Wybór stanowisk z dniówkami (zadanie 082) — `null` = pole nie przyszło z formularza (ukryte), więc flag
     * stanowisk nie ruszamy; zapis idzie po zapisie łowiska, przez `DayTicketPositions`.
     *
     * @var array<int, mixed>|null
     */
    protected ?array $chosenDayTicketPositions = null;

    public static function getNavigationLabel(): string
    {
        return __('Sale and seasons');
    }

    public function getTitle(): string
    {
        return __('Sale and seasons').': '.$this->fishery()->name;
    }

    public function getBreadcrumb(): string
    {
        return __('Sale and seasons');
    }

    /**
     * @return array<int|string, string>
     */
    public function getBreadcrumbs(): array
    {
        return FisheryNavigation::fisheryBreadcrumbs($this->fishery()->id, __('Sale and seasons'));
    }

    /**
     * Zapis wraca do huba, tak samo jak strony zasobów podrzędnych — operator
     * kończy konfigurację tam, skąd ją zaczął (zadanie 012, ADR-006).
     */
    public function getRedirectUrl(): string
    {
        return FisheryResource::getUrl('manage', ['record' => $this->fishery()]);
    }

    public function form(Schema $schema): Schema
    {
        // ⚠️ `EditRecord::defaultForm()` narzuca `columns(2)`, o ile schemat sam nie
        // zadeklaruje kolumn. Bez tego obie sekcje stoją obok siebie, a repeater okresów
        // ze swoimi trzema kolumnami dostaje połowę szerokości i jest ściśnięty.
        return $schema->columns(1)->components([
            Section::make(__('How you sell time at a position'))
                ->description(__('Changing the hour applies from today and does not affect reservations already sold.'))
                ->schema([
                    Select::make('sale_mode')
                        ->label(__('Sale mode'))
                        ->options(SaleMode::options())
                        ->default(SaleMode::DailyPeriod->value)
                        ->selectablePlaceholder(false)
                        ->required(),
                    TimePicker::make('day_start_time')
                        ->label(__('The fishing day starts at'))
                        ->seconds(false)
                        ->required(),
                    TimePicker::make('day_end_time')
                        ->label(__('The fishing day ends at'))
                        ->helperText(__('On the following day — a fishing day always crosses midnight.'))
                        ->seconds(false)
                        ->required(),
                    Select::make('timezone')
                        ->label(__('Time zone'))
                        ->options(array_combine(
                            \DateTimeZone::listIdentifiers(),
                            \DateTimeZone::listIdentifiers(),
                        ))
                        ->searchable()
                        ->default(Fishery::DEFAULT_TIMEZONE)
                        ->required(),
                ])
                ->columns(2),
            Section::make(__('Sale periods'))
                ->description(__('Outside these periods the fishery is closed and nothing can be bought — even when a position is free.'))
                ->schema([
                    Repeater::make('salePeriods')
                        ->hiddenLabel()
                        ->relationship()
                        ->schema([
                            DatePicker::make('starts_on')
                                ->label(__('From'))
                                ->required(),
                            DatePicker::make('ends_on')
                                ->label(__('To'))
                                ->required(),
                            TextInput::make('name')
                                ->label(__('Own name'))
                                ->maxLength(255),
                            // ⚠️ Przedsprzedaż jest WŁAŚCIWOŚCIĄ OKRESU, nie osobną
                            // tabelą: zakres objętych dób to z definicji zakres okresu,
                            // więc nie da się skonfigurować okna obejmującego doby poza
                            // sezonem (zadanie 017, rozstrzygnięcie 2).
                            Toggle::make(self::PRESALE_TOGGLE)
                                ->label(__('Open a presale for this period'))
                                ->live()
                                ->columnSpanFull(),
                            DatePicker::make('presale_opens_on')
                                ->label(__('Presale opens on'))
                                ->visible(fn (Get $get): bool => (bool) $get(self::PRESALE_TOGGLE))
                                ->required(fn (Get $get): bool => (bool) $get(self::PRESALE_TOGGLE)),
                            DatePicker::make('presale_closes_on')
                                ->label(__('Presale closes on'))
                                ->visible(fn (Get $get): bool => (bool) $get(self::PRESALE_TOGGLE))
                                ->required(fn (Get $get): bool => (bool) $get(self::PRESALE_TOGGLE)),
                            TextInput::make('presale_min_nights')
                                ->label(__('Shortest stay bought in the presale (nights)'))
                                ->helperText(__('Applies to every purchase of this season made while the window is open.'))
                                ->numeric()
                                ->minValue(1)
                                ->maxValue(365)
                                ->visible(fn (Get $get): bool => (bool) $get(self::PRESALE_TOGGLE)),
                            TextInput::make('presale_discount_percent')
                                // ⚠️ Piąte pole TEGO bloku, nie osobna sekcja i nie ekran
                                // „Cennik": wszystkie pięć opisuje tę samą ofertę tego samego
                                // sezonu. Rozdzielenie ich pozwalałoby ustawić obniżkę dla
                                // okresu, który przedsprzedaży w ogóle nie ma.
                                ->label(__('Price discount (%)'))
                                ->helperText(__('Taken off each night separately, from the rate together with its surcharges.'))
                                ->numeric()
                                ->minValue(0)
                                ->maxValue(100)
                                ->visible(fn (Get $get): bool => (bool) $get(self::PRESALE_TOGGLE)),
                            Toggle::make('presale_whole_terms_bypass_min_nights')
                                ->label(__('Terms sold whole ignore that minimum'))
                                ->default(true)
                                ->visible(fn (Get $get): bool => (bool) $get(self::PRESALE_TOGGLE))
                                ->columnSpanFull(),
                        ])
                        ->columns(3)
                        ->reorderable(false)
                        ->addActionLabel(__('Add period'))
                        // Nagłówek wiersza mówi wprost, czy okres ma przedsprzedaż —
                        // inaczej trzeba rozwinąć każdy wiersz, żeby to sprawdzić.
                        ->itemLabel(fn (array $state): ?string => self::periodItemLabel($state))
                        // ⚠️ Stan przełącznika wynika z DANYCH, nie z kolumny
                        // (`panel-wlasciciela.md` §6). Repeater po relacji NIE przechodzi
                        // przez `mutateFormDataBefore*` strony — Filament zapisuje go
                        // w `saveRelationships()` z własnego stanu — więc klucz dokłada
                        // się i zdejmuje w hookach repeatera, nie w metodach strony.
                        ->mutateRelationshipDataBeforeFillUsing(
                            fn (array $data): array => self::withPresaleToggle($data),
                        )
                        ->mutateRelationshipDataBeforeCreateUsing(
                            fn (array $data): array => self::clearPresaleWhenDisabled($data),
                        )
                        ->mutateRelationshipDataBeforeSaveUsing(
                            fn (array $data): array => self::clearPresaleWhenDisabled($data),
                        )
                        // ⚠️ Reguły siedzą na całym repeaterze, nie na pojedynczym
                        // polu: nienachodzenie jest własnością ZBIORU okresów,
                        // więc walidacja pojedynczego wiersza nigdy by go nie
                        // zobaczyła.
                        ->rules([new SalePeriodsDoNotOverlap, new PresaleWindowsAreOrdered, new PresaleDiscountIsPercentage]),
                ]),
            Section::make(__('Sale horizon'))
                ->description(__('How far ahead anglers may buy. Leave empty for no horizon.'))
                ->schema([
                    TextInput::make('sale_horizon_days')
                        ->label(__('Sell at most this many days ahead'))
                        ->helperText(__('A night starting exactly that many days from today is still on sale.'))
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(3650),
                ]),
            $this->daySaleSection(),
            // Ustawienia rezerwacji (zadanie 045): potwierdzanie ręcznych wpisów i publiczna zajętość. Przełącznik
            // potwierdzania obejmuje też pozwolenia wędkarzy (zadanie 062); okno wygaśnięcia — wyłącznie rezerwacje.
            Section::make(__('Reservations and permits'))
                ->schema([
                    Toggle::make('manual_reservation_confirmation_required')
                        ->label(__('Manual reservations and permits need confirmation'))
                        ->helperText(__('The angler confirms by email, or you confirm it in the panel. An unconfirmed reservation expires after the window below and frees the position; an unconfirmed permit does not expire. When this is off, a permit is active at once and the angler gets a notice.'))
                        ->live(),
                    TextInput::make('manual_reservation_hold_hours')
                        ->label(__('Reservation confirmation window (hours)'))
                        ->integer()
                        ->minValue(1)
                        ->maxValue(Fishery::MAX_HOLD_HOURS)
                        ->default(Fishery::DEFAULT_HOLD_HOURS)
                        ->placeholder((string) Fishery::DEFAULT_HOLD_HOURS)
                        ->required(fn (Get $get): bool => (bool) $get('manual_reservation_confirmation_required'))
                        ->visible(fn (Get $get): bool => (bool) $get('manual_reservation_confirmation_required')),
                    Toggle::make('public_availability_enabled')
                        ->label(__('Show booked nights in the portal'))
                        ->helperText(__('Turn it on only when every phone reservation is entered in the system — otherwise anglers see a free night that is already sold.')),
                ]),
        ]);
    }

    /**
     * Sprzedaż dzienna (zadanie 082, etap 8): dniówka to dzień na stanowisku, wejściówka — dzień bez stanowiska.
     * Ekran odpowiada na pytanie KIEDY, więc są tu godziny dnia, przełączniki, wyprzedzenie, godzina graniczna
     * i wybór stanowisk; ceny i opłata rezerwacyjna dniówki żyją na „Cenniku" (`konfiguracja-lowiska.md` §6).
     *
     * ⚠️ Godziny dnia to osobne pola od godzin DOBY (`day_start_time`) — nazwy z przedrostkiem `day_sale_`, bo dzień
     * kończy się po swoim początku, a doba przechodzi przez północ. Wyłączenie przełączników niczego nie czyści;
     * przełącznik „tylko na wyznaczonych" i wybór stanowisk są ukryte (więc nie zapisują się), gdy dniówki
     * są wyłączone, i flagi stanowisk zostają (R297).
     */
    private function daySaleSection(): Section
    {
        $sellsAnything = fn (Get $get): bool => (bool) $get('day_ticket_sale_enabled') || (bool) $get('day_pass_sale_enabled');
        $sellsTickets = fn (Get $get): bool => (bool) $get('day_ticket_sale_enabled');

        return Section::make(__('Day sale'))
            ->description(__('A day is sold in the same sale periods as nights, for the hours below. Changing the hours applies to days sold from now on.'))
            ->schema([
                Toggle::make('day_ticket_sale_enabled')
                    ->label(__('Sell day tickets'))
                    ->helperText(__('A day ticket is one day at a chosen position, without a night.'))
                    ->live(),
                Toggle::make('day_pass_sale_enabled')
                    ->label(__('Sell day passes'))
                    ->helperText(__('A day pass is one day without a position — it does not guarantee a place and has no limit.'))
                    ->live(),
                TimePicker::make('day_sale_start_time')
                    ->label(__('The day starts at'))
                    ->seconds(false)
                    ->required($sellsAnything),
                TimePicker::make('day_sale_end_time')
                    ->label(__('The day ends at'))
                    ->helperText(__('On the same day — a day does not cross midnight.'))
                    ->seconds(false)
                    ->required($sellsAnything)
                    ->rules([
                        fn (Get $get): DayEndsAfterItStarts => new DayEndsAfterItStarts($get('day_sale_start_time')),
                    ]),
                TextInput::make('day_sale_horizon_hours')
                    ->label(__('Sell at most this many hours ahead'))
                    ->helperText(__('A day that starts at the latest in that many hours is still on sale. Leave empty for no limit.'))
                    ->integer()
                    ->minValue(1)
                    ->maxValue(8760),
                TimePicker::make('day_sale_cutoff_time')
                    ->label(__('Buy for today until'))
                    ->helperText(__('After this hour nothing is sold for the current day. Leave empty to sell until the day ends.'))
                    ->seconds(false)
                    ->rules([
                        fn (Get $get): DayCutoffIsNotAfterTheDayEnds => new DayCutoffIsNotAfterTheDayEnds($get('day_sale_end_time')),
                    ]),
                Toggle::make('day_ticket_selected_positions_only')
                    ->label(__('Day tickets only at selected positions'))
                    ->helperText(__('Off — day tickets are sold at every position in sale. Selected positions are remembered while this is off.'))
                    ->live()
                    ->visible($sellsTickets)
                    ->columnSpanFull(),
                ToggleButtons::make(DayTicketPositions::FIELD)
                    ->label(__('Positions with day tickets'))
                    ->helperText(__('You can also set this on the list of positions, with the bulk action.'))
                    ->multiple()
                    ->inline()
                    ->options(fn (): array => DayTicketPositions::options($this->fishery()))
                    ->visible(fn (Get $get): bool => $sellsTickets($get) && (bool) $get('day_ticket_selected_positions_only'))
                    // ⚠️ Zawężenie opcji nie jest walidacją: identyfikatory to stan komponentu, który da się podmienić
                    // w żądaniu (`autoryzacja.md` §4, warstwa 4). Łowisko pochodzi z rekordu strony, nie z pola.
                    ->rules([fn (): RecordsBelongToFishery => new RecordsBelongToFishery(Position::class, $this->fishery()->getKey())])
                    ->columnSpanFull(),
            ])
            ->columns(2);
    }

    /**
     * Wybór stanowisk nie jest kolumną łowiska — wypełnia się go z bazy i wyjmuje z danych przed zapisem.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data[DayTicketPositions::FIELD] = DayTicketPositions::designatedIds($this->fishery());

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->chosenDayTicketPositions = array_key_exists(DayTicketPositions::FIELD, $data)
            ? (array) $data[DayTicketPositions::FIELD]
            : null;
        unset($data[DayTicketPositions::FIELD]);

        return $data;
    }

    /**
     * Zapis wyboru stanowisk po zapisie łowiska i ostrzeżenie, gdy dniówki nie sprzedają się nigdzie (R297).
     * ⚠️ Ostrzeżenie, nie błąd: operator porządkuje konfigurację w dowolnej kolejności (`konfiguracja-lowiska.md` §7).
     */
    private function saveDayTicketPositions(Fishery $fishery): void
    {
        if ($this->chosenDayTicketPositions !== null) {
            DayTicketPositions::sync($fishery, $this->chosenDayTicketPositions);
        }

        if (DayTicketPositions::leavesNoPositionSelling($fishery)) {
            Notification::make()
                ->warning()
                ->title(__('No position is selected for day tickets'))
                ->body(__('Day tickets are sold only at selected positions, and none of the positions in sale is selected — so none is sold. Select positions here or with the bulk action on the list of positions.'))
                ->send();
        }
    }

    /**
     * Ostrzeżenia o konfiguracji, którą operator prawdopodobnie zrobił przez pomyłkę
     * (G3). ⚠️ Wszystkie trzy są OSTRZEŻENIAMI, nie błędami: zapis przechodzi, bo
     * operator porządkuje sezon w dowolnej kolejności, a blokowanie tego kosztowałoby
     * więcej, niż daje (zadanie 017, reguła 11).
     */
    protected function afterSave(): void
    {
        $fishery = $this->fishery()->refresh();
        $warnedAboutMissingHorizon = false;

        foreach ($fishery->salePeriods as $period) {
            if (! $period->hasPresale()) {
                continue;
            }

            // Okno otwierające się PO starcie okresu to już nie jest „przed"-sprzedaż.
            if ($period->presale_opens_on->gt($period->starts_on)) {
                Notification::make()
                    ->warning()
                    ->title(__('A presale window opens after its period starts'))
                    ->body(__('The window of the period starting :start opens on :opens, so it is not a presale any more.', [
                        'start' => $period->starts_on->toDateString(),
                        'opens' => $period->presale_opens_on->toDateString(),
                    ]))
                    ->send();
            }

            // Bez horyzontu okno NICZEGO nie otwiera — doby okresu i tak są kupowalne —
            // a jedynie OGRANICZA sprzedaż przez `presale_min_nights` na czas swojego
            // trwania. To prawie na pewno pomyłka w konfiguracji. Ostrzeżenie leci raz,
            // nie raz na okres: przyczyna jest jedna i dotyczy łowiska.
            if ($fishery->sale_horizon_days === null && ! $warnedAboutMissingHorizon) {
                $warnedAboutMissingHorizon = true;

                Notification::make()
                    ->warning()
                    ->title(__('A presale without a sale horizon opens nothing'))
                    ->body(__('Without a horizon the nights of that period are already on sale, so the window only limits the sale while it lasts.'))
                    ->send();
            }
        }

        $this->warnAboutTermsLeftOutsideTheSeason($fishery);
        $this->saveDayTicketPositions($fishery);
    }

    /**
     * Skrócenie albo usunięcie okresu, które zostawia istniejące święto poza sezonem.
     *
     * Ostrzeżenie, nie błąd: blokowanie porządkowania sezonów kosztuje więcej, niż daje,
     * a w czasie działania ratuje to PRZYCINANIE pakietu do dób sprzedawalnych
     * (`dostepnosc.md` §4). Odwrotna strona — zapis święta poza sezonem — jest błędem,
     * i pilnuje jej `WholeTermPeriodsFitTheSeason`.
     */
    private function warnAboutTermsLeftOutsideTheSeason(Fishery $fishery): void
    {
        if (blank($fishery->day_start_time) || blank($fishery->day_end_time)) {
            return;
        }

        $calendar = new FishingDayCalendar($fishery);
        $stranded = [];

        foreach ($fishery->wholeTermPeriods as $term) {
            for (
                $date = CarbonImmutable::parse($term->first_day_on->toDateString());
                $date->toDateString() <= $term->last_day_on->toDateString();
                $date = $date->addDay()
            ) {
                if (! $calendar->isSellable($date->toDateString())) {
                    $stranded[] = $term->name ?: $term->first_day_on->toDateString();

                    break;
                }
            }
        }

        if ($stranded === []) {
            return;
        }

        Notification::make()
            ->warning()
            ->title(__('A term sold whole is left outside the season'))
            ->body(__('These terms no longer fit a sale period: :terms. Their nights outside the season drop out of the package.', [
                'terms' => implode(', ', array_unique($stranded)),
            ]))
            ->send();
    }

    /**
     * Nagłówek wiersza okresu: zakres plus stan przedsprzedaży.
     *
     * @param  array<string, mixed>  $state
     */
    private static function periodItemLabel(array $state): ?string
    {
        $startsOn = substr((string) ($state['starts_on'] ?? ''), 0, 10);
        $endsOn = substr((string) ($state['ends_on'] ?? ''), 0, 10);

        if ($startsOn === '' || $endsOn === '') {
            return null;
        }

        $opensOn = substr((string) ($state['presale_opens_on'] ?? ''), 0, 10);
        $closesOn = substr((string) ($state['presale_closes_on'] ?? ''), 0, 10);

        if ($opensOn === '' || $closesOn === '') {
            return $startsOn.' – '.$endsOn.' · '.__('no presale');
        }

        $presale = __('presale :from – :to', ['from' => $opensOn, 'to' => $closesOn]);
        $discount = $state['presale_discount_percent'] ?? null;

        if (filled($discount)) {
            $presale .= ' · −'.rtrim(rtrim(number_format((float) $discount, 2, '.', ''), '0'), '.').'%';
        }

        return $startsOn.' – '.$endsOn.' · '.$presale;
    }

    /**
     * Dokłada stan przełącznika przy wypełnianiu formularza — wynika z danych.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function withPresaleToggle(array $data): array
    {
        $data[self::PRESALE_TOGGLE] = filled($data['presale_opens_on'] ?? null)
            && filled($data['presale_closes_on'] ?? null);

        return $data;
    }

    /**
     * Wyłączenie przełącznika CZYŚCI cztery kolumny przedsprzedaży.
     *
     * ⚠️ Bez tego okno zostawało w bazie po wyłączeniu i dalej ograniczało sprzedaż
     * przez `presale_min_nights`, a formularz pokazywał przedsprzedaż jako wyłączoną.
     * Klucz przełącznika wypada dopiero PO wyliczeniu z niego wartości — nie zdejmuj go
     * `->dehydrated(false)` (`panel-wlasciciela.md` §6).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function clearPresaleWhenDisabled(array $data): array
    {
        if (! ($data[self::PRESALE_TOGGLE] ?? false)) {
            $data['presale_opens_on'] = null;
            $data['presale_closes_on'] = null;
            $data['presale_min_nights'] = null;
            $data['presale_whole_terms_bypass_min_nights'] = true;
            $data['presale_discount_percent'] = null;
        }

        unset($data[self::PRESALE_TOGGLE]);

        return $data;
    }

    /**
     * `getRecord()` deklaruje `Model`, więc bez tego zawężenia każde sięgnięcie po
     * pole łowiska jest dla analizy statycznej dostępem do nieznanej właściwości
     * (ten sam zabieg co w `ManageFishery`, zadanie 012).
     */
    private function fishery(): Fishery
    {
        $record = $this->getRecord();
        assert($record instanceof Fishery);

        return $record;
    }
}
