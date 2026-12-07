{{--
    Podgląd mapy Google dla łowiska — ze współrzędnych, a bez nich z adresu wystarczającego do dojazdu.

    ⚠️ Zadanie 012: ten widok NIE czyta wartości z DOM-u i NIE ma własnego stanu.
    Zapytanie mapy liczy się serwerowo w `FisheryResource::mapPreviewData()` (`ViewField::viewData()`),
    a pola adresu i współrzędnych są `live()`, więc mapa pojawia się sama, gdy jest co pokazać.

    Nie dokładaj tu przełącznika „pokaż/ukryj" w Alpine: każda aktualizacja pola
    `live()` przerenderowuje ten fragment, więc lokalny stan Alpine (`x-data`)
    resetuje się do wartości początkowej i mapa znika tuż po pokazaniu.
    Poprzednie wersje przewróciły się kolejno na `DOMContentLoaded` (nie pada po
    nawigacji Livewire) i właśnie na tym resecie stanu.
--}}
@php
    $encodedQuery = $query !== null ? urlencode($query) : null;
    $apiKey = config('services.google_maps.api_key');
    $embedUrl = $apiKey && $encodedQuery
        ? 'https://www.google.com/maps/embed/v1/place?key='.$apiKey.'&q='.$encodedQuery
        : null;
    $externalUrl = $encodedQuery
        ? 'https://www.google.com/maps/search/?api=1&query='.$encodedQuery
        : null;
@endphp

<div class="fi-section rounded-xl bg-white shadow-xs ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" data-map-preview>
    <div class="p-4">
        <p class="text-sm text-gray-500 dark:text-gray-400">
            @if ($query === null)
                {{ __('Enter the coordinates, or the street or building number, to see the map.') }}
            @elseif ($usesCoordinates)
                {{ __('Coordinates') }}: {{ $query }}@if (filled($address)) · {{ $address }}@endif
            @else
                {{ $address }}
            @endif
        </p>
    </div>

    @if ($embedUrl)
        <div class="border-t border-gray-200 dark:border-white/10">
            <iframe
                src="{{ $embedUrl }}"
                width="100%"
                height="350"
                allowfullscreen
                loading="lazy"
                referrerpolicy="no-referrer-when-downgrade"
                class="block border-0"
            ></iframe>
        </div>
    @elseif ($query !== null)
        <div class="border-t border-gray-200 p-4 text-center dark:border-white/10">
            <p class="text-sm text-gray-500 dark:text-gray-400">
                {{ __('Map preview not available') }}
            </p>
        </div>
    @endif

    @if ($externalUrl)
        <div class="flex justify-center border-t border-gray-200 p-3 dark:border-white/10">
            <x-filament::link
                :href="$externalUrl"
                target="_blank"
                icon="heroicon-m-arrow-top-right-on-square"
            >
                {{ __('View map in new tab') }}
            </x-filament::link>
        </div>
    @endif
</div>
