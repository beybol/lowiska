{{--
    Zakup samego pozwolenia — strona wyboru przed zamówieniem (zadanie 077, makieta 073 §3). Stan (kupowany rodzaj,
    pozwolenie opiekuna dokładane do zamówienia) żyje w adresie; GET niczego nie zapisuje. Zamówienie tworzy dopiero
    POST zalogowanego konta („Dalej") — gość dostaje wejście do logowania albo rejestracji z powrotem na ten adres.
    Widok niczego nie rozstrzyga: karta i jej stan pochodzą z `PermitOffer`, reguły sprzedaży sprawdza zapis zamówienia.
    Dane: `$fishery`, `$card`, `$user`, `$guardianPermit`, `$guardianChoices`, `$guardian`, `$offerUrl`.
--}}
@extends('portal.layout', ['noCanonical' => true])

@use('App\Services\PortalRoutes')
@use('App\Services\AmountFormatter')
@php
    $locale = app()->getLocale();
    $routeName = PortalRoutes::permitPurchaseRouteName($locale);
    $permitId = (int) $card->permit->getKey();
    $forChild = (bool) $card->permit->is_for_child;
    $query = PortalRoutes::permitPurchaseQueryFor($permitId, $guardian?->permit->getKey(), $locale);
    $signInUrl = route($routeName.'.sign-in', ['fishery' => $fishery->slug, ...$query]);
    $registerUrl = route($routeName.'.sign-in', ['fishery' => $fishery->slug, ...$query, 'register' => 1]);
    $totalCents = $card->priceCents + ($guardian?->priceCents ?? 0);
    // Opiekun bez własnego pozwolenia musi dołożyć je do zamówienia (073 R42) — gość dowiaduje się o tym po zalogowaniu.
    $guardianMissing = $forChild && $user !== null && $guardianPermit === null && $guardian === null;
    $box = 'rounded-md border border-line bg-white p-5';
@endphp

@section('title', __('Buy the permit').' · '.$fishery->name)
@section('description', __('Buy the permit').' · '.$fishery->name)

@section('content')
    <section class="mx-auto max-w-2xl px-4 py-10 sm:px-6" data-permit-purchase="{{ $permitId }}">
        <p class="text-[11px] font-semibold uppercase tracking-[.14em] text-b600">{{ $fishery->name }}</p>
        <h1 class="mt-1 font-display text-[28px] font-semibold leading-tight tracking-tight">{{ __('Buy the permit') }}</h1>

        @if (session('order_notice'))
            <p class="mt-5 rounded-md bg-warn-bg px-4 py-3 text-[14px] text-warn" role="alert" data-order-notice>{{ session('order_notice') }}</p>
        @endif

        <div class="{{ $box }} mt-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="font-display text-[20px] font-semibold leading-snug">{{ $card->permit->name }}</h2>
                    <p class="mt-1 text-[14px] text-ink2">{{ __('Season') }}: {{ $card->seasonLabel() }}</p>
                    @if ($card->fisheries !== [])
                        <p class="text-[14px] text-ink2">{{ __('Covers') }}: {{ implode(', ', $card->fisheries) }}</p>
                    @endif
                </div>
                <p class="whitespace-nowrap font-display text-[22px] font-semibold">{{ $card->priceLabel() }}</p>
            </div>
            @if ($card->canBuy() && $card->lastUnits)
                <p class="mt-3 text-[13px] font-semibold text-warn" data-permit-last-units>{{ __('Last units') }}</p>
            @endif
        </div>

        @if (! $card->canBuy())
            <p class="mt-5 rounded-md bg-warn-bg px-4 py-3 text-[14.5px] text-warn" role="status" data-permit-unavailable>
                {{ match ($card->state) {
                    \App\Services\Permits\PermitOfferCard::OWNED => __('You have this permit'),
                    \App\Services\Permits\PermitOfferCard::OWNED_UNPAID => __('You have this permit — unpaid').' '.__('Pay for it at the fishery to use its benefits.'),
                    default => __('Sold out'),
                } }}
            </p>
            <a href="{{ $offerUrl }}" class="mt-5 inline-block rounded-md border border-line bg-white px-5 py-2.5 font-semibold text-ink">{{ __('Back to the permits') }}</a>
        @else
            @if ($forChild)
                <div class="{{ $box }} mt-5" data-permit-guardian>
                    <h2 class="font-semibold text-ink">{{ __('Guardian permit') }}</h2>
                    <p class="mt-1 text-[14px] text-ink2">{{ __('A permit for a child is bought by a guardian who has their own valid permit covering this fishery.') }}</p>

                    @if ($guardianPermit !== null)
                        <p class="mt-3 rounded-md bg-ok-bg px-3 py-2 text-[14px] text-ok" data-guardian-owned>{{ __('Your permit :name covers it.', ['name' => $guardianPermit->permit_name]) }}</p>
                    @elseif ($guardianChoices === [])
                        <p class="mt-3 rounded-md bg-warn-bg px-3 py-2 text-[14px] text-warn" data-guardian-none>{{ __('The fishery does not sell a permit for the guardian online right now — contact the fishery.') }}</p>
                    @else
                        <p class="mt-3 text-[14px] text-ink2">{{ $user === null ? __('If you do not have your own permit yet, add one to this order:') : __('You do not have your own permit yet — add one to this order:') }}</p>
                        <ul class="mt-2 flex flex-col gap-2">
                            @foreach ($guardianChoices as $choice)
                                @php
                                    $chosen = $guardian !== null && $guardian->permit->is($choice->permit);
                                @endphp
                                <li>
                                    <a href="{{ PortalRoutes::permitPurchaseUrl($fishery, $permitId, $chosen ? null : (int) $choice->permit->getKey()) }}" rel="nofollow"
                                       class="flex flex-wrap items-center justify-between gap-3 rounded-md border px-4 py-3 text-[14px] {{ $chosen ? 'border-b600 bg-b50' : 'border-line bg-white hover:border-b300' }}"
                                       data-guardian-choice="{{ $choice->permit->getKey() }}" @if ($chosen) aria-current="true" @endif>
                                        <span>
                                            <b>{{ $choice->permit->name }}</b>
                                            <span class="block text-[13px] text-muted">{{ $choice->seasonLabel() }}</span>
                                        </span>
                                        <span class="whitespace-nowrap font-semibold">{{ $choice->priceLabel() }} · {{ $chosen ? __('added — remove') : __('add') }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif

            <dl class="{{ $box }} mt-5 flex flex-col gap-2 text-[14.5px]" data-permit-total>
                <div class="flex justify-between gap-3">
                    <dt>{{ $card->permit->name }}</dt>
                    <dd class="whitespace-nowrap">{{ $card->priceLabel() }}</dd>
                </div>
                @if ($guardian !== null)
                    <div class="flex justify-between gap-3">
                        <dt>{{ $guardian->permit->name }} <span class="text-muted">· {{ __('for the guardian') }}</span></dt>
                        <dd class="whitespace-nowrap">{{ $guardian->priceLabel() }}</dd>
                    </div>
                @endif
                <div class="flex justify-between gap-3 border-t border-line pt-2 font-semibold">
                    <dt>{{ __('Total') }}</dt>
                    <dd class="whitespace-nowrap">{{ AmountFormatter::forVisitor($totalCents, $card->currency) }}</dd>
                </div>
            </dl>

            @if ($user === null)
                <div class="{{ $box }} mt-5" data-permit-sign-in>
                    <h2 class="font-semibold text-ink">{{ __('Log in to buy') }}</h2>
                    <p class="mt-1 text-[14px] text-ink2">{{ __('A permit is bought from an angler account. After logging in you will come back here.') }}</p>
                    <div class="mt-4 flex flex-wrap gap-3">
                        <a href="{{ $signInUrl }}" rel="nofollow" class="rounded-md bg-b600 px-5 py-2.5 font-semibold text-white hover:bg-b700">{{ __('Log in') }}</a>
                        <a href="{{ $registerUrl }}" rel="nofollow" class="rounded-md border border-line bg-white px-5 py-2.5 font-semibold text-ink">{{ __('Create an account') }}</a>
                    </div>
                </div>
            @elseif (! $user->hasVerifiedEmail())
                <div class="{{ $box }} mt-5" data-permit-verify>
                    <h2 class="font-semibold text-ink">{{ __('Confirm your email address') }}</h2>
                    <p class="mt-1 text-[14px] text-ink2">{{ __('Buying online needs a confirmed email address. Use the link we sent you and come back here.') }}</p>
                    <a href="{{ route('verification.notice') }}" class="mt-4 inline-block rounded-md bg-b600 px-5 py-2.5 font-semibold text-white hover:bg-b700">{{ __('Confirm the address') }}</a>
                </div>
            @else
                <form method="POST" action="{{ route($routeName.'.store', ['fishery' => $fishery->slug]) }}" class="mt-5 flex flex-col gap-4" data-permit-form>
                    @csrf
                    <input type="hidden" name="permit" value="{{ $permitId }}">
                    @if ($guardian !== null)
                        <input type="hidden" name="guardian" value="{{ $guardian->permit->getKey() }}">
                    @endif

                    @if ($forChild)
                        <label class="{{ $box }} flex flex-col gap-1">
                            <span class="font-semibold text-ink">{{ __('Child\'s first and last name') }}</span>
                            <input type="text" name="child_name" value="{{ old('child_name') }}" maxlength="255" required autocomplete="off" class="rounded-md border border-line bg-white px-3 py-2">
                            <span class="text-[13px] text-muted">{{ __('The permit will be issued in the name of the child. You are the guardian.') }}</span>
                            @error('child_name')<span class="text-sm text-err">{{ $message }}</span>@enderror
                        </label>
                    @else
                        <p class="text-[14px] text-ink2">{{ __('The permit will be issued to: :name', ['name' => trim($user->name.' '.$user->surname)]) }}</p>
                    @endif

                    @if ($guardianMissing && $guardianChoices !== [])
                        <p class="rounded-md bg-warn-bg px-4 py-3 text-[14px] text-warn" role="status" data-guardian-required>{{ __('Add your own permit above — without it the permit for a child can not be bought.') }}</p>
                    @endif

                    <div class="flex flex-wrap items-center gap-3">
                        <button type="submit" class="rounded-md bg-b600 px-5 py-2.5 font-semibold text-white hover:bg-b700">{{ __('Next') }}</button>
                        <a href="{{ $offerUrl }}" class="rounded-md border border-line bg-white px-5 py-2.5 font-semibold text-ink">{{ __('Back to the permits') }}</a>
                    </div>
                    <p class="text-[13px] text-muted">{{ __('After you click Next we hold the permit for you for :minutes minutes — nothing is charged yet.', ['minutes' => (int) config('orders.hold_minutes')]) }}</p>
                </form>
            @endif
        @endif
    </section>
@endsection
