{{--
    Konfigurator rezerwacji — komponent Livewire `App\Livewire\Portal\StayPurchase` (zadanie 080, ADR-038; ekran z 076,
    makieta 073 §2). Termin zmienia się datami „Przyjazd" / „Wyjazd" albo kliknięciem w wierszu kalendarza stanowiska
    (ten sam widok częściowy i ta sama reguła co karta stanowiska w kalendarzu strony łowiska, R286); cena przelicza
    się po każdej zmianie.

    ⚠️ Widok niczego nie liczy i nie rozstrzyga: wszystko niesie `StayConfiguration` (`StayConfigurator`), wiersz —
    `StayPurchaseCalendar`, opis pobytu — `StayDescription`. Zamówienie tworzy dopiero POST „Dalej", który liczy
    wszystko od nowa (R229).

    ⚠️ Bez skryptu to nadal formularz GET (R292): pola mają `name`, a „Przelicz cenę" stoi w `<noscript>`. Dzień
    wyjazdu (`do` / `to`) jest wyłącznie polem wejściowym — kontroler przelicza go na liczbę dób i wraca do adresu
    kanonicznego (R279). Pole „Wyjazd" ma `min`, nie ma `max` — za długi pobyt to odmowa z warstwy oferty (R291).

    Dane: `$fishery`, `$configuration`, `$calendar`, `$user`, `$departureShortened`.
--}}
@use('App\Services\PortalRoutes')
@use('App\Services\AmountFormatter')
@use('App\Services\StayDescription')
@use('App\Services\Orders\StayConfigurator')
@use('App\Services\Orders\StayPurchaseState')
@use('App\Http\Controllers\Portal\StayPurchaseController')
@php
    $locale = app()->getLocale();
    $routeName = PortalRoutes::stayPurchaseRouteName($locale);
    $state = $configuration->state;
    $position = $configuration->position;
    $params = array_map(fn (array $names): string => $names[$locale], PortalRoutes::STAY_PURCHASE_PARAMS);
    $currency = $fishery->currency?->name;
    $money = fn (int $cents): string => AmountFormatter::forVisitor($cents, $currency);
    $query = $state->toQuery($locale);
    $signInUrl = route($routeName.'.sign-in', ['fishery' => $fishery->slug, ...$query]);
    $registerUrl = route($routeName.'.sign-in', ['fishery' => $fishery->slug, ...$query, 'register' => 1]);
    $changeDatesUrl = $calendar->changeDatesUrl();
    $row = $calendar->row();
    $stay = StayDescription::forNights($fishery, $configuration->first, $state->nights);
    $departureDay = $configuration->lastDay()->toDateString();
    $today = now($fishery->timezoneName())->toDateString();
    $price = $configuration->price();
    $usedPermit = $configuration->usedPermit();
    $refusal = $configuration->refusal();
    $dropped = StayPurchaseController::droppedNotice($configuration);
    $maxAnglers = $position->max_anglers ?? $position->max_people ?? StayPurchaseState::MAX_PEOPLE;
    $maxCompanions = $position->max_people === null ? StayPurchaseState::MAX_PEOPLE : max(0, (int) $position->max_people - $state->anglers);
    // Pola „Dalej" — ROZPOZNANY stan pod kluczami technicznymi (wspólna część `order-next`).
    $orderFields = array_filter(['position' => $state->position, 'from' => $state->from, 'nights' => $state->nights, 'anglers' => $state->anglers, 'companions' => $state->companions, 'permit' => $state->permit], fn ($value) => $value !== null);
    foreach ($state->services as $serviceId => $quantity) {
        $orderFields["services[{$serviceId}]"] = $quantity;
    }
    $box = 'rounded-md border border-line bg-white p-5';
    $field = 'w-24 rounded-md border border-line bg-white px-3 py-2';
    $dateField = 'rounded-md border border-line bg-white px-3 py-2';
