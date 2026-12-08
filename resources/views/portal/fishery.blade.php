{{--
    Strona łowiska — zadania 032 i 034 (portal-v3 §1, makiety „Łowisko — Mapa i terminy", „Szczegóły",
    „Cennik" i „Dokumenty").

    ⚠️ **Wszystkie zakładki w JEDNYM dokumencie** — ich treść jest w HTML-u i indeksowana
    (027 pkt 9.4). Przełącza je `resources/js/portal.js`; bez skryptu stoją jedna pod drugą.
    ⚠️ Widok NICZEGO nie liczy: dane składa `PortalFisheryPage`, „cenę od" — `PriceFrom`.
    ⚠️ Zdjęcia i mapa — wyłącznie warianty z `FisheryImages` (036, ADR-023), podgląd pełnoekranowy przez
    `[data-gallery]` w `portal.js`. Telefon: nazwa → zakładki → mapa → [kalendarz] → cena i telefon → opis →
    zdjęcia, pasek „Zadzwoń" przyklejony do dołu.
--}}
@extends('portal.layout')

@use('App\Services\PortalRoutes')
@php
    $mapTab = PortalRoutes::fisheryTabAnchor('map');
    $detailsTab = PortalRoutes::fisheryTabAnchor('details');
    $pricingTab = PortalRoutes::fisheryTabAnchor('pricing');
    $documentsTab = PortalRoutes::fisheryTabAnchor('documents');
    $permitsTab = PortalRoutes::fisheryTabAnchor('permits');
    // Zakładka „Pozwolenia" istnieje tylko z ofertą (zadanie 077) — bez zakupu online strona wygląda jak dotąd.
    $tabs = array_filter([
        $mapTab => __('Map and dates'),
        $detailsTab => __('Details'),
        $pricingTab => __('Price list'),
        $permitsTab => $permitOffer !== [] ? __('Permits') : null,
        $documentsTab => __('Documents'),
    ]);
    $pricing = $page->pricing();
    $documents = $page->documents();
    $map = $page->map();
    $description = $page->html($fishery->description);
    $photos = $page->photos();
    $phoneHref = $page->phoneHref();
@endphp

@section('title', $fishery->name)
@section('description', $page->metaDescription())

