{{--
    Szczegóły pozwolenia w koncie wędkarza (zadanie 068, makieta ekran 2). Nazwa, sezon, cena i zakres łowisk
    z danych ZAMROŻONYCH w zakupie (ADR-033); limit — `AnglerPermitView::limits()`; rezerwacje w ramach pozwolenia —
    wyłącznie z „Moich rezerwacji". Łowisko zakresu z propozycją połączenia — karta z przejściem do „Przekaż dane do
    łowiska" (R17). Rezygnacja — ta sama reguła co z maila (`PermitPurchase::anglerResignProblem()`, R84/R85).
    ⚠️ Nigdy notatek łowiska, źródła, autora ani powodu ceny uzgodnionej.
--}}
@extends('portal.layout', ['noCanonical' => true])

@php
    $locale = app()->getLocale();
    $pending = $permit->status === \App\Enums\PermitPurchaseStatus::Pending;
    $scope = $permit->coveredFisheries->pluck('name')->sort()->values();
    $blocked = \App\Services\Permits\AnglerPermitView::resignBlockedMessage($resignProblem);
    $explain = in_array($resignProblem, [\App\Enums\PermitSaleProblem::HasReservations, \App\Enums\PermitSaleProblem::PaidOnline], true);
@endphp

@section('title', $permit->permit_name)
@section('description', __('My permits'))