@endphp
{{-- Linki wiersza kalendarza otwierają się w nowej karcie tak samo jak w kalendarzu strony łowiska (wspólne atrybuty). --}}
<section class="group/cal mx-auto max-w-3xl px-4 py-10 sm:px-6" data-stay-purchase="{{ $position->getKey() }}"
         @include('portal.partials.calendar-link-guard')>
    <p class="text-[11px] font-semibold uppercase tracking-[.14em] text-b600">{{ $fishery->name }}</p>
    <h1 class="mt-1 font-display text-[28px] font-semibold leading-tight tracking-tight">{{ __('Book a position') }} · {{ $position->name }}</h1>
    <p class="mt-2 text-[14.5px] text-ink2" data-stay-dates>
        @if ($stay !== null)
            {{ $stay->line() }}
        @else
            {{ $configuration->first->toDateString() }} – {{ $departureDay }} · {{ trans_choice(':count night|:count nights', $state->nights, ['count' => $state->nights]) }}
        @endif
        · <a href="{{ $changeDatesUrl }}" rel="nofollow" class="font-semibold text-b600 hover:underline" data-stay-change-dates>{{ __('Change the dates') }}</a>
    </p>

    @if (session('order_notice'))
        <p class="mt-5 rounded-md bg-warn-bg px-4 py-3 text-[14px] text-warn" role="alert" data-order-notice>{{ session('order_notice') }}</p>
    @elseif ($dropped !== null)
        <p class="mt-5 rounded-md bg-warn-bg px-4 py-3 text-[14px] text-warn" role="status" data-permit-dropped>{{ $dropped }}</p>
    @endif

    {{-- Wiersz kalendarza tego stanowiska: termin zmienia się w miejscu; obsada, usługi i pozwolenie zostają. --}}
    @if ($row !== null)
        <div class="{{ $box }} mt-6" data-stay-calendar>
            <h2 class="font-semibold text-ink">{{ __('Term') }}</h2>
            <p class="mt-1 text-[13px] text-muted">{{ __('Click another day in this row to change the arrival or the departure.') }}</p>
            <div class="mt-3">
                @include('portal.partials.calendar-week-row', $row)
            </div>
        </div>
    @endif

    {{-- Wybór. Z Livewire każda zmiana przelicza podgląd; bez skryptu to formularz GET z „Przelicz cenę". --}}
    <form method="GET" action="{{ route($routeName, ['fishery' => $fishery->slug]) }}" class="mt-5 flex flex-col gap-5" data-stay-form x-on:submit.prevent>
        <input type="hidden" name="{{ $params['position'] }}" value="{{ $state->position }}">
        {{-- Wartość zapasowa formularza bez skryptu: obowiązuje, gdy „Wyjazd" nie wypada po „Przyjeździe". --}}
        <input type="hidden" name="{{ $params['nights'] }}" value="{{ $state->nights }}">

        <div class="{{ $box }}">
            <h2 class="font-semibold text-ink">{{ __('Stay') }}</h2>
            <div class="mt-3 flex flex-wrap gap-5 text-[14px]">
                <label class="flex flex-col gap-1">
                    <span class="font-semibold">{{ __('Arrival') }}</span>
                    <input type="date" name="{{ $params['from'] }}" value="{{ $state->from }}" min="{{ $today }}" required
                           wire:model.live.debounce.500ms="arrival" class="{{ $dateField }}" data-stay-arrival>
                    @if ($stay !== null)
                        <span class="text-[12.5px] text-muted">{{ __('from :time', ['time' => $stay->arrivalTime()]) }}</span>
                    @endif
                </label>
                <label class="flex flex-col gap-1">
                    <span class="font-semibold">{{ __('Departure') }}</span>
                    <input type="date" name="{{ $params['to'] }}" value="{{ $departureDay }}" min="{{ $configuration->first->addDay()->toDateString() }}" required
                           wire:model.live.debounce.500ms="departure" class="{{ $dateField }}" data-stay-departure>
                    @if ($stay !== null)
                        <span class="text-[12.5px] text-muted">{{ __('until :time', ['time' => $stay->departureTime()]) }}</span>
                    @endif
                </label>
                <div class="flex flex-col gap-1">
                    <span class="font-semibold">{{ __('Nights') }}</span>
                    <span class="py-2 font-semibold text-ink" data-stay-nights>{{ $state->nights }}</span>
                </div>
            </div>
            {{-- Wyjazd dalszy niż najdłuższy pobyt konfiguratora: pole wraca z datą tego pobytu — mówimy dlaczego. --}}
            @if ($departureShortened)
                <p class="mt-3 text-[13px] text-warn" role="status" data-stay-shortened>{{ $configuration::longestStayNotice() }}</p>
            @endif
            <div class="mt-4 flex flex-wrap gap-5 text-[14px]">
                <label class="flex flex-col gap-1">
                    <span class="font-semibold">{{ __('Anglers') }}</span>
                    <input type="number" name="{{ $params['anglers'] }}" value="{{ $state->anglers }}" min="1" max="{{ $maxAnglers }}"
                           wire:model.live.change="anglers" class="{{ $field }}">
                </label>
                <label class="flex flex-col gap-1">
                    <span class="font-semibold">{{ __('Companions') }}</span>
                    <input type="number" name="{{ $params['companions'] }}" value="{{ $state->companions }}" min="0" max="{{ $maxCompanions }}"
                           wire:model.live.change="companions" class="{{ $field }}">
                    <span class="text-[12.5px] text-muted">{{ __('without the right to fish') }}</span>
                </label>
            </div>
            @if ($position->max_anglers !== null || $position->max_people !== null)
                <p class="mt-3 text-[13px] text-muted">
                    {{ __('Position') }}:
                    @if ($position->max_anglers !== null) {{ trans_choice('up to :count angler|up to :count anglers', (int) $position->max_anglers, ['count' => (int) $position->max_anglers]) }} @endif
                    @if ($position->max_people !== null) · {{ trans_choice('up to :count person|up to :count people', (int) $position->max_people, ['count' => (int) $position->max_people]) }} @endif
                </p>
            @endif
        </div>

        @include('portal.order.partials.permit-choice', ['cards' => $configuration->cards, 'selected' => $configuration->selected, 'permitParam' => $params['permit']])

        @if ($configuration->quote->lines !== [])
            <div class="{{ $box }}" data-stay-services>
                <h2 class="font-semibold text-ink">{{ __('Additional services') }}</h2>
                <ul class="mt-3 flex flex-col divide-y divide-line2 text-[14px]">
                    @foreach ($configuration->quote->lines as $line)
                        @continue(! $line->offered)
                        @php
                            $serviceId = (int) $line->service->getKey();
                            $choosable = StayConfigurator::canChoose($line);
                        @endphp
                        <li class="flex flex-wrap items-center justify-between gap-3 py-2.5" data-service="{{ $serviceId }}" wire:key="service-{{ $serviceId }}">
                            <span class="min-w-0">
                                <b class="{{ $choosable ? '' : 'text-muted' }}">{{ $line->service->name }}</b>
                                <span class="block text-[13px] text-muted">{{ $line->service->priceLabelForVisitor($currency) }}</span>
                                @if (! $choosable)
                                    {{-- Usługa widoczna, ale zablokowana (073 R41): z powodem; wybór pozwolenia odblokowuje wymóg. --}}
                                    <span class="block text-[13px] font-semibold text-a700" data-service-blocked>
                                        @forelse ($line->problems as $problem)
                                            {{ $problem->description() }}@if (! $loop->last); @endif
                                        @empty
                                            {{ __('not available on these dates — all units are taken') }}
                                        @endforelse
                                    </span>
                                @endif
                            </span>
                            @if ($line->isRequired && $choosable)
                                <span class="text-[13px] font-semibold text-ink2">{{ __('mandatory') }} · {{ __('included in the price') }}</span>
                            @elseif ($choosable)
                                {{-- Puste pole = 0 egzemplarzy: stan niesie wyłącznie usługi wybrane, więc zero nie ma wpisu. --}}
                                <label class="flex items-center gap-2 text-[13px] text-muted">
                                    <span>{{ __('Quantity') }}</span>
                                    <input type="number" name="{{ $params['services'] }}[{{ $serviceId }}]" value="{{ $state->services[$serviceId] ?? '' }}" placeholder="0" min="0" max="{{ StayConfigurator::maxUnits($line) }}"
                                           wire:model.live.change="services.{{ $serviceId }}" class="w-20 rounded-md border border-line bg-white px-3 py-2 text-ink">
                                </label>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        <noscript>
            <button type="submit" class="rounded-md border border-b600 bg-white px-5 py-2.5 font-semibold text-b700 hover:bg-b50" data-stay-update>{{ __('Update the price') }}</button>
        </noscript>
    </form>

    @if ($refusal !== null)
        <p class="mt-6 rounded-md bg-warn-bg px-4 py-3 text-[14.5px] text-warn" role="alert" data-stay-refusal>{{ $refusal }}</p>
        <a href="{{ $changeDatesUrl }}" rel="nofollow" class="mt-4 inline-block rounded-md border border-line bg-white px-5 py-2.5 font-semibold text-ink">{{ __('Back to the calendar') }}</a>
    @elseif ($price === null)
        <p class="mt-6 rounded-md bg-b50 px-4 py-3 text-[14.5px] text-b700" role="status" data-stay-needs-permit>{{ __('Choose a permit to see the amount to pay.') }}</p>
    @else
        @include('portal.order.partials.price', ['selected' => $configuration->selected, 'totalCents' => $configuration->totalCents(), 'prefix' => 'stay'])

        @include('portal.order.partials.order-next', [
            'storeUrl' => route($routeName.'.store', ['fishery' => $fishery->slug]),
            'hidden' => $orderFields,
            'backUrl' => $changeDatesUrl,
            'holdsPosition' => true,
            'prefix' => 'stay',
        ])
    @endif
</section>
