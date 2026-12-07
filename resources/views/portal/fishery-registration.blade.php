{{--
    „Załóż konto łowiska" (zadanie 065, R3) — `FisheryRegistrationController`. Dwa stany: gość (`$user === null`) —
    formularz nowego konta; zalogowany bez organizacji — potwierdzenie dla bieżącego konta. Zgody: dokumenty Fisherya
    dla łowisk (ADR-035). Bez przycisków Google: nowe konto Google zakłada się jako konto wędkarza, potem — logowanie.
--}}
@extends('portal.layout')

@section('title', __('Create a fishery account'))
@section('description', __('Create a fishery account'))

@section('content')
    <section class="border-b border-line bg-white">
        <div class="mx-auto max-w-3xl px-4 pt-10 pb-7 sm:px-6">
            <p class="text-[11px] font-semibold uppercase tracking-[.14em] text-b600">{{ __('For fisheries') }}</p>
            <h1 class="mt-2 font-display text-[30px] font-semibold leading-tight tracking-tight">{{ __('Create a fishery account') }}</h1>
            <p class="mt-2 text-muted">{{ __('The account gives you access to the fishery panel. After creating it, you add your fishery in a few steps.') }}</p>
        </div>
    </section>

    <section class="mx-auto flex max-w-3xl flex-col gap-6 px-4 py-8 text-[15px] text-ink2 sm:px-6">
        @if ($user !== null)
            <p data-fishery-registration="confirm">{{ __('Create a fishery account for :email. Your account keeps its reservations and links with fisheries.', ['email' => $user->email]) }}</p>

            <form method="POST" action="{{ $action }}" class="flex flex-col gap-4">
                @csrf
                @include('portal.reservation.partials.consents', ['documents' => $documents, 'heading' => __('Fisherya documents for fisheries')])

                <button type="submit" class="self-start rounded-md bg-b600 px-5 py-2.5 font-semibold text-white hover:bg-b700">{{ __('Create a fishery account') }}</button>
            </form>
        @else
            <div class="rounded-md border border-line bg-surface px-5 py-4" data-fishery-registration="sign-in">
                <p class="font-semibold text-ink">{{ __('Already have a Fisherya account?') }}</p>
                <p class="mt-1 text-muted">{{ __('Sign in — also with Google — and you will come back here to turn it into a fishery account.') }}</p>
                <a href="{{ $signInUrl }}" class="mt-3 inline-flex rounded-md border border-line bg-white px-5 py-2.5 font-semibold text-ink hover:border-b300">{{ __('Sign in') }}</a>
            </div>

            <form method="POST" action="{{ $action }}" class="flex flex-col gap-4" data-fishery-registration="register">
                @csrf
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="flex flex-col gap-1">
                        <span class="font-semibold text-ink">{{ __('Name') }}</span>
                        <input type="text" name="name" value="{{ old('name') }}" required maxlength="255" autocomplete="given-name" class="rounded-md border border-line bg-white px-3 py-2">
                        @error('name')<span class="text-sm text-err">{{ $message }}</span>@enderror
                    </label>
                    <label class="flex flex-col gap-1">
                        <span class="font-semibold text-ink">{{ __('Surname') }}</span>
                        <input type="text" name="surname" value="{{ old('surname') }}" required maxlength="255" autocomplete="family-name" class="rounded-md border border-line bg-white px-3 py-2">
                        @error('surname')<span class="text-sm text-err">{{ $message }}</span>@enderror
                    </label>
                    <label class="flex flex-col gap-1">
                        <span class="font-semibold text-ink">{{ __('Email') }}</span>
                        <input type="email" name="email" value="{{ old('email') }}" required maxlength="255" autocomplete="email" class="rounded-md border border-line bg-white px-3 py-2">
                        @error('email')<span class="text-sm text-err">{{ $message }}</span>@enderror
                    </label>
                    <label class="flex flex-col gap-1">
                        <span class="font-semibold text-ink">{{ __('Phone (optional)') }}</span>
                        <input type="tel" name="phone" value="{{ old('phone') }}" maxlength="30" autocomplete="tel" class="rounded-md border border-line bg-white px-3 py-2">
                        @error('phone')<span class="text-sm text-err">{{ $message }}</span>@enderror
                    </label>
                    <label class="flex flex-col gap-1">
                        <span class="font-semibold text-ink">{{ __('Password') }}</span>
                        <input type="password" name="password" required autocomplete="new-password" class="rounded-md border border-line bg-white px-3 py-2">
                        @error('password')<span class="text-sm text-err">{{ $message }}</span>@enderror
                    </label>
                    <label class="flex flex-col gap-1">
                        <span class="font-semibold text-ink">{{ __('Confirm password') }}</span>
                        <input type="password" name="password_confirmation" required autocomplete="new-password" class="rounded-md border border-line bg-white px-3 py-2">
                    </label>
                </div>

                @include('portal.reservation.partials.consents', ['documents' => $documents, 'heading' => __('Fisherya documents for fisheries')])

                <button type="submit" class="self-start rounded-md bg-b600 px-5 py-2.5 font-semibold text-white hover:bg-b700">{{ __('Create a fishery account') }}</button>
            </form>
        @endif
    </section>
@endsection
