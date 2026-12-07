{{-- Potwierdzenie rezerwacji — strona pod tokenem z maila (zadania 043 i 049, makieta H). Potwierdzenie NIE wymaga konta. --}}
@extends('portal.layout', ['noCanonical' => true])

@php
    $heading = match ($pending ?? ($reservations->isEmpty() && $permits->isNotEmpty() ? 'permit' : 'reservation')) {
        'permit' => __('Confirm your permit'),
        'both' => __('Confirm your reservation and permit'),
        default => __('Confirm your reservation'),
    };
@endphp

@section('title', $heading)
@section('description', $heading)

@section('content')
    <section class="border-b border-line bg-white">
        <div class="mx-auto max-w-3xl px-4 pt-10 pb-7 sm:px-6">
            <p class="text-[11px] font-semibold uppercase tracking-[.14em] text-b600">{{ $fishery->name }}</p>
            <h1 class="mt-2 font-display text-[30px] font-semibold leading-tight tracking-tight">{{ $heading }}</h1>
        </div>
    </section>

    <section class="mx-auto flex max-w-3xl flex-col gap-6 px-4 py-8 text-[15px] text-ink2 sm:px-6">
        @foreach ($reservations as $reservation)
            <div class="rounded-md border border-line bg-surface px-5 py-4">
                <div class="font-semibold text-ink">{{ $reservation->terms?->position_snapshot['name'] ?? $reservation->position?->name }}</div>
                <div>{{ $reservation->stayLabel() }}</div>
                @if ($reservation->terms)
                    <div class="text-muted">{{ \App\Services\AmountFormatter::forVisitor($reservation->terms->total_cents, $reservation->terms->currency) }}</div>
                @endif
            </div>
        @endforeach

        {{-- Pozwolenia wędkarza — to samo kliknięcie potwierdza je razem z rezerwacjami (zadanie 062). --}}
        @foreach ($permits as $permit)
            <div class="rounded-md border border-line bg-surface px-5 py-4" data-permit="{{ $permit->number }}">
                <div class="font-semibold text-ink">{{ $permit->permit_name }}</div>
                <div>{{ __('No. :number', ['number' => $permit->number]) }}@if ($permit->is_for_child) · {{ $permit->child_name }}@endif</div>
                <div>{{ $permit->seasonLabel() }}</div>
                @if ($permit->totalCents() !== null)
                    <div class="text-muted">{{ \App\Services\AmountFormatter::forVisitor($permit->totalCents(), $permit->currency) }}</div>
                @endif
            </div>
        @endforeach

        @if ($reservations->isEmpty() && $permits->isEmpty())
            <p class="text-muted">{{ __('There is nothing waiting for confirmation.') }}</p>
        @endif

        @if ($pending !== null)
            <form method="POST" action="{{ route(request()->route()->getName().'.submit', ['token' => $token]) }}">
                @csrf
                <button type="submit" name="action" value="confirm" class="rounded-md bg-b600 px-5 py-2.5 font-semibold text-white hover:bg-b700">{{ match ($pending) { 'permit' => __('Confirm permit'), 'both' => __('Confirm reservation and permit'), default => __('Confirm reservation') } }}</button>
                <p class="mt-2 text-sm text-muted">{{ __('No account is needed to confirm.') }}</p>
            </form>
        @else
            @include('portal.reservation.partials.account-invite', ['hasAccount' => $hasAccount, 'token' => $token])
        @endif
    </section>
@endsection
