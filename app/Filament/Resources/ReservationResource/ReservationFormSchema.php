<?php

namespace App\Filament\Resources\ReservationResource;

use App\Enums\AnglerLinkStatus;
use App\Enums\ReservationKind;
use App\Enums\TermsExceptionKind;
use App\Models\AdditionalService;
use App\Models\Fishery;
use App\Models\FisheryAngler;
use App\Models\Reservation;
use App\Services\AmountFormatter;
use App\Services\FisheryAccess;
use App\Services\FishingDayCalendar;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\HtmlString;

/**
 * JEDNA metoda budująca pola formularza rezerwacji (zadanie 047, C1) — dla pełnej strony C
 * (`CreateReservation`), pełnej edycji (`EditReservation`), krótkiego formularza w kalendarzu
 * i szybkiej edycji. Dwa kształty (`full()`, `quick()`), jedna interpretacja pól.
 *
 * ⚠️ **Łowisko pól reaktywnych nie pochodzi z pola `Hidden`** (047, D1). Formularz C pyta
 * `FisheryAccess::findFishery()` (domyślnie zawężone do łowisk użytkownika), edycja i kalendarz podają
 * łowisko z rekordu po stronie serwera. Podmieniony `fishery_id` daje puste opcje, a nie cudze dane.
 *
 * **Typ rezerwacji** (doba, dniówka, wejściówka — zadanie 085) to pole tego samego schematu; pola zależne od typu
 * buduje `ReservationKindFields`, a podgląd oferty dnia — `DayFormQuote` (ta sama rola co `ReservationFormQuote`).
 *
 * ⚠️ Pole powodu wyjątku od reguł pojawia się WYŁĄCZNIE przy odmowie oferty, razem z listą naruszonych
 * reguł (B1); pole powodu wyjątku usługi — wyłącznie przy usłudze niedostępnej na stanowisku (B6).
 */
final class ReservationFormSchema
{
    /**
     * Pełny formularz: C (bez rekordu) albo pełna edycja (z rekordem).
     *
     * @return array<int, mixed>
     */
    public static function full(?Reservation $record = null): array
    {
        $fishery = $record !== null
            ? fn (): ?Fishery => $record->fishery
            : fn (Get $get, string $prefix = ''): ?Fishery => self::verifiedFishery($get($prefix.'fishery_id'));

        return [
            Hidden::make('fishery_id')->default(fn (): mixed => request()->get('fishery')),
            Grid::make(['default' => 1, 'lg' => 3])
                ->schema([
                    self::anglerSection($fishery, $record)->columnSpan(1),
                    self::staySection($fishery, $record !== null)->columnSpan(1),
                    self::offerSection($fishery, $record)->columnSpan(1),
                ]),
        ];
    }

    /**
     * Krótki formularz kalendarza („Zarezerwuj…", „+ Dniówka…", „+ Wejściówka") i szybka edycja — stanowisko
     * i przyjazd ustalone (wejściówka — wybór dnia). Typ ustala przycisk, którym formularz otwarto.
     *
     * @param  Closure(): Fishery  $fishery  łowisko z rekordu strony / rezerwacji (po stronie serwera)
     * @return array<int, mixed>
     */
    public static function quick(Closure $fishery, ?Reservation $record = null, int $maxNights = 365, ReservationKind $kind = ReservationKind::Stay): array
    {
        $editable = $record === null || self::contactEditable($record);
        // Zakładanie: relacja wskazana z podpowiedzi blokuje pola kontaktu, aż operator wybierze „Change" (052, R4).
        $locked = fn (Get $get): bool => ! $editable || ($record === null && filled($get('fishery_angler_id')));

        return [
            Hidden::make('position_id'),
            ...($record === null ? [Hidden::make('fishery_angler_id')] : []),
            TextInput::make('angler_name')->label(__('Name'))->required()->maxLength(255)->disabled($locked)
                ->live(onBlur: true, condition: $record === null),
            Grid::make(2)->schema([
                TextInput::make('angler_phone')->label(__('Phone'))->tel()->maxLength(32)->disabled($locked)
                    ->live(onBlur: true, condition: $record === null),
                TextInput::make('angler_email')->label(__('Email'))->email()->maxLength(255)->disabled($locked)
                    ->live(onBlur: true, condition: $record === null),
            ]),
            ...($record === null ? [self::similarAnglers($fishery), self::chosenAngler()] : []),
            ...ReservationKindFields::quickTerm($fishery, $kind, $maxNights, self::stayPeriod($fishery)),
            Grid::make(2)->schema([
                TextInput::make('anglers')->label(__('Anglers'))->integer()->required()->minValue(1)->maxValue(50)->live(debounce: 500),
                TextInput::make('companions')->label(__('Companions'))->integer()->minValue(0)->maxValue(50)->live(debounce: 500),
            ]),
            ...self::offerFields($fishery, $record),
        ];
    }

