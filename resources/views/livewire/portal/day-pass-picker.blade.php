{{--
    Okno „Kup wejściówkę" nad kalendarzem portalu — komponent `App\Livewire\Portal\DayPassPicker` (zadanie 086, 086-R2).
    Przycisk to PRAWDZIWY link do strony zakupu wejściówki (bez skryptu działa przeładowaniem), `wire:click.prevent`
    otwiera okno z małym kalendarzem dni w sprzedaży (R4) i dwoma polami osób (R13). Widok niczego nie liczy.

    Dane: `$fishery`, `$days` (`DayPassDays`), `$chosen`, `$price`, `$refusal`, `$buyUrl`.
--}}
@php
    $locale = app()->getLocale();
@endphp
<div class="relative" data-day-pass-picker>
    <a href="{{ $buyUrl ?? '#' }}" rel="nofollow" wire:click.prevent="toggle" aria-expanded="{{ $open ? 'true' : 'false' }}"
       class="inline-flex items-center gap-1.5 rounded-md border border-b600 bg-white px-3 py-1.5 text-[13px] font-semibold text-b700 hover:bg-b50 data-loading:opacity-60" data-day-pass-open>
        {{ __('Buy a day pass') }}
    </a>
    @if ($open)
        <div class="absolute right-0 z-50 mt-2 w-80 max-w-[calc(100vw-2rem)] rounded-md border border-line bg-white p-3 text-left shadow-3" role="dialog" aria-label="{{ __('Buy a day pass') }}" data-day-pass-window>
            <div class="flex items-start justify-between gap-3">
                <p class="text-[13px] font-semibold text-ink">{{ __('Day pass') }}</p>
                <button type="button" wire:click="toggle" aria-label="{{ __('Close') }}" class="-mt-1 -mr-1 inline-flex size-7 items-center justify-center rounded-sm text-[15px] text-muted hover:bg-surface hover:text-ink">✕</button>
            </div>
            <p class="mt-1 text-[12px] text-muted">{{ __('A day pass does not guarantee a place — you fish at a free position.') }}</p>
            <div class="mt-2 grid grid-cols-7 gap-1 text-center text-[12px]">
                @foreach ($days as $day)
                    @php
                        $date = $day['date'];
                        $isChosen = $chosen !== null && $date->isSameDay($chosen);
                    @endphp
                    @if ($day['sellable'])
                        <button type="button" wire:click="pick('{{ $date->toDateString() }}')" data-day-pass-day="{{ $date->toDateString() }}"
                                class="rounded-sm border px-0.5 py-1 font-semibold {{ $isChosen ? 'border-b700 bg-b700 text-white' : 'border-line bg-white text-ink hover:border-b400' }}">
                            <span class="block text-[9.5px] uppercase opacity-75">{{ $date->locale($locale)->isoFormat('dd') }}</span>{{ $date->format('j') }}
                        </button>
                    @else
                        <span class="rounded-sm border border-line2 bg-surface px-0.5 py-1 text-faint" data-day-pass-day-off="{{ $date->toDateString() }}" aria-disabled="true">
                            <span class="block text-[9.5px] uppercase opacity-75">{{ $date->locale($locale)->isoFormat('dd') }}</span>{{ $date->format('j') }}
                        </span>
                    @endif
                @endforeach
            </div>
            <div class="mt-3 flex gap-4 text-[12.5px]">
                <label class="flex flex-col gap-1">
                    <span class="font-semibold">{{ __('Anglers') }}</span>
                    <input type="number" min="1" max="{{ \App\Services\Orders\StayPurchaseState::MAX_PEOPLE }}" wire:model.live.change="anglers" class="w-20 rounded-md border border-line px-2 py-1" data-day-pass-anglers>
                </label>
                <label class="flex flex-col gap-1">
                    <span class="font-semibold">{{ __('Companions') }}</span>
                    <input type="number" min="0" max="{{ \App\Services\Orders\StayPurchaseState::MAX_PEOPLE }}" wire:model.live.change="companions" class="w-20 rounded-md border border-line px-2 py-1" data-day-pass-companions>
                </label>
            </div>
            @if ($chosen === null)
                <p class="mt-3 text-[12.5px] font-semibold text-a700" data-day-pass-none>{{ __('No day in the coming weeks sells day passes.') }}</p>
            @elseif ($refusal !== null)
                <p class="mt-3 rounded-sm border border-a200 bg-a100 px-2.5 py-1.5 text-[12.5px] font-semibold text-a700">{{ $refusal }}</p>
            @else
                <div class="mt-3 flex items-center justify-between gap-3 border-t border-line pt-2 text-[13px]">
                    <span>{{ $chosen->locale($locale)->isoFormat('dd D.MM') }}</span>
                    <b data-day-pass-price>{{ $price }}</b>
                </div>
                @if ($buyUrl !== null)
                    <a href="{{ $buyUrl }}" rel="nofollow" class="mt-2 block rounded-md bg-b600 px-3 py-2 text-center text-[13px] font-semibold text-white hover:bg-b700" data-day-pass-buy>{{ __('Buy a day pass') }}</a>
                @endif
            @endif
        </div>
    @endif
</div>
