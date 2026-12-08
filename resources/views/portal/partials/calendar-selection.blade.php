{{--
    Panel zaznaczenia (zadanie 080, R285) — JEDEN widok częściowy: na komputerze dymek przy zaznaczeniu, na telefonie
    pas przyklejony do dołu. Dane: `PortalSelectionPanel` — opis pobytu z godzinami doby (`StayDescription`), rozbicie
    ceny całego zakresu albo odmowa z warstwy oferty; usługi obowiązkowe POD sumą, osobno — nie wchodzą do kwoty.
    „Rezerwuj" prowadzi do konfiguratora z dokładnie tym zakresem — tylko tam, gdzie działa zakup online.
--}}
<div class="flex items-start justify-between gap-3">
    <p class="text-[13px] font-semibold text-ink">{{ __('Pos. :label', ['label' => $panel->position]) }} <span class="font-normal text-muted">· {{ $panel->nights }}</span></p>
    <a href="{{ $clearUrl }}" rel="nofollow" data-calendar-link wire:click.prevent="clearSelection" aria-label="{{ __('Clear the selection') }}"
       class="-mt-1 -mr-1 inline-flex size-7 shrink-0 items-center justify-center rounded-sm text-[15px] text-muted hover:bg-surface hover:text-ink">✕</a>
</div>
@if ($panel->stay !== null)
    <dl class="mt-1 space-y-0.5 text-[12.5px]" data-selection-stay>
        <div class="flex justify-between gap-3"><dt class="text-muted">{{ __('Arrival') }}</dt><dd class="font-semibold whitespace-nowrap">{{ $panel->stay->arrivalLabel() }}</dd></div>
        <div class="flex justify-between gap-3"><dt class="text-muted">{{ __('Departure') }}</dt><dd class="font-semibold whitespace-nowrap">{{ $panel->stay->departureLabel() }}</dd></div>
    </dl>
@endif
@if ($panel->refusal !== null)
    <p class="mt-2 rounded-sm border border-a200 bg-a100 px-2.5 py-1.5 text-[12.5px] font-semibold text-a700" data-selection-refusal>{{ $panel->refusal }}</p>
@else
    <dl class="mt-2 space-y-0.5 border-t border-line pt-2 text-[12.5px]">
        @foreach ($panel->lines as $line)
            <div class="flex justify-between gap-3"><dt class="text-ink2">{{ $line['label'] }}</dt><dd class="whitespace-nowrap">{{ $line['amount'] }}</dd></div>
        @endforeach
        @if ($panel->discount !== null)
            <div class="flex justify-between gap-3 text-ok"><dt>{{ \App\Services\StayPriceExplanation::discountLabel() }}</dt><dd class="whitespace-nowrap">{{ $panel->discount }}</dd></div>
        @endif
        <div class="flex justify-between gap-3 border-t border-line pt-1 font-semibold"><dt>{{ __('Total') }}</dt><dd class="whitespace-nowrap" data-selection-total>{{ $panel->total }}</dd></div>
    </dl>
    @foreach ($panel->services as $service)
        <p class="mt-1 text-[11.5px] font-semibold text-a700">{{ $service }}</p>
    @endforeach
    @if ($panel->services !== [])
        <p class="text-[11px] text-muted">{{ __('Next to the price, not in the total — services join the price with online purchase.') }}</p>
    @endif
    @if ($panel->bookUrl !== null)
        <a href="{{ $panel->bookUrl }}" rel="nofollow" class="mt-2 block rounded-md bg-b600 px-3 py-2 text-center text-[13px] font-semibold text-white hover:bg-b700" data-calendar-book>{{ __('Book') }}</a>
    @endif
@endif
<p class="mt-2 text-[11px] text-muted">{{ __('Click another day in this row to change the arrival or the departure.') }}</p>
