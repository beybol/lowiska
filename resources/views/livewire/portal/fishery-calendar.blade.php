{{--
    Kalendarz portalu — komponent Livewire `App\Livewire\Portal\FisheryCalendar` (zadanie 080, ADR-038); wygląd wg makiety
    (038). Dane: `PortalCalendar` (werdykty z `SaleCalendar` → warstwa oferty, ADR-015); widok NICZEGO nie liczy.

    ⚠️ Przełączniki i klikalne komórki to PRAWDZIWE linki: `href` niesie stan po kliknięciu (bez skryptu i dla robota
    działają przeładowaniem), a `wire:click.prevent` woła akcję, która prowadzi do tego samego stanu. Wszystkie mają
    `rel="nofollow"` — robot nie mnoży wariantów strony; canonical jest bez parametrów.
    Klik z klawiszem modyfikującym (nowa karta) omija Livewire — atrybuty korzenia z `portal.partials.calendar-link-guard`.

    ⚠️ Model połówek jak w kalendarzu panelu (`rezerwacje.md` §2): kolumna to dzień kalendarzowy, a zajętość
    i zaznaczony pobyt biegną od połowy dnia przyjazdu do połowy dnia wyjazdu (`CalendarBarShape`).

    ⚠️ Weekend (sobota, niedziela) jest wyróżniony WYŁĄCZNIE w nagłówku dni (038, R3) — komórki z cenami
    zostają białe, bo kreskowanie `a100/a200` (pasek blokady łowiska) znaczy „niedostępne — powód od łowiska".
--}}
@php
    // Ta sama instancja wyciągu co w Cenniku — pozycje liczą się raz na stronę (038).
    $rules = $calendar->rules();
    $days = $calendar->days();
    $rows = $calendar->rows();
    $packages = $calendar->packages();
    $groups = $calendar->groupOptions();
    $features = $calendar->featureOptions();
    $selectedIndex = $calendar->selectedDayIndex();
    $selection = $calendar->selection();
    $selected = $selection->current();
    $panel = $selection->panel();
    // Zaznaczony dzień w łowisku z dniówkami (zadanie 086) — okno „Kup dniówkę" / „Zarezerwuj dobę".
    $dayPanel = $selection->dayPanel();
    $shownPanel = $panel ?? $dayPanel;
    // Wejściówki (zadanie 086): przycisk nad kalendarzem i liczba osób na dzień — liczba tylko przy publicznej dostępności.
    $sellsDayPasses = (bool) $calendar->fishery()->day_pass_sale_enabled;
    $dayPasses = $sellsDayPasses && $calendar->showsOccupancy() ? \App\Services\DayPassCounter::between($calendar->fishery(), $days[0], $days[6]) : null;
    $dayMode = $calendar->dayTickets()->enabled();
    $viewedPosition = $selection->positionId();
    $anchorColumn = $selection->anchorColumn();
    $clearUrl = $calendar->url(\App\Services\PortalCalendar::NO_SELECTION);
    $previousWeek = $calendar->previousWeek();
    $nextWeek = $calendar->nextWeek();
    $isWeekend = fn ($day): bool => $day->isoWeekday() >= 6;
    $chip = 'inline-flex shrink-0 items-center gap-1.5 rounded-full border px-3 py-1 text-[12.5px] font-semibold transition';
    $chipOn = 'border-b800 bg-b800 text-white';
    $chipOff = 'border-line bg-white text-ink2 hover:border-b400';
    $navButton = 'inline-flex size-7 items-center justify-center rounded-sm border border-line bg-white text-[14px] font-semibold text-ink2 transition hover:border-b400';
    // Legenda pokazuje tylko to, co jest w widocznym tygodniu (038, U7).
    $cells = collect($rows)->flatMap(fn ($row) => $row['cells'] ?? []);
    $hasBundle = $packages !== [] || $cells->contains(fn ($cell) => $cell['state'] === 'bundle');
    $hasFromFishery = $cells->contains(fn ($cell) => ! in_array($cell['state'], ['sellable', 'bundle'], true) && ($cell['from_fishery'] ?? false));
    $hasOccupied = $cells->contains(fn ($cell) => $cell['state'] === 'occupied');
    // Klik w komórkę: `href` stanu po kliknięciu i akcja komponentu — z jednego wyniku (`PortalCalendarSelection::click()`).
    $cellLink = function (array $row, array $cell) use ($calendar, $selection): ?array {
        $click = $selection->click((int) $row['position']->id, $calendar->parseDay($cell['date']));

        return $click === null ? null : [
            'href' => $calendar->url($click['state']),
            'action' => 'selectCell('.(int) $row['position']->id.", '".$cell['date']."')",
            'pending' => $click['pending'],
            'label' => __('Pos. :label', ['label' => $row['header']['label']]).' · '.$calendar->dayLabel($calendar->parseDay($cell['date'])),
        ];
    };
