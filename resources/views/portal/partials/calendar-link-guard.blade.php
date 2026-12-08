{{--
    Atrybuty korzenia komponentu z linkami kalendarza (`a[data-calendar-link]`): kalendarz strony łowiska i konfigurator
    z wierszem kalendarza stanowiska. Klik z klawiszem modyfikującym albo innym przyciskiem myszy (nowa karta, nowe
    okno) omija Livewire — zdarzenie zatrzymuje się tutaj, zanim dotrze do `wire:click.prevent` linku, i przeglądarka
    otwiera jego `href`.

    ⚠️ Jedno miejsce dla obu komponentów: wklejone w drugi widok rozjechałoby się przy pierwszej zmianie warunku.
--}}
x-data
x-on:click.capture="if ($event.target.closest('a[data-calendar-link]') && ($event.metaKey || $event.ctrlKey || $event.shiftKey || $event.button !== 0)) $event.stopPropagation()"
