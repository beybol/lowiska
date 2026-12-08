{{--
    „Dane dodatkowe" w koncie wędkarza (zadanie 072, makieta ekran 1): numer karty wędkarskiej i zdjęcie (lista pól
    zamknięta, R22) oraz „Komu udostępniasz te dane" (R27). Każde pole zapisuje się osobnym formularzem. Usunięcie pola
    udostępnianego połączonemu łowisku — odmowa z nazwą łowiska (R28, bez zdania o odłączeniu konta — R90).
    Dane i reguły wyłącznie z `AnglerDataSharing`; zdjęcie przez trasę z autoryzacją (R94), nigdy publiczny adres.
--}}
@extends('portal.layout', ['noCanonical' => true])

@php
    $input = 'rounded-md border border-line bg-white px-3 py-2';
    $card = 'rounded-md border border-line bg-white p-5';
    $button = 'self-start rounded-md bg-b600 px-5 py-2.5 font-semibold text-white hover:bg-b700';
    $formUrl = fn (string $form): string => route(\App\Services\PortalRoutes::accountRouteName('details', app()->getLocale()).'.'.$form);
    $hasPhoto = $profile?->has(\App\Enums\AnglerDataField::Photo) ?? false;
@endphp

@section('title', __('Additional details'))
@section('description', __('Additional details'))

@section('content')
    @include('portal.account.partials.hero', ['active' => 'details'])

    @if (session('account_blocked'))
        <div class="mx-auto max-w-5xl px-4 pt-6 sm:px-6">
            <div class="rounded-md border border-line bg-warn-bg px-4 py-3 text-[14px] text-a800" role="alert" data-account-blocked>{{ session('account_blocked') }}</div>
        </div>
    @endif

    <section class="mx-auto grid max-w-5xl gap-6 px-4 py-8 sm:px-6 lg:grid-cols-[1.4fr_1fr]">
        <div class="flex flex-col gap-6">
            {{-- Karta wędkarska --}}
            <form method="POST" action="{{ $formUrl('card') }}" class="{{ $card }} flex flex-col gap-4" data-account-form="card">
                @csrf
                <div>
                    <h2 class="font-display text-[20px] font-semibold">{{ __('Fishing card') }}</h2>
                    <p class="text-[14px] text-muted">{{ __('Some fisheries require the fishing card number.') }}</p>
                </div>
                <label class="flex flex-col gap-1">
                    <span class="font-semibold text-ink">{{ __('Fishing card number') }}</span>
                    <input type="text" name="card_number" value="{{ old('card_number', $profile?->card_number) }}" maxlength="{{ \App\Services\AnglerDataSharing::CARD_NUMBER_MAX }}" autocomplete="off" class="{{ $input }}">
                    <span class="text-[13px] text-muted">{{ __('You enter it yourself — we do not check it in any register. Carry the card with you at the fishery.') }}</span>
                    @error('card_number', 'card')<span class="text-sm text-err">{{ $message }}</span>@enderror
                </label>
                <button type="submit" class="{{ $button }}">{{ __('Save') }}</button>
            </form>

            {{-- Zdjęcie --}}
            <div class="{{ $card }} flex flex-col gap-4" data-account-form="photo">
                <div>
                    <h2 class="font-display text-[20px] font-semibold">{{ __('Photo') }}</h2>
                    <p class="text-[14px] text-muted">{{ __('The fishery can compare it with the person at the position during a check.') }}</p>
                </div>
                <div class="flex flex-wrap items-center gap-4">
                    @if ($hasPhoto)
                        <img src="{{ route(\App\Services\PortalRoutes::accountRouteName('details', app()->getLocale()).'.photo', ['v' => $profile->photo_updated_at?->getTimestamp()]) }}"
                             alt="{{ __('Your photo') }}" class="size-24 rounded-md border border-line object-cover" width="96" height="96" data-account-photo>
                    @else
                        <div class="grid size-24 place-items-center rounded-md border border-dashed border-line text-[13px] text-muted">{{ __('No photo') }}</div>
                    @endif
                    <form method="POST" action="{{ $formUrl('photo-save') }}" enctype="multipart/form-data" class="flex flex-col gap-2">
                        @csrf
                        <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required class="text-[14px]">
                        <button type="submit" class="{{ $button }}">{{ $hasPhoto ? __('Change photo') : __('Add photo') }}</button>
                    </form>
                    @if ($hasPhoto)
                        <form method="POST" action="{{ $formUrl('photo-remove') }}">
                            @csrf
                            <button type="submit" class="rounded-md border border-line bg-white px-4 py-2.5 font-semibold text-ink">{{ __('Remove') }}</button>
                        </form>
                    @endif
                </div>
                <p class="text-[13px] text-muted">{{ __('JPG, PNG or WebP, up to 5 MB. Face straight on, without sunglasses.') }}</p>
                @error('photo', 'photo')<span class="text-sm text-err">{{ $message }}</span>@enderror
            </div>
        </div>

        {{-- Komu udostępniasz --}}
        <div class="{{ $card }} self-start" data-account-shares>
            <h2 class="font-display text-[20px] font-semibold">{{ __('Who you share these details with') }}</h2>
            <p class="text-[14px] text-muted">{{ __('Fisheries linked with your account to which you gave the details when linking or buying.') }}</p>
            @if ($shares === [])
                <p class="mt-3 text-[14px]">{{ __('Your account is not linked with any fishery yet.') }}</p>
            @else
                <ul class="mt-3 flex flex-col divide-y divide-line2 text-[14px]">
                    @foreach ($shares as $share)
                        <li class="flex flex-col gap-1 py-2.5" data-account-share>
                            <span class="font-medium">{{ $share['fishery'] }}</span>
                            @if ($share['shared'] === [] && $share['pending'] === [])
                                <span class="text-muted">{{ __('does not require additional details') }}</span>
                            @endif
                            @foreach ($share['shared'] as $field => $since)
                                <span class="text-ink2">{{ \App\Enums\AnglerDataField::from($field)->label() }} · {{ __('since :date', ['date' => $since?->format('d.m.Y')]) }}</span>
                            @endforeach
                            @foreach ($share['pending'] as $field)
                                <span class="text-muted">{{ $field->label() }} · {{ __('required, not shared yet — you share it with your next online purchase') }}</span>
                            @endforeach
                        </li>
                    @endforeach
                </ul>
            @endif
            <p class="mt-3 text-[13px] text-muted">{{ __('Changing the details does not change the copy saved with permits you have already bought — the fishery sees it as it was at the time of purchase.') }}</p>
        </div>
    </section>
@endsection