@endphp
<section id="{{ \App\Services\PortalRoutes::CALENDAR_ANCHOR[app()->getLocale()] }}" data-calendar
         class="group/cal scroll-mt-4 {{ $shownPanel !== null ? 'max-lg:pb-56' : '' }}"
         @include('portal.partials.calendar-link-guard')>
    {{-- Nagłówek: tytuł po lewej; „Łowiących" i nawigacja tygodnia po prawej — na telefonie zawijają się pod tytuł. --}}
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="font-display text-[23px] font-semibold tracking-tight">{{ __('Dates and prices') }}</h2>
            @if ($calendar->showsOccupancy())
                <p class="mt-0.5 text-[13px] font-semibold text-muted">{{ __('Booked nights are marked in the calendar.') }}</p>
            @else
                <p class="mt-0.5 text-[13px] font-semibold text-a700">{{ __('The fishery will confirm free dates by phone.') }}</p>
            @endif
        </div>
        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
            @if ($sellsDayPasses)
                <div class="hidden lg:block">
                    <livewire:portal.day-pass-picker :fishery-id="$calendar->fishery()->getKey()" :anglers="$calendar->anglers()" :key="'day-pass-desktop'" />
                </div>
            @endif
            <div class="flex items-center gap-2">
                <span class="text-[12px] text-muted">{{ __('Anglers') }}</span>
                <span class="inline-flex rounded-sm border border-line bg-white p-0.5" role="group" aria-label="{{ __('Anglers') }}">
                    @foreach ($calendar->anglerOptions() as $option)
                        <a href="{{ $option['url'] }}" rel="nofollow" data-calendar-link wire:click.prevent="setAnglers({{ $option['count'] }})"
                           class="rounded-[5px] px-2.5 py-0.5 text-[12.5px] font-semibold data-loading:opacity-60 {{ $option['active'] ? 'bg-b800 text-white' : 'text-ink2 hover:text-b700' }}"
                           @if ($option['active']) aria-current="true" @endif>{{ $option['count'] }}</a>
                    @endforeach
                </span>
            </div>
            <div class="flex items-center gap-2 text-[13px]">
                @if ($previousWeek !== null)
                    <a href="{{ $calendar->url($calendar->weekState($previousWeek)) }}" rel="nofollow" data-calendar-link wire:click.prevent="showWeek('{{ $previousWeek->toDateString() }}')" class="{{ $navButton }} data-loading:opacity-60" aria-label="{{ __('Previous week') }}">‹</a>
                @else
                    <span class="{{ $navButton }} cursor-default text-faint hover:border-line" aria-hidden="true">‹</span>
                @endif
                <b class="whitespace-nowrap">{{ $days[0]->locale(app()->getLocale())->isoFormat('D MMMM') }} – {{ $days[6]->locale(app()->getLocale())->isoFormat('D MMMM YYYY') }}</b>
                @if ($nextWeek !== null)
                    <a href="{{ $calendar->url($calendar->weekState($nextWeek)) }}" rel="nofollow" data-calendar-link wire:click.prevent="showWeek('{{ $nextWeek->toDateString() }}')" class="{{ $navButton }} data-loading:opacity-60" aria-label="{{ __('Next week') }}">›</a>
                @else
                    <span class="{{ $navButton }} cursor-default text-faint hover:border-line" aria-hidden="true">›</span>
                @endif
            </div>
        </div>
    </div>

    {{-- Wyciąg zasad (§3.2): pełny na desktopie — pozycje z pogrubioną etykietą (038, U8); skrócony na telefonie. --}}
    @if (($entries = $rules->entries()) !== [])
        <p class="mt-3 hidden rounded-sm border border-line bg-surface px-3 py-2 text-[12.5px] text-ink2 lg:block">
            @foreach ($entries as $entry)
                @if (! $loop->first)<span class="mx-1 text-faint">·</span>@endif<span>@if ($entry['label'] !== null)<b class="font-semibold text-ink">{{ $entry['label'] }}</b>@endif{{ $entry['rest'] }}</span>
            @endforeach
        </p>
        <details class="mt-3 rounded-sm border border-line bg-surface px-3 py-2 text-[12px] text-ink2 lg:hidden">
            <summary class="flex cursor-pointer list-none justify-between gap-2 [&::-webkit-details-marker]:hidden">
                <span>{{ $rules->cardLine() }}</span>
                <span class="shrink-0 font-semibold text-b700">{{ __('Rules ›') }}</span>
            </summary>
            <p class="mt-2 border-t border-line pt-2">{{ $rules->line() }}</p>
        </details>
    @endif

    {{-- Przełączniki grup i cech — przewijane poziomo na telefonie. --}}
    @if ($groups !== [] || $features !== [])
        <div class="mt-3 -mx-4 flex gap-1.5 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:overflow-visible sm:px-0">
            @foreach ($groups as $option)
                <a href="{{ $option['url'] }}" rel="nofollow" data-calendar-link
                   wire:click.prevent="{{ $option['key'] === null ? 'resetFilters' : 'toggleGroup('.\Illuminate\Support\Js::from($option['key']).')' }}"
                   class="{{ $chip }} data-loading:opacity-60 {{ $option['active'] ? $chipOn : $chipOff }}"
                   @if ($option['active']) aria-current="true" @endif>{{ $option['label'] }}<span class="opacity-70">{{ $option['count'] }}</span></a>
            @endforeach
            @if ($groups !== [] && $features !== [])
                <span class="mx-1 w-px shrink-0 self-stretch bg-line" aria-hidden="true"></span>
            @endif
            @foreach ($features as $option)
                <a href="{{ $option['url'] }}" rel="nofollow" data-calendar-link
                   wire:click.prevent="toggleFeature({{ \Illuminate\Support\Js::from($option['key']) }})"
                   class="{{ $chip }} data-loading:opacity-60 {{ $option['active'] ? $chipOn : $chipOff }}"
                   @if ($option['active']) aria-pressed="true" @endif>{{ $option['label'] }}<span class="opacity-70">{{ $option['count'] }}</span></a>
            @endforeach
        </div>
    @endif

    @foreach ($calendar->notes() as $note)
        <p class="mt-2 rounded-sm border border-a200 bg-a100 px-3 py-1.5 text-[12.5px] font-semibold text-a700">{{ $note }}</p>
    @endforeach

    @if ($rows === [])
        <p class="mt-3 rounded-md border border-dashed border-faint bg-white px-4 py-5 text-[13.5px] text-muted">{{ __('No position matches the selected filters.') }}</p>
    @else
        {{-- ============ DESKTOP: siatka stanowiska × doby ============ --}}
        {{-- ⚠️ BEZ stałej wysokości i bez własnego przewijania — wysokość wynika z liczby stanowisk,
             a nagłówek dni przykleja się do okna przy przewijaniu strony (kontener z `overflow`
             przyciągnąłby `sticky` do siebie i przycinał podpowiedzi). --}}
        <div class="mt-3 hidden rounded-md border border-line bg-white shadow-1 lg:block" data-calendar-grid>
            <table class="w-full table-fixed border-separate border-spacing-0 text-[12px]">
                <colgroup><col class="w-44"><col span="7"></colgroup>
                <thead>
                    <tr>
                        <th class="sticky top-0 z-30 rounded-tl-md border-r border-b border-line bg-surface px-3 py-2 text-left text-[11px] font-semibold tracking-[.06em] text-muted uppercase">{{ __('Position') }}</th>
                        @foreach ($days as $day)
                            <th class="sticky top-0 z-20 border-b border-l border-line border-l-line2 px-2 py-1.5 text-center whitespace-nowrap {{ $isWeekend($day) ? 'bg-a100 text-a800' : 'bg-surface text-ink' }} {{ $loop->last ? 'rounded-tr-md' : '' }}">
                                <span class="block text-[10.5px] font-semibold tracking-[.06em] uppercase {{ $isWeekend($day) ? 'text-a800' : 'text-faint' }}">{{ $day->locale(app()->getLocale())->isoFormat('dd') }}</span>
                                <span class="block text-[13px] font-bold">{{ $day->format('d.m') }}</span>
                                @if ($dayPasses !== null)
                                    <span class="block text-[10.5px] font-semibold text-b700" data-day-passes="{{ $day->toDateString() }}">{{ __('day passes: :count', ['count' => $dayPasses[$day->toDateString()] ?? 0]) }}</span>
                                @endif
                            </th>
                        @endforeach
                    </tr>
                    @if ($packages !== [])
                        <tr>
                            <th class="sticky top-[46px] z-30 border-r border-b border-line bg-surface px-3 py-1 text-left text-[11px] font-semibold text-b700">{{ __('Bundles') }}</th>
                            @php
                                $i = 0;
                            @endphp
                            @while ($i < 7)
                                @php
                                    $band = collect($packages)->first(fn ($b) => $b['from'] === $i);
                                @endphp
                                @if ($band)
                                    <th colspan="{{ $band['to'] - $band['from'] + 1 }}" class="sticky top-[46px] z-20 border-b border-l border-line border-l-line2 bg-surface px-1 py-1">
                                        <span class="block rounded-sm bg-b100 px-2 py-0.5 text-center text-[11px] font-semibold text-b800">{{ $band['label'] }}</span>
                                    </th>
                                    @php
                                        $i = $band['to'] + 1;
                                    @endphp
                                @else
                                    <th class="sticky top-[46px] z-20 border-b border-l border-line border-l-line2 bg-surface"></th>
                                    @php
                                        $i++;
                                    @endphp
                                @endif
                            @endwhile
                        </tr>
                    @endif
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        @php
                            $positionId = (int) $row['position']->id;
                            $selectionBar = $selection->bar($positionId);
                            $ownsPanel = $shownPanel !== null && $selected->positionId === $positionId;
                        @endphp
                        <tr wire:key="row-{{ $positionId }}">
                            <th scope="row" class="relative border-r border-b border-line border-b-line2 bg-white px-3 py-2 text-left align-top font-normal">
                                @include('portal.partials.calendar-row-header', ['header' => $row['header']])
                                {{-- Zaznaczenie poza widocznym tygodniem: dymek zaczepia się o etykietę wiersza (R285). --}}
                                @if ($ownsPanel && $anchorColumn === null)
                                    <div class="absolute top-full left-2 z-40 mt-1 w-80 rounded-md border border-line bg-white p-3 text-left shadow-3" role="dialog" aria-label="{{ __('Selected stay') }}" data-selection-panel>
                                        @include($dayPanel !== null ? 'portal.partials.calendar-day-selection' : 'portal.partials.calendar-selection', ['panel' => $panel, 'dayPanel' => $dayPanel, 'clearUrl' => $clearUrl])
                                    </div>
                                @endif
                            </th>
                            @if ($row['message'] !== null)
                                <td colspan="7" class="border-b border-line2 bg-a100/60 px-3 py-2 text-[12.5px] font-semibold text-a700">{{ $row['message'] }}</td>
                            @else
                                @foreach ($row['cells'] as $index => $cell)
                                    {{-- Model połówek jak w kalendarzu panelu: zajętość i blokada łowiska to paski od połowy
                                         pierwszego dnia do połowy dnia po ostatniej dobie; dzień z zajętym rankiem ma cenę w prawym rogu. --}}
                                    @php
                                        $underBar = $cell['state'] === 'occupied' || ($cell['state'] === 'refused' && ($cell['from_fishery'] ?? false));
                                        $link = $cellLink($row, $cell);
                                    @endphp
                                    <td class="relative border-b border-l border-line2 p-1 align-middle {{ ($cell['morning_taken'] ?? false) ? 'text-right' : 'text-center' }} {{ $cell['past'] ? 'bg-surface' : '' }}">
                                        @if ($underBar)
                                            <span class="block h-9" aria-hidden="true"></span>
                                        @else
                                            @include('portal.partials.calendar-cell', ['cell' => $cell])
                                        @endif
                                        @foreach ($row['bars'] as $bar)
                                            @if ($bar['column'] === $index)
                                                @php
                                                    $shape = \App\Support\CalendarBarShape::css($bar['span'], ! $bar['starts_before'], ! $bar['ends_after']);
                                                    $blocked = $bar['kind'] === 'blocked';
                                                @endphp
                                                {{-- ⚠️ Prywatność (046): pasek „Zajęte" niesie wyłącznie ten napis — żadnych danych rezerwacji.
                                                     Blokada: kreskowanie „powód od łowiska", krótki powód w pasku, pełny w `title`. --}}
                                                <span @class([
                                                          'absolute top-1 bottom-1 left-0 flex items-center overflow-hidden text-[11px] font-semibold',
                                                          'bg-line2 text-muted' => ! $blocked,
                                                          'bg-[repeating-linear-gradient(-45deg,var(--color-a100),var(--color-a100)_3px,var(--color-a200)_3px,var(--color-a200)_6px)] text-a700' => $blocked,
                                                      ])
                                                      style="z-index:5;{{ $shape['style'] }}"
                                                      title="{{ $blocked ? $bar['title'] : __('Booked') }}"
                                                      @if ($blocked) data-blocked @else data-occupied @endif
                                                      @if ($bar['day'] ?? false) data-day-ticket-bar @endif>
                                                    @if ($bar['span'] > 1)<span class="block min-w-0 truncate" style="{{ $shape['top'] }}">{{ $blocked ? $bar['text'] : __('Booked') }}</span>@endif
                                                </span>
                                            @endif
                                        @endforeach
                                        {{-- Zaznaczony pobyt: od połowy dnia przyjazdu do połowy dnia wyjazdu. Na czas żądania znika,
                                             a kliknięta komórka pokazuje kształt przyszłego zaznaczenia (`data-loading`, jak w panelu). --}}
                                        @if ($selectionBar !== null && $selectionBar['column'] === $index)
                                            @php
                                                $selectionShape = \App\Support\CalendarBarShape::css($selectionBar['span'], ! $selectionBar['starts_before'], ! $selectionBar['ends_after']);
                                            @endphp
                                            <span data-selection-bar style="z-index:6;{{ $selectionShape['style'] }}"
                                                  class="pointer-events-none absolute top-1 bottom-1 left-0 bg-b500/30 group-has-[[data-loading]]/cal:hidden" aria-hidden="true"></span>
                                        @endif
                                        @if ($link !== null)
                                            @include('portal.partials.calendar-cell-link', ['link' => $link, 'index' => $index])
                                        @endif
                                        @if ($ownsPanel && $anchorColumn === $index)
                                            <div class="absolute top-full z-40 mt-1 w-80 rounded-md border border-line bg-white p-3 text-left shadow-3 {{ $index <= 3 ? 'left-0' : 'right-0' }}" role="dialog" aria-label="{{ __('Selected stay') }}" data-selection-panel>
                                                @include($dayPanel !== null ? 'portal.partials.calendar-day-selection' : 'portal.partials.calendar-selection', ['panel' => $panel, 'dayPanel' => $dayPanel, 'clearUrl' => $clearUrl])
                                            </div>
                                        @endif
                                    </td>
                                @endforeach
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- ============ TELEFON: pasek dób, lista stanowisk dla doby, karta z wierszem tygodnia (R286) ============ --}}
        <div class="mt-3 lg:hidden">
            <div class="grid grid-cols-7 gap-1" role="tablist" aria-label="{{ __('Nights') }}">
                @foreach ($days as $index => $day)
                    @php
                        $inBundle = collect($packages)->contains(fn ($b) => $index >= $b['from'] && $index <= $b['to']);
                        $dayClass = match (true) {
                            $index === $selectedIndex => 'border-b700 bg-b700 text-white',
                            $isWeekend($day) => 'border-a200 bg-a100 text-a800',
                            default => 'border-line bg-white text-ink',
                        };
                    @endphp
                    <a href="{{ $calendar->dayUrl($day) }}" rel="nofollow" data-calendar-link wire:click.prevent="showDay('{{ $day->toDateString() }}')" role="tab" aria-selected="{{ $index === $selectedIndex ? 'true' : 'false' }}"
                       class="rounded-sm border px-1 py-1.5 text-center text-[13px] font-bold data-loading:opacity-60 {{ $dayClass }} {{ $inBundle ? 'border-b-4 border-b-b400' : '' }}">
                        <span class="block text-[10.5px] font-semibold uppercase opacity-75">{{ $day->locale(app()->getLocale())->isoFormat('dd') }}</span>{{ $day->format('j') }}
                    </a>
                @endforeach
            </div>
            @foreach ($packages as $band)
                <p class="mt-1 text-[11.5px] font-semibold text-b700">{{ $band['label'] }}</p>
            @endforeach

            {{-- Wejściówki na telefonie (R9): pasek nad listą stanowisk doby — przycisk i liczba osób w wybranej dobie. --}}
            @if ($sellsDayPasses)
                <div class="mt-2 flex items-center justify-between gap-3 rounded-md border border-line bg-surface px-3 py-2" data-day-pass-bar>
                    <livewire:portal.day-pass-picker :fishery-id="$calendar->fishery()->getKey()" :anglers="$calendar->anglers()" :key="'day-pass-phone'" />
                    @if ($dayPasses !== null)
                        <span class="text-[12px] font-semibold text-b700" data-day-passes-phone>{{ __('day passes: :count', ['count' => $dayPasses[$days[$selectedIndex]->toDateString()] ?? 0]) }}</span>
                    @endif
                </div>
            @endif

            <ul class="mt-2 divide-y divide-line2 overflow-hidden rounded-md border border-line bg-white shadow-1">
                {{-- Nagłówek listy (`.mgh` makiety) — dla której doby są ceny. --}}
                <li class="bg-surface px-3 py-1.5 text-[11.5px] font-semibold text-muted">{{ __('Positions') }} · {{ $calendar->dayLabel($days[$selectedIndex]) }}</li>
                @foreach ($rows as $row)
                    @php
                        $positionId = (int) $row['position']->id;
                        $cell = $row['cells'][$selectedIndex] ?? null;
                        $active = $viewedPosition === $positionId;
                        // Dotknięcie stanowiska = pierwszy klik w wybraną dobę; gdy od niej nie da się zacząć — sama karta.
                        $tap = $selection->tap($positionId);
                    @endphp
                    <li wire:key="position-{{ $positionId }}">
                        <{{ $tap === null ? 'div' : 'a' }}
                            @if ($tap !== null) href="{{ $calendar->url($tap) }}" rel="nofollow" data-calendar-link wire:click.prevent="openPosition({{ $positionId }})" @endif
                            class="flex items-start justify-between gap-3 px-3 py-2.5 data-loading:opacity-60 {{ $active ? 'bg-b50' : '' }}">
                            <span class="min-w-0">@include('portal.partials.calendar-row-header', ['header' => $row['header']])</span>
                            <span class="shrink-0 text-right text-[12.5px]">
                                @if ($row['message'] !== null)
                                    <span class="font-semibold text-a700">{{ $row['message'] }}</span>
                                @elseif ($cell !== null)
                                    @include('portal.partials.calendar-cell', ['cell' => $cell])
                                @endif
                            </span>
                        </{{ $tap === null ? 'div' : 'a' }}>
                        @if ($active && $row['cells'] !== [])
                            {{-- Karta stanowiska: wiersz tygodnia w modelu połówek — ten sam widok częściowy co w konfiguratorze. --}}
                            <div class="mx-3 mb-3 rounded-md border border-b200 bg-b50 px-2.5 py-2.5" data-position-card>
                                @include('portal.partials.calendar-week-row', [
                                    'days' => $days,
                                    'cells' => $row['cells'],
                                    'bars' => $row['bars'],
                                    'selectionBar' => $selection->bar($positionId),
                                    'links' => array_map(fn (array $weekCell) => $cellLink($row, $weekCell), $row['cells']),
                                    'previous' => $previousWeek === null ? null : ['href' => $calendar->url($calendar->weekState($previousWeek)), 'action' => "showWeek('".$previousWeek->toDateString()."')"],
                                    'next' => $nextWeek === null ? null : ['href' => $calendar->url($calendar->weekState($nextWeek)), 'action' => "showWeek('".$nextWeek->toDateString()."')"],
                                ])
                                @if ($cell !== null && $cell['state'] === 'bundle' && $selected === null)
                                    <p class="mt-2 text-[12.5px] font-semibold text-b700">{{ $cell['title'] }}</p>
                                @endif
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>

        {{-- Panel zaznaczenia na telefonie — pas przyklejony do dołu (nad pasem „Zadzwoń"); treść ta sama co w dymku. --}}
        @if ($shownPanel !== null)
            <div class="fixed inset-x-0 bottom-0 z-40 max-h-[70vh] overflow-y-auto border-t border-line bg-white px-4 py-3 shadow-3 lg:hidden" role="dialog" aria-label="{{ __('Selected stay') }}" data-selection-panel>
                @include($dayPanel !== null ? 'portal.partials.calendar-day-selection' : 'portal.partials.calendar-selection', ['panel' => $panel, 'dayPanel' => $dayPanel, 'clearUrl' => $clearUrl])
            </div>
        @endif

        {{-- Legenda (U7) — wyłącznie pozycje, które występują w widocznym tygodniu. --}}
        <div class="mt-2.5 flex flex-wrap gap-x-4 gap-y-1 text-[11.5px] text-muted">
            <span><i class="mr-1 inline-block size-3 rounded-sm border border-line bg-white align-[-2px]"></i>{{ __('Price of a stay from this night') }}</span>
            <span><i class="mr-1 inline-block size-3 rounded-sm bg-b500/30 align-[-2px]"></i>{{ $dayMode ? __('Your choice — click a day for a day ticket, then another day for a stay') : __('Your stay — click the arrival day, then the departure day') }}</span>
            @if ($dayMode)
                <span><b class="mr-1 font-semibold text-ok">{{ __('day') }}</b>{{ __('Price of a day ticket on this day') }}</span>
            @endif
            @if ($hasBundle)
                <span><i class="mr-1 inline-block size-3 rounded-sm bg-b50 align-[-2px]"></i>{{ __('Inside a bundle — start earlier') }}</span>
            @endif
            @if ($hasOccupied)
                <span><i class="mr-1 inline-block size-3 rounded-sm bg-line2 align-[-2px]"></i>{{ __('Booked') }}</span>
            @endif
            @if ($hasFromFishery)
                <span><i class="mr-1 inline-block size-3 rounded-sm bg-[repeating-linear-gradient(-45deg,var(--color-a100),var(--color-a100)_3px,var(--color-a200)_3px,var(--color-a200)_6px)] align-[-2px]"></i>{{ __('Unavailable — reason from the fishery') }}</span>
            @endif
        </div>
        {{-- Definicja doby wprost przy siatce — ta sama wartość co pozycja „Doba" wyciągu zasad (`FisheryRulesSummary`). --}}
        @if (($fishingDay = $rules->items(['day'])['day'] ?? null) !== null)
            <p class="mt-1 text-[11.5px] text-muted" data-fishing-day>
                {{ __('A column is a calendar day: a stay runs from the middle of the arrival day to the middle of the departure day.') }}
                <b class="font-semibold text-ink2">{{ $fishingDay }}</b>
            </p>
        @endif
    @endif
</section>
