{{--
    Konfigurator rezerwacji — strona przed zamówieniem (zadanie 076, makieta 073 §2). Stan (stanowisko, doby, obsada,
    usługi, pozwolenie) żyje w adresie (ADR-022): formularz GET przelicza podgląd, GET niczego nie zapisuje. Zamówienie
    tworzy dopiero POST zalogowanego konta („Dalej — podsumowanie") — gość dostaje wejście do logowania albo rejestracji
    z powrotem na ten adres. Widok niczego nie liczy i nie rozstrzyga: wszystko niesie `StayConfiguration`
    (`StayConfigurator`), a reguły sprzedaży i cenę sprawdza ponownie zapis zamówienia.
    Dane: `$fishery`, `$configuration`, `$user`, `$calendarUrl`.
--}}
@extends('portal.layout', ['noCanonical' => true])

@use('App\Services\PortalRoutes')
@use('App\Services\AmountFormatter')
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
    $day = fn ($date): string => $date->locale($locale)->isoFormat('dd D.MM.YYYY');
    $query = $state->toQuery($locale);
    $signInUrl = route($routeName.'.sign-in', ['fishery' => $fishery->slug, ...$query]);
    $registerUrl = route($routeName.'.sign-in', ['fishery' => $fishery->slug, ...$query, 'register' => 1]);
    $price = $configuration->price();
    $usedPermit = $configuration->usedPermit();
    $refusal = $configuration->refusal();
    $dropped = StayPurchaseController::droppedNotice($configuration);
    $maxAnglers = $position->max_anglers ?? $position->max_people ?? StayPurchaseState::MAX_PEOPLE;
    $maxCompanions = $position->max_people === null ? StayPurchaseState::MAX_PEOPLE : max(0, (int) $position->max_people - $state->anglers);
    $box = 'rounded-md border border-line bg-white p-5';
    $field = 'w-24 rounded-md border border-line bg-white px-3 py-2';
@endphp

@section('title', __('Book a position').' · '.$fishery->name)
@section('description', __('Book a position').' · '.$fishery->name)

@section('content')
    <section class="mx-auto max-w-3xl px-4 py-10 sm:px-6" data-stay-purchase="{{ $position->getKey() }}">
        <p class="text-[11px] font-semibold uppercase tracking-[.14em] text-b600">{{ $fishery->name }}</p>
        <h1 class="mt-1 font-display text-[28px] font-semibold leading-tight tracking-tight">{{ __('Book a position') }} · {{ $position->name }}</h1>
        <p class="mt-2 text-[14.5px] text-ink2" data-stay-dates>
            {{ $day($configuration->first) }} – {{ $day($configuration->lastDay()) }}
            · {{ trans_choice(':count night|:count nights', $state->nights, ['count' => $state->nights]) }}
            · <a href="{{ $calendarUrl }}" class="font-semibold text-b600 hover:underline">{{ __('Change the dates') }}</a>
        </p>

        @if (session('order_notice'))
            <p class="mt-5 rounded-md bg-warn-bg px-4 py-3 text-[14px] text-warn" role="alert" data-order-notice>{{ session('order_notice') }}</p>
        @elseif ($dropped !== null)
            <p class="mt-5 rounded-md bg-warn-bg px-4 py-3 text-[14px] text-warn" role="status" data-permit-dropped>{{ $dropped }}</p>
        @endif

        {{-- Wybór: zwykły formularz GET — każda zmiana to nowy adres z tym samym stanem (bez skryptu i bez sesji). --}}
        <form method="GET" action="{{ route($routeName, ['fishery' => $fishery->slug]) }}" class="mt-6 flex flex-col gap-5" data-stay-form>
            <input type="hidden" name="{{ $params['position'] }}" value="{{ $state->position }}">
            <input type="hidden" name="{{ $params['from'] }}" value="{{ $state->from }}">

            <div class="{{ $box }}">
                <h2 class="font-semibold text-ink">{{ __('Stay') }}</h2>
                <div class="mt-3 flex flex-wrap gap-5 text-[14px]">
                    <label class="flex flex-col gap-1">
                        <span class="font-semibold">{{ __('Nights') }}</span>
                        <input type="number" name="{{ $params['nights'] }}" value="{{ $state->nights }}" min="1" max="{{ StayPurchaseState::MAX_NIGHTS }}" class="{{ $field }}">
                    </label>
                    <label class="flex flex-col gap-1">
                        <span class="font-semibold">{{ __('Anglers') }}</span>
                        <input type="number" name="{{ $params['anglers'] }}" value="{{ $state->anglers }}" min="1" max="{{ $maxAnglers }}" class="{{ $field }}">
                    </label>
                    <label class="flex flex-col gap-1">
                        <span class="font-semibold">{{ __('Companions') }}</span>
                        <input type="number" name="{{ $params['companions'] }}" value="{{ $state->companions }}" min="0" max="{{ $maxCompanions }}" class="{{ $field }}">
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

            @if ($usedPermit !== null)
                {{-- Posiadacz: pozwolenie dobiera system (073 R39) — wędkarz go nie wybiera, widzi które. --}}
                <p class="rounded-md bg-ok-bg px-4 py-3 text-[14px] text-ok" role="status" data-permit-used="{{ $usedPermit->getKey() }}">
                    {{ __('We will use your permit ":name" (no. :number) — you book at the permit holder price.', ['name' => $usedPermit->permit_name, 'number' => $usedPermit->number]) }}
                </p>
            @elseif ($configuration->cards !== [])
                <div class="{{ $box }}" data-permit-choice>
                    <h2 class="font-semibold text-ink">{{ __('This position requires a permit') }}</h2>
                    <p class="mt-1 text-[14px] text-ink2">
                        {{ $user === null
                            ? __('If you do not have a permit covering this fishery, choose one — you buy it together with the reservation and pay for the stay as a permit holder.')
                            : __('You do not have a permit covering this stay. Choose one — you buy it together with the reservation and pay for the stay as a permit holder.') }}
                    </p>
                    <ul class="mt-3 flex flex-col gap-2">
                        @foreach ($configuration->cards as $card)
                            @php
                                $chosen = $configuration->selected !== null && $configuration->selected->permit->is($card->permit);
                                $limits = $card->permit->reservationLimitsLabel();
                            @endphp
                            <li>
                                <label class="flex cursor-pointer flex-wrap items-center justify-between gap-3 rounded-md border px-4 py-3 text-[14px] {{ $chosen ? 'border-b600 bg-b50' : 'border-line bg-white hover:border-b300' }}" data-permit-option="{{ $card->permit->getKey() }}">
                                    <span class="flex items-start gap-3">
                                        <input type="radio" name="{{ $params['permit'] }}" value="{{ $card->permit->getKey() }}" class="mt-1" @checked($chosen)>
                                        <span>
                                            <b>{{ $card->permit->name }}</b>
                                            <span class="block text-[13px] text-muted">
                                                {{ __('Season') }}: {{ $card->seasonLabel() }}@if ($card->fisheries !== []) · {{ implode(', ', $card->fisheries) }}@endif@if ($limits !== null) · {{ $limits }}@endif
                                            </span>
                                            @if ($card->lastUnits)
                                                <span class="block text-[13px] font-semibold text-warn">{{ __('Last units') }}</span>
                                            @endif
                                        </span>
                                    </span>
                                    <span class="whitespace-nowrap font-semibold">{{ $card->priceLabel() }}</span>
                                </label>
                            </li>
                        @endforeach
                    </ul>
                    <p class="mt-3 text-[13px] text-muted">{{ __('Without a permit this position can not be booked. A permit for a child is bought on the fishery page, in the "Permits" tab.') }}</p>
                </div>
            @endif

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
                            <li class="flex flex-wrap items-center justify-between gap-3 py-2.5" data-service="{{ $serviceId }}">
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
                                    <label class="flex items-center gap-2 text-[13px] text-muted">
                                        <span>{{ __('Quantity') }}</span>
                                        <input type="number" name="{{ $params['services'] }}[{{ $serviceId }}]" value="{{ $state->services[$serviceId] ?? 0 }}" min="0" max="{{ StayConfigurator::maxUnits($line) }}" class="w-20 rounded-md border border-line bg-white px-3 py-2 text-ink">
                                    </label>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div>
                <button type="submit" class="rounded-md border border-b600 bg-white px-5 py-2.5 font-semibold text-b700 hover:bg-b50" data-stay-update>{{ __('Update the price') }}</button>
            </div>
        </form>

        @if ($refusal !== null)
            <p class="mt-6 rounded-md bg-warn-bg px-4 py-3 text-[14.5px] text-warn" role="alert" data-stay-refusal>{{ $refusal }}</p>
            <a href="{{ $calendarUrl }}" class="mt-4 inline-block rounded-md border border-line bg-white px-5 py-2.5 font-semibold text-ink">{{ __('Back to the calendar') }}</a>
        @elseif ($price === null)
            <p class="mt-6 rounded-md bg-b50 px-4 py-3 text-[14.5px] text-b700" role="status" data-stay-needs-permit>{{ __('Choose a permit and update the price to see the amount to pay.') }}</p>
        @else
            <div class="{{ $box }} mt-6" data-stay-price>
                <h2 class="font-semibold text-ink">{{ __('To pay') }}</h2>
                <dl class="mt-3 flex flex-col gap-2 text-[14.5px]">
                    @foreach ($price['nights'] as $night)
                        <div data-stay-night>
                            <div class="flex justify-between gap-3 font-semibold"><dt>{{ $night['label'] }}</dt><dd class="whitespace-nowrap">{{ $money($night['total_cents']) }}</dd></div>
                            @foreach ($night['lines'] as $line)
                                <div class="flex justify-between gap-3 pl-3 text-[13px] text-muted"><dt>{{ $line['label'] }}</dt><dd class="whitespace-nowrap">{{ $money($line['amount_cents']) }}</dd></div>
                            @endforeach
                        </div>
                    @endforeach
                    @foreach ($price['services'] as $line)
                        <div class="flex justify-between gap-3" data-stay-service-line><dt>{{ $line['label'] }}</dt><dd class="whitespace-nowrap">{{ $money($line['amount_cents']) }}</dd></div>
                    @endforeach
                    @if ($configuration->selected !== null)
                        <div class="flex justify-between gap-3" data-stay-permit-line>
                            <dt>{{ __('Permit') }} · {{ $configuration->selected->permit->name }}</dt>
                            <dd class="whitespace-nowrap">{{ $configuration->selected->priceLabel() }}</dd>
                        </div>
                    @endif
                    <div class="flex justify-between gap-3 border-t border-line pt-2 font-semibold" data-stay-total>
                        <dt>{{ __('Total') }}</dt>
                        <dd class="whitespace-nowrap">{{ $money($configuration->totalCents()) }}</dd>
                    </div>
                </dl>
            </div>

            @if ($user === null)
                <div class="{{ $box }} mt-5" data-stay-sign-in>
                    <h2 class="font-semibold text-ink">{{ __('Log in to book') }}</h2>
                    <p class="mt-1 text-[14px] text-ink2">{{ __('A reservation is made from an angler account. After logging in you will come back here with your choice kept.') }}</p>
                    <div class="mt-4 flex flex-wrap gap-3">
                        <a href="{{ $signInUrl }}" rel="nofollow" class="rounded-md bg-b600 px-5 py-2.5 font-semibold text-white hover:bg-b700">{{ __('Log in') }}</a>
                        <a href="{{ $registerUrl }}" rel="nofollow" class="rounded-md border border-line bg-white px-5 py-2.5 font-semibold text-ink">{{ __('Create an account') }}</a>
                    </div>
                </div>
            @elseif (! $user->hasVerifiedEmail())
                <div class="{{ $box }} mt-5" data-stay-verify>
                    <h2 class="font-semibold text-ink">{{ __('Confirm your email address') }}</h2>
                    <p class="mt-1 text-[14px] text-ink2">{{ __('Buying online needs a confirmed email address. Use the link we sent you and come back here.') }}</p>
                    <a href="{{ route('verification.notice') }}" class="mt-4 inline-block rounded-md bg-b600 px-5 py-2.5 font-semibold text-white hover:bg-b700">{{ __('Confirm the address') }}</a>
                </div>
            @else
                {{-- „Dalej" niesie ROZPOZNANY stan pod kluczami technicznymi; serwer liczy wszystko od nowa. --}}
                <form method="POST" action="{{ route($routeName.'.store', ['fishery' => $fishery->slug]) }}" class="mt-5 flex flex-col gap-3" data-stay-order>
                    @csrf
                    <input type="hidden" name="position" value="{{ $state->position }}">
                    <input type="hidden" name="from" value="{{ $state->from }}">
                    <input type="hidden" name="nights" value="{{ $state->nights }}">
                    <input type="hidden" name="anglers" value="{{ $state->anglers }}">
                    <input type="hidden" name="companions" value="{{ $state->companions }}">
                    @foreach ($state->services as $serviceId => $quantity)
                        <input type="hidden" name="services[{{ $serviceId }}]" value="{{ $quantity }}">
                    @endforeach
                    @if ($state->permit !== null)
                        <input type="hidden" name="permit" value="{{ $state->permit }}">
                    @endif

                    <div class="flex flex-wrap items-center gap-3">
                        <button type="submit" class="rounded-md bg-b600 px-5 py-2.5 font-semibold text-white hover:bg-b700" data-stay-next>{{ __('Next — summary') }}</button>
                        <a href="{{ $calendarUrl }}" class="rounded-md border border-line bg-white px-5 py-2.5 font-semibold text-ink">{{ __('Back to the calendar') }}</a>
                    </div>
                    <p class="text-[13px] text-muted">{{ __('After you click Next we hold the position for you for :minutes minutes — nothing is charged yet.', ['minutes' => (int) config('orders.hold_minutes')]) }}</p>
                </form>
            @endif
        @endif
    </section>
@endsection
