{{-- Rezerwacja albo pozwolenie potwierdzone linkiem z maila, bez konta (zadania 049, 062) — z zachętą do połączenia z kontem. --}}
@extends('portal.layout', ['noCanonical' => true])

@php
    // `null` — nic już nie czekało (np. drugie kliknięcie): tekst neutralny, bez zgadywania, co potwierdzono.
    [$heading, $thanks] = match ($confirmed ?? null) {
        'reservation' => [__('Reservation confirmed'), __('Thank you. The fishery sees that you confirmed the reservation.')],
        'permit' => [__('Permit confirmed'), __('Thank you. The fishery sees that you confirmed the permit.')],
        'both' => [__('Reservation and permit confirmed'), __('Thank you. The fishery sees that you confirmed the reservation and the permit.')],
        default => [__('Confirmation received'), __('Thank you. The fishery sees your confirmation.')],
    };
@endphp

@section('title', $heading)
@section('description', $heading)

@section('content')
    <section class="mx-auto flex max-w-3xl flex-col gap-6 px-4 py-12 sm:px-6">
        <div>
            <p class="text-[11px] font-semibold uppercase tracking-[.14em] text-b600">{{ $fishery->name }}</p>
            <h1 class="mt-2 font-display text-[30px] font-semibold leading-tight tracking-tight">{{ $heading }}</h1>
            <p class="mt-3 max-w-[60ch] text-ink2">{{ $thanks }}</p>
        </div>

        @include('portal.reservation.partials.account-invite', ['hasAccount' => $hasAccount, 'token' => $token])
    </section>
@endsection
