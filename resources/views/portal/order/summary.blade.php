{{--
    Wspólne podsumowanie zamówienia (zadanie 077, makieta 073 §5) — JEDEN ekran dla zamówienia z rezerwacją,
    z pozwoleniem i z obojgiem. Kolejność: dane dla łowiska → „Zanim zapłacisz" (obowiązki informacyjne) → dokumenty →
    zamówienie z rozbiciem → termin blokady → „Przejdź do płatności" i „Zmień wybór".

    ⚠️ Widok niczego nie liczy i niczego nie rozstrzyga: pozycje i zasady zwrotu układa `OrderSummary` z zamrożonych
    migawek, braki (`$needsPhone`, `$missing`, `$documents`) — `OrderCheckout`. Te same warunki serwer sprawdza przy
    POST-cie płatności; formularz jest tylko podpowiedzią.
    ⚠️ Oznaczenie trybu demonstracyjnego żyje wyłącznie tutaj i na stronie atrapy płatności (075 R66).
    Licznik bez skryptu: godzina końca blokady w strefie łowiska + odświeżenie strony po terminie (meta refresh) —
    zamówienie po terminie pokazuje strona stanu („Sprawdź termin ponownie").
--}}
@extends('portal.layout', ['noCanonical' => true])

@use('App\Services\PortalRoutes')
@use('App\Services\AmountFormatter')
@use('App\Enums\AnglerDataField')
@php
    $locale = app()->getLocale();
    $number = $order->routeNumber();
    $fishery = $order->fishery;
    $company = $fishery?->company?->name;
    $party = filled($company) ? $fishery?->name.' ('.$company.')' : (string) $fishery?->name;
    $deadline = (string) $order->local($order->hold_expires_at)?->format('H:i');
    $money = fn (int $cents): string => AmountFormatter::forVisitor($cents, $order->currency);
    $incomplete = $needsPhone || $missing !== [];
    $missingCard = in_array(AnglerDataField::CardNumber, $missing, true);
    $missingPhoto = in_array(AnglerDataField::Photo, $missing, true);
    $box = 'rounded-md border border-line bg-white p-5';
    $input = 'rounded-md border border-line bg-white px-3 py-2';
@endphp

@section('title', __('Order summary'))
@section('description', __('Order summary'))

@push('head')
    <meta http-equiv="refresh" content="{{ $secondsLeft + 2 }}">
@endpush

@section('content')
    <section class="mx-auto max-w-2xl px-4 py-10 sm:px-6" data-order-summary="{{ $order->number }}">
        @if ($demo)
            <p class="mb-5 inline-block rounded-md bg-a100 px-3 py-1.5 text-[12px] font-bold uppercase tracking-[.12em] text-a800" data-demo-mode>{{ __('Demo mode — payments are simulated') }}</p>
        @endif

        <p class="text-[11px] font-semibold uppercase tracking-[.14em] text-b600">{{ __('Order :number', ['number' => $order->number]) }}</p>
        <h1 class="mt-1 font-display text-[28px] font-semibold leading-tight tracking-tight">{{ __('Order summary') }}</h1>
        <p class="mt-1 text-ink2">{{ implode(' · ', array_filter([$fishery?->name, $company])) }}</p>

        @if (session('order_saved'))
            <p class="mt-5 rounded-md bg-ok-bg px-4 py-3 text-[14px] text-ok" role="status" data-order-saved>{{ session('order_saved') }}</p>
        @endif

        {{-- ============ Twoje dane dla łowiska ============ --}}
        <div class="{{ $box }} mt-6" data-summary-details>
            <h2 class="font-display text-[19px] font-semibold">{{ __('Your details for the fishery') }}</h2>
            <p class="mt-1 text-[14px] text-ink2">{{ __('The fishery :fishery is the party to the contract and will see these details to carry out the purchase.', ['fishery' => (string) $fishery?->name]) }}</p>

            <dl class="mt-4 flex flex-col gap-2 text-[14.5px]">
                <div class="flex flex-wrap justify-between gap-x-3"><dt class="text-muted">{{ __('First and last name') }}</dt><dd class="font-semibold">{{ trim($user->name.' '.$user->surname) }}</dd></div>
                <div class="flex flex-wrap justify-between gap-x-3"><dt class="text-muted">{{ __('Email') }}</dt><dd class="font-semibold">{{ $user->email }}</dd></div>
                <div class="flex flex-wrap justify-between gap-x-3"><dt class="text-muted">{{ __('Phone') }}</dt><dd class="font-semibold">{{ $needsPhone ? __('missing — needed for the purchase') : $user->phone }}</dd></div>
                @foreach ($required as $field)
                    <div class="flex flex-wrap justify-between gap-x-3" data-required-field="{{ $field->value }}">
                        <dt class="text-muted">{{ $field->label() }}</dt>
                        <dd class="font-semibold">
                            @if (in_array($field, $missing, true))
                                {{ __('missing — required by the fishery') }}
                            @elseif ($field === AnglerDataField::CardNumber)
                                {{ $profile?->card_number }}
                            @else
                                {{ __('added') }}
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>

            @error('phone')<p class="mt-3 text-sm text-err" data-summary-error="phone">{{ $message }}</p>@enderror
            @error('details')<p class="mt-3 text-sm text-err" data-summary-error="details">{{ $message }}</p>@enderror

            @if ($incomplete)
                <form method="POST" action="{{ PortalRoutes::orderUrl('details', $number) }}" enctype="multipart/form-data" class="mt-4 flex flex-col gap-4 border-t border-line pt-4" data-summary-details-form>
                    @csrf
                    @if ($needsPhone)
                        <label class="flex flex-col gap-1">
                            <span class="font-semibold text-ink">{{ __('Phone') }}</span>
                            <input type="tel" name="phone" value="{{ old('phone') }}" maxlength="30" required autocomplete="tel" class="{{ $input }}">
                            <span class="text-[13px] text-muted">{{ __('The fishery needs it to contact you about the purchase.') }}</span>
                        </label>
                    @endif
                    @if ($missingCard)
                        <label class="flex flex-col gap-1">
                            <span class="font-semibold text-ink">{{ AnglerDataField::CardNumber->label() }}</span>
                            <input type="text" name="card_number" value="{{ old('card_number') }}" maxlength="{{ \App\Services\AnglerDataSharing::CARD_NUMBER_MAX }}" required autocomplete="off" class="{{ $input }}">
                            @error('card_number')<span class="text-sm text-err">{{ $message }}</span>@enderror
                        </label>
                    @endif
                    @if ($missingPhoto)
                        <label class="flex flex-col gap-1">
                            <span class="font-semibold text-ink">{{ AnglerDataField::Photo->label() }}</span>
                            <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required class="text-[14px]">
                            <span class="text-[13px] text-muted">{{ __('JPG, PNG or WebP, up to 5 MB. Face straight on, without sunglasses.') }}</span>
                            @error('photo')<span class="text-sm text-err">{{ $message }}</span>@enderror
                        </label>
                    @endif
                    <button type="submit" class="self-start rounded-md bg-b600 px-5 py-2.5 font-semibold text-white hover:bg-b700">{{ __('Save') }}</button>
                    <p class="text-[13px] text-muted">{{ __('We will also save them in your account.') }}</p>
                </form>
            @elseif ($required !== [])
                <p class="mt-3 text-[13px] text-muted">{{ __('The fishery requires these details — it will get them when the order is paid.') }}</p>
            @endif
        </div>

        {{-- ============ Zanim zapłacisz — obowiązki informacyjne ============ --}}
        <div class="{{ $box }} mt-5 flex flex-col gap-3 text-[14px] text-ink2" data-summary-obligations>
            <h2 class="font-display text-[19px] font-semibold text-ink">{{ __('Before you pay') }}</h2>
            <p>
                <b class="text-ink">{{ __('The party to the contract is the fishery :fishery', ['fishery' => $party]) }}.</b>
                {{ __('Fisherya is an intermediary in the sale and does not provide the fishing service.') }}
            </p>
            <div>
                <b class="text-ink">{{ __('Refund rules for this purchase:') }}</b>
                <ul class="mt-1 list-disc pl-5">
                    @foreach ($refundRules as $rule)
                        <li data-refund-rule>{{ $rule['title'] }} — {{ implode('; ', $rule['rules']) }}</li>
                    @endforeach
                </ul>
            </div>
            <p><b class="text-ink">{{ __('The right to withdraw from the contract does not apply') }}</b> — {{ __('it is a leisure service provided on a specified date or in a specified period.') }}</p>
            <p><b class="text-ink">{{ __('Who is responsible for what:') }}</b> {{ __('carrying out the stay and the permit, refunds and complaints — the fishery; the portal and the payments — Fisherya.') }}</p>
        </div>

        {{-- „Zmień wybór" jest osobnym formularzem — przycisk w formularzu płatności wskazuje go przez `form`. --}}
        <form method="POST" action="{{ PortalRoutes::orderUrl('abandon', $number) }}" id="order-abandon">
            @csrf
        </form>

        <form method="POST" action="{{ PortalRoutes::orderUrl('payment', $number) }}" class="mt-5 flex flex-col gap-5" data-summary-payment-form>
            @csrf

            {{-- ============ Dokumenty ============ --}}
            @if ($documents !== [])
                <div data-summary-documents>
                    @include('portal.reservation.partials.consents', ['documents' => $documents, 'heading' => __('Documents')])
                    <p class="mt-2 text-[12.5px] text-muted">{{ __('We show the documents at the first purchase at the fishery or when their version has changed.') }}</p>
                </div>
            @endif

            {{-- ============ Zamówienie ============ --}}
            <div class="{{ $box }}" data-summary-items>
                <h2 class="font-display text-[19px] font-semibold">{{ __('Order') }}</h2>
                <ul class="mt-3 flex flex-col divide-y divide-line2 text-[14.5px]">
                    @foreach ($lines as $line)
                        <li class="py-3" data-summary-line="{{ $line['kind'] }}">
                            <div class="flex justify-between gap-3">
                                <b>{{ $line['title'] }}</b>
                                <span class="whitespace-nowrap font-semibold">{{ $money($line['amount_cents']) }}</span>
                            </div>
                            @if ($line['subtitle'] !== '')
                                <p class="text-[13.5px] text-muted">{{ $line['subtitle'] }}</p>
                            @endif
                            @if ($line['details'] !== [])
                                <details class="mt-1.5">
                                    <summary class="cursor-pointer text-[13px] font-semibold text-b700">{{ __('Price breakdown') }}</summary>
                                    <dl class="mt-1.5 flex flex-col gap-1 text-[13.5px] text-ink2">
                                        @foreach ($line['details'] as $detail)
                                            <div class="flex justify-between gap-3"><dt>{{ $detail['label'] }}</dt><dd class="whitespace-nowrap">{{ $money($detail['amount_cents']) }}</dd></div>
                                        @endforeach
                                    </dl>
                                </details>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <div class="flex justify-between gap-3 border-t border-line pt-3 text-[16px] font-semibold">
                    <span>{{ __('To pay') }}</span>
                    <span class="whitespace-nowrap" data-summary-total>{{ $money((int) $order->total_cents) }}</span>
                </div>
                <p class="mt-1 text-[12.5px] text-muted">{{ __('The price from the order holds until the payment.') }}</p>
            </div>

            <p class="rounded-md border border-line bg-surface px-4 py-3 text-[14.5px] text-ink" role="status" data-summary-deadline>{{ __('We hold your choice until :time.', ['time' => $deadline]) }}</p>

            <div class="flex flex-wrap items-center gap-3">
                <button type="submit" class="rounded-md bg-b600 px-6 py-3 text-[16px] font-semibold text-white hover:bg-b700" data-summary-pay>{{ __('Continue to payment') }}</button>
                <button type="submit" form="order-abandon" formnovalidate class="rounded-md border border-line bg-white px-5 py-3 font-semibold text-ink" data-summary-abandon>{{ __('Change the choice') }}</button>
            </div>
            @if ($incomplete)
                <p class="text-[13px] text-muted" data-summary-incomplete>{{ __('Fill in the missing details above first — then you can pay.') }}</p>
            @endif
            <p class="text-[13px] text-muted">{{ __('Changing the choice releases the hold.') }}</p>
        </form>
    </section>
@endsection
