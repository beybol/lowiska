{{--
    Wiersz pozwolenia w „Moich pozwoleniach" (zadanie 068, makieta ekran 1) — czekające na potwierdzenie, pozwolenia dla
    dzieci i historia. Oczekujące: „Potwierdź" i „To nie ja" (R16) — POST z CSRF, relacja sprawdzana pod blokadą.
    Parametry: `$permit`, `$past` (historia — wyszarzone).
--}}
@php
    $locale = app()->getLocale();
    $pending = $permit->status === \App\Enums\PermitPurchaseStatus::Pending;
    $title = $permit->permit_name.($permit->is_for_child && $permit->child_name ? ' · '.$permit->child_name : '');
    $reservationsCount = $past ? (int) ($permit->reservations_count ?? 0) : 0;
@endphp
<article @class(['flex flex-wrap items-center gap-3 rounded-[14px] border border-line bg-white px-4 py-3.5', 'opacity-75' => $past]) data-account-permit="{{ $permit->getKey() }}">
    <div class="min-w-[220px] flex-1">
        <h3 class="font-semibold text-ink">{{ $title }}</h3>
        <p class="text-[13px] text-muted">
            {{ __('valid :season', ['season' => $permit->seasonLabel()]) }} · {{ __('No. :number', ['number' => $permit->number]) }} · {{ $permit->fishery?->name }}
            @if ($permit->is_for_child)
                · {{ __('fishes under your care') }}
            @endif
            @if ($reservationsCount > 0)
                · {{ trans_choice(':count reservation with the permit|:count reservations with the permit', $reservationsCount, ['count' => $reservationsCount]) }}
            @endif
        </p>
        @if (($unpaid = \App\Services\Permits\AnglerPermitView::unpaidNotice($permit)) !== null)
            <p class="mt-1 text-[13px] font-semibold text-warn" data-permit-unpaid>{{ $unpaid }}</p>
        @endif
    </div>
    @include('portal.account.partials.tag', ['label' => \App\Services\Permits\AnglerPermitView::statusLabel($permit), 'tone' => \App\Services\Permits\AnglerPermitView::statusTone($permit)])
    {{-- Płatność (087) — osobny wymiar; nieopłacone żywe nie daje uprawnień. --}}
    <span data-permit-payment="{{ $permit->payment_status->value }}">@include('portal.account.partials.tag', ['label' => __('Payment').': '.$permit->payment_status->label(), 'tone' => \App\Services\Permits\AnglerPermitView::paymentTone($permit)])</span>
    <div class="flex flex-wrap gap-2">
        @if ($pending)
            <form method="POST" action="{{ route(\App\Services\PortalRoutes::accountRouteName('permit', $locale).'.confirm', ['permit' => $permit->getKey()]) }}">
                @csrf
                <button type="submit" class="rounded-md bg-b600 px-3.5 py-1.5 text-[13.5px] font-semibold text-white hover:bg-b700">{{ __('Confirm') }}</button>
            </form>
            <form method="POST" action="{{ route(\App\Services\PortalRoutes::accountRouteName('permit', $locale).'.not-me', ['permit' => $permit->getKey()]) }}">
                @csrf
                <button type="submit" class="rounded-md border border-line bg-white px-3.5 py-1.5 text-[13.5px] font-semibold text-ink hover:border-b300">{{ __('This is not me') }}</button>
            </form>
        @endif
        <a href="{{ \App\Services\PortalRoutes::accountUrl('permit', null, $permit->getKey()) }}" class="rounded-md border border-line px-3.5 py-1.5 text-[13.5px] font-semibold text-ink hover:border-b300">{{ __('Details') }}</a>
    </div>
</article>
