{{--
    „Moje pozwolenia" w koncie wędkarza (zadanie 068, makieta ekrany 1 i 3). Aktywne jako karty z pozostałym limitem
    rezerwacji, pod nimi czekające na potwierdzenie (R16), pozwolenia dla dzieci i historia. Zakładka widoczna zawsze —
    bez pozwoleń pusty stan (R20). Wyłącznie pozwolenia relacji połączonych z kontem (`AnglerAccount::permits()`).
--}}
@extends('portal.layout', ['noCanonical' => true])

@section('title', __('My permits'))
@section('description', __('My permits'))

@section('content')
    @include('portal.account.partials.hero', ['active' => 'permits'])

    <section class="mx-auto flex max-w-5xl flex-col gap-8 px-4 py-8 sm:px-6">
        @if (collect($groups)->every(fn ($group) => $group->isEmpty()))
            <div class="rounded-md border border-line bg-surface px-6 py-10 text-center" data-account-permits-empty>
                <h2 class="font-display text-[22px] font-semibold">{{ __('You have no long-term permits') }}</h2>
                <p class="mx-auto mt-2 max-w-[60ch] text-ink2">{{ __('Permits bought at a fishery appear here once your account is linked with that fishery.') }}</p>
                <a href="{{ \App\Services\PortalRoutes::homeUrl() }}" class="mt-5 inline-block rounded-md bg-b600 px-5 py-2.5 font-semibold text-white hover:bg-b700">{{ __('Browse fisheries') }}</a>
            </div>
        @else
            @if ($groups['active']->isNotEmpty())
                <div>
                    <h2 class="font-display text-[22px] font-semibold">{{ __('Active permits') }}</h2>
                    <div class="mt-4 flex flex-col gap-4">
                        @foreach ($groups['active'] as $permit)
                            @include('portal.account.partials.permit-card', ['permit' => $permit])
                        @endforeach
                    </div>
                </div>
            @endif

            @foreach (['pending' => __('Awaiting your confirmation'), 'children' => __('Permits for children'), 'history' => __('History')] as $group => $heading)
                @if ($groups[$group]->isNotEmpty())
                    <div data-account-permit-group="{{ $group }}">
                        <h2 class="font-display text-[22px] font-semibold">{{ $heading }}</h2>
                        <div class="mt-4 flex flex-col gap-3">
                            @foreach ($groups[$group] as $permit)
                                @include('portal.account.partials.permit-row', ['permit' => $permit, 'past' => $group === 'history'])
                            @endforeach
                        </div>
                    </div>
                @endif
            @endforeach
        @endif
    </section>
@endsection
