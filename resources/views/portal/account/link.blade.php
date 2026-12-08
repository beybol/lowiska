{{--
    „Przekaż dane do łowiska" (zadanie 067, makieta ekran 2) — co łowisko zobaczy (dane KONTA), wybór telefonu przy
    rozbieżności (ADR-024 pkt 5) i wymagane dokumenty łowiska (ADR-028). Zapis: `AnglerLinking::linkFromAccount()`.
    Z rekordu łowiska strona pokazuje wyłącznie nazwę łowiska. Przy rozbieżności telefonu mówi tylko, ŻE łowisko ma
    inny numer — samego numeru nie pokazuje (R167); opcje: numer z konta albo numer, który ma łowisko (tylko dla niego).
    Bez zdania o cofaniu połączenia (R75 — cofanie należy do 069).
--}}
@extends('portal.layout', ['noCanonical' => true])

@section('title', __('Share details with the fishery'))
@section('description', __('Share details with the fishery'))

@section('content')
    @include('portal.account.partials.hero', ['active' => 'reservations'])

    <section class="mx-auto max-w-2xl px-4 py-8 sm:px-6">
        <a href="{{ \App\Services\PortalRoutes::accountUrl('reservations') }}" class="text-[14px] font-semibold text-b600 hover:underline">← {{ __('My reservations') }}</a>
        <h2 class="mt-3 font-display text-[26px] font-semibold leading-tight">{{ __('Share details with the fishery') }}</h2>
        <p class="mt-1 text-ink2">{{ $fishery->name }}</p>

        <div class="mt-5 rounded-md border border-line bg-white p-5 text-[14.5px]" data-account-link-preview>
            <p class="font-semibold text-ink">{{ __('The fishery will see the details from your account') }}</p>
            <dl class="mt-3 grid gap-2 sm:grid-cols-[10rem_1fr]">
                <dt class="text-muted">{{ __('Name and surname') }}</dt><dd>{{ trim($user->name.' '.$user->surname) }}</dd>
                <dt class="text-muted">{{ __('Email') }}</dt><dd>{{ $user->email }}</dd>
                <dt class="text-muted">{{ __('Phone') }}</dt><dd>{{ $user->phone ?: '—' }}</dd>
                @include('portal.account.partials.required-data')
            </dl>
            @if ($requiredData !== [])
                <p class="mt-3 text-[13.5px] text-muted">{{ __('Additional details — because the fishery requires them ("Requirements for anglers").') }}</p>
            @endif
        </div>

        <form method="POST" action="{{ route(\App\Services\PortalRoutes::accountRouteName('link', app()->getLocale()).'.submit', ['proposal' => $angler->getKey()]) }}" class="mt-6 flex flex-col gap-4">
            @csrf

            @if ($phoneConflict)
                <fieldset class="rounded-md border border-line bg-white px-5 py-4">
                    <legend class="px-1 font-semibold text-ink">{{ __('Phone') }}</legend>
                    <p class="text-[14px] text-ink2">{{ __('The fishery has a different phone number for you. Which one should it use?') }}</p>
                    <label class="mt-2 flex gap-2"><input type="radio" name="phone" value="profile" @checked(old('phone', 'profile') === 'profile')> {{ __('The number from my account: :phone', ['phone' => $user->phone]) }}</label>
                    <label class="mt-2 flex gap-2"><input type="radio" name="phone" value="fishery" @checked(old('phone') === 'fishery')> {{ __('Keep the number the fishery has — only for this fishery') }}</label>
                </fieldset>
            @endif

            @include('portal.reservation.partials.consents', ['documents' => $fisheryDocuments, 'heading' => __('Documents of :fishery', ['fishery' => $fishery->name])])

            <div class="flex flex-wrap gap-3">
                <button type="submit" class="rounded-md bg-b600 px-5 py-2.5 font-semibold text-white hover:bg-b700">{{ __('Share details and link my account') }}</button>
                <a href="{{ \App\Services\PortalRoutes::accountUrl('reservations') }}" class="rounded-md border border-line bg-white px-5 py-2.5 font-semibold text-ink">{{ __('Cancel') }}</a>
            </div>
            <p class="text-[13.5px] text-muted">{{ __('After linking you will see the reservations and permits from this fishery in your account.') }}</p>
        </form>
    </section>
@endsection
