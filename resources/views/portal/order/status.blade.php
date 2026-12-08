{{--
    Strona stanu zamówienia (zadanie 075, R163; 073 R104) — adres powrotu z płatności. TYLKO ODCZYT: pokazuje stan
    zapisany przez obsługę powiadomienia operatora, sama niczego nie zmienia. „Płatność w toku" odświeża się bez
    skryptu (meta refresh). Bez znacznika trybu demonstracyjnego (R63, R66).
    Zadanie 078 (R156): opłacone zamówienie to ekran POTWIERDZENIA zakupu — co kupiono (numer i stan rezerwacji albo
    pozwolenia), kwota, adres, na który poszedł mail, linki do „Moich rezerwacji" i „Moich pozwoleń". Pozycje z migawek
    (`OrderConfirmation::lines()`), bez rozbicia na doby. „Płatność w toku" istnieje tylko tutaj (073 R100, R104).
--}}
@extends('portal.layout', ['noCanonical' => true])

@php
    $stages = \App\Services\Orders\AnglerOrders::class;
    $headings = [
        $stages::STAGE_PAID => __('Thank you — the order is paid'),
        $stages::STAGE_PROCESSING => __('Payment in progress'),
        $stages::STAGE_AWAITING => __('The order is awaiting payment'),
        $stages::STAGE_EXPIRED => __('The time to pay has passed.'),
        $stages::STAGE_ABANDONED => __('This order was replaced or abandoned'),
        $stages::STAGE_FAILED => __('The order could not be completed'),
    ];
    $fisheryUrl = $order->fishery ? \App\Services\PortalRoutes::fisheryUrl($order->fishery) : null;
    // „Sprawdź termin ponownie" (073 R102): zamówienie z rezerwacją wraca do konfiguratora z tym samym wyborem (076).
    $configuratorState = \App\Services\Orders\OrderSummary::configuratorState($order);
    $againUrl = $order->fishery && $configuratorState ? \App\Services\PortalRoutes::stayPurchaseUrl($order->fishery, $configuratorState) : $fisheryUrl;
    $deadline = (string) $order->local($order->hold_expires_at)?->format('H:i');
@endphp

@section('title', __('Order :number', ['number' => $order->number]))
@section('description', __('Order :number', ['number' => $order->number]))

@if ($stage === $stages::STAGE_PROCESSING)
    @push('head')
        <meta http-equiv="refresh" content="5">
    @endpush
@endif