@section('content')
    @include('portal.account.partials.hero', ['active' => 'permits'])

    <section class="mx-auto max-w-5xl px-4 py-8 sm:px-6">
        <a href="{{ \App\Services\PortalRoutes::accountUrl('permits') }}" class="text-[14px] font-semibold text-b600 hover:underline">← {{ __('Permits') }}</a>
        <h2 class="mt-3 font-display text-[26px] font-semibold leading-tight">{{ $permit->permit_name }}</h2>
        <div class="mt-2 flex flex-wrap items-center gap-2">
            @include('portal.account.partials.tag', ['label' => \App\Services\Permits\AnglerPermitView::statusLabel($permit), 'tone' => \App\Services\Permits\AnglerPermitView::statusTone($permit)])
            <span data-permit-payment="{{ $permit->payment_status->value }}">@include('portal.account.partials.tag', ['label' => __('Payment').': '.$permit->payment_status->label(), 'tone' => \App\Services\Permits\AnglerPermitView::paymentTone($permit)])</span>
            <span class="text-[13px] text-muted">{{ __('No. :number', ['number' => $permit->number]) }}</span>
        </div>
        @if (($unpaid = \App\Services\Permits\AnglerPermitView::unpaidNotice($permit)) !== null)
            <p class="mt-3 rounded-md bg-warn-bg px-4 py-3 text-[14.5px] text-warn" role="status" data-permit-unpaid>{{ $unpaid }}</p>
        @endif

        @if ($pending)
            <div class="mt-4 flex flex-wrap gap-3">
                <form method="POST" action="{{ route(\App\Services\PortalRoutes::accountRouteName('permit', $locale).'.confirm', ['permit' => $permit->getKey()]) }}">
                    @csrf
                    <button type="submit" class="rounded-md bg-b600 px-5 py-2.5 font-semibold text-white hover:bg-b700">{{ __('Confirm the permit') }}</button>
                </form>
                <form method="POST" action="{{ route(\App\Services\PortalRoutes::accountRouteName('permit', $locale).'.not-me', ['permit' => $permit->getKey()]) }}">
                    @csrf
                    <button type="submit" class="rounded-md border border-line bg-white px-5 py-2.5 font-semibold text-ink">{{ __('This is not me') }}</button>
                </form>
            </div>
        @endif

        <div class="mt-6 grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
            <div class="flex flex-col gap-6">
                <div class="rounded-md border border-line bg-white p-5" data-account-permit-details>
                    <h3 class="font-semibold text-ink">{{ __('Permit') }}</h3>
                    <dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-6 gap-y-1.5 text-[14.5px]">
                        <dt class="text-muted">{{ __('Holder') }}</dt><dd>{{ $permit->holderName() }}</dd>
                        @if ($permit->is_for_child)
                            <dt class="text-muted">{{ __('Guardian') }}</dt><dd>{{ $permit->angler?->effectiveContact()['name'] }}</dd>
                        @endif
                        <dt class="text-muted">{{ __('Valid') }}</dt><dd>{{ $permit->seasonLabel() }}</dd>
                        <dt class="text-muted">{{ __('Fisheries') }}</dt><dd>{{ $scope->implode(', ') }}</dd>
                        <dt class="text-muted">{{ __('Bought at') }}</dt><dd>{{ $fishery?->name }} · {{ $permit->created_at?->format('d.m.Y') }}</dd>
                        <dt class="text-muted">{{ __('Price') }}</dt><dd>{{ $permit->totalLabel() }}</dd>
                    </dl>
                </div>

                @if (! $permit->is_for_child)
                    <div class="rounded-md border border-line bg-white p-5" data-account-permit-reservations>
                        <h3 class="font-semibold text-ink">{{ __('Reservations with the permit') }}</h3>
                        @forelse ($reservations as $reservation)
                            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line2 py-2.5 text-[14.5px] last:border-b-0">
                                <a href="{{ \App\Services\PortalRoutes::accountUrl('reservation', null, $reservation->getKey()) }}" class="text-b600 hover:underline">
                                    {{ $reservation->fishery?->name }} · {{ $reservation->terms?->position_snapshot['name'] ?? $reservation->position?->name }} · {{ $reservation->stayLabel() }}
                                </a>
                                @include('portal.account.partials.tag', ['label' => \App\Services\AnglerReservationView::statusLabel($reservation), 'tone' => \App\Services\AnglerReservationView::statusTone($reservation)])
                            </div>
                        @empty
                            <p class="mt-2 text-[14px] text-muted">{{ __('No reservations with this permit yet.') }}</p>
                        @endforelse
                        <p class="mt-2 text-[13px] text-muted">{{ __('Reservations from fisheries linked with your account.') }}</p>
                    </div>
                @endif

                @foreach ($unlinked as $item)
                    <div class="rounded-md border border-line bg-white p-5" data-account-permit-unlinked="{{ $item['fishery']->getKey() }}">
                        <h3 class="font-semibold text-ink">{{ __('The permit covers a fishery not linked with your account') }}</h3>
                        <p class="mt-1 text-[14px] text-ink2">{{ __('":permit" also covers :fishery, which your account is not linked with. You will see the reservations from this fishery once you link it.', ['permit' => $permit->permit_name, 'fishery' => $item['fishery']->name]) }}</p>
                        <a href="{{ \App\Services\PortalRoutes::accountUrl('link', null, $item['proposal']->getKey()) }}" class="mt-3 inline-block rounded-md bg-b600 px-4 py-2 font-semibold text-white hover:bg-b700">{{ __('Share details with :fishery', ['fishery' => $item['fishery']->name]) }}</a>
                    </div>
                @endforeach
            </div>

            <aside class="flex flex-col gap-6">
                @if (! $permit->is_for_child && $permit->status === \App\Enums\PermitPurchaseStatus::Active && $permit->isSettled() && ! \App\Services\Permits\AnglerPermitView::seasonOver($permit))
                    <div class="rounded-md border border-line bg-white p-5" data-account-permit-limits>
                        <h3 class="font-semibold text-ink">{{ __('Reservation limit') }}</h3>
                        @if ($limits === null)
                            <p class="mt-2 text-[14.5px]" data-permit-unlimited>{{ __('no reservation limit') }}</p>
                        @else
                            <dl class="mt-2 flex flex-col gap-1.5 text-[14.5px]">
                                @if ($limits['active'])
                                    <div class="flex justify-between gap-3"><dt>{{ __('Active at a time') }}</dt><dd>{{ __(':used of :max · :left left', $limits['active']) }}</dd></div>
                                @endif
                                @if ($limits['nights'])
                                    <div class="flex justify-between gap-3"><dt>{{ __('Nights in :month', ['month' => \App\Services\Permits\AnglerPermitView::monthLabel($limits['nights']['month'])]) }}</dt><dd>{{ __(':used of :max · :left left', $limits['nights']) }}</dd></div>
                                @endif
                            </dl>
                            @if ($scope->count() > 1)
                                <p class="mt-2 text-[13px] text-muted">{{ __('Counted jointly for :fisheries.', ['fisheries' => $scope->implode(', ')]) }}</p>
                            @endif
                        @endif
                    </div>
                @endif

                <div class="rounded-md border border-line bg-white p-5" data-account-fishery>
                    <h3 class="font-semibold text-ink">{{ __('Fishery') }}</h3>
                    <p class="mt-1 font-semibold">{{ $fishery?->name }}</p>
                    <dl class="mt-2 flex flex-col gap-1 text-[14px]">
                        @if ($fishery?->phone)
                            <div><dt class="inline text-muted">{{ __('Phone') }}:</dt> <dd class="inline"><a href="tel:{{ $fishery->phone }}" class="text-b600 hover:underline">{{ $fishery->phone }}</a></dd></div>
                        @endif
                        @if ($fishery?->email)
                            <div><dt class="inline text-muted">{{ __('Email') }}:</dt> <dd class="inline"><a href="mailto:{{ $fishery->email }}" class="text-b600 hover:underline">{{ $fishery->email }}</a></dd></div>
                        @endif
                        @if ($fishery?->isPublished())
                            <div><a href="{{ \App\Services\PortalRoutes::fisheryUrl($fishery) }}" class="font-semibold text-b600 hover:underline">{{ __('Fishery page') }}</a></div>
                        @endif
                    </dl>
                </div>

                @if ($resignProblem === null || $explain)
                    <div class="rounded-md border border-line bg-white p-5" data-account-permit-resign>
                        <h3 class="font-semibold text-ink">{{ __('Cancellation') }}</h3>
                        @if ($resignProblem === null)
                            <p class="mt-1 text-[14px] text-ink2">{{ __('You can cancel the permit until :date.', ['date' => \App\Services\Permits\AnglerPermitView::resignDeadline($permit)]) }}</p>
                            <a href="{{ \App\Services\PortalRoutes::accountUrl('permit-resign', null, $permit->getKey()) }}" class="mt-3 inline-block rounded-md border border-err px-4 py-2 font-semibold text-err hover:bg-err-bg">{{ __('Resign from the permit') }}</a>
                        @else
                            <button type="button" disabled class="mt-3 cursor-not-allowed rounded-md border border-line px-4 py-2 font-semibold text-faint">{{ __('Resign from the permit') }}</button>
                            <p class="mt-2 text-[13.5px] text-ink2" data-resign-blocked>{{ $blocked }}</p>
                        @endif
                    </div>
                @endif
            </aside>
        </div>
    </section>
@endsection
