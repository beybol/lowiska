{{--
    Okno zaznaczonego DNIA (zadanie 086) — pierwszy klik w łowisku z dniówkami: „Kup dniówkę" i „Zarezerwuj dobę",
    każde z ceną (`PortalDayPanel`). „Kup dniówkę" niedostępna — wyłączona z powodem (R2); bez pobytu od tego dnia —
    informacja, że wolna jest tylko dniówka. Ten sam widok na komputerze (dymek) i na telefonie (pas u dołu).
--}}
<div class="flex items-start justify-between gap-3">
    <p class="text-[13px] font-semibold text-ink">{{ __('Pos. :label', ['label' => $dayPanel->position]) }}@if ($dayPanel->day !== null) <span class="font-normal text-muted">· {{ $dayPanel->day->range() }}</span>@endif</p>
    <a href="{{ $clearUrl }}" rel="nofollow" data-calendar-link wire:click.prevent="clearSelection" aria-label="{{ __('Clear the selection') }}"
       class="-mt-1 -mr-1 inline-flex size-7 shrink-0 items-center justify-center rounded-sm text-[15px] text-muted hover:bg-surface hover:text-ink">✕</a>
</div>
<div class="mt-2 flex flex-col gap-2" data-day-selection>
    @if ($dayPanel->ticketPrice !== null && $dayPanel->ticketUrl !== null)
        <a href="{{ $dayPanel->ticketUrl }}" rel="nofollow" class="flex items-center justify-between gap-3 rounded-md bg-b600 px-3 py-2 text-[13px] font-semibold text-white hover:bg-b700" data-calendar-buy-day-ticket>
            <span>{{ __('Buy a day ticket') }}</span><span class="whitespace-nowrap">{{ $dayPanel->ticketPrice }}</span>
        </a>
    @else
        <span class="flex flex-col gap-0.5 rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-muted" aria-disabled="true" data-calendar-day-ticket-off>
            <span class="flex items-center justify-between gap-3 font-semibold"><span>{{ __('Buy a day ticket') }}</span>@if ($dayPanel->ticketPrice !== null)<span class="whitespace-nowrap">{{ $dayPanel->ticketPrice }}</span>@endif</span>
            @if ($dayPanel->ticketRefusal !== null)
                <span class="text-[12px] font-semibold text-a700" data-calendar-day-ticket-refusal>{{ $dayPanel->ticketRefusal }}</span>
            @endif
        </span>
    @endif
    @if ($dayPanel->stayPrice !== null)
        @if ($dayPanel->stayUrl !== null)
            <a href="{{ $dayPanel->stayUrl }}" rel="nofollow" class="flex items-center justify-between gap-3 rounded-md border border-b600 bg-white px-3 py-2 text-[13px] font-semibold text-b700 hover:bg-b50" data-calendar-book-stay>
                <span>{{ __('Book a stay') }} · {{ $dayPanel->stayNights }}</span><span class="whitespace-nowrap">{{ $dayPanel->stayPrice }}</span>
            </a>
        @else
            <span class="flex items-center justify-between gap-3 rounded-md border border-line px-3 py-2 text-[13px] text-ink2" data-calendar-stay-price>
                <span>{{ __('Stay') }} · {{ $dayPanel->stayNights }}</span><span class="whitespace-nowrap">{{ $dayPanel->stayPrice }}</span>
            </span>
        @endif
    @else
        <p class="text-[12px] text-muted" data-calendar-stay-taken>{{ __('No stay can start on this day — only the day ticket.') }}</p>
    @endif
</div>
<p class="mt-2 text-[11px] text-muted">{{ __('Click another day in this row to select a stay.') }}</p>