@section('content')
    <section class="mx-auto max-w-2xl px-4 py-10 sm:px-6" data-order-stage="{{ $stage }}">
        <p class="text-[11px] font-semibold uppercase tracking-[.14em] text-b600">{{ __('Order :number', ['number' => $order->number]) }}</p>
        @php($positionName = $stage === $stages::STAGE_PAID ? \App\Services\Orders\OrderConfirmation::positionName($order) : null)
        <h1 class="mt-1 font-display text-[28px] font-semibold leading-tight tracking-tight">{{ $positionName !== null ? __(':position is yours', ['position' => $positionName]) : $headings[$stage] }}</h1>
        <p class="mt-1 text-ink2">{{ $order->fishery?->name }}</p>

        @if (session('order_notice'))
            <p class="mt-5 rounded-md bg-warn-bg px-4 py-3 text-[14px] text-warn" role="status" data-order-notice>{{ session('order_notice') }}</p>
        @endif

        @if ($stage === $stages::STAGE_PAID)
            <p class="mt-5 rounded-md bg-ok-bg px-4 py-3 text-[14.5px] text-ok" role="status" data-order-paid>
                {{ __('Paid :amount.', ['amount' => \App\Services\AmountFormatter::forVisitor((int) $order->total_cents, $order->currency)]) }}
                {{ __('We sent the confirmation to :email.', ['email' => $email]) }}
            </p>
        @elseif ($stage === $stages::STAGE_PROCESSING)
            <p class="mt-5 rounded-md border border-line bg-surface px-4 py-3 text-[14.5px] text-ink" role="status">{{ __('We are waiting for the payment confirmation. This page refreshes by itself.') }} {{ __('Your choice stays held for you.') }}</p>
        @elseif ($stage === $stages::STAGE_AWAITING)
            <p class="mt-5 rounded-md border border-line bg-surface px-4 py-3 text-[14.5px] text-ink" role="status">{{ __('The term is held until :time.', ['time' => $deadline]) }}</p>
        @elseif ($stage === $stages::STAGE_FAILED)
            <p class="mt-5 rounded-md bg-err-bg px-4 py-3 text-[14.5px] text-err" role="status">{{ __('The purchase was not completed. Contact the fishery to settle the payment.') }}</p>
        @else
            <p class="mt-5 rounded-md bg-warn-bg px-4 py-3 text-[14.5px] text-warn" role="status">{{ __('The held term was released and nothing was bought.') }}</p>
        @endif

        <dl class="mt-6 flex flex-col gap-2 rounded-md border border-line bg-white p-5 text-[14.5px]">
            @foreach ($lines as $line)
                <div class="flex justify-between gap-3" data-order-line="{{ $line['kind'] }}">
                    <dt>
                        <span class="font-semibold">{{ $line['title'] }}</span>
                        @if ($line['status'] !== null)
                            <span class="ms-1 rounded-full bg-ok-bg px-2 py-0.5 text-[12px] font-semibold text-ok" data-order-line-status>{{ $line['status'] }}</span>
                        @endif
                        <span class="block text-[13.5px] text-muted">{{ collect([$line['subtitle'], $line['reference']])->filter()->implode(' · ') }}</span>
                    </dt>
                    <dd class="whitespace-nowrap">{{ \App\Services\AmountFormatter::forVisitor($line['amount_cents'], $order->currency) }}</dd>
                </div>
            @endforeach
            <div class="flex justify-between gap-3 border-t border-line pt-2 font-semibold">
                <dt>{{ __('Total') }}</dt>
                <dd class="whitespace-nowrap">{{ \App\Services\AmountFormatter::forVisitor((int) $order->total_cents, $order->currency) }}</dd>
            </div>
        </dl>

        <div class="mt-6 flex flex-wrap gap-3">
            @if ($stage === $stages::STAGE_PAID)
                <a href="{{ \App\Services\PortalRoutes::accountUrl('reservations') }}" class="rounded-md bg-b600 px-5 py-2.5 font-semibold text-white hover:bg-b700" data-order-my-reservations>{{ __('My reservations') }}</a>
                <a href="{{ \App\Services\PortalRoutes::accountUrl('permits') }}" class="rounded-md border border-line bg-white px-5 py-2.5 font-semibold text-ink" data-order-my-permits>{{ __('My permits') }}</a>
            @elseif ($stage === $stages::STAGE_PROCESSING && $payment?->status === \App\Enums\PaymentState::Started && filled($payment->redirect_url))
                <a href="{{ $payment->redirect_url }}" class="rounded-md bg-b600 px-5 py-2.5 font-semibold text-white hover:bg-b700" data-order-continue>{{ __('Continue to payment') }}</a>
            @elseif ($stage === $stages::STAGE_AWAITING)
                {{-- Zamówienie czeka na „Przejdź do płatności" — wejście z powrotem na podsumowanie (zadanie 077). --}}
                <a href="{{ \App\Services\PortalRoutes::orderUrl('summary', $order->routeNumber()) }}" class="rounded-md bg-b600 px-5 py-2.5 font-semibold text-white hover:bg-b700" data-order-summary-link>{{ __('Back to the summary') }}</a>
            @elseif ($againUrl && in_array($stage, [$stages::STAGE_EXPIRED, $stages::STAGE_ABANDONED], true))
                <a href="{{ $againUrl }}" data-order-again class="rounded-md bg-b600 px-5 py-2.5 font-semibold text-white hover:bg-b700">{{ __('Check the term again') }}</a>
            @elseif ($fisheryUrl && $stage === $stages::STAGE_FAILED)
                <a href="{{ $fisheryUrl }}" class="rounded-md border border-line bg-white px-5 py-2.5 font-semibold text-ink">{{ __('Fishery page') }}</a>
            @endif
        </div>
    </section>
@endsection
