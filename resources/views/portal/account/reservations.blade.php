{{--
    „Moje rezerwacje" — strona startowa konta wędkarza (zadanie 066, makieta ekrany 2 i 6). Nadchodzące i trwające
    na górze, historia pod spodem (po 20). Wyłącznie rezerwacje relacji połączonych z kontem (`AnglerAccount`).
--}}
@extends('portal.layout', ['noCanonical' => true])

@section('title', __('My reservations'))
@section('description', __('My reservations'))

@section('content')
    @include('portal.account.partials.hero', ['active' => 'reservations'])

    <section class="mx-auto flex max-w-5xl flex-col gap-8 px-4 py-8 sm:px-6">
        @include('portal.account.partials.proposals')

        @if ($upcoming->isEmpty() && $history->isEmpty())
            <div class="rounded-md border border-line bg-surface px-6 py-10 text-center" data-account-empty>
                <h2 class="font-display text-[22px] font-semibold">{{ __('You have no reservations in your account yet') }}</h2>
                <p class="mx-auto mt-2 max-w-[60ch] text-ink2">{{ __('Reservations appear here once you link your account with a fishery — from the link in the email the fishery sends after saving a reservation.') }}</p>
                <a href="{{ \App\Services\PortalRoutes::homeUrl() }}" class="mt-5 inline-block rounded-md bg-b600 px-5 py-2.5 font-semibold text-white hover:bg-b700">{{ __('Browse fisheries') }}</a>
            </div>
        @else
            <div>
                <h2 class="font-display text-[22px] font-semibold">{{ __('Upcoming') }}</h2>
                <div class="mt-4 flex flex-col gap-3">
                    @forelse ($upcoming as $reservation)
                        @include('portal.account.partials.reservation-card', ['reservation' => $reservation])
                    @empty
                        <p class="text-muted">{{ __('No upcoming reservations.') }}</p>
                    @endforelse
                </div>
            </div>

            @if ($history->isNotEmpty())
                <div>
                    <h2 class="font-display text-[22px] font-semibold">{{ __('History') }}</h2>
                    <div class="mt-4 flex flex-col gap-3">
                        @foreach ($history as $reservation)
                            @include('portal.account.partials.reservation-card', ['reservation' => $reservation])
                        @endforeach
                    </div>
                    @if ($history->hasPages())
                        <nav class="mt-5 flex items-center justify-between text-[14px] font-semibold" aria-label="{{ __('History') }}">
                            @if ($history->onFirstPage())
                                <span></span>
                            @else
                                <a href="{{ $history->previousPageUrl() }}" class="text-b600 hover:underline">← {{ __('Newer') }}</a>
                            @endif
                            <span class="text-muted">{{ __('Page :page of :pages', ['page' => $history->currentPage(), 'pages' => $history->lastPage()]) }}</span>
                            @if ($history->hasMorePages())
                                <a href="{{ $history->nextPageUrl() }}" class="text-b600 hover:underline">{{ __('Older') }} →</a>
                            @else
                                <span></span>
                            @endif
                        </nav>
                    @endif
                </div>
            @endif
        @endif

        @if ($fisheries->isNotEmpty())
            <p class="text-[13.5px] text-muted">{{ __('You see reservations from fisheries linked with your account: :fisheries.', ['fisheries' => $fisheries->implode(', ')]) }}</p>
        @endif
    </section>
@endsection
