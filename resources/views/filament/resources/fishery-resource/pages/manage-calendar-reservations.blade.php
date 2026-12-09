{{--
    Warstwa „Rezerwacje" kalendarza (zadania 042, 047, 051) — warstwa operacyjna wg §3/§3a makiety etapu 3.

    Własny widok z klasami Tailwinda (wyjątek z panel-wlasciciela.md §1): siatka z colspanem pasków.
    Klasy w całości, nigdy sklejane. Widok NICZEGO NIE LICZY — siatkę składa ReservationCalendar
    (zajętość i blokady z PositionAvailability, oferta w pustych dobach z SaleCalendar), cenę zaznaczenia
    podaje warstwa oferty, a zapis idzie przez akcje strony (ReservationBooking).

    Popover jest WARSTWĄ nad siatką (position: absolute w kontenerze kalendarza), zakotwiczoną przy
    klikniętym elemencie: NAD jego wierszem, gdy mieści się na ekranie, inaczej POD nim (z przewinięciem do widoku),
    wyśrodkowany w poziomie w granicach kontenera. Nigdy w wierszu zaznaczenia. Stan zaznaczenia żyje w Livewire;
    Alpine tylko pozycjonuje, zamyka (Esc, ✕, klik poza kalendarzem) i przesuwa fokus strzałkami (Enter = klik przycisku).

    Wyspy Livewire (051): popover to wyspa `popover` (always) — klik w pasek rezerwacji albo blokady woła akcję
    z `wire:island="popover"`, więc odpowiedź niesie tylko popover, a podświetlenie paska bierze Alpine ze stanu.
    Widok telefonu to wyspa `phone` ze szkieletem (`skip`) wczytywana przez `wire:intersect` — na komputerze jest
    ukryta, więc nie wczytuje się ani nie liczy. Klik w dzień zostaje pełnym renderem (reguły zaznaczenia i kształtu
    mają jeden dom po stronie serwera). Wyspa to osobny widok: zmienne z bloku PHP tej strony nie są w niej
    widoczne, każda wyspa liczy swoje przez $this. (Nie pisz tu „at-php" dosłownie — Blade dopasuje to do pierwszego
    „at-endphp" i połknie nagłówek widoku.)
--}}
@php
    $calendar = $this->calendar();
    $missing = $calendar->missingSetup();
    $grid = $this->getReservationGrid();
    $counters = $this->reservationCalendar()->counters();
    $selection = $this->selection();
    $locale = app()->getLocale();
    $fishery = $this->fishery();
    $currency = $fishery->currency?->name;
    $filter = $this->statusFilter;
    // Dniówki (085): pierwszy klik zaznacza cały dzień, dniówka to prostokąt jednej komórki; wejściówki — wiersz nad siatką.
    $dayMode = (bool) $fishery->day_ticket_sale_enabled;
    $dayPasses = $grid === null ? null : $this->reservationCalendar()->dayPasses($grid);
    // Lista wejściówek dnia (dane kontaktowe) — ta sama bramka co akcja `dayPasses`; bez niej liczba bez kliknięcia.
    $canListDayPasses = $this->canListDayPasses();
    $dayPrices = $this->reservationCalendar()->dayTicketPrices();
    $today = \Carbon\CarbonImmutable::now($fishery->timezoneName())->startOfDay();
    $barClasses = [
        'confirmed' => 'border border-emerald-600 bg-emerald-100 text-emerald-900 dark:bg-emerald-500/20 dark:text-emerald-100',
        'paid' => 'bg-emerald-700 text-white shadow-sm',
        'pending' => 'border border-dashed border-amber-600 bg-[repeating-linear-gradient(-45deg,#fef3c7_0_5px,#fde68a_5px_10px)] text-amber-900',
        'in_progress' => 'bg-slate-700 text-white shadow-sm',
    ];
    $blockClasses = 'border border-gray-400/60 bg-[repeating-linear-gradient(-45deg,rgba(156,163,175,.15)_0_5px,rgba(156,163,175,.4)_5px_10px)] text-gray-700 dark:text-gray-200';
    // Blokada zakupu online (zadanie 074, R52): żółty, kreskowany pasek — bez danych wędkarza i bez akcji.
    $holdClasses = 'border border-dashed border-yellow-600 bg-[repeating-linear-gradient(45deg,#fef9c3_0_5px,#fde047_5px_10px)] text-yellow-950';
    $hasHolds = collect($grid?->rows ?? [])->contains(fn ($row): bool => $row->holds !== []);
    $chips = [
        'arrivals' => [__('Arrivals today'), $counters['arrivals'], 'gray'],
        'departures' => [__('Departures today'), $counters['departures'], 'gray'],
        'expiring' => [__('Unconfirmed (≤ 24 h)'), $counters['expiring'], 'warning'],
        'pending' => [__('Unconfirmed'), $counters['unconfirmed'], 'warning'],
        'to_contact' => [__('To contact'), $counters['to_contact'], 'danger'],
    ];
    $nightsLabel = fn (int $count): string => trans_choice(':count night|:count nights', $count, ['count' => $count]);
    // Kształt warstwy nad dniami (model połówek) — wspólny z kalendarzem portalu: `CalendarBarShape`.
    $barShape = function (int $days, bool $slantStart, bool $slantEnd): array {
        $css = \App\Support\CalendarBarShape::css($days, $slantStart, $slantEnd);

        return ['style' => 'z-index:5;'.$css['style'], 'name' => $css['top'], 'meta' => $css['bottom']];
    };
@endphp

@if ($missing !== null)
    <x-filament::section>
        <x-slot name="heading">{{ __('There is nothing to show yet') }}</x-slot>
        <p>
            @if ($missing === 'fishing_day')
                {{ __('This fishery has no fishing day hours, so there is nothing to price. Set them on "Sale and seasons".') }}
            @elseif ($missing === 'sale_period')
                {{ __('This fishery has no sale period, which is a refusal rather than unlimited sale. Add one on "Sale and seasons".') }}
            @else
                {{ __('This fishery has no positions yet. Add them on "Positions".') }}
            @endif
        </p>
    </x-filament::section>
@else
    {{-- Liczniki-filtry, filtry i nawigacja (§3, A8). --}}
    <div class="flex flex-col gap-3">
        <div class="flex flex-wrap items-center gap-2" data-reservation-counters>
            @foreach ($chips as $key => [$label, $count, $tone])
                <button
                    type="button"
                    wire:click="toggleFilter('{{ $key }}')"
                    data-filter-chip="{{ $key }}"
                    aria-pressed="{{ $filter === $key ? 'true' : 'false' }}"
                    @class([
                        'inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-semibold transition',
                        'border-primary-600 bg-primary-600 text-white' => $filter === $key,
                        'border-gray-300 bg-white text-gray-700 hover:bg-gray-50 dark:border-white/15 dark:bg-white/5 dark:text-gray-200' => $filter !== $key && $tone === 'gray',
                        'border-amber-300 bg-amber-50 text-amber-800 hover:bg-amber-100 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-300' => $filter !== $key && $tone === 'warning',
                        'border-red-300 bg-red-50 text-red-700 hover:bg-red-100 dark:border-red-500/40 dark:bg-red-500/10 dark:text-red-300' => $filter !== $key && $tone === 'danger',
                    ])
                >
                    {{ $label }} <span class="font-normal opacity-80">{{ $count }}</span>
                </button>
            @endforeach
            <button
                type="button"
                wire:click="toggleFilter('attention')"
                data-filter-chip="attention"
                aria-pressed="{{ $filter === 'attention' ? 'true' : 'false' }}"
                @class([
                    'inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-semibold transition',
                    'border-primary-600 bg-primary-600 text-white' => $filter === 'attention',
                    'border-dashed border-gray-400 text-gray-700 hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-white/5' => $filter !== 'attention',
                ])
            >
                {{ __('Needs action') }}
            </button>
            <div class="ms-auto flex flex-wrap items-center gap-2">
                @can('create', \App\Models\Reservation::class)
                    {{-- „+ Wejściówka" tylko przy włączonej sprzedaży wejściówek (085-R3, R8). --}}
                    @if ($dayPasses?->onSale)
                        <span data-new-day-pass>{{ ($this->quickBookAction)(['kind' => 'day_pass']) }}</span>
                    @endif
                    <x-filament::button size="sm" icon="heroicon-m-plus" tag="a" :href="$this->newReservationUrl()">{{ __('New reservation') }}</x-filament::button>
                @endcan
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-3 text-xs">
            <div class="inline-flex rounded-lg border border-gray-300 p-0.5 dark:border-white/15" role="group" aria-label="{{ __('Window') }}">
                @foreach (\App\Enums\CalendarWindow::optionsFor(\App\Enums\CalendarLayer::Reservations) as $value => $label)
                    <button type="button" wire:click="$set('window', '{{ $value }}')" @class([
                        'rounded-md px-3 py-1 font-semibold',
                        'bg-gray-900 text-white dark:bg-white dark:text-gray-900' => $this->unit()->value === $value,
                        'text-gray-700 dark:text-gray-300' => $this->unit()->value !== $value,
                    ])>{{ $label }}</button>
                @endforeach
            </div>
            @if ($this->groupOptions() !== [])
                <select wire:model.live="groupId" aria-label="{{ __('Position group') }}" class="rounded-lg border border-gray-300 bg-transparent px-2 py-1 dark:border-white/15">
                    <option value="">{{ __('Group: all') }}</option>
                    @foreach ($this->groupOptions() as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
            @endif
            <select wire:model.live="statusFilter" aria-label="{{ __('Status') }}" class="rounded-lg border border-gray-300 bg-transparent px-2 py-1 dark:border-white/15">
                <option value="">{{ __('Status: all') }}</option>
                <option value="pending">{{ __('Awaiting confirmation') }}</option>
                <option value="confirmed">{{ __('Confirmed') }}</option>
                <option value="paid">{{ __('Paid') }}</option>
            </select>
            <div class="ms-auto flex items-center gap-2">
                <x-filament::button size="sm" color="gray" wire:click="goToToday">{{ __('Today') }}</x-filament::button>
                <x-filament::icon-button icon="heroicon-m-chevron-left" color="gray" wire:click="previousWindow" :label="__('Previous')" />
                @if ($grid !== null)
                    <span class="min-w-40 text-center text-sm font-semibold">
                        {{ $grid->days[0]->locale($locale)->isoFormat('D MMM') }} – {{ $grid->days[count($grid->days) - 1]->locale($locale)->isoFormat('D MMM YYYY') }}
                    </span>
                @endif
                <x-filament::icon-button icon="heroicon-m-chevron-right" color="gray" wire:click="nextWindow" :label="__('Next')" />
            </div>
        </div>
    </div>

    @if ($grid !== null)
        {{-- Komputer: siatka stanowisk × dób z paskami; popover jako warstwa w tym kontenerze. --}}
        <div
            class="group/cal relative mt-3 hidden md:block"
            data-calendar-container
            x-data="{
                lastRow: null,
                lastSide: null,
                busy() { return $wire.selPosition !== null || $wire.selReservation !== null || $wire.selBlock !== null },
                outside(event) {
                    if (! this.busy() || event.target.closest('.fi-modal, .fi-no, .fi-dropdown-panel')) return;
                    $wire.clearSelection();
                },
                navigate(event) {
                    const moves = { ArrowLeft: [0, -1], ArrowRight: [0, 1], ArrowUp: [-1, 0], ArrowDown: [1, 0] };
                    const move = moves[event.key];
                    const current = event.target.closest('[data-nav-row]');
                    if (! move || ! current) return;
                    event.preventDefault();
                    const row = Number(current.dataset.navRow) + move[0];
                    const from = Number(current.dataset.navCol);
                    const column = move[1] > 0 ? from + Number(current.dataset.navSpan) : (move[1] < 0 ? from - 1 : from);
                    const next = [...this.$root.querySelectorAll('[data-nav-row=\'' + row + '\']')]
                        .find((el) => column >= Number(el.dataset.navCol) && column < Number(el.dataset.navCol) + Number(el.dataset.navSpan));
                    next?.focus();
                },
                // Kotwica popovera ze STANU (nie z atrybutu renderowanego przez serwer): klik w pasek przerysowuje
                // tylko popover, więc siatka nie dostaje nowego znacznika.
                anchor(root) {
                    if ($wire.selReservation !== null) return root.querySelector('[data-reservation-bar=\'' + $wire.selReservation + '\']');
                    if ($wire.selBlock !== null) return root.querySelector('[data-block-bar=\'' + $wire.selBlock + '\']');
                    return root.querySelector('[data-selection-overlay]');
                },
                place(popover) {
                    const root = popover.closest('[data-calendar-container]');
                    const anchor = root ? this.anchor(root) : null;
                    if (! anchor) return 'display:none';
                    const box = root.getBoundingClientRect();
                    const at = anchor.getBoundingClientRect();
                    const width = popover.offsetWidth;
                    const height = popover.offsetHeight;
                    // Nad wierszem, gdy mieści się na ekranie, w przeciwnym razie pod nim — nigdy w wierszu
                    // zaznaczenia, żeby dało się kliknąć kolejną dobę (wydłużyć pobyt w obie strony).
                    // Strona wybrana dla wiersza zostaje przy wydłużaniu zaznaczenia w tym wierszu — okienko nie
                    // przeskakuje (przewinięcie po pokazaniu pod wierszem zmienia miejsce nad nim).
                    const row = anchor.dataset.navRow ?? null;
                    const above = row !== null && row === this.lastRow && this.lastSide !== null
                        ? this.lastSide === 'above'
                        : at.top - 8 >= height;
                    this.lastRow = row;
                    this.lastSide = above ? 'above' : 'below';
                    const top = above ? at.top - box.top - 8 - height : at.bottom - box.top + 8;
                    const left = Math.max(4, Math.min(at.left + at.width / 2 - box.left - width / 2, box.width - width - 4));
                    if (! above) requestAnimationFrame(() => popover.scrollIntoView({ block: 'nearest', behavior: 'smooth' }));
                    return 'left:' + left + 'px;top:' + top + 'px';
                },
            }"
            x-on:keydown.escape.window="busy() && $wire.clearSelection()"
            x-on:click.outside="outside($event)"
            x-on:keydown="navigate($event)"
        >
            <div class="overflow-clip rounded-xl border border-gray-200 bg-white dark:border-white/10 dark:bg-gray-900">
                <table class="w-full table-fixed border-separate border-spacing-0 text-xs" data-reservation-grid>
                    <thead>
                        <tr>
                            <th class="sticky top-0 left-0 z-30 w-40 border-r border-b border-gray-200 bg-gray-50 px-3 py-2 text-left font-semibold text-gray-500 dark:border-white/10 dark:bg-gray-800">{{ __('Position') }}</th>
                            @foreach ($grid->days as $day)
                                <th @class([
                                    'sticky top-0 z-20 border-r border-b border-gray-200 px-1 py-1.5 text-center font-semibold leading-tight dark:border-white/10',
                                    'bg-amber-50 text-amber-800 dark:bg-amber-500/10 dark:text-amber-300' => $grid->isWeekend($day),
                                    'bg-gray-50 text-gray-500 dark:bg-gray-800' => ! $grid->isWeekend($day),
                                    'shadow-[inset_0_-3px_0_var(--color-primary-600)]' => $grid->isToday($day),
                                    'opacity-50' => $day < $grid->today,
                                ])>
                                    @if ($grid->isToday($day))<span class="block text-[9px] uppercase tracking-wider text-primary-600">{{ __('today') }}</span>@endif
                                    {{ $day->locale($locale)->isoFormat('dd') }}
                                    <span class="block text-sm text-gray-900 dark:text-white">{{ $day->locale($locale)->isoFormat('DD.MM') }}</span>
                                </th>
                            @endforeach
                        </tr>
                        {{-- Wiersz „Wejściówki" (085-R3, R16): liczba osób na dzień; klik otwiera listę wejściówek dnia. Widoczny
                             przy włączonej sprzedaży wejściówek albo gdy w oknie są wejściówki sprzedane wcześniej. --}}
                        @if ($dayPasses?->visible())
                            <tr data-day-pass-row>
                                <th class="sticky left-0 z-10 border-r border-b border-gray-200 bg-sky-50 px-3 py-1 text-left text-xs font-semibold text-sky-900 dark:border-white/10 dark:bg-sky-500/10 dark:text-sky-200">{{ __('Day passes') }}</th>
                                @foreach ($grid->days as $day)
                                    @php $passCount = $dayPasses->countOn($day); @endphp
                                    <td class="border-r border-b border-gray-200 bg-sky-50/50 p-0 text-center dark:border-white/10 dark:bg-sky-500/5">
                                        @if ($passCount > 0 && $canListDayPasses)
                                            <button type="button" wire:click="mountAction('dayPasses', { date: '{{ $day->toDateString() }}' })" data-day-pass-count="{{ $day->toDateString() }}" class="w-full py-1 text-xs font-semibold text-sky-800 hover:underline dark:text-sky-200" title="{{ __('Day passes') }}">{{ $passCount }}</button>
                                        @elseif ($passCount > 0)
                                            <span data-day-pass-count="{{ $day->toDateString() }}" class="block py-1 text-xs font-semibold text-sky-800 dark:text-sky-200">{{ $passCount }}</span>
                                        @else
                                            <span class="block py-1 text-xs text-gray-400">0</span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endif
                    </thead>
                    <tbody>
                        @foreach ($grid->rows as $rowIndex => $row)
                            <tr wire:key="row-{{ $row->position->id }}">
                                <th class="sticky left-0 z-10 border-r border-b border-gray-200 bg-white px-3 py-1.5 text-left text-sm font-bold whitespace-nowrap dark:border-white/10 dark:bg-gray-900">
                                    {{ $row->position->name }}
                                    @if ($row->withdrawn)
                                        <span class="block text-[11px] font-normal text-gray-500">{{ __('withdrawn from sale') }}</span>
                                    @endif
                                </th>
                                @php
                                    $lastIndex = count($row->cells) - 1;
                                    $rowSelection = $selection !== null && $selection['position']->id === $row->position->id;
                                    // Zaznaczony dzień z zajętą dobą (tylko dniówka) nie rośnie w połówki — klik obok zaczyna od nowa (085).
                                    $selFromIndex = $rowSelection && ! ($selection['day'] && $selection['max_nights'] === 0)
                                        ? collect($row->cells)->search(fn ($c) => $c->day->toDateString() === $selection['from'])
                                        : false;
                                    $selDepartureIndex = $selFromIndex === false ? null : $selFromIndex + $selection['nights'];
                                @endphp
                                @foreach ($row->cells as $index => $cell)
                                    @php
                                        $dayString = $cell->day->toDateString();
                                        $inSelection = $rowSelection && $dayString >= $selection['from'] && $dayString <= $selection['to'];
                                        $offer = ($cell->past || $cell->occupied) ? null : $cell->offer;
                                        $clickable = $cell->isClickable();
                                        // Pierwszy klik: wolna doba albo — w trybie dnia — sam wolny dzień (dniówka, 085).
                                        $startable = $cell->isSelectable() || ($dayMode && $cell->isDaySelectable());
                                        // Kształt, jaki zaznaczenie przyjmie po tym kliku (te same przypadki co `selectCell()`), pokazany od razu
                                        // na czas żądania — bez przeskoku z pełnego pola na skos. Serwer i tak rozstrzyga (np. zajęta doba po drodze).
                                        // Tryb dnia (085): pierwszy klik — cały dzień (prostokąt); zaznaczony dzień nie wydłuża się o dobę.
                                        $pending = null;
                                        $pendingDay = false;
                                        if ($clickable && $selFromIndex === false && $startable) {
                                            $pending = [$index, $index + 1];
                                            $pendingDay = $dayMode;
                                        } elseif ($clickable && $selFromIndex !== false && $index > $selFromIndex) {
                                            $pending = [$selFromIndex, $index === $selDepartureIndex && ! $selection['day'] ? $index + 1 : $index];
                                        } elseif ($clickable && $selFromIndex !== false && $index < $selFromIndex && $cell->isSelectable()) {
                                            $pending = [$index, $selDepartureIndex];
                                        }
                                        if ($pending !== null) {
                                            $pendingShape = $pendingDay ? $barShape(1, false, false) : $barShape(min($lastIndex, $pending[1]) - $pending[0] + 1, true, $pending[1] <= $lastIndex);
                                            $shift = $index - $pending[0];
                                            $pendingStyle = 'left:calc('.(-100 * $shift).'% - '.$shift.'px);'.$pendingShape['style'];
                                        }
                                    @endphp
                                    <td @class([
                                        'relative border-r border-b border-gray-200 p-0 dark:border-white/10',
                                        'bg-amber-50/60 dark:bg-amber-500/5' => $grid->isWeekend($cell->day) && ! $cell->past,
                                        'bg-gray-50 dark:bg-white/5' => $cell->past,
                                    ])>
                                        {{-- Ślad kliknięcia na czas żądania: Livewire ustawia `data-loading` na klikniętym elemencie, zanim wróci
                                             odpowiedź. Komórka pokazuje wtedy kształt przyszłego zaznaczenia ([data-pending-selection]), a dotychczasowe
                                             zaznaczenie znika (`group-has-[[data-loading]]/cal`); paski rezerwacji i blokad przyciemniają się. --}}
                                        <button
                                            type="button"
                                            @if ($clickable) wire:click="selectCell({{ $row->position->id }}, '{{ $dayString }}')" @else aria-disabled="true" @endif
                                            data-cell="{{ $row->position->id }}-{{ $dayString }}"
                                            data-nav-row="{{ $rowIndex }}" data-nav-col="{{ $index }}" data-nav-span="1"
                                            aria-label="{{ $row->position->name }} {{ $dayString }}"
                                            aria-pressed="{{ $inSelection ? 'true' : 'false' }}"
                                            @class([
                                                'group relative flex h-12 w-full flex-col leading-tight focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary-500',
                                                'items-center justify-center' => ! $cell->morningOccupied,
                                                'items-end justify-end pe-1.5 pb-1' => $cell->morningOccupied,
                                                'cursor-not-allowed' => ! $clickable,
                                                'hover:bg-primary-50 dark:hover:bg-primary-500/10' => $clickable && ! $inSelection,
                                                'data-loading:cursor-progress' => $clickable,
                                            ])
                                        >
                                            @if ($pending !== null)
                                                <span data-pending-selection style="{{ $pendingStyle }}" class="pointer-events-none absolute top-1 bottom-1 hidden bg-primary-500/30 group-data-loading:block" aria-hidden="true"></span>
                                            @endif
                                            @if ($offer !== null && ! $inSelection)
                                                <span class="text-[10.5px] text-gray-400 group-hover:opacity-0 dark:text-gray-500" data-cell-offer>
                                                    @if ($offer->sellable && $offer->totalInCents !== null)
                                                        {{ \App\Services\AmountFormatter::forVisitor($offer->totalInCents, $currency) }}
                                                        <span class="block text-[9.5px]">{{ $nightsLabel((int) $offer->nights) }}</span>
                                                    @elseif ($offer->startEarlierOn !== null)
                                                        {{ __('start :day', ['day' => $offer->startEarlierOn->format('d.m')]) }}
                                                    @endif
                                                </span>
                                            @endif
                                            @if (! $inSelection && ($dayPrice = $dayPrices?->labelOn($row->position, $cell->day, $today)) !== null)
                                                <span class="text-[9.5px] font-semibold text-emerald-700 group-hover:opacity-0 dark:text-emerald-400" data-cell-day-price>{{ $dayPrice }}</span>
                                            @endif
                                            @if ($startable && ! $inSelection)
                                                <span class="pointer-events-none absolute inset-0 grid place-items-center text-lg font-semibold text-primary-600 opacity-0 group-hover:opacity-100" aria-hidden="true">+</span>
                                            @endif
                                        </button>

                                        {{-- Paski rezerwacji: od połowy dnia przyjazdu do połowy dnia wyjazdu, ukośne końce „/".
                                             `wire:island="popover"` — odpowiedź na klik niesie tylko popover; podświetlenie z Alpine ze stanu. --}}
                                        @foreach ($row->barsStartingAt($index) as $bar)
                                            @php
                                                $reservation = $bar->reservation;
                                                $total = $bar->totalInCents();
                                                // Dniówka — prostokąt na całą komórkę, bez ukosów (085).
                                                $shape = $bar->day ? $barShape(1, false, false) : $barShape($bar->span, ! $bar->startsBefore, ! $bar->endsAfter);
                                            @endphp
                                            <button
                                                type="button"
                                                wire:click="selectReservation({{ $reservation->id }})"
                                                wire:island="popover"
                                                wire:key="bar-{{ $reservation->id }}"
                                                data-reservation-bar="{{ $reservation->id }}"
                                                @if ($bar->day) data-day-ticket-bar @endif
                                                x-bind:class="{ 'brightness-90': $wire.selReservation === {{ $reservation->id }} }"
                                                title="{{ $bar->label() }} · {{ $reservation->stayLabel() }}"
                                                style="{{ $shape['style'] }}"
                                                @class([
                                                    'absolute top-1 bottom-1 left-0 flex flex-col justify-center overflow-hidden text-left leading-tight focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500',
                                                    $barClasses[$bar->kind],
                                                    'opacity-35' => $bar->dimmed,
                                                    'data-loading:cursor-progress data-loading:brightness-75',
                                                ])
                                            >
                                                <span class="flex min-w-0 items-center gap-1 overflow-hidden font-semibold" style="{{ $shape['name'] }}">
                                                    @if ($bar->startsBefore)<span class="shrink-0" aria-label="{{ __('started earlier') }}">◀</span>@endif
                                                    {{-- Sprzedaż online (078 R71): koszyk przed nazwiskiem. --}}
                                                    @if ($reservation->isOnlinePurchase())<span class="shrink-0" data-bar-online title="{{ __('Bought online') }}" aria-label="{{ __('Bought online') }}">🛒</span>@endif
                                                    @if ($reservation->needsContact())<span class="shrink-0 rounded bg-white px-1 text-[10px] font-bold text-red-600" aria-label="{{ __('To contact') }}">☎</span>@endif
                                                    @if ($bar->kind === 'pending')<x-filament::icon icon="heroicon-m-clock" class="h-3.5 w-3.5 shrink-0" />@endif
                                                    {{-- Wyjątek od dzisiejszej konfiguracji (044: „zostaw" przy blokadzie/wycofaniu, reguły sprzedaży). --}}
                                                    @if ($exceptionLabels = $bar->exceptionLabels())
                                                        <span class="shrink-0" data-bar-exception title="{{ implode(' · ', $exceptionLabels) }}" aria-label="{{ implode(' · ', $exceptionLabels) }}"><x-filament::icon icon="heroicon-m-exclamation-triangle" class="h-3.5 w-3.5" /></span>
                                                    @endif
                                                    {{-- Rezerwacja posiadacza pozwolenia (064). --}}
                                                    @if ($permitLabel = $bar->permitLabel())
                                                        <span class="shrink-0" data-bar-permit title="{{ __('Permit holder') }}: {{ $permitLabel }}" aria-label="{{ __('Permit holder') }}: {{ $permitLabel }}"><x-filament::icon icon="heroicon-m-identification" class="h-3.5 w-3.5" /></span>
                                                    @endif
                                                    <span class="min-w-0 truncate">{{ $bar->label() }}</span>
                                                </span>
                                                <span class="truncate text-[10.5px] opacity-90" style="{{ $shape['meta'] }}">
                                                    @if ($bar->day){{ __('Day ticket') }} · @endif
                                                    {{ trans_choice(':count person|:count people', $bar->people(), ['count' => $bar->people()]) }}
                                                    · {{ \App\Filament\Resources\ReservationResource::statusLabel($reservation) }}
                                                    @if ($total !== null) · <span data-bar-total>{{ \App\Services\AmountFormatter::forVisitor($total, $currency) }}</span>@endif
                                                    @if ($bar->kind === 'pending' && $reservation->confirm_by)
                                                        · {{ __('expires :date', ['date' => $reservation->local($reservation->confirm_by)?->format('d.m H:i')]) }}
                                                    @endif
                                                </span>
                                            </button>
                                        @endforeach

                                        {{-- Blokada: doby od „od" do „do" — ten sam kształt co rezerwacja (przełom dnia). --}}
                                        @foreach ($row->blocksStartingAt($index) as $blockBar)
                                            @php
                                                $shape = $barShape($blockBar->span, ! $blockBar->startsBefore, ! $blockBar->endsAfter);
                                            @endphp
                                            <button
                                                type="button"
                                                wire:click="selectBlock({{ $blockBar->block->id }})"
                                                wire:island="popover"
                                                wire:key="block-{{ $blockBar->block->id }}-{{ $row->position->id }}-{{ $index }}"
                                                data-block-bar="{{ $blockBar->block->id }}"
                                                x-bind:class="{ 'brightness-90': $wire.selBlock === {{ $blockBar->block->id }} }"
                                                title="{{ $blockBar->label() }}"
                                                style="{{ $shape['style'] }}"
                                                @class([
                                                    'absolute top-1 bottom-1 left-0 flex flex-col justify-center overflow-hidden text-left leading-tight focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500',
                                                    $blockClasses,
                                                    'data-loading:cursor-progress data-loading:brightness-75',
                                                ])
                                            >
                                                @if ($blockBar->nights() > 0)
                                                    <span class="truncate font-semibold" style="{{ $shape['name'] }}">{{ $blockBar->label() }}</span>
                                                    <span class="truncate text-[10.5px] opacity-80" style="{{ $shape['meta'] }}">{{ __('block') }} · {{ $nightsLabel($blockBar->nights()) }}</span>
                                                @endif
                                            </button>
                                        @endforeach

                                        {{-- Blokada zakupu online (R52): numer zamówienia, pobyt i termin — natywny popover, bez żądania
                                             do serwera i bez akcji (operator blokady nie zwalnia, R53). --}}
                                        @foreach ($row->holdsStartingAt($index) as $holdBar)
                                            @php
                                                $shape = $holdBar->day ? $barShape(1, false, false) : $barShape($holdBar->span, ! $holdBar->startsBefore, ! $holdBar->endsAfter);
                                                $holdId = 'order-hold-'.$holdBar->item->id;
                                            @endphp
                                            <button
                                                type="button"
                                                popovertarget="{{ $holdId }}"
                                                wire:key="hold-{{ $holdBar->item->id }}-{{ $index }}"
                                                data-hold-bar="{{ $holdBar->item->id }}"
                                                title="{{ $holdBar->label() }}"
                                                style="{{ $shape['style'] }}"
                                                @class([
                                                    'absolute top-1 bottom-1 left-0 flex flex-col justify-center overflow-hidden text-left leading-tight focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500',
                                                    $holdClasses,
                                                ])
                                            >
                                                <span class="truncate font-semibold" style="{{ $shape['name'] }}">⏱ {{ $holdBar->label() }}</span>
                                                <span class="truncate text-[10.5px] opacity-80" style="{{ $shape['meta'] }}">{{ $holdBar->number() }}</span>
                                            </button>
                                            <div
                                                popover
                                                id="{{ $holdId }}"
                                                wire:key="hold-popover-{{ $holdBar->item->id }}-{{ $index }}"
                                                data-hold-popover
                                                class="w-80 max-w-[calc(100vw-2rem)] rounded-xl border border-gray-200 bg-white p-4 text-left text-sm text-gray-700 shadow-xl dark:border-white/10 dark:bg-gray-900 dark:text-gray-200"
                                            >
                                                <p class="font-semibold text-gray-950 dark:text-white">{{ __('Online purchase in progress') }}</p>
                                                <dl class="mt-2 space-y-1">
                                                    <div class="flex justify-between gap-3"><dt class="text-gray-500">{{ __('Order') }}</dt><dd class="font-mono">{{ $holdBar->number() }}</dd></div>
                                                    <div class="flex justify-between gap-3"><dt class="text-gray-500">{{ __('Stay') }}</dt><dd>{{ $row->position->name }} · {{ $holdBar->stayLabel() }}</dd></div>
                                                    <div class="flex justify-between gap-3">
                                                        <dt class="text-gray-500">{{ __('Held until') }}</dt>
                                                        <dd>
                                                            {{ $holdBar->until()?->format('H:i') }}
                                                            @if ($holdBar->mayExtendTo() !== null)
                                                                <span class="text-xs text-gray-500">({{ __('may extend to :time', ['time' => $holdBar->mayExtendTo()->format('H:i')]) }})</span>
                                                            @endif
                                                        </dd>
                                                    </div>
                                                </dl>
                                                <p class="mt-3 text-xs text-gray-500">{{ __('The term is held for the time of payment. If the angler does not pay, it will be released automatically.') }}</p>
                                            </div>
                                        @endforeach

                                        {{-- Zaznaczenie: od połowy dnia przyjazdu do połowy dnia wyjazdu (kotwica popovera). --}}
                                        @if ($selection !== null && $selection['position']->id === $row->position->id && $dayString === $selection['from'])
                                            @php
                                                $departureIndex = $index + $selection['nights'];
                                                $selShape = $selection['day'] ? $barShape(1, false, false) : $barShape(min($lastIndex, $departureIndex) - $index + 1, true, $departureIndex <= $lastIndex);
                                            @endphp
                                            <span
                                                data-popover-anchor
                                                data-selection-overlay
                                                style="{{ $selShape['style'] }}"
                                                class="pointer-events-none absolute top-1 bottom-1 left-0 bg-primary-500/30 group-has-[[data-loading]]/cal:hidden"
                                                aria-hidden="true"
                                            ></span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Popover — wyspa: klik w pasek (`wire:island="popover"`) przerysowuje tylko ją; `always` — pełny render (klik
                 w dzień, zapis) też ją odświeża. Osobny widok: dane bierze sam ze strony przez $this. --}}
            @island('popover', always: true)
                @php
                    $selection = $this->selection();
                    $selected = $this->selectedReservation();
                    $selectedBlock = $this->selectedBlock();
                    $popoverKey = $selection !== null
                        ? 'sel-'.$selection['position']->id.'-'.$selection['from'].'-'.$selection['to']
                        : ($selected !== null ? 'res-'.$selected->id : ($selectedBlock !== null ? 'blk-'.$selectedBlock->id : null));
                    $locale = app()->getLocale();
                    $fishery = $this->fishery();
                    $timezone = $fishery->timezoneName();
                    $currency = $fishery->currency?->name;
                    $nightsLabel = fn (int $count): string => trans_choice(':count night|:count nights', $count, ['count' => $count]);
                @endphp
                @if ($popoverKey !== null)
                    <div
                        wire:key="popover-{{ $popoverKey }}"
                        x-data="{ style: 'visibility:hidden' }"
                        x-init="$nextTick(() => { style = place($el) })"
                        x-on:resize.window="style = place($el)"
                        x-bind:style="style"
                        class="absolute z-40 w-80 rounded-xl border border-gray-200 bg-white p-4 text-sm shadow-xl dark:border-white/10 dark:bg-gray-900"
                        role="dialog"
                        @if ($selection !== null) data-selection-popover @elseif ($selected !== null) data-reservation-popover @else data-block-popover @endif
                    >
                        <button type="button" wire:click="clearSelection" class="absolute top-2.5 right-3 text-gray-400 hover:text-gray-700" aria-label="{{ __('Close') }}">✕</button>

                        @if ($selection !== null && $selection['day'])
                            {{-- Zaznaczony dzień (085): dniówka na tym stanowisku albo doba od godziny doby tego dnia — gdy jedna doba
                                 nie jest sprzedawalna, najkrótszy sprzedawalny pobyt (R1). Klik w kolejny dzień przechodzi w połówki. --}}
                            @php $dayTicket = $selection['day_ticket']; @endphp
                            <h5 class="me-6 font-semibold">{{ $selection['position']->name }}</h5>
                            <div class="mt-2 rounded-md border border-gray-200 p-2 dark:border-white/10" data-selection-day-ticket>
                                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">{{ __('Day ticket') }}</p>
                                <p class="mt-0.5 text-gray-600 dark:text-gray-300">{{ $dayTicket['stay']?->range($locale) }}</p>
                                @if ($dayTicket['price'] !== null)
                                    <p class="mt-0.5">{{ __('from the offer about') }} <strong data-selection-day-ticket-price>{{ $dayTicket['price'] }}</strong> <span class="text-xs text-gray-500">{{ __('per angler') }}</span></p>
                                @endif
                                @if ($dayTicket['refusal'] !== null)
                                    <p @class([
                                        'mt-1 rounded-md border p-1.5 text-xs',
                                        'border-red-400/60 bg-red-50 text-red-800 dark:bg-red-500/10 dark:text-red-300' => $dayTicket['occupied'],
                                        'border-amber-400/60 bg-amber-50 text-amber-800 dark:bg-amber-500/10 dark:text-amber-300' => ! $dayTicket['occupied'],
                                    ]) data-selection-day-ticket-refusal>{{ $dayTicket['refusal'] }}</p>
                                @endif
                                @unless ($dayTicket['occupied'])
                                    <div class="mt-2">{{ ($this->quickBookAction)(['kind' => 'day_ticket', 'position' => $selection['position']->id, 'date' => $selection['from']]) }}</div>
                                @endunless
                            </div>
                            <div class="mt-2 rounded-md border border-gray-200 p-2 dark:border-white/10" data-selection-day-stay>
                                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">{{ __('Stay') }}</p>
                                <p class="mt-0.5 text-gray-600 dark:text-gray-300">
                                    {{ $selection['stay']?->range($locale) }}
                                    <span class="whitespace-nowrap">· {{ $nightsLabel($selection['stay_nights']) }}</span>
                                </p>
                                {{-- Doba od tego dnia zajęta (np. dniówka nazajutrz) — wolny jest tylko dzień: bez ceny i bez „+ Doba…". --}}
                                @if ($selection['max_nights'] === 0)
                                    <p class="mt-1 rounded-md border border-red-400/60 bg-red-50 p-1.5 text-xs text-red-800 dark:bg-red-500/10 dark:text-red-300" data-selection-day-stay-taken>{{ __('The stay from this day is taken — only the day ticket is free.') }}</p>
                                @else
                                    @if ($selection['price'] !== null)
                                        <p class="mt-0.5">{{ __('from the offer about') }} <strong data-selection-price>{{ $selection['price'] }}</strong></p>
                                    @endif
                                    @if ($selection['refusal'] !== null)
                                        <p class="mt-1 rounded-md border border-amber-400/60 bg-amber-50 p-1.5 text-xs text-amber-800 dark:bg-amber-500/10 dark:text-amber-300"><strong>{{ __('Outside the sale rules') }}:</strong> {{ $selection['refusal'] }}</p>
                                    @endif
                                    <div class="mt-2">{{ ($this->quickBookAction)(['position' => $selection['position']->id, 'date' => $selection['from'], 'nights' => $selection['stay_nights'], 'day' => true]) }}</div>
                                @endif
                            </div>
                            @if ($selection['max_nights'] > 0)
                                <p class="mt-2 rounded-md bg-gray-50 px-2 py-1.5 text-xs text-gray-500 dark:bg-white/5">{{ __('Click the departure day in this row to book a longer stay.') }}</p>
                            @endif
                            <div class="mt-3 flex flex-wrap gap-2">
                                {{ ($this->quickBlockAction)(['position' => $selection['position']->id, 'from' => $selection['from'], 'to' => $selection['to']]) }}
                                <x-filament::button size="sm" color="gray" tag="a" :href="$this->fullFormUrl($selection['position']->id, $selection['from'], 1, 'day_ticket')">{{ __('Full form →') }}</x-filament::button>
                            </div>
                        @elseif ($selection !== null)
                            {{-- Opis pobytu z godzinami doby ma jeden dom — `StayDescription` (zadanie 080, R280), wspólny z portalem. --}}
                            <h5 class="me-6 font-semibold">{{ $selection['position']->name }}</h5>
                            <p class="mt-1 text-gray-600 dark:text-gray-300" data-selection-stay>
                                @if ($selection['stay'] !== null)
                                    {{ $selection['stay']->range($locale) }}
                                    <span class="whitespace-nowrap">· {{ $selection['stay']->nightsLabel() }}</span>
                                @else
                                    {{ \Carbon\CarbonImmutable::parse($selection['from'])->locale($locale)->isoFormat('dd D.MM.YYYY') }} · {{ $nightsLabel($selection['nights']) }}
                                @endif
                            </p>
                            @if ($selection['price'] !== null)
                                <p class="mt-1">{{ __('from the offer about') }} <strong data-selection-price>{{ $selection['price'] }}</strong></p>
                            @endif
                            @if ($selection['refusal'] !== null)
                                <p class="mt-2 rounded-md border border-amber-400/60 bg-amber-50 p-2 text-xs text-amber-800 dark:bg-amber-500/10 dark:text-amber-300"><strong>{{ __('Outside the sale rules') }}:</strong> {{ $selection['refusal'] }}</p>
                            @endif
                            @if ($selection['nights'] === 1)
                                <p class="mt-2 rounded-md bg-gray-50 px-2 py-1.5 text-xs text-gray-500 dark:bg-white/5">{{ __('Click the departure day in this row to extend the stay (max. :nights).', ['nights' => $nightsLabel(max(1, $selection['max_nights']))]) }}</p>
                            @endif
                            <div class="mt-3 flex flex-wrap gap-2">
                                {{ ($this->quickBookAction)(['position' => $selection['position']->id, 'date' => $selection['from'], 'nights' => $selection['nights']]) }}
                                {{ ($this->quickBlockAction)(['position' => $selection['position']->id, 'from' => $selection['from'], 'to' => $selection['to']]) }}
                                <x-filament::button size="sm" color="gray" tag="a" :href="$this->fullFormUrl($selection['position']->id, $selection['from'], $selection['nights'])">{{ __('Full form →') }}</x-filament::button>
                            </div>
                        @elseif ($selected !== null)
                            @php
                                $contact = $selected->angler?->effectiveContact() ?? [];
                                $selectedTotal = $selected->terms?->total_cents;
                            @endphp
                            <h5 class="me-6 font-semibold">{{ $contact['name'] ?? $selected->terms?->contact_snapshot['name'] ?? '' }} <span class="ms-1 rounded-full border border-gray-200 px-2 text-[10.5px] font-semibold text-gray-500">#{{ $selected->id }}</span></h5>
                            <x-filament::badge class="mt-1 inline-flex" :color="\App\Filament\Resources\ReservationResource::statusColor($selected->status)">{{ \App\Filament\Resources\ReservationResource::statusLabel($selected) }}</x-filament::badge>
                            <dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-xs">
                                <dt class="text-gray-500">{{ __('Position') }}</dt><dd>{{ $selected->position?->name }}</dd>
                                <dt class="text-gray-500">{{ __('Term') }}</dt><dd>{{ $selected->stayLabel() }}</dd>
                                <dt class="text-gray-500">{{ __('People') }}</dt><dd>{{ (int) ($selected->terms->anglers ?? 1) + (int) ($selected->terms->companions ?? 0) }}</dd>
                                @if ($selected->angler !== null)
                                    <dt class="text-gray-500">{{ __('Angler data') }}</dt><dd>{{ $selected->angler->accountLabel() }}</dd>
                                @endif
                                <dt class="text-gray-500">{{ __('Amount') }}</dt><dd>{{ $selectedTotal !== null ? \App\Services\AmountFormatter::cents($selectedTotal, $currency) : '—' }} · {{ $selected->payment_status->label() }}</dd>
                                @if ($selected->confirm_by !== null && $selected->status === \App\Enums\ReservationStatus::Pending)
                                    <dt class="text-gray-500">{{ __('Expires') }}</dt><dd>{{ $selected->local($selected->confirm_by)?->format('d.m H:i') }}</dd>
                                @endif
                                @if (filled($contact['phone'] ?? null))
                                    <dt class="text-gray-500">{{ __('Phone') }}</dt><dd>{{ $contact['phone'] }}</dd>
                                @endif
                                @if (blank($contact['email'] ?? null))
                                    <dt class="text-gray-500">{{ __('Contact') }}</dt><dd>{{ __('phone only') }}</dd>
                                @endif
                                @if ($selected->isOnlinePurchase())
                                    {{-- 078 R71, R155: numer zamówienia z pozycji (popover ładuje `orderItem.order` z rekordem). --}}
                                    <dt class="text-gray-500">{{ __('Source') }}</dt><dd data-popover-online>{{ \App\Filament\Resources\ReservationResource::onlineMarker($selected) }}</dd>
                                @endif
                            </dl>
                            @if ($selected->isActive() && $selected->isOnlinePurchase())
                                {{-- 078 R72, R73: zamiast ukrytych „Anuluj" i „Pełna edycja". --}}
                                <p class="mt-2 rounded-md bg-gray-50 px-2 py-1.5 text-xs text-gray-500 dark:bg-white/5" data-popover-online-locked>{{ __('Paid online — it can not be cancelled or moved yet. Only the internal note can be edited.') }}</p>
                            @endif
                            <div class="mt-3 flex flex-wrap gap-2">
                                <x-filament::button size="sm" color="gray" tag="a" :href="\App\Filament\Resources\ReservationResource::getUrl('view', ['record' => $selected])">{{ __('View') }}</x-filament::button>
                                {{ ($this->quickEditReservationAction)(['reservation' => $selected->id]) }}
                                {{ ($this->fullEditReservationAction)(['reservation' => $selected->id]) }}
                                {{ ($this->confirmReservationAction)(['reservation' => $selected->id]) }}
                                {{ ($this->markPaidAction)(['reservation' => $selected->id]) }}
                                {{ ($this->markContactedAction)(['reservation' => $selected->id]) }}
                                {{ ($this->cancelReservationAction)(['reservation' => $selected->id]) }}
                            </div>
                        @elseif ($selectedBlock !== null)
                            <h5 class="me-6 font-semibold">{{ __('Block') }} · {{ $selectedBlock->positions->pluck('name')->join(', ') }}</h5>
                            <p class="mt-1 text-gray-600 dark:text-gray-300">{{ filled($selectedBlock->reason) ? $selectedBlock->reason : __('No reason given') }}</p>
                            <p class="mt-1 text-xs text-gray-500">
                                {{ $selectedBlock->starts_on->format('d.m.Y') }} → {{ $selectedBlock->ends_on?->format('d.m.Y') ?? __('until revoked') }}
                            </p>
                            <div class="mt-3 flex flex-wrap gap-2">
                                @can('update', $selectedBlock)
                                    <x-filament::button size="sm" tag="a" :href="$this->blockEditUrl($selectedBlock)">{{ __('Edit block') }}</x-filament::button>
                                @endcan
                                {{ ($this->deleteBlockAction)(['block' => $selectedBlock->id]) }}
                            </div>
                        @endif
                    </div>
                @endif
            @endisland

            <div class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-600 dark:text-gray-400">
                <span class="flex items-center gap-1"><span class="inline-block h-3 w-5 rounded border border-emerald-600 bg-emerald-100 dark:bg-emerald-500/20"></span>{{ __('Confirmed') }}</span>
                <span class="flex items-center gap-1"><span class="inline-block h-3 w-5 rounded bg-emerald-700"></span>{{ __('Paid') }}</span>
                <span class="flex items-center gap-1"><span class="inline-block h-3 w-5 rounded border border-dashed border-amber-600 bg-amber-200"></span>{{ __('Awaiting confirmation (expires)') }}</span>
                <span class="flex items-center gap-1"><span class="inline-block h-3 w-5 rounded bg-slate-700"></span>{{ __('In progress') }}</span>
                <span class="flex items-center gap-1"><span class="inline-block h-3 w-5 rounded {{ $blockClasses }}"></span>{{ __('Block') }}</span>
                @if ($dayMode)
                    <span class="flex items-center gap-1" data-day-ticket-legend><span class="inline-block h-3 w-3 border border-emerald-600 bg-emerald-100 dark:bg-emerald-500/20"></span>{{ __('Day ticket — the whole cell, no night') }}</span>
                @endif
                @if ($hasHolds)
                    <span class="flex items-center gap-1" data-hold-legend><span class="inline-block h-3 w-5 rounded {{ $holdClasses }}"></span>{{ __('Online purchase in progress') }}</span>
                @endif
                <span class="flex items-center gap-1"><span class="inline-block h-3 w-5 rounded bg-amber-100 dark:bg-amber-500/20"></span>{{ __('Weekend') }}</span>
                <span>{{ __('Grey figures — price of a stay starting that night') }}</span>
                @if ($dayMode)
                    <span data-day-price-legend><b class="font-semibold text-emerald-700 dark:text-emerald-400">{{ __('day') }}</b> {{ __('Price of a day ticket on this day') }}</span>
                @endif
                <span>☎ {{ __('To contact') }}</span>
                <span>🛒 {{ __('Bought online') }}</span>
                <span>◀ {{ __('started earlier') }}</span>
            </div>
        </div>

        {{-- Telefon (§3a, A10): pasek dni + lista dnia; arkusz od dołu w dwóch krokach. Wyspa ze szkieletem: treść
             wczytuje `wire:intersect` (`loadPhoneView`), a na komputerze szkielet jest ukryty, więc wyspa nie wczytuje się
             ani nie liczy. Zmiany spoza wyspy (okno, grupa, zapis) odświeża `refreshPhoneView()`. --}}
        @island('phone', skip: true)
            @placeholder
                <div class="relative mt-3 md:hidden" data-phone-view wire:intersect.once="loadPhoneView">
                    <p class="py-6 text-center text-sm text-gray-500">…</p>
                </div>
            @endplaceholder
            @php
                $grid = $this->getReservationGrid();
                $selected = $this->selectedReservation();
                $locale = app()->getLocale();
                $timezone = $this->fishery()->timezoneName();
                $phoneDay = collect($grid->days)->first(fn ($day) => $day->toDateString() === $this->phoneDay) ?? $grid->days[0];
                $phoneDayString = $phoneDay->toDateString();
                $arrivals = $departures = $onSite = $free = $other = [];

                foreach ($grid->rows as $row) {
                    foreach ($row->bars as $bar) {
                        if ($bar->reservation->ends_at->setTimezone($timezone)->toDateString() === $phoneDayString) {
                            $departures[] = [$row, $bar];
                        }
                    }

                    $phoneBar = $row->barOn($phoneDay);
                    $phoneCell = $row->cellOn($phoneDay);

                    if ($phoneBar !== null) {
                        $phoneBar->reservation->first_night_on->toDateString() === $phoneDayString
                            ? $arrivals[] = [$row, $phoneBar]
                            : $onSite[] = [$row, $phoneBar];
                    } elseif ($phoneCell !== null && $phoneCell->isSelectable() && $row->blockOn($phoneDay) === null && ($nights = $this->reservationCalendar()->freeNightsFrom($row->position, $phoneDay)) > 0) {
                        $free[] = [$row, $nights];
                    } else {
                        $other[] = [$row, $row->blockOn($phoneDay), $row->holdOn($phoneDay)];
                    }
                }
            @endphp
            <div
                class="relative mt-3 md:hidden"
                data-phone-view
                x-data="{
                    sheet: null,
                    async open(position, name, date, max) {
                        this.sheet = { position, name, date, max, nights: 1, quote: null };
                        await this.refresh();
                    },
                    async step(delta) {
                        if (! this.sheet) return;
                        this.sheet.nights = Math.max(1, Math.min(this.sheet.max, this.sheet.nights + delta));
                        await this.refresh();
                    },
                    async refresh() {
                        this.sheet.quote = await $wire.quote(this.sheet.position, this.sheet.date, this.sheet.nights);
                    },
                    next() {
                        const s = this.sheet;
                        this.sheet = null;
                        $wire.mountAction('quickBook', { position: s.position, date: s.date, nights: s.nights });
                    },
                }"
                x-on:keydown.escape.window="sheet = null"
            >
                <div class="grid grid-cols-7 gap-1 pb-2">
                    @foreach (array_slice($grid->days, 0, 7) as $day)
                        <button
                            type="button"
                            wire:click="selectPhoneDay('{{ $day->toDateString() }}')"
                            @class([
                                'rounded-lg border py-1 text-center text-xs font-bold',
                                'border-primary-600 bg-primary-600 text-white' => $day->isSameDay($phoneDay),
                                'border-amber-300 bg-amber-50 dark:bg-amber-500/10' => ! $day->isSameDay($phoneDay) && $grid->isWeekend($day),
                                'border-gray-300 dark:border-white/15' => ! $day->isSameDay($phoneDay) && ! $grid->isWeekend($day),
                            ])
                        >
                            <span class="block text-[9.5px] font-semibold uppercase opacity-80">{{ $day->locale($locale)->isoFormat('dd') }}</span>
                            {{ $day->format('d') }}
                        </button>
                    @endforeach
                </div>

                @php $phonePast = $phoneDay < $grid->today; @endphp
                @foreach ([[__('Arrivals'), $arrivals], [__('Departures'), $departures], [__('On the fishery now'), $onSite]] as [$heading, $items])
                    @if ($items !== [])
                        <div class="mt-2 rounded-md bg-gray-50 px-2 py-1 text-[11.5px] font-semibold text-gray-500 dark:bg-white/5">{{ $heading }}</div>
                        @foreach ($items as [$row, $bar])
                            <button type="button" wire:click="selectReservation({{ $bar->reservation->id }})" class="flex w-full items-center justify-between gap-3 border-t border-gray-200 px-1 py-2.5 text-left text-sm dark:border-white/10" wire:key="phone-{{ $heading }}-{{ $bar->reservation->id }}">
                                <span><strong>{{ $row->position->name }}</strong> · {{ $bar->label() }}</span>
                                <span class="text-xs text-gray-500">{{ \App\Filament\Resources\ReservationResource::statusLabel($bar->reservation) }}</span>
                            </button>
                        @endforeach
                    @endif
                @endforeach

                <div class="mt-2 rounded-md bg-gray-50 px-2 py-1 text-[11.5px] font-semibold text-gray-500 dark:bg-white/5">{{ __('Free positions') }}</div>
                @forelse ($free as [$row, $nights])
                    <button
                        type="button"
                        @if (! $phonePast) x-on:click="open({{ $row->position->id }}, @js($row->position->name), '{{ $phoneDayString }}', {{ $nights }})" @endif
                        class="flex w-full items-center justify-between gap-3 border-t border-gray-200 px-1 py-2.5 text-left text-sm dark:border-white/10"
                        wire:key="phone-free-{{ $row->position->id }}"
                        data-free-until
                    >
                        <strong>{{ $row->position->name }}</strong>
                        <span class="text-xs text-gray-500">{{ __('free until :date', ['date' => $phoneDay->addDays($nights)->format('d.m')]) }} · {{ trans_choice('max. :count night|max. :count nights', $nights, ['count' => $nights]) }}</span>
                    </button>
                @empty
                    <p class="border-t border-gray-200 px-1 py-2.5 text-sm text-gray-500 dark:border-white/10">{{ __('No free positions on this day.') }}</p>
                @endforelse

                @foreach ($other as [$row, $blockBar, $holdBar])
                    <div class="flex items-center justify-between gap-3 border-t border-gray-200 px-1 py-2.5 text-sm text-gray-500 dark:border-white/10" wire:key="phone-other-{{ $row->position->id }}">
                        <strong>{{ $row->position->name }}</strong>
                        <span class="text-xs">{{ $blockBar?->label() ?? ($holdBar !== null ? \Illuminate\Support\Str::lcfirst($holdBar->label()) : ($phonePast ? __('past') : __('booked'))) }}</span>
                    </div>
                @endforeach

                {{-- Arkusz — krok 1: liczba dób, przyjazd i wyjazd, cena; „Dalej" otwiera krok 2 (dane wędkarza i zapis). --}}
                <div x-show="sheet" x-cloak x-transition.opacity class="fixed inset-0 z-40 bg-gray-950/50" x-on:click="sheet = null"></div>
                <div x-show="sheet" x-cloak x-transition class="fixed inset-x-0 bottom-0 z-50 rounded-t-2xl border-t border-gray-200 bg-white p-4 shadow-2xl dark:border-white/10 dark:bg-gray-900" role="dialog" data-phone-sheet>
                    <template x-if="sheet">
                        <div>
                            <button type="button" class="absolute top-3 right-4 text-gray-400" x-on:click="sheet = null" aria-label="{{ __('Close') }}">✕</button>
                            <h5 class="me-6 text-base font-semibold" x-text="sheet.name"></h5>
                            <div class="my-3 flex items-center justify-center gap-6">
                                <button type="button" class="h-10 w-10 rounded-full border border-gray-300 text-xl" x-on:click="step(-1)" aria-label="{{ __('Fewer nights') }}">−</button>
                                <strong class="min-w-24 text-center text-xl" x-text="sheet.nights + ' / ' + sheet.max"></strong>
                                <button type="button" class="h-10 w-10 rounded-full border border-gray-300 text-xl" x-on:click="step(1)" aria-label="{{ __('More nights') }}">+</button>
                            </div>
                            <p class="text-center text-xs text-gray-500">{{ __('Nights') }}</p>
                            <template x-if="sheet.quote">
                                <div class="mt-3 text-sm">
                                    <p><span class="text-gray-500">{{ __('Arrival') }}:</span> <span x-text="sheet.quote.arrival"></span> · <span class="text-gray-500">{{ __('Departure') }}:</span> <span x-text="sheet.quote.departure"></span></p>
                                    <p x-show="sheet.quote.price"><span class="text-gray-500">{{ __('Price') }}:</span> <strong x-text="sheet.quote.price"></strong></p>
                                    <p x-show="sheet.quote.refusal" class="mt-2 rounded-md border border-amber-400/60 bg-amber-50 p-2 text-xs text-amber-800"><strong>{{ __('Outside the sale rules') }}:</strong> <span x-text="sheet.quote.refusal"></span></p>
                                </div>
                            </template>
                            <div class="mt-4 flex justify-end">
                                <x-filament::button x-on:click="next()">{{ __('Next →') }}</x-filament::button>
                            </div>
                        </div>
                    </template>
                </div>

                {{-- Zajęte stanowisko → arkusz z akcjami rezerwacji. --}}
                @if ($selected !== null)
                    <div class="fixed inset-x-0 bottom-0 z-30 rounded-t-2xl border-t border-gray-200 bg-white p-4 text-sm shadow-2xl dark:border-white/10 dark:bg-gray-900" data-phone-reservation-sheet>
                        <button type="button" wire:click="clearSelection" class="absolute top-3 right-4 text-gray-400" aria-label="{{ __('Close') }}">✕</button>
                        <h5 class="me-6 font-semibold">{{ $selected->angler?->effectiveContact()['name'] }} · #{{ $selected->id }}</h5>
                        <p class="mt-1 text-xs text-gray-500">{{ $selected->position?->name }} · {{ $selected->stayLabel() }}</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <x-filament::button size="sm" color="gray" tag="a" :href="\App\Filament\Resources\ReservationResource::getUrl('view', ['record' => $selected])">{{ __('View') }}</x-filament::button>
                            {{ ($this->quickEditReservationAction)(['reservation' => $selected->id]) }}
                            {{ ($this->confirmReservationAction)(['reservation' => $selected->id]) }}
                            {{ ($this->markPaidAction)(['reservation' => $selected->id]) }}
                            {{ ($this->cancelReservationAction)(['reservation' => $selected->id]) }}
                        </div>
                    </div>
                @endif
            </div>
        @endisland
    @endif
@endif
