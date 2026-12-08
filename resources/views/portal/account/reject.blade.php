{{--
    „To nie moje" (zadanie 067, makieta ekran 3) — potwierdzenie odrzucenia propozycji. Zapis:
    `AnglerLinkProposals::reject()` (stan „odrzucone", „Do kontaktu", mail do łowiska). Bez „Pokaż ukryte" (R15).
--}}
@extends('portal.layout', ['noCanonical' => true])

@section('title', __('Not your records?'))
@section('description', __('Not your records?'))

@section('content')
    @include('portal.account.partials.hero', ['active' => 'reservations'])

    <section class="mx-auto max-w-2xl px-4 py-8 sm:px-6">
        <h2 class="font-display text-[26px] font-semibold leading-tight">{{ __('Not your records?') }}</h2>
        <p class="mt-3 text-ink2">{{ __('We will let :fishery know that the records saved under your address are not yours — the fishery will check whether the address was entered with a typo.', ['fishery' => $fishery->name]) }}</p>
        <p class="mt-2 text-ink2">{{ __('The proposal will disappear and will not come back. If you made a mistake, contact the fishery — it can send the confirmation request again.') }}</p>

        <form method="POST" action="{{ route(\App\Services\PortalRoutes::accountRouteName('reject', app()->getLocale()).'.submit', ['proposal' => $angler->getKey()]) }}" class="mt-6 flex flex-wrap gap-3">
            @csrf
            <button type="submit" class="rounded-md bg-err px-5 py-2.5 font-semibold text-white">{{ __('Reject the proposal') }}</button>
            <a href="{{ \App\Services\PortalRoutes::accountUrl('reservations') }}" class="rounded-md border border-line bg-white px-5 py-2.5 font-semibold text-ink">{{ __('Back') }}</a>
        </form>
    </section>
@endsection
