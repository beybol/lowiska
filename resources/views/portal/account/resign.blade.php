{{--
    Rezygnacja z poziomu konta (zadanie 066, R1, makieta ekran 4) — ta sama reguła co „Zrezygnuj" z maila
    (`AnglerLinking::resign()`), z podglądem kwoty zwrotu wg zamrożonej polityki (M6: przy 0% z ostrzeżeniem; M7: tylko
    kwota). Bez „To nie ja" — zalogowany właściciel połączonego konta jest tą osobą.
--}}
@extends('portal.layout', ['noCanonical' => true])

@php
    $terms = $reservation->terms;
    $positionName = $terms?->position_snapshot['name'] ?? $reservation->position?->name ?? $reservation->kind->label();
    $money = fn (int $cents): string => \App\Services\AmountFormatter::forVisitor($cents, $refund['currency']);
@endphp

@section('title', __('Cancel the reservation?'))
@section('description', __('Cancel the reservation?'))

@section('content')
    @include('portal.account.partials.hero', ['active' => 'reservations'])

    <section class="mx-auto max-w-2xl px-4 py-8 sm:px-6">
        <h2 class="font-display text-[26px] font-semibold leading-tight">{{ __('Cancel the reservation?') }}</h2>
        <p class="mt-1 text-ink2">{{ $fishery?->name }} · {{ $positionName }} · {{ $reservation->stayLabel() }}</p>

        <dl class="mt-5 flex flex-col gap-2 rounded-md border border-line bg-white p-5 text-[14.5px]" data-account-refund>
            <div class="flex justify-between"><dt>{{ __('Paid') }}</dt><dd>{{ $money($refund['paid_cents']) }}</dd></div>
            <div class="flex justify-between font-semibold"><dt>{{ __('Refund under the policy (:percent%)', ['percent' => $refund['percent']]) }}</dt><dd>{{ $money($refund['refund_cents']) }}</dd></div>
        </dl>

        @if ($refund['paid_cents'] === 0)
            <p class="mt-3 text-[14px] text-muted">{{ __('The reservation has not been paid — nothing will be refunded or charged.') }}</p>
        @elseif ($refund['percent'] === 0)
            <p class="mt-3 rounded-md bg-warn-bg px-4 py-3 text-[14px] text-warn" data-account-no-refund>{{ __('Under the refund policy you will not receive a refund.') }}</p>
        @endif

        <form method="POST" action="{{ route(\App\Services\PortalRoutes::accountRouteName('resign', app()->getLocale()).'.submit', ['reservation' => $reservation->getKey()]) }}" class="mt-6 flex flex-col gap-4">
            @csrf
            <label class="flex flex-col gap-1">
                <span class="font-semibold text-ink">{{ __('Reason (optional)') }}</span>
                <textarea name="reason" rows="3" maxlength="1000" class="rounded-md border border-line bg-white px-3 py-2">{{ old('reason') }}</textarea>
                @error('reason')<span class="text-sm text-err">{{ $message }}</span>@enderror
            </label>
            <div class="flex flex-wrap gap-3">
                <button type="submit" class="rounded-md bg-err px-5 py-2.5 font-semibold text-white">{{ __('Cancel the reservation') }}</button>
                <a href="{{ \App\Services\PortalRoutes::accountUrl('reservation', null, $reservation->getKey()) }}" class="rounded-md border border-line bg-white px-5 py-2.5 font-semibold text-ink">{{ __('Back') }}</a>
            </div>
        </form>
    </section>
@endsection
