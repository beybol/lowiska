{{--
    Komórka kalendarza (§3.1). Kolory zarezerwowane: turkus — pakiet i „zacznij wcześniej";
    brzoskwinia — niedostępność z powodu od łowiska. Podpowiedź z rozbiciem (§3.4) otwiera się:
    myszą — wyłącznie na najechanie (⚠️ nie na fokus: kliknięcie zostawiało dymek otwarty do kliknięcia
    gdzie indziej); klawiaturą — na `:focus-visible`; dotykiem — na fokus, ale tylko na urządzeniach
    bez najechania (`hover: none`, tablet), bo tam dotknięcie jest jedyną drogą do rozbicia.
--}}
@if ($cell['state'] === 'sellable')
    @if ($tooltip)
        <div class="group relative rounded-sm px-1 py-1 outline-none hover:bg-b50 hover:ring-1 hover:ring-b400 focus-visible:ring-2 focus-visible:ring-b400" tabindex="0" data-calendar-tip>
            <span class="block font-semibold whitespace-nowrap text-b600">{{ $cell['price'] }}</span>
            <span class="block text-[11px] whitespace-nowrap text-muted">{{ $cell['nights'] }}@if ($cell['surcharge']) · {{ __('with surcharge') }}@endif</span>
            {{-- Dymek niesie przycisk „Rezerwuj" (076): pseudoelementy `before`/`after` zakrywają odstęp między komórką
                 a dymkiem, żeby mysz doszła do przycisku bez zgubienia najechania; klawiatura dochodzi do niego Tabem
                 (`group-has-[a:focus-visible]`). ⚠️ Nadal bez zwykłego `:focus-within` dla myszy. --}}
            <div class="invisible absolute top-full left-1/2 z-40 mt-1 w-64 -translate-x-1/2 rounded-md border border-line bg-white p-3 text-left opacity-0 shadow-3 transition before:absolute before:inset-x-0 before:-top-2 before:h-2 before:content-[''] after:absolute after:inset-x-0 after:-bottom-2 after:h-2 after:content-[''] group-hover:visible group-hover:opacity-100 group-focus-visible:visible group-focus-visible:opacity-100 group-has-[a:focus-visible]:visible group-has-[a:focus-visible]:opacity-100 [@media(hover:none)]:group-focus-within:visible [@media(hover:none)]:group-focus-within:opacity-100" role="tooltip" data-calendar-tip-body>
                @include('portal.partials.calendar-breakdown', ['tip' => $cell['tooltip']])
            </div>
        </div>
    @else
        <span class="block font-semibold whitespace-nowrap text-b600">{{ $cell['price'] }}</span>
        <span class="block text-[11px] whitespace-nowrap text-muted">{{ $cell['nights'] }}@if ($cell['surcharge']) · {{ __('with surcharge') }}@endif</span>
    @endif
@elseif ($cell['state'] === 'occupied')
    {{-- „Zajęte" (046): neutralny szary, BEZ kreskowania — kreskowanie znaczy „powód od łowiska". --}}
    <span class="block rounded-sm bg-line2 px-1 py-1.5 text-[11px] font-semibold whitespace-nowrap text-muted" title="{{ $cell['title'] }}" data-occupied>{{ $cell['text'] }}</span>
@elseif ($cell['state'] === 'bundle')
    <span class="block rounded-sm bg-b50 px-1 py-1.5 text-[11px] font-semibold whitespace-nowrap text-b700" title="{{ $cell['title'] }}">{{ $cell['text'] }}</span>
@else
    <span class="block rounded-sm px-1 py-1.5 text-[11px] whitespace-nowrap {{ $cell['from_fishery'] ? 'bg-[repeating-linear-gradient(-45deg,var(--color-a100),var(--color-a100)_3px,var(--color-a200)_3px,var(--color-a200)_6px)] font-semibold text-a700' : 'text-faint' }}" title="{{ $cell['title'] }}">{{ $cell['text'] }}</span>
@endif
