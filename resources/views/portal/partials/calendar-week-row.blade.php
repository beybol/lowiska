{{--
    Wiersz tygodnia JEDNEGO stanowiska (zadanie 080, R286) — karta stanowiska na telefonie w kalendarzu strony łowiska
    i wiersz kalendarza w konfiguratorze. Siedem dni w modelu połówek (`rezerwacje.md` §2): paski zajętości i blokad
    oraz zaznaczony pobyt biegną od połowy dnia przyjazdu do połowy dnia wyjazdu. Dzień pokazuje stan, bez ceny —
    wiersz mieści się w szerokości telefonu; cenę zakresu pokazuje panel zaznaczenia albo konfigurator.

    ⚠️ Prywatność (046): pasek „Zajęte" niesie wyłącznie geometrię — żadnych danych rezerwacji.

    $days          lista 7 dni (CarbonImmutable)
    $cells         komórki wiersza z `PortalCalendar::rows()` (`state`, `past`, `title`, `from_fishery`)
    $bars          paski zajętości i blokad wiersza
    $selectionBar  kształt zaznaczenia w tym tygodniu albo `null`
    $links         dla każdego dnia link kliku (`calendar-cell-link`) albo `null`
    $previous, $next  ['href', 'action'] zmiany tygodnia albo `null`
--}}
@php
    $weekNav = 'inline-flex size-7 shrink-0 items-center justify-center rounded-sm border border-line bg-white text-[14px] font-semibold text-ink2';
    $hatched = 'bg-[repeating-linear-gradient(-45deg,var(--color-a100),var(--color-a100)_3px,var(--color-a200)_3px,var(--color-a200)_6px)]';
@endphp
<div data-week-row>
    <div class="flex items-center justify-between gap-2">
        @if ($previous !== null)
            <a href="{{ $previous['href'] }}" rel="nofollow" data-calendar-link wire:click.prevent="{{ $previous['action'] }}" class="{{ $weekNav }} data-loading:opacity-60" aria-label="{{ __('Previous week') }}">‹</a>
        @else
            <span class="{{ $weekNav }} text-faint" aria-hidden="true">‹</span>
        @endif
        <b class="text-[12.5px] whitespace-nowrap">{{ $days[0]->locale(app()->getLocale())->isoFormat('D MMM') }} – {{ $days[6]->locale(app()->getLocale())->isoFormat('D MMM YYYY') }}</b>
        @if ($next !== null)
            <a href="{{ $next['href'] }}" rel="nofollow" data-calendar-link wire:click.prevent="{{ $next['action'] }}" class="{{ $weekNav }} data-loading:opacity-60" aria-label="{{ __('Next week') }}">›</a>
        @else
            <span class="{{ $weekNav }} text-faint" aria-hidden="true">›</span>
        @endif
    </div>
    <div class="mt-2 grid grid-cols-7 gap-px overflow-hidden rounded-sm border border-line bg-line">
        @foreach ($days as $index => $day)
            <div class="px-0.5 py-1 text-center {{ $day->isoWeekday() >= 6 ? 'bg-a100 text-a800' : 'bg-surface text-ink' }}">
                <span class="block text-[10px] font-semibold uppercase opacity-75">{{ $day->locale(app()->getLocale())->isoFormat('dd') }}</span>
                <span class="block text-[12.5px] font-bold">{{ $day->format('j') }}</span>
            </div>
        @endforeach
        @foreach ($cells as $index => $cell)
            @php
                $underBar = $cell['state'] === 'occupied' || ($cell['state'] === 'refused' && ($cell['from_fishery'] ?? false));
                $link = $links[$index] ?? null;
            @endphp
            <div class="relative h-10 {{ ($cell['past'] ?? false) ? 'bg-surface' : ($cell['state'] === 'bundle' ? 'bg-b50' : 'bg-white') }}"
                 @if (! $underBar && ! in_array($cell['state'], ['sellable'], true)) title="{{ $cell['title'] ?? '' }}" @endif>
                @if (! $underBar && $cell['state'] === 'refused')
                    <span class="flex h-full items-center justify-center text-[12px] text-faint" aria-hidden="true">—</span>
                @endif
                @foreach ($bars as $bar)
                    @if ($bar['column'] === $index)
                        @php
                            $shape = \App\Support\CalendarBarShape::css($bar['span'], ! $bar['starts_before'], ! $bar['ends_after']);
                        @endphp
                        <span class="absolute top-1 bottom-1 left-0 {{ $bar['kind'] === 'blocked' ? $hatched : 'bg-line2' }}" style="z-index:5;{{ $shape['style'] }}"
                              title="{{ $bar['kind'] === 'blocked' ? $bar['title'] : __('Booked') }}"
                              @if ($bar['kind'] === 'blocked') data-blocked @else data-occupied @endif
                              @if ($bar['day'] ?? false) data-day-ticket-bar @endif></span>
                    @endif
                @endforeach
                @if ($selectionBar !== null && $selectionBar['column'] === $index)
                    @php
                        $selectionShape = \App\Support\CalendarBarShape::css($selectionBar['span'], ! $selectionBar['starts_before'], ! $selectionBar['ends_after']);
                    @endphp
                    <span data-selection-bar style="z-index:6;{{ $selectionShape['style'] }}"
                          class="pointer-events-none absolute top-1 bottom-1 left-0 bg-b500/40 group-has-[[data-loading]]/cal:hidden" aria-hidden="true"></span>
                @endif
                @if ($link !== null)
                    @include('portal.partials.calendar-cell-link', ['link' => $link, 'index' => $index])
                @endif
            </div>
        @endforeach
    </div>
    <p class="mt-1.5 flex flex-wrap gap-x-3 gap-y-0.5 text-[11px] text-muted">
        <span><i class="mr-1 inline-block size-2.5 rounded-sm bg-b500/40 align-[-1px]"></i>{{ __('your stay') }}</span>
        <span><i class="mr-1 inline-block size-2.5 rounded-sm bg-line2 align-[-1px]"></i>{{ __('Booked') }}</span>
        <span><i class="mr-1 inline-block size-2.5 rounded-sm {{ $hatched }} align-[-1px]"></i>{{ __('unavailable') }}</span>
    </p>
</div>
