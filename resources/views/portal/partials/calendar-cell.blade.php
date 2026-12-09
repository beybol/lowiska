{{--
    Komórka kalendarza (§3.1). Kolory zarezerwowane: turkus — pakiet i „zacznij wcześniej";
    brzoskwinia — niedostępność z powodu od łowiska. Komórka pokazuje cenę i długość najkrótszego pobytu;
    rozbicie ceny i „Rezerwuj" są wyłącznie w panelu zaznaczenia (zadanie 080, R284) — komórka nie ma dymka.
    Doba miniona jest przygaszona: nie da się od niej zacząć pobytu (R282).
--}}
@if ($cell['state'] === 'sellable')
    <span class="block rounded-sm px-1 py-1 {{ ($cell['past'] ?? false) ? 'opacity-50' : '' }}">
        <span class="block font-semibold whitespace-nowrap text-b600">{{ $cell['price'] }}</span>
        <span class="block text-[11px] whitespace-nowrap text-muted">{{ $cell['nights'] }}@if ($cell['surcharge']) · {{ __('with surcharge') }}@endif</span>
    </span>
@elseif ($cell['state'] === 'occupied')
    {{-- „Zajęte" (046): neutralny szary, BEZ kreskowania — kreskowanie znaczy „powód od łowiska". --}}
    <span class="block rounded-sm bg-line2 px-1 py-1.5 text-[11px] font-semibold whitespace-nowrap text-muted" title="{{ $cell['title'] }}" data-occupied>{{ $cell['text'] }}</span>
@elseif ($cell['state'] === 'bundle')
    <span class="block rounded-sm bg-b50 px-1 py-1.5 text-[11px] font-semibold whitespace-nowrap text-b700 {{ ($cell['past'] ?? false) ? 'opacity-50' : '' }}" title="{{ $cell['title'] }}">{{ $cell['text'] }}</span>
@elseif ($cell['state'] !== 'day_taken' || ($cell['day_price'] ?? null) === null)
    <span class="block rounded-sm px-1 py-1.5 text-[11px] whitespace-nowrap {{ ($cell['from_fishery'] ?? false) ? 'bg-[repeating-linear-gradient(-45deg,var(--color-a100),var(--color-a100)_3px,var(--color-a200)_3px,var(--color-a200)_6px)] font-semibold text-a700' : 'text-faint' }}" title="{{ $cell['title'] }}">{{ $cell['text'] }}</span>
@endif
{{-- Cena dniówki w dniu, który ją sprzedaje (zadanie 086, R12) — obok ceny doby; doba zajęta dniówką to luka bez ceny (R11). --}}
@if (($cell['day_price'] ?? null) !== null)
    <span class="block text-[10.5px] font-semibold whitespace-nowrap text-ok" data-day-price>{{ $cell['day_price'] }}</span>
@endif