    /**
     * Stan pełnego formularza z rezerwacji.
     *
     * @return array<string, mixed>
     */
    public static function fullState(Reservation $record): array
    {
        return array_merge(self::quickState($record), [
            'fishery_id' => $record->fishery_id,
            'angler_notes' => $record->angler?->notes,
            'services' => collect($record->terms->services ?? [])
                ->map(fn (array $line): array => ['service_id' => (int) $line['service_id'], 'quantity' => (int) $line['quantity']])
                ->values()
                ->all(),
            'internal_note' => $record->internal_note,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function quickState(Reservation $record): array
    {
        $record->loadMissing(['angler.user', 'terms']);
        $agreed = $record->terms?->agreed_total_cents;
        $contact = $record->angler?->effectiveContact() ?? [];

        return [
            'kind' => $record->kind->value,
            'position_id' => $record->position_id,
            'starts_on' => $record->first_night_on->toDateString(),
            'nights' => $record->nights,
            'anglers' => $record->terms->anglers ?? 1,
            'companions' => $record->terms->companions ?? 0,
            'angler_name' => $contact['name'] ?? null,
            'angler_phone' => $contact['phone'] ?? null,
            'angler_email' => $contact['email'] ?? null,
            'agreed' => $agreed !== null,
            'agreed_total' => $agreed === null ? null : number_format($agreed / 100, 2, '.', ''),
        ];
    }

    /** Dane kontaktowe od operatora poprawiają wyłącznie relację niepowiązaną (ADR-024). */
    public static function contactEditable(Reservation $record): bool
    {
        return in_array($record->angler?->status, [AnglerLinkStatus::Unlinked, AnglerLinkStatus::Pending], true);
    }

    /**
     * Czy zmiana dotyka czegoś, co kształtuje cenę i warunki (047, C2): stanowisko, termin, skład, usługi,
     * cena uzgodniona. Sam kontakt i notatka — nie.
     *
     * @param  array<string, mixed>  $data
     */
    public static function priceDriversChanged(Reservation $record, array $data): bool
    {
        $record->loadMissing('terms');
        $terms = $record->terms;

        $changed = (int) ($data['position_id'] ?? $record->position_id) !== (int) $record->position_id
            || (string) ($data['starts_on'] ?? $record->first_night_on->toDateString()) !== $record->first_night_on->toDateString()
            || (int) ($data['nights'] ?? $record->nights) !== (int) $record->nights
            || (int) ($data['anglers'] ?? $terms?->anglers) !== (int) $terms?->anglers
            || (int) ($data['companions'] ?? $terms?->companions) !== (int) $terms?->companions;

        if (array_key_exists('services', $data)) {
            $before = $terms?->serviceQuantities() ?? [];
            $after = ReservationFormSubmission::services((array) $data['services']);
            ksort($after);
            $changed = $changed || $before !== $after;
        }

        if (array_key_exists('agreed', $data)) {
            $agreed = ! empty($data['agreed']) ? ReservationActions::toCents($data['agreed_total'] ?? null) : null;
            $changed = $changed || $agreed !== $terms?->agreed_total_cents;
        }

        return $changed;
    }

    /**
     * Sekcja „Wędkarz" nowego wpisu — ta sama w formularzu rezerwacji i w „Dodaj pozwolenie" (zadanie 062):
     * wybór wędkarza łowiska, pola nowego wędkarza i podpowiedź istniejącego (052).
     *
     * @param  Closure  $fishery  `fn (Get $get, string $prefix = ''): ?Fishery`
     * @param  Closure|null  $afterPicked  `fn (?FisheryAngler $angler, ?Fishery $fishery, Set $set): void` — po wyborze wędkarza z listy
     *                                     (np. podpowiedź numeru karty z konta przy pozwoleniu, zadanie 072)
     */
    public static function newAnglerSection(Closure $fishery, ?Closure $afterPicked = null): Section
    {
        return self::anglerSection($fishery, null, $afterPicked);
    }

    /**
     * @param  Closure  $fishery  `fn (Get $get, string $prefix = ''): ?Fishery`
     */
    private static function anglerSection(Closure $fishery, ?Reservation $record, ?Closure $afterPicked = null): Section
    {
        $editable = $record === null || self::contactEditable($record);
        $fromList = fn (Get $get): bool => $record === null && filled($get('fishery_angler_id'));

        $fields = [];

        if ($record === null) {
            $fields[] = Select::make('fishery_angler_id')
                ->label(__('Returning angler'))
                ->helperText(__('Pick an angler of this fishery or of another fishery of the owner, or fill in the fields below.'))
                ->searchable()
                ->getSearchResultsUsing(fn (string $search, Get $get): array => self::anglerOptions($fishery($get), $search))
                ->getOptionLabelUsing(fn ($value, Get $get): ?string => self::anglerOptions($fishery($get), null, (int) $value)[(int) $value] ?? null)
                ->live()
                ->afterStateUpdated(function (?string $state, Get $get, Set $set) use ($fishery, $afterPicked): void {
                    $resolved = $fishery($get);
                    $angler = ReservationFormSubmission::findAngler($resolved, $state);
                    $contact = $angler === null ? null : self::visibleContact($angler, $resolved);
                    $set('angler_name', $contact['name'] ?? null);
                    $set('angler_phone', $contact['phone'] ?? null);
                    $set('angler_email', $contact['email'] ?? null);

                    if ($afterPicked !== null) {
                        $afterPicked($angler, $resolved, $set);
                    }
                });
        }

        $fields[] = TextInput::make('angler_name')->label(__('Name'))->required()->maxLength(255)
            ->disabled(fn (Get $get): bool => ! $editable || $fromList($get))
            ->live(onBlur: true, condition: $record === null);
        $fields[] = TextInput::make('angler_phone')->label(__('Phone'))->tel()->maxLength(32)
            ->disabled(fn (Get $get): bool => ! $editable || $fromList($get))
            ->live(onBlur: true, condition: $record === null);
        $fields[] = TextInput::make('angler_email')->label(__('Email'))->email()->maxLength(255)
            ->helperText(__('With an email address the angler gets the details by email and can confirm them.'))
            ->disabled(fn (Get $get): bool => ! $editable || $fromList($get))
            ->live(onBlur: true, condition: $record === null);

        if ($record === null) {
            $fields[] = self::similarAnglers($fishery);
            $fields[] = Textarea::make('angler_notes')->label(__('Note about the angler'))->rows(2);
        }

        return Section::make(__('Angler'))
            ->description($editable ? null : __('The angler manages their own contact details in their account.'))
            ->schema($fields);
    }

    /**
     * Podpowiedź istniejącego wędkarza łowiska przy wpisywaniu nowego (zadanie 052): ramka pod polami kontaktu
     * z kandydatami `FisheryAngler::similarTo()` i przyciskiem „Use this angler" przy każdym. Nic nie dowiązuje się
     * bez kliknięcia (ADR-024 pkt 4). Stała liczba wierszy (`SIMILAR_LIMIT`) — schemat nie zmienia kształtu
     * między żądaniami, ukrywa tylko puste wiersze.
     *
     * @param  Closure  $fishery  `fn (Get $get, string $prefix = ''): ?Fishery`
     */
    private static function similarAnglers(Closure $fishery): Callout
    {
        // Kandydaci RAZ na stan pól (ramka i każdy wiersz pytają o nich w jednym żądaniu).
        $memo = [];
        $candidates = function (Get $get) use ($fishery, &$memo): array {
            if (filled($get('fishery_angler_id')) || ($resolved = $fishery($get)) === null) {
                return [];
            }

            $name = is_string($get('angler_name')) ? $get('angler_name') : null;
            $phone = is_string($get('angler_phone')) ? $get('angler_phone') : null;
            $key = $resolved->getKey().'|'.$name.'|'.$phone;

            return $memo[$key] ??= FisheryAngler::similarTo($resolved, $name, $phone)->all();
        };

        $rows = [];

        for ($slot = 0; $slot < FisheryAngler::SIMILAR_LIMIT; $slot++) {
            $candidate = fn (Get $get): ?FisheryAngler => $candidates($get)[$slot] ?? null;

            $rows[] = Flex::make([
                Text::make(fn (Get $get): HtmlString => self::candidateHtml($candidate($get), $fishery($get))),
                Action::make('useSimilarAngler'.$slot)
                    ->label(__('Use this angler'))
                    ->link()
                    ->action(function (Get $get, Set $set) use ($fishery, $candidate): void {
                        // ⚠️ Wskazany kandydat ponownie z zawężenia do łowiska (i organizacji, 063) — stan formularza
                        // to dane od klienta.
                        $resolved = $fishery($get);
                        $angler = ReservationFormSubmission::findAngler($resolved, $candidate($get)?->getKey());

                        if ($angler === null || $angler->status === AnglerLinkStatus::Revoked) {
                            return;
                        }

                        $contact = self::visibleContact($angler, $resolved);
                        $set('fishery_angler_id', (string) $angler->getKey());
                        $set('angler_name', $contact['name']);
                        $set('angler_phone', $contact['phone']);
                        $set('angler_email', $contact['email']);
                    }),
            ])
                ->key('similarAngler'.$slot)
                ->verticallyAlignCenter()
                ->visible(fn (Get $get): bool => $candidate($get) !== null);
        }

        return Callout::make(__('An angler with these details is already known'))
            ->warning()
            ->description(__('Use the existing angler to keep their history in one place, or save to add a new one.'))
            ->footer($rows)
            ->visible(fn (Get $get): bool => $candidates($get) !== []);
    }

    /**
     * Wiersz kandydata: nazwa, telefon, e-mail i liczba rezerwacji w łowisku; wędkarz innego łowiska organizacji —
     * zamiast liczby rezerwacji nazwa jego łowiska (zadanie 063, R1).
     */
    private static function candidateHtml(?FisheryAngler $angler, ?Fishery $fishery): HtmlString
    {
        if ($angler === null || $fishery === null) {
            return new HtmlString('');
        }

        $own = (int) $angler->fishery_id === (int) $fishery->getKey();
        $contact = self::visibleContact($angler, $fishery);
        $details = collect([
            $contact['phone'],
            $contact['email'],
            $own ? __('Reservations: :count', ['count' => (int) $angler->reservations_count]) : __('From :fishery', ['fishery' => (string) $angler->fishery?->name]),
        ])
            ->filter()
            ->map(fn (string $value): string => e($value))
            ->implode(' · ');

        return new HtmlString('<div class="text-sm" data-similar-angler="'.(int) $angler->getKey().'"><strong>'.e((string) $contact['name']).'</strong><br><span class="text-gray-500">'.$details.'</span></div>');
    }

    /**
     * Krótki formularz: relacja wybrana z podpowiedzi i „Change", które ją odpina i odblokowuje pola (052, R4).
     * Pełny formularz cofa wybór wyczyszczeniem pola „Returning angler".
     */
    private static function chosenAngler(): Flex
    {
        return Flex::make([
            Text::make(__('Existing angler')),
            Action::make('changeAngler')
                ->label(__('Change'))
                ->link()
                ->action(fn (Set $set) => $set('fishery_angler_id', null)),
        ])
            ->key('chosenAngler')
            ->verticallyAlignCenter()
            ->visible(fn (Get $get): bool => filled($get('fishery_angler_id')));
    }

    /**
     * @param  Closure  $fishery  `fn (Get $get, string $prefix = ''): ?Fishery`
     */
    private static function staySection(Closure $fishery, bool $editing = false): Section
    {
        // Wejściówka nie ma stanowiska; dzień — ani liczby dób, ani usług (085, R5).
        $hasPosition = fn (Get $get): bool => ReservationKindFields::of($get)->hasPosition();
        $isStay = fn (Get $get): bool => ! ReservationKindFields::of($get)->isDay();

        return Section::make(__('Stay'))
            ->schema([
                // Typ wybiera się przy zakładaniu; rezerwacji dnia nie edytuje się (084), więc edycja to zawsze doba.
                ReservationKindFields::field($fishery, $editing),
                Select::make('position_id')
                    ->label(__('Position'))
                    ->options(fn (Get $get): array => $fishery($get)?->positions()->orderBy('name')->pluck('name', 'id')->all() ?? [])
                    ->required($hasPosition)
                    ->visible($hasPosition)
                    ->live(),
                // Jedno pod drugim (047, B4): długa etykieta przyjazdu nie rozjeżdża pól.
                DatePicker::make('starts_on')->label(fn (Get $get): string => ReservationKindFields::dateLabel($get))->required()->live(),
                Grid::make(3)->schema([
                    TextInput::make('nights')->label(__('Nights'))->integer()->minValue(1)->maxValue(365)->default(1)->required()->live(debounce: 500),
                    self::stayPeriod($fishery)->columnSpan(2),
                ])->visible($isStay),
                ReservationKindFields::dayPeriod($fishery),
                Grid::make(2)->schema([
                    TextInput::make('anglers')->label(__('Anglers'))->integer()->minValue(1)->maxValue(50)->default(1)->required()->live(debounce: 500),
                    TextInput::make('companions')->label(__('Companions'))->integer()->minValue(0)->maxValue(50)->default(0)->live(debounce: 500),
                ]),
                Repeater::make('services')
                    ->label(__('Additional services'))
                    ->schema([
                        Select::make('service_id')
                            ->label(__('Service'))
                            ->options(fn (Get $get): array => self::serviceOptions($fishery($get, '../../')))
                            ->required()
                            ->live(),
                        TextInput::make('quantity')->label(__('Quantity'))->integer()->minValue(1)->maxValue(99)->default(1)->required()->live(debounce: 500),
                    ])
                    ->columns(2)
                    ->defaultItems(0)
                    ->visible($isStay)
                    ->live(),
            ]);
    }

    /**
     * Przyjazd i wyjazd (data i godzina) obok liczby dób, przeliczane na żywo z doby łowieckiej łowiska.
     *
     * @param  Closure  $fishery  `fn (Get $get, string $prefix = ''): ?Fishery`
     */
    private static function stayPeriod(Closure $fishery): Text
    {
        return Text::make(function (Get $get) use ($fishery): HtmlString {
            $resolved = $fishery($get);
            $nights = is_numeric($get('nights')) ? (int) $get('nights') : 0;
            $startsOn = is_string($get('starts_on')) ? substr($get('starts_on'), 0, 10) : '';

            if ($resolved === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $startsOn) !== 1 || $nights < 1 || $nights > 365) {
                return new HtmlString('');
            }

            // Arytmetyka na samych datach (bez strefy) — strefę łowiska nakłada FishingDayCalendar.
            try {
                $lastNight = CarbonImmutable::createFromFormat('!Y-m-d', $startsOn)?->addDays($nights - 1)->toDateString();
            } catch (\Throwable) {
                return new HtmlString('');
            }

            $calendar = new FishingDayCalendar($resolved);
            $arrival = $calendar->dayStartingOn($startsOn)?->startsAt;
            $departure = $lastNight === null ? null : $calendar->dayStartingOn($lastNight)?->endsAt;

            if ($arrival === null || $departure === null) {
                return new HtmlString('');
            }

            $timezone = $resolved->timezoneName();
            $locale = app()->getLocale();
            $format = fn (CarbonImmutable $moment): string => $moment->setTimezone($timezone)->locale($locale)->isoFormat('dd DD.MM.YYYY HH:mm');

            return new HtmlString('<div class="pt-7 text-sm leading-snug" data-stay-period>'
                .'<span class="text-gray-500">'.e(__('Arrival')).':</span> <strong>'.e($format($arrival)).'</strong><br>'
                .'<span class="text-gray-500">'.e(__('Departure')).':</span> <strong>'.e($format($departure)).'</strong></div>');
        });
    }

    /**
     * @param  Closure  $fishery  `fn (Get $get, string $prefix = ''): ?Fishery`
     */
    private static function offerSection(Closure $fishery, ?Reservation $record): Section
    {
        return Section::make(__('Offer'))
            ->schema([
                ...self::offerFields($fishery, $record),
                Textarea::make('internal_note')->label(__('Internal note'))->rows(2),
            ]);
    }

    /**
     * Cena z rozbiciem, cena uzgodniona, powody wyjątków i — przy edycji — wyjątki już zapisane.
     *
     * @return array<int, mixed>
     */
    private static function offerFields(Closure $fishery, ?Reservation $record): array
    {
        // Wycena RAZ na stan formularza (051): podgląd ceny, widoczność i wymagalność pól powodów pytają o nią w jednym
        // żądaniu kilka razy, a każda wycena to cennik, usługi, sloty i cechy. Pamięć żyje tyle, co schemat — jedno żądanie.
        $memo = [];
        $quote = function (Get $get) use ($fishery, $record, &$memo): ReservationFormQuote|DayFormQuote|null {
            if (($resolved = $fishery($get)) === null) {
                return null;
            }

            $state = [
                'kind' => ReservationKindFields::of($get)->value,
                'position_id' => $get('position_id'),
                'starts_on' => $get('starts_on'),
                'nights' => $get('nights'),
                'anglers' => $get('anglers'),
                'companions' => $get('companions'),
                'services' => $get('services') ?? self::servicesOf($record),
                // Wędkarz — dla pozwolenia, z którego skorzysta (zadanie 064); przy edycji bierze go rezerwacja.
                'fishery_angler_id' => $record === null ? $get('fishery_angler_id') : null,
                'angler_email' => $record === null ? $get('angler_email') : null,
            ];
            $key = $resolved->getKey().'|'.json_encode($state);

            if (! array_key_exists($key, $memo)) {
                $memo[$key] = ReservationKindFields::quote($resolved, $state, $record);
            }

            return $memo[$key];
        };

        $fields = [
            Text::make(fn (Get $get): HtmlString => $quote($get)?->html()
                ?? new HtmlString(e(__('Pick a position, an arrival date and the number of nights to see the price.')))),
        ];

        if ($record !== null && ($exceptions = self::exceptionsHtml($record)) !== null) {
            $fields[] = Text::make($exceptions);
        }

        return array_merge($fields, [
            Toggle::make('agreed')->label(__('Agreed price'))->live(),
            TextInput::make('agreed_total')->label(__('Agreed total'))->numeric()->minValue(0)
                ->visible(fn (Get $get): bool => (bool) $get('agreed'))
                ->required(fn (Get $get): bool => (bool) $get('agreed')),
            TextInput::make('agreed_reason')->label(__('Reason for the agreed price'))->maxLength(500)
                ->visible(fn (Get $get): bool => (bool) $get('agreed'))
                // Ta sama kwota co dotąd nie wymaga ponownego powodu (047, C2).
                ->required(fn (Get $get): bool => (bool) $get('agreed')
                    && ReservationActions::toCents($get('agreed_total')) !== $record?->terms?->agreed_total_cents),
            TextInput::make('exception_reason')
                ->label(__('Reason to book against the sale rules'))
                ->helperText(__('The exception is recorded with your name.'))
                ->maxLength(500)
                ->visible(fn (Get $get): bool => (bool) $quote($get)?->refused())
                // Ta sama reguła co zapis: wyjątek od TEJ SAMEJ reguły przenosi się bez nowego powodu (przegląd 058–064).
                ->required(fn (Get $get): bool => (bool) $quote($get)?->needsExceptionReason($record)),
            TextInput::make('service_exception_reason')
                ->label(__('Reason to add an unavailable service'))
                ->helperText(__('The exception is recorded with your name.'))
                ->maxLength(500)
                ->visible(fn (Get $get): bool => (bool) $quote($get)?->needsServiceException())
                ->required(fn (Get $get): bool => (bool) $quote($get)?->needsServiceException() && ! self::hasException($record, [TermsExceptionKind::Service])),
            TextInput::make('change_reason')
                ->label(__('Reason for the change'))
                ->helperText(__('Needed when the term, position, party, services or price change.'))
                ->maxLength(500)
                ->visible(fn (Get $get): bool => $record !== null && self::priceDriversChanged($record, self::driverState($get)))
                ->required(fn (Get $get): bool => $record !== null && self::priceDriversChanged($record, self::driverState($get))),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function driverState(Get $get): array
    {
        return array_filter([
            'position_id' => $get('position_id'),
            'starts_on' => $get('starts_on'),
            'nights' => $get('nights'),
            'anglers' => $get('anglers'),
            'companions' => $get('companions'),
            'services' => $get('services'),
            'agreed' => $get('agreed'),
            'agreed_total' => $get('agreed_total'),
        ], fn ($value): bool => $value !== null);
    }

    /**
     * Wyjątki już zapisane w warunkach — widoczne przy edycji i przenoszone przy zapisie (047, C2).
     */
    private static function exceptionsHtml(Reservation $record): ?HtmlString
    {
        $exceptions = $record->terms->exceptions ?? [];

        if ($exceptions === []) {
            return null;
        }

        $items = array_map(function (array $exception): string {
            $kind = TermsExceptionKind::tryFrom((string) ($exception['kind'] ?? ''));

            return '<li><strong>'.e($kind?->label() ?? (string) ($exception['kind'] ?? '')).'</strong>: '.e((string) ($exception['reason'] ?? '')).'</li>';
        }, $exceptions);

        return new HtmlString('<div class="text-sm" data-existing-exceptions><strong>'.e(__('Recorded exceptions')).'</strong><ul class="list-disc ps-5">'
            .implode('', $items).'</ul><span class="opacity-70">'.e(__('They stay with the reservation; a new reason is needed only for a new exception.')).'</span></div>');
    }

    /**
     * @param  array<int, TermsExceptionKind>  $kinds
     */
    private static function hasException(?Reservation $record, array $kinds): bool
    {
        $values = array_map(fn (TermsExceptionKind $kind): string => $kind->value, $kinds);

        return collect($record?->terms->exceptions ?? [])->contains(fn (array $exception): bool => in_array($exception['kind'] ?? null, $values, true));
    }

    /**
     * @return array<int, array{service_id: int, quantity: int}>
     */
    private static function servicesOf(?Reservation $record): array
    {
        return collect($record?->terms->services ?? [])
            ->map(fn (array $line): array => ['service_id' => (int) $line['service_id'], 'quantity' => (int) $line['quantity']])
            ->values()
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private static function serviceOptions(?Fishery $fishery): array
    {
        if ($fishery === null) {
            return [];
        }

        $currency = $fishery->currency?->name;

        return AdditionalService::query()
            ->where('fishery_id', $fishery->getKey())
            ->isActive()
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (AdditionalService $service): array => [(int) $service->getKey() => $service->name.' · '.$service->priceLabel($currency)])
            ->all();
    }

    /**
     * Podpowiedzi z relacji TEGO łowiska, a po nich wędkarze innych łowisk organizacji, których łowisko jeszcze nie zna
     * (zadanie 063) — z nazwą ich łowiska. Bez globalnej wyszukiwarki (ADR-024).
     *
     * @return array<int, string>
     */
    private static function anglerOptions(?Fishery $fishery, ?string $search, ?int $id = null): array
    {
        if ($fishery === null) {
            return [];
        }

        $own = FisheryAngler::query()
            ->with('user')
            ->where('fishery_id', $fishery->getKey())
            ->when($id !== null, fn ($query) => $query->whereKey($id))
            // Relacja z cofniętym dostępem nie ma danych, więc nie jest podpowiadana do nowej rezerwacji.
            ->when($id === null, fn ($query) => $query->where('status', '!=', AnglerLinkStatus::Revoked->value))
            // Ta sama reguła danych efektywnych co lista wędkarzy i wyszukiwarka rezerwacji (048).
            ->when(filled($search), fn ($query) => $query->matchingContact((string) $search))
            ->orderByRaw(FisheryAngler::effectiveSql('name'))
            ->limit(self::ANGLER_OPTIONS_LIMIT)
            ->get();
        $shared = FisheryAngler::query()
            ->with(['user', 'fishery'])
            ->sharedWith($fishery)
            ->when($id !== null, fn ($query) => $query->whereKey($id))
            // Wyszukiwanie po danych widocznych dla innego łowiska — bez telefonu nadpisanego w łowisku relacji (R1).
            ->when(filled($search), fn ($query) => $query->matchingContact((string) $search, false))
            ->orderByRaw(FisheryAngler::effectiveSql('name'))
            ->limit(max(0, self::ANGLER_OPTIONS_LIMIT - $own->count()))
            ->get();

        return $own->concat($shared)
            ->mapWithKeys(function (FisheryAngler $angler) use ($fishery): array {
                $contact = self::visibleContact($angler, $fishery);
                $label = collect([$contact['name'], $contact['phone'], $contact['email']])->filter()->implode(' · ');

                return [(int) $angler->getKey() => (int) $angler->fishery_id === (int) $fishery->getKey()
                    ? $label
                    : $label.' — '.__('From :fishery', ['fishery' => (string) $angler->fishery?->name])];
            })
            ->all();
    }

    /** Najwięcej pozycji w polu wyboru wędkarza. */
    private const ANGLER_OPTIONS_LIMIT = 30;

    /**
     * Dane wędkarza, które widzi operator łowiska `$fishery`: własna relacja — dane efektywne; wędkarz innego łowiska
     * organizacji — bez telefonu nadpisanego w tamtym łowisku (zadanie 063, R1).
     *
     * @return array{name: ?string, email: ?string, phone: ?string}
     */
    private static function visibleContact(FisheryAngler $angler, ?Fishery $fishery): array
    {
        return $fishery !== null && (int) $angler->fishery_id === (int) $fishery->getKey()
            ? $angler->effectiveContact()
            : $angler->sharedContact();
    }

    /** ⚠️ `fishery_id` z pola `Hidden` to dane od klienta — wyłącznie łowisko dostępne użytkownikowi. */
    public static function verifiedFishery(mixed $id): ?Fishery
    {
        return is_numeric($id) ? FisheryAccess::findFishery((int) $id) : null;
    }

    /** Kwota zamrożona w warunkach — do paska i popovera kalendarza. */
    public static function totalLabel(Reservation $record): ?string
    {
        return $record->terms === null ? null : AmountFormatter::cents((int) $record->terms->total_cents, $record->fishery?->currency?->name);
    }
}
