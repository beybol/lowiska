{{--
    Klik w dzień kalendarza (zadanie 080, R287) — PRAWDZIWY link nad całą komórką: `href` niesie stan po kliknięciu
    (bez skryptu działa przeładowaniem), `wire:click.prevent` woła akcję komponentu prowadzącą do tego samego stanu.
    Wspólny dla siatki strony łowiska, karty stanowiska na telefonie i wiersza kalendarza w konfiguratorze.

    Ślad kliku na czas żądania: Livewire ustawia `data-loading` na klikniętym linku, a ten pokazuje kształt przyszłego
    zaznaczenia (`$link['pending']`, model połówek) — bez przeskoku po odpowiedzi serwera.

    $link:  ['href' => adres, 'action' => wyrażenie akcji, 'label' => opis dla czytnika, 'pending' => kształt|null]
    $index: kolumna komórki (0–6) — kształt przyszłego zaznaczenia jest liczony od kolumny, w której się zaczyna.
--}}
@php
    $pending = $link['pending'] ?? null;

    if ($pending !== null) {
        $pendingShape = \App\Support\CalendarBarShape::css($pending['span'], ! $pending['starts_before'], ! $pending['ends_after']);
        $shift = $index - $pending['column'];
        $pendingStyle = 'left:calc('.(-100 * $shift).'% - '.$shift.'px);'.$pendingShape['style'];
    }
@endphp
<a href="{{ $link['href'] }}" rel="nofollow" data-calendar-link data-calendar-cell wire:click.prevent="{{ $link['action'] }}"
   aria-label="{{ $link['label'] }}"
   class="group absolute inset-0 rounded-sm outline-none hover:bg-b400/10 hover:ring-1 hover:ring-b400 focus-visible:ring-2 focus-visible:ring-b400 data-loading:cursor-progress"
   style="z-index:7">
    @if ($pending !== null)
        <span data-pending-selection style="{{ $pendingStyle }}" class="pointer-events-none absolute top-1 bottom-1 hidden bg-b500/30 group-data-loading:block" aria-hidden="true"></span>
    @endif
</a>
