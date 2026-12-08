{{--
    Strona atrapy płatności (zadanie 075, makieta 075 sekcja 2; R60, R66, R160) — „bramka" trybu demonstracyjnego.
    Celowo inna niż portal: pomarańczowa ramka i napis o trybie demonstracyjnym, żeby nikt nie wziął jej za prawdziwą
    płatność. Jeden przycisk „Zapłać" (bez symulacji odmowy i porzucenia); po terminie blokady — komunikat zamiast
    przycisku i powrót do łowiska. Oznaczenie trybu demonstracyjnego żyje tylko tutaj i w koszyku (zadanie 077).
--}}
@extends('portal.layout', ['noCanonical' => true])

@section('title', __('Demo payment'))
@section('description', __('Demo payment'))

@section('content')
    @php
        $fisheryUrl = $order->fishery ? \App\Services\PortalRoutes::fisheryUrl($order->fishery) : null;
    @endphp
    <section class="mx-auto max-w-xl px-4 py-12 sm:px-6">
        <div class="rounded-lg border-4 border-a500 bg-white p-6 text-center sm:p-8" data-demo-payment>
            <p class="inline-block rounded-md bg-a100 px-3 py-1.5 text-[12px] font-bold uppercase tracking-[.12em] text-a800" data-demo-mode>{{ __('Demo mode — simulated payment') }}</p>

            <p class="mt-6 font-display text-[40px] font-semibold leading-none tracking-tight" data-demo-amount>{{ \App\Services\AmountFormatter::forVisitor((int) $payment->amount_cents, $payment->currency) }}</p>

            <dl class="mx-auto mt-6 flex max-w-sm flex-col gap-2 text-left text-[14.5px]">
                <div class="flex justify-between gap-3"><dt class="text-muted">{{ __('Recipient') }}</dt><dd class="text-right font-semibold">{{ $payment->recipient_name ?? '—' }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-muted">{{ __('Order') }}</dt><dd class="text-right font-semibold">{{ $order->number }}</dd></div>
            </dl>

            <p class="mt-5 text-[14px] text-muted">{{ __('No money will be charged.') }}</p>

            @if ($expired)
                <p class="mt-6 rounded-md bg-warn-bg px-4 py-3 text-[14px] text-warn" role="status" data-demo-expired>{{ __('The time to pay has passed.') }}</p>
                @if ($fisheryUrl)
                    <a href="{{ $fisheryUrl }}" class="mt-4 inline-block rounded-md border border-line bg-white px-5 py-2.5 font-semibold text-ink">{{ __('Check the term again') }}</a>
                @endif
            @else
                <form method="POST" action="{{ route(\App\Services\PortalRoutes::orderRouteName('demo-payment', app()->getLocale()).'.pay', ['order' => $order->routeNumber()]) }}" class="mt-6">
                    @csrf
                    <button type="submit" class="w-full rounded-md bg-a600 px-5 py-3 text-[16px] font-semibold text-white hover:bg-a700">{{ __('Pay') }}</button>
                </form>
                <p class="mt-3 text-[13px] text-muted">{{ __('The term is held until :time.', ['time' => (string) $order->local($order->hold_expires_at)?->format('H:i')]) }}</p>
            @endif
        </div>
    </section>
@endsection