@section('content')
    <article class="pb-20 lg:pb-0">
        {{-- Zdjęcia NAD nazwą — tylko na szerszym ekranie; na telefonie trafiają na koniec. --}}
        <div class="hidden lg:block">
            @include('portal.partials.fishery-photos', ['photos' => $photos])
        </div>

        <header class="mx-auto max-w-6xl px-4 pt-5 sm:px-6">
            <h1 class="font-display text-[28px] font-semibold leading-tight tracking-tight sm:text-[30px]">{{ $fishery->name }}</h1>
            @if (($subtitle = $page->subtitle()) !== '')
                <p class="mt-1 text-[14px] text-muted">{{ $subtitle }}</p>
            @endif
        </header>

        <div data-tabs class="mx-auto max-w-6xl scroll-mt-4 px-4 sm:px-6">
            <nav class="mt-4 flex gap-6 overflow-x-auto overflow-y-hidden whitespace-nowrap border-b border-line text-[14px] font-semibold" role="tablist" aria-label="{{ $fishery->name }}">
                @foreach ($tabs as $anchor => $label)
                    <a href="#{{ $anchor }}" data-tab-link="{{ $anchor }}" role="tab"
                       class="{{ $loop->first ? 'is-active' : '' }} -mb-px border-b-2 border-transparent pb-2.5 text-muted hover:text-b800 [&.is-active]:border-b700 [&.is-active]:text-b800">{{ $label }}</a>
                @endforeach
            </nav>

            {{-- ============ Mapa i terminy (domyślna) ============ --}}
            {{-- ⚠️ Kolejność w HTML = kolejność na telefonie (mapa → kalendarz → cena i telefon → opis);
                 na desktopie siatka CSS stawia box obok mapy, POD nimi opis na całą szerokość, a pod opisem
                 kalendarz, też na całą szerokość — w jednej kolumnie siedem dób się nie mieściło (przewijanie
                 w poziomie), a opis w wąskiej kolumnie pod boxem zostawiał pustkę pod mapą. --}}
            <section id="{{ $mapTab }}" data-tab-panel="{{ $mapTab }}" role="tabpanel" class="grid gap-7 py-5 lg:grid-cols-[minmax(0,1fr)_260px]">
                <div class="lg:col-start-1 lg:row-start-1">
                    @if ($map !== null)
                        {{-- Kliknięcie otwiera ten sam podgląd pełnoekranowy co galeria (powiększenie na telefonie, 036). --}}
                        <figure data-gallery>
                            <a href="{{ $map['full'] }}" data-pswp-width="{{ $map['width'] }}" data-pswp-height="{{ $map['height'] }}" class="block" aria-label="{{ $map['alt'] }}">
                                <img src="{{ $map['src'] }}" srcset="{{ $map['srcset'] }}" sizes="(min-width: 1024px) 860px, 100vw"
                                     alt="{{ $map['alt'] }}" width="{{ $map['width'] }}" height="{{ $map['height'] }}"
                                     class="h-auto w-full rounded-md border border-line bg-white" decoding="async">
                            </a>
                            <figcaption class="mt-1.5 text-[11.5px] text-muted">{{ __('Map of the positions — position numbers as in the calendar.') }}</figcaption>
                        </figure>
                    @endif

                </div>

                {{-- Kalendarz — płaska siatka stanowisk z warstwy oferty (033, ADR-015); komponent Livewire (080, ADR-038).
                     Dostaje wczytane łowisko i wyciąg zasad strony — ta sama instancja co w Cenniku. --}}
                <div class="min-w-0 lg:col-span-2 lg:row-start-3">
                    <livewire:portal.fishery-calendar :fishery="$fishery" :rules="$page->rules()" />
                </div>

                <aside class="lg:col-start-2 lg:row-start-1">
                    @include('portal.partials.fishery-box')
                </aside>

                {{-- Opis — pod mapą i boxem, na całą szerokość (na telefonie ostatni, po boxie). --}}
                <div class="min-w-0 lg:col-span-2 lg:row-start-2" data-fishery-about>
                    @if ($description !== null)
                        <h2 class="font-display text-[19px] font-semibold">{{ __('About the fishery') }}</h2>
                        <div class="prose-portal mt-2 text-[14px] leading-relaxed text-ink2">{{ $description }}</div>
                    @endif
                    {{-- Przycisk, nie kotwica: przełącza zakładkę bez skoku strony. Bez JS obie treści są
                         widoczne, więc przycisk pojawia się dopiero ze skryptem (`hidden` zdejmuje `portal.js`). --}}
                    <button type="button" data-tab-open="{{ $detailsTab }}" hidden class="mt-3 inline-block cursor-pointer text-left text-[13px] font-semibold text-b700 hover:underline">{{ __('Access, positions, amenities — Details →') }}</button>
                </div>
            </section>

            {{-- ============ Szczegóły ============ --}}
            <section id="{{ $detailsTab }}" data-tab-panel="{{ $detailsTab }}" role="tabpanel" class="grid gap-7 py-5 lg:grid-cols-[minmax(0,1fr)_260px]">
                <div class="space-y-7">
                    @if (($water = $page->waterParameters()) !== [])
                        <div>
                            <h2 class="font-display text-[19px] font-semibold">{{ __('The water') }}</h2>
                            @include('portal.partials.parameters', ['items' => $water])
                            @if (($records = $page->html($fishery->records)) !== null)
                                <div class="mt-3 text-[13.5px] text-ink2"><b>{{ __('Fishery records') }}:</b> {{ $records }}</div>
                            @endif
                        </div>
                    @endif

                    @if (($rules = $page->anglerRules()) !== [] || $page->fishingMethods() !== [])
                        <div>
                            <h2 class="font-display text-[19px] font-semibold">{{ __('Before you come') }}</h2>
                            @if ($rules !== [])
                                @include('portal.partials.parameters', ['items' => $rules])
                            @endif
                            @if (($methods = $page->fishingMethods()) !== [])
                                <p class="mt-2 text-[12.5px] text-muted">{{ __('Fishing methods') }}: {{ implode(', ', $methods) }}</p>
                            @endif
                            <p class="mt-1 text-[12.5px] text-muted">{{ __('Equipment, groundbait and photo rules are in the fishery\'s terms.') }}</p>
                        </div>
                    @endif

                    {{-- „Wymagania dla wędkarzy" (zadanie 072, R21) — tylko, gdy łowisko czegoś wymaga. --}}
                    @if (($requirements = $page->anglerRequirements()) !== [])
                        <div data-angler-requirements>
                            <h2 class="font-display text-[19px] font-semibold">{{ __('Requirements for anglers') }}</h2>
                            <div class="mt-2.5 rounded-lg border border-line bg-white px-4 py-3.5 text-[13.5px]">
                                <p class="text-ink2">{{ __('For online purchases the fishery requires in your account:') }}</p>
                                <ul class="mt-1.5 list-inside list-disc font-semibold">
                                    @foreach ($requirements as $requirement)
                                        <li>{{ $requirement }}</li>
                                    @endforeach
                                </ul>
                                <p class="mt-2 text-[12.5px] text-muted">{{ __('You can add them in your account or during the purchase. The fishery sees them after you link your account with it.') }}</p>
                            </div>
                        </div>
                    @endif

                    {{-- ⚠️ Blok PHP z zamknięciem, nie jednolinijkowy: plik ma też bloki, a Blade łączy wersję jednolinijkową
                         z następnym blokiem i strona przestaje się kompilować (038). W komentarzu nie wolno pisać nazw tych
                         dyrektyw ze znakiem małpy — Blade wyłapuje je przed usunięciem komentarzy. --}}
                    @php
                        $directions = $page->html($fishery->directions);
                        $conveniences = $page->conveniences();
                    @endphp
                    @if ($directions !== null || $conveniences !== [])
                        <div>
                            <h2 class="font-display text-[19px] font-semibold">{{ __('Access and amenities') }}</h2>
                            <div class="mt-2.5 grid gap-4 md:grid-cols-2">
                                @if ($directions !== null)
                                    <div class="rounded-lg border border-line bg-white px-4 py-3.5">
                                        <div class="text-[11px] font-semibold uppercase tracking-[.09em] text-faint">{{ __('Directions') }}</div>
                                        <div class="mt-1.5 text-[13px]">{{ $directions }}</div>
                                    </div>
                                @endif
                                @if ($conveniences !== [])
                                    <div class="rounded-lg border border-line bg-white px-4 py-3.5">
                                        <div class="text-[11px] font-semibold uppercase tracking-[.09em] text-faint">{{ __('Amenities') }}</div>
                                        <div class="mt-2 flex flex-wrap gap-1.5">
                                            @foreach ($conveniences as $convenience)
                                                <span class="rounded-full bg-line2 px-2.5 py-0.5 text-[11.5px] font-semibold text-muted">{{ $convenience }}</span>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endif

                    @if (($positions = $page->positions()) !== [])
                        <div>
                            <h2 class="font-display text-[19px] font-semibold">{{ __('Positions') }}</h2>
                            {{-- Tabela z nagłówkiem (038, R4); kolumna bez żadnej wartości w łowisku się nie pokazuje. --}}
                            @php
                                $positionColumns = array_filter([
                                    'label' => __('Position'),
                                    'groups' => collect($positions)->contains(fn ($p) => $p['groups'] !== '') ? __('Group') : null,
                                    'capacity' => collect($positions)->contains(fn ($p) => $p['capacity'] !== null) ? __('Anglers (capacity)') : null,
                                    'features' => collect($positions)->contains(fn ($p) => $p['features'] !== '') ? __('Features') : null,
                                ]);
                                $positionRows = array_map(fn ($p) => array_values(array_intersect_key([
                                    'label' => __('Pos. :label', ['label' => $p['label']]),
                                    'groups' => $p['groups'],
                                    'capacity' => $p['capacity'] !== null ? __('up to :count', ['count' => $p['capacity']]) : '',
                                    'features' => $p['features'],
                                ], $positionColumns)), $positions);
                            @endphp
                            @include('portal.partials.spec-table', ['columns' => array_values($positionColumns), 'rows' => $positionRows, 'primary' => null])
                            @if (($groups = $page->groups()) !== [])
                                <div class="mt-3 flex flex-col gap-1.5 text-[12.5px]">
                                    @foreach ($groups as $group)
                                        <div class="rounded-sm border border-line bg-surface px-3 py-2">
                                            <b>{{ $group['name'] }}</b> · {{ $group['positions'] }}
                                            @if ($group['description'] !== null)
                                                <div class="prose-portal mt-0.5 text-ink2">{{ $group['description'] }}</div>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endif

                    <div>
                        <h2 class="font-display text-[19px] font-semibold">{{ __('The fishery online') }}</h2>
                        <div class="mt-2.5 flex flex-wrap gap-x-7 gap-y-3 rounded-lg border border-line bg-white px-4 py-3.5 text-[13.5px]">
                            {{-- Kolejność: adres w Fisherya, strona WWW łowiska, Facebook — dwa ostatnie tylko wypełnione. --}}
                            <div>
                                <div class="text-[11px] font-semibold uppercase tracking-[.09em] text-faint">{{ __('Address on Fisherya') }}</div>
                                <a href="{{ url($fishery->slug) }}" class="font-semibold text-b700 hover:underline">{{ $page->shortAddress() }}</a>
                            </div>
                            @if (filled($fishery->website_url))
                                <div>
                                    <div class="text-[11px] font-semibold uppercase tracking-[.09em] text-faint">{{ __('Fishery website') }}</div>
                                    <a href="{{ $fishery->website_url }}" target="_blank" rel="noopener" class="font-semibold text-b700 hover:underline">{{ \App\Services\PortalFisheryPage::displayUrl($fishery->website_url) }} ↗</a>
                                </div>
                            @endif
                            @if (filled($fishery->facebook_url))
                                <div>
                                    <div class="text-[11px] font-semibold uppercase tracking-[.09em] text-faint">Facebook</div>
                                    <a href="{{ $fishery->facebook_url }}" target="_blank" rel="noopener" class="font-semibold text-b700 hover:underline">{{ \App\Services\PortalFisheryPage::displayUrl($fishery->facebook_url) }} ↗</a>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>

                <aside>
                    @include('portal.partials.fishery-box')
                </aside>
            </section>

            {{-- ============ Cennik (034) ============ --}}
            {{-- ⚠️ Widok niczego nie liczy ani nie filtruje: dane układa `PortalPriceList` (przez `PortalFisheryPage`),
                 a „martwe" stawki odrzuca `PricingConfigurationAudit`. Brak pozycji = brak sekcji. --}}
            <section id="{{ $pricingTab }}" data-tab-panel="{{ $pricingTab }}" role="tabpanel" class="grid gap-7 py-5 lg:grid-cols-[minmax(0,1fr)_260px]">
                <div class="space-y-7">
                    @if ($pricing['empty'])
                        <p class="rounded-lg border border-line bg-white px-4 py-3.5 text-[14px] text-ink2">{{ __('Price list in preparation') }}</p>
                    @endif

                    @if ($pricing['reservation_fee'] !== null || $pricing['holder_price'] !== null)
                        {{-- Opłata rezerwacyjna i cena posiadacza pozwolenia (060, R5) — przed cennikiem doby. --}}
                        <div data-reservation-fees>
                            <h2 class="font-display text-[19px] font-semibold">{{ __('Fees') }}</h2>
                            @php
                                $feeRows = array_values(array_filter([
                                    $pricing['reservation_fee'] !== null ? [__('Reservation fee'), $pricing['reservation_fee'], __('paid by everyone who books, regardless of the number of people')] : null,
                                    $pricing['holder_price'] !== null ? [__('Long-term permit holders'), $pricing['holder_price'], __('position fee: rates and surcharges')] : null,
                                ]));
                            @endphp
                            @include('portal.partials.spec-table', ['columns' => [__('Fee'), __('Price'), __('Notes')], 'rows' => $feeRows, 'primary' => 1])
                        </div>
                    @endif

                    @if ($pricing['rates'] !== [])
                        <div>
                            <h2 class="font-display text-[19px] font-semibold">{{ __('Rate per angler') }}</h2>
                            @php
                                $rateRows = array_map(fn ($rate) => [
                                    new \Illuminate\Support\HtmlString(e($rate['period'] ?? __('all year')).($rate['upcoming']
                                        ? ' <span class="ml-1.5 rounded-full bg-line2 px-2 py-0.5 text-[11px] font-semibold text-muted">'.e(__('next period')).'</span>'
                                        : '')),
                                    $rate['amount'],
                                    __('per angler, at every position').($rate['companion'] !== null ? ' · '.__('companion: :price', ['price' => $rate['companion']]) : ''),
                                ], $pricing['rates']);
                            @endphp
                            @include('portal.partials.spec-table', ['columns' => [__('Period'), __('Price'), __('Notes')], 'rows' => $rateRows, 'primary' => 1])
                        </div>
                    @endif

                    @if ($pricing['surcharges'] !== [])
                        <div>
                            <h2 class="font-display text-[19px] font-semibold">{{ __('Surcharges') }}</h2>
                            @php
                                $surchargeRows = array_map(fn ($surcharge) => [
                                    $surcharge['name'],
                                    $surcharge['amount'],
                                    $surcharge['audience'].($surcharge['condition'] !== '' ? ' · '.$surcharge['condition'] : ''),
                                ], $pricing['surcharges']);
                            @endphp
                            @include('portal.partials.spec-table', ['columns' => [__('Surcharge'), __('Amount'), __('When')], 'rows' => $surchargeRows, 'primary' => 1])
                        </div>
                    @endif

                    @if ($pricing['presale'] !== null)
                        <div>
                            <h2 class="font-display text-[19px] font-semibold">{{ __('Presale') }}</h2>
                            <p class="mt-2.5 rounded-lg border border-line bg-white px-4 py-3 text-[13.5px]">{{ $pricing['presale'] }}</p>
                        </div>
                    @endif

                    @if ($pricing['day_rates'] !== null)
                        {{-- Dniówki i wejściówki (083, R4) — po stawkach dób, przed usługami. Widok niczego nie liczy:
                             wiersze, w tym „bezpłatna" i opłatę rezerwacyjną dniówki, układa `PortalPriceList::dayRates()`. --}}
                        <div data-day-rates>
                            <h2 class="font-display text-[19px] font-semibold">{{ __('Day tickets and day passes') }}</h2>
                            <p class="mt-1 text-[12.5px] text-muted">
                                {{ __('Price per person per day.') }}
                                @if ($pricing['day_rates']['hours'] !== null)
                                    {{ __('The day lasts :hours.', ['hours' => $pricing['day_rates']['hours']]) }}
                                @endif
                            </p>
                            @php
                                $dayRows = array_map(fn ($row) => [$row['product'], $row['angler'], $row['companion'], $row['note']], $pricing['day_rates']['rows']);
                            @endphp
                            @include('portal.partials.spec-table', ['columns' => [__('Product'), __('Angler'), __('Companion'), __('Notes')], 'rows' => $dayRows, 'primary' => 1])
                        </div>
                    @endif

                    @if ($pricing['services'] !== [])
                        <div>
                            <h2 class="font-display text-[19px] font-semibold">{{ __('Additional services') }}</h2>
                            @php
                                $serviceRows = array_map(fn ($service) => [
                                    new \Illuminate\Support\HtmlString(e($service['name']).($service['required'] !== null
                                        ? ' <span class="ml-1.5 inline-block rounded-full bg-a100 px-2 py-0.5 text-[11px] font-semibold text-a700">'.e($service['required']).'</span>'
                                        : '')),
                                    $service['price'],
                                    $service['scope'].($service['attributes'] !== [] ? ' · '.__('needs: :features', ['features' => implode(', ', $service['attributes'])]) : ''),
                                ], $pricing['services']);
                            @endphp
                            @include('portal.partials.spec-table', ['columns' => [__('Service'), __('Price'), __('Where and what is needed')], 'rows' => $serviceRows, 'primary' => 1])
                            <p class="mt-2 text-[12px] text-muted">{{ __('Per-night services are charged for every night of the stay, per-stay services once. Fees for each use are settled on site.') }}</p>
                        </div>
                    @endif

                    @if ($permitOffer !== [])
                        {{-- Jedna linia o pozwoleniach (zadanie 077, R140) — ceny rodzajów żyją w zakładce „Pozwolenia". --}}
                        <div class="rounded-lg border border-line bg-white px-4 py-3.5" data-pricing-permits>
                            <b class="text-[13.5px]">{{ __('Long-term permits') }}</b>
                            <p class="text-[12.5px] text-muted">{{ __('The fishery sells long-term permits online — prices and seasons are in the Permits tab.') }}</p>
                            <button type="button" data-tab-open="{{ $permitsTab }}" hidden class="mt-1.5 cursor-pointer text-left text-[13px] font-semibold text-b700 hover:underline">{{ __('See the permits →') }}</button>
                        </div>
                    @endif

                    {{-- Przycisk, nie kotwica (jak w „Mapie i terminach"): bez JS obie treści są widoczne, więc przycisk
                         pojawia się dopiero ze skryptem. Cenę terminu liczy kalendarz — cennik nie ma przykładu wyceny. --}}
                    <div class="rounded-lg border border-line bg-white px-4 py-3.5">
                        <b class="text-[13.5px]">{{ __('How much will a given date cost?') }}</b>
                        <p class="text-[12.5px] text-muted">{{ __('The calendar works out the price of a stay with a breakdown.') }}</p>
                        <button type="button" data-tab-open="{{ $mapTab }}" hidden class="mt-1.5 cursor-pointer text-left text-[13px] font-semibold text-b700 hover:underline">{{ __('Check the price of a date →') }}</button>
                    </div>
                </div>

                <aside>
                    @include('portal.partials.fishery-box')
                </aside>
            </section>

            {{-- ============ Pozwolenia (077) ============ --}}
            {{-- ⚠️ Tylko gdy łowisko ma ofertę w zakupie online (`PermitOffer`); karty i ich stany układa usługa. --}}
            @if ($permitOffer !== [])
                <section id="{{ $permitsTab }}" data-tab-panel="{{ $permitsTab }}" role="tabpanel" class="grid gap-7 py-5 lg:grid-cols-[minmax(0,1fr)_260px]">
                    <div class="space-y-4">
                        <h2 class="font-display text-[19px] font-semibold">{{ __('Long-term permits') }}</h2>
                        @include('portal.partials.fishery-permits')
                    </div>

                    <aside>
                        @include('portal.partials.fishery-box')
                    </aside>
                </section>
            @endif

            {{-- ============ Dokumenty (034) ============ --}}
            {{-- ⚠️ Dla każdego rodzaju WYŁĄCZNIE wersja obowiązująca dziś; rodzaj bez niej nie ma sekcji. Treść jest w HTML-u
                 (zwinięta w <details>), więc indeksuje się i działa bez skryptu. Treść z edytora — przez `html()`. --}}
            <section id="{{ $documentsTab }}" data-tab-panel="{{ $documentsTab }}" role="tabpanel" class="grid gap-7 py-5 lg:grid-cols-[minmax(0,1fr)_260px]">
                <div class="space-y-7">
                    @forelse ($documents as $document)
                        <div>
                            <h2 class="font-display text-[19px] font-semibold">{{ $document['type'] }}</h2>
                            <div class="mt-2.5 rounded-lg border border-line bg-white px-4 py-3.5">
                                @if ($document['content'] !== null)
                                    <details>
                                        <summary class="cursor-pointer list-none">
                                            <span class="flex flex-wrap justify-between gap-x-3">
                                                <b class="text-[14px]">{{ $document['title'] }}</b>
                                                <span class="text-[12.5px] text-muted">{{ __('in force from :date', ['date' => $document['effective_from']]) }}</span>
                                            </span>
                                            <span class="mt-1.5 block text-[13px] font-semibold text-b700">{{ __('Document text') }}</span>
                                        </summary>
                                        <div class="prose-portal mt-2.5 border-t border-line2 pt-2.5 text-[13.5px] leading-relaxed text-ink2">{{ $document['content'] }}</div>
                                    </details>
                                @else
                                    <div class="flex flex-wrap justify-between gap-x-3">
                                        <b class="text-[14px]">{{ $document['title'] }}</b>
                                        <span class="text-[12.5px] text-muted">{{ __('in force from :date', ['date' => $document['effective_from']]) }}</span>
                                    </div>
                                @endif
                            </div>
                        </div>
                    @empty
                        <p class="rounded-lg border border-line bg-white px-4 py-3.5 text-[14px] text-ink2">{{ __('The fishery has not published any documents.') }}</p>
                    @endforelse

                    @if ($documents !== [])
                        <p class="text-[12px] text-muted">{{ __('The content of the documents is the responsibility of the fishery.') }}</p>
                    @endif
                </div>

                <aside>
                    @include('portal.partials.fishery-box')
                </aside>
            </section>
        </div>

        {{-- Zdjęcia na końcu strony — tylko na telefonie (zjadałyby pierwszy ekran). --}}
        <div class="mt-2 lg:hidden">
            @include('portal.partials.fishery-photos-mobile', ['photos' => $photos])
        </div>

        @if ($phoneHref !== null)
            <div class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-white/95 px-4 py-2.5 backdrop-blur lg:hidden">
                <a href="{{ $phoneHref }}" class="flex w-full items-center justify-center gap-2 rounded-sm bg-b800 px-3 py-2.5 text-[14px] font-semibold text-white">
                    {{ __('Call') }} · {{ $fishery->phone }}
                </a>
            </div>
        @endif
    </article>
@endsection
