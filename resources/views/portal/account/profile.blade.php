{{--
    Profil w koncie wędkarza (zadanie 066, makieta ekran 5) — karty zapisywane osobno: Dane (e-mail tylko do odczytu,
    R3; telefon tylko w profilu, R5; język konta, R4), Hasło („Ustaw hasło" bez obecnego dla konta bez hasła, M8),
    Zgody (dokumenty do odczytu + marketing Fisherya, R6), Powiadomienia (SMS; push dopiero z kanałem, M10),
    Połączone łowiska (telefon łowiska tylko, gdy różny od profilu).
--}}
@extends('portal.layout', ['noCanonical' => true])

@php
    $input = 'rounded-md border border-line bg-white px-3 py-2';
    $card = 'rounded-md border border-line bg-white p-5';
    $button = 'self-start rounded-md bg-b600 px-5 py-2.5 font-semibold text-white hover:bg-b700';
    $formUrl = fn (string $form): string => route(\App\Services\PortalRoutes::accountRouteName('profile', app()->getLocale()).'.'.$form);
    $channelLabels = [
        'email' => __('Email'),
        'sms' => __('SMS'),
    ];
@endphp

@section('title', __('Profile'))
@section('description', __('Profile'))

@section('content')
    @include('portal.account.partials.hero', ['active' => 'profile'])

    <section class="mx-auto grid max-w-5xl gap-6 px-4 py-8 sm:px-6 lg:grid-cols-2">
        {{-- Dane --}}
        <form method="POST" action="{{ $formUrl('details') }}" class="{{ $card }} flex flex-col gap-4" data-account-form="details">
            @csrf
            <h2 class="font-display text-[20px] font-semibold">{{ __('Details') }}</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="flex flex-col gap-1">
                    <span class="font-semibold text-ink">{{ __('Name') }}</span>
                    <input type="text" name="name" value="{{ old('name', $user->name) }}" required maxlength="255" autocomplete="given-name" class="{{ $input }}">
                    @error('name', 'details')<span class="text-sm text-err">{{ $message }}</span>@enderror
                </label>
                <label class="flex flex-col gap-1">
                    <span class="font-semibold text-ink">{{ __('Surname') }}</span>
                    <input type="text" name="surname" value="{{ old('surname', $user->surname) }}" required maxlength="255" autocomplete="family-name" class="{{ $input }}">
                    @error('surname', 'details')<span class="text-sm text-err">{{ $message }}</span>@enderror
                </label>
            </div>
            <label class="flex flex-col gap-1">
                <span class="font-semibold text-ink">{{ __('Email') }}</span>
                <input type="email" value="{{ $user->email }}" disabled class="{{ $input }} bg-surface text-muted">
                <span class="text-[13px] text-muted">{{ __('Your address is your login.') }}</span>
            </label>
            <label class="flex flex-col gap-1">
                <span class="font-semibold text-ink">{{ __('Phone') }}</span>
                <input type="tel" name="phone" value="{{ old('phone', $user->phone) }}" maxlength="30" autocomplete="tel" class="{{ $input }}">
                <span class="text-[13px] text-muted">{{ __('The change does not reach the fisheries — each has the number you gave it.') }}</span>
                @error('phone', 'details')<span class="text-sm text-err">{{ $message }}</span>@enderror
            </label>
            <label class="flex flex-col gap-1">
                <span class="font-semibold text-ink">{{ __('Account language') }}</span>
                <select name="locale" class="{{ $input }}">
                    @foreach (\App\Services\PortalRoutes::LOCALE_NAMES as $code => $label)
                        <option value="{{ $code }}" @selected(old('locale', $user->locale ?? app()->getLocale()) === $code)>{{ $label }}</option>
                    @endforeach
                </select>
                <span class="text-[13px] text-muted">{{ __('We send emails in this language and open the portal in it after you sign in.') }}</span>
                @error('locale', 'details')<span class="text-sm text-err">{{ $message }}</span>@enderror
            </label>
            <button type="submit" class="{{ $button }}">{{ __('Save') }}</button>
        </form>

        {{-- Hasło --}}
        <form method="POST" action="{{ $formUrl('password') }}" class="{{ $card }} flex flex-col gap-4" data-account-form="password">
            @csrf
            <h2 class="font-display text-[20px] font-semibold">{{ __('Password') }}</h2>
            @if ($user->has_password)
                <label class="flex flex-col gap-1">
                    <span class="font-semibold text-ink">{{ __('Current password') }}</span>
                    <input type="password" name="current_password" required autocomplete="current-password" class="{{ $input }}">
                    @error('current_password', 'password')<span class="text-sm text-err">{{ $message }}</span>@enderror
                </label>
            @else
                <p class="text-[14px] text-muted">{{ __('You sign in with Google. You can also set a password to sign in with your email address.') }}</p>
            @endif
            <label class="flex flex-col gap-1">
                <span class="font-semibold text-ink">{{ __('New password') }}</span>
                <input type="password" name="password" required autocomplete="new-password" class="{{ $input }}">
                @error('password', 'password')<span class="text-sm text-err">{{ $message }}</span>@enderror
            </label>
            <label class="flex flex-col gap-1">
                <span class="font-semibold text-ink">{{ __('Confirm password') }}</span>
                <input type="password" name="password_confirmation" required autocomplete="new-password" class="{{ $input }}">
            </label>
            <button type="submit" class="{{ $button }}">{{ $user->has_password ? __('Change password') : __('Set password') }}</button>
        </form>

        {{-- Zgody --}}
        <form method="POST" action="{{ $formUrl('consents') }}" class="{{ $card }} flex flex-col gap-4" data-account-form="consents">
            @csrf
            <h2 class="font-display text-[20px] font-semibold">{{ __('Consents') }}</h2>
            <div>
                <h3 class="font-semibold text-ink">{{ __('Accepted documents') }}</h3>
                @if ($documents === [])
                    <p class="mt-1 text-[14px] text-muted">{{ __('None') }}</p>
                @else
                    <ul class="mt-2 flex flex-col gap-1.5 text-[14px]">
                        @foreach ($documents as $event)
                            @php($document = $event->document)
                            <li>
                                <span class="font-medium">{{ $document?->fishery ? $document->fishery->name.' — ' : '' }}{{ $document?->variantFor(app()->getLocale())['title'] }}</span>
                                <span class="text-muted">· {{ __('version of :date', ['date' => $document?->effective_from?->format('d.m.Y')]) }} · {{ __('accepted on :date', ['date' => $event->occurred_at?->format('d.m.Y')]) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
            <fieldset>
                <legend class="font-semibold text-ink">{{ __('Fisherya marketing information') }}</legend>
                <p class="text-[13px] text-muted">{{ __('Fisherya may send me information about offers and news through the channels I select.') }}</p>
                <div class="mt-2 flex flex-col gap-2">
                    @foreach ($marketing as $channel => $allowed)
                        <label class="flex items-center gap-2">
                            <input type="checkbox" name="marketing[{{ $channel }}]" value="1" @checked($allowed)>
                            <span>{{ $channelLabels[$channel] ?? $channel }}</span>
                        </label>
                    @endforeach
                </div>
                <p class="mt-2 text-[13px] text-muted">{{ __('Each change is recorded with its date. Consents of fisheries and partners are not managed here.') }}</p>
            </fieldset>
            <button type="submit" class="{{ $button }}">{{ __('Save consents') }}</button>
        </form>

        {{-- Powiadomienia --}}
        <form method="POST" action="{{ $formUrl('notifications') }}" class="{{ $card }} flex flex-col gap-4" data-account-form="notifications">
            @csrf
            <h2 class="font-display text-[20px] font-semibold">{{ __('Notifications') }}</h2>
            <p class="text-[14px] text-muted">{{ __('Messages about your reservations.') }}</p>
            <div class="flex flex-col gap-2">
                <label class="flex items-center gap-2 text-muted">
                    <input type="checkbox" checked disabled>
                    <span>{{ __('Email — always on') }}</span>
                </label>
                @foreach ($notifications as $channel => $enabled)
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="notifications[{{ $channel }}]" value="1" @checked($enabled)>
                        <span>{{ $channelLabels[$channel] ?? $channel }}</span>
                    </label>
                @endforeach
            </div>
            <button type="submit" class="{{ $button }}">{{ __('Save') }}</button>
        </form>

        {{-- Połączone łowiska --}}
        <div class="{{ $card }} lg:col-span-2" data-account-fisheries>
            <h2 class="font-display text-[20px] font-semibold">{{ __('Linked fisheries') }}</h2>
            <p class="text-[14px] text-muted">{{ __('These fisheries see your account details.') }}</p>
            @if ($anglers->isEmpty())
                <p class="mt-3 text-[14px]">{{ __('Your account is not linked with any fishery yet.') }}</p>
            @else
                <ul class="mt-3 flex flex-col divide-y divide-line2 text-[14.5px]">
                    @foreach ($anglers as $angler)
                        @php($fisheryPhone = \App\Services\AnglerReservationView::fisheryPhone($angler, $user))
                        <li class="flex flex-wrap items-baseline justify-between gap-2 py-2">
                            <span class="font-medium">{{ $angler->fishery?->name }}</span>
                            <span class="text-[13.5px] text-muted">
                                @if ($fisheryPhone)
                                    {{ __('phone for the fishery: :phone (different from your profile)', ['phone' => $fisheryPhone]) }} ·
                                @endif
                                {{ __('since :date', ['date' => $angler->linked_at?->format('d.m.Y')]) }}
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>
@endsection
