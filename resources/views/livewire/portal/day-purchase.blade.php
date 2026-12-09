{{--
    Konfigurator dniówki albo wejściówki — komponent Livewire `App\Livewire\Portal\DayPurchase` (zadanie 086, 086-R5).
    Dzień zmienia się polem daty, skład i pozwolenie — polami formularza; cena przelicza się po każdej zmianie.

    ⚠️ Widok niczego nie liczy i nie rozstrzyga: wszystko niesie `DayConfiguration` (`DayConfigurator`), opis dnia —
    `StayDescription`. Wspólne bloki z konfiguratorem pobytu (pozwolenie, cena, logowanie i „Dalej") to części
    `portal.order.partials.*`. Bez skryptu to nadal formularz GET z „Przelicz cenę".

    Dane: `$fishery`, `$configuration`, `$user`.
--}}
@use('App\Services\PortalRoutes')
@use('App\Services\AmountFormatter')
@use('App\Services\Orders\PurchaseNotices')
@use('App\Services\Orders\StayPurchaseState')
@php
    $locale = app()->getLocale();
    $kind = $configuration->kind;
    $routeName = PortalRoutes::dayPurchaseRouteName($kind, $locale);
    $state = $configuration->state;
    $position = $configuration->position;
    $params = array_map(fn (array $names): string => $names[$locale], PortalRoutes::DAY_PURCHASE_PARAMS);
    $currency = $fishery->currency?->name;
    $money = fn (int $cents): string => AmountFormatter::forVisitor($cents, $currency);
    $query = $state->toQuery($locale);
    $signInUrl = route($routeName.'.sign-in', ['fishery' => $fishery->slug, ...$query]);
    $registerUrl = route($routeName.'.sign-in', ['fishery' => $fishery->slug, ...$query, 'register' => 1]);
    $calendarUrl = (PortalRoutes::fisheryUrl($fishery, $locale) ?? PortalRoutes::homeUrl($locale)).'#'.PortalRoutes::CALENDAR_ANCHOR[$locale];
    $day = $configuration->description();
    $today = now($fishery->timezoneName())->toDateString();
    $price = $configuration->price();
    $usedPermit = $configuration->usedPermit();
    $refusal = $configuration->refusal();
    $dropped = PurchaseNotices::dropped($configuration->dropped);
    $maxAnglers = $position?->max_anglers ?? $position?->max_people ?? StayPurchaseState::MAX_PEOPLE;
    $maxCompanions = $position?->max_people === null ? StayPurchaseState::MAX_PEOPLE : max(0, (int) $position->max_people - $state->anglers);
    $box = 'rounded-md border border-line bg-white p-5';
    $field = 'w-24 rounded-md border border-line bg-white px-3 py-2';
@endphp
<section class="mx-auto max-w-3xl px-4 py-10 sm:px-6" data-day-purchase="{{ $kind->value }}">
    <p class="text-[11px] font-semibold uppercase tracking-[.14em] text-b600">{{ $fishery->name }}</p>
    <h1 class="mt-1 font-display text-[28px] font-semibold leading-tight tracking-tight">
        {{ $kind->label() }}@if ($position !== null) · {{ $position->name }}@endif
    </h1>
    <p class="mt-2 text-[14.5px] text-ink2" data-day-term>
        {{ $day?->range() ?? $configuration->date->toDateString() }}
        · <a href="{{ $calendarUrl }}" rel="nofollow" class="font-semibold text-b600 hover:underline">{{ __('Back to the calendar') }}</a>
    </p>

    @if (session('order_notice'))
        <p class="mt-5 rounded-md bg-warn-bg px-4 py-3 text-[14px] text-warn" role="alert" data-order-notice>{{ session('order_notice') }}</p>
    @elseif ($dropped !== null)
        <p class="mt-5 rounded-md bg-warn-bg px-4 py-3 text-[14px] text-warn" role="status" data-permit-dropped>{{ $dropped }}</p>
    @endif

    {{-- Wejściówka nie ma stanowiska — stały tekst „gdzie łowisz" (R15). --}}
    @if (! $kind->hasPosition())
        <p class="mt-5 rounded-md bg-b50 px-4 py-3 text-[14px] text-b700" data-day-pass-where>{{ __('A day pass does not guarantee a place — you fish at a free position.') }}</p>
    @endif

    <form method="GET" action="{{ route($routeName, ['fishery' => $fishery->slug]) }}" class="mt-5 flex flex-col gap-5" data-day-form x-on:submit.prevent>
        @if ($position !== null)
            <input type="hidden" name="{{ $params['position'] }}" value="{{ $position->getKey() }}">
        @endif

        <div class="{{ $box }}">
            <h2 class="font-semibold text-ink">{{ __('Day') }}</h2>
            <div class="mt-3 flex flex-wrap gap-5 text-[14px]">
                <label class="flex flex-col gap-1">
                    <span class="font-semibold">{{ __('Date') }}</span>
                    <input type="date" name="{{ $params['date'] }}" value="{{ $state->date }}" min="{{ $today }}" required
                           wire:model.live.debounce.500ms="date" class="rounded-md border border-line bg-white px-3 py-2" data-day-date>
                    @if ($day !== null)
                        <span class="text-[12.5px] text-muted">{{ __('from :start until :end', ['start' => $day->arrival->format('G:i'), 'end' => $day->departure->format('G:i')]) }}</span>
                    @endif
                </label>
            </div>
            <div class="mt-4 flex flex-wrap gap-5 text-[14px]">
                <label class="flex flex-col gap-1">
                    <span class="font-semibold">{{ __('Anglers') }}</span>
                    <input type="number" name="{{ $params['anglers'] }}" value="{{ $state->anglers }}" min="1" max="{{ $maxAnglers }}"
                           wire:model.live.change="anglers" class="{{ $field }}" data-day-anglers>
                </label>
                <label class="flex flex-col gap-1">
                    <span class="font-semibold">{{ __('Companions') }}</span>
                    <input type="number" name="{{ $params['companions'] }}" value="{{ $state->companions }}" min="0" max="{{ $maxCompanions }}"
                           wire:model.live.change="companions" class="{{ $field }}" data-day-companions>
                    <span class="text-[12.5px] text-muted">{{ __('without the right to fish') }}</span>
                </label>
            </div>
        </div>

        @include('portal.order.partials.permit-choice', ['cards' => $configuration->cards, 'selected' => $configuration->selected, 'permitParam' => $params['permit']])

        <noscript>
            <button type="submit" class="rounded-md border border-b600 bg-white px-5 py-2.5 font-semibold text-b700 hover:bg-b50" data-day-update>{{ __('Update the price') }}</button>
        </noscript>
    </form>

    @if ($refusal !== null)
        <p class="mt-6 rounded-md bg-warn-bg px-4 py-3 text-[14.5px] text-warn" role="alert" data-day-refusal>{{ $refusal }}</p>
        <a href="{{ $calendarUrl }}" rel="nofollow" class="mt-4 inline-block rounded-md border border-line bg-white px-5 py-2.5 font-semibold text-ink">{{ __('Back to the calendar') }}</a>
    @elseif ($price === null)
        <p class="mt-6 rounded-md bg-b50 px-4 py-3 text-[14.5px] text-b700" role="status" data-day-needs-permit>{{ __('Choose a permit to see the amount to pay.') }}</p>
    @else
        @include('portal.order.partials.price', ['selected' => $configuration->selected, 'totalCents' => $configuration->totalCents(), 'prefix' => 'day'])

        @include('portal.order.partials.order-next', [
            'storeUrl' => route($routeName.'.store', ['fishery' => $fishery->slug]),
            'hidden' => $state->toInput(),
            'backUrl' => $calendarUrl,
            'holdsPosition' => $kind->hasPosition(),
            'prefix' => 'day',
        ])
    @endif
</section>
