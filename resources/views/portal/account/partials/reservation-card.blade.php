{{--
    Karta rezerwacji w „Moich rezerwacjach" (zadanie 066, makieta ekran 2). Kwota z zamrożonych warunków (uzgodniona,
    jeśli operator ją ustalił). „Potwierdź" (M2) dla rezerwacji czekającej na potwierdzenie wędkarza.
    Pobyt opisuje `StayDescription` z ZAPISANEGO przedziału rezerwacji — z godzinami przyjazdu i wyjazdu (zadanie 080,
    R281). Parametr: `$reservation`.
--}}
@php
    $terms = $reservation->terms;
    $start = $reservation->local($reservation->starts_at)?->locale(app()->getLocale());
    $stay = \App\Services\StayDescription::ofReservation($reservation);
    $payment = \App\Services\AnglerReservationView::paymentLabel($reservation);
    $refundPercent = \App\Services\AnglerReservationView::refundPercentAfterCancellation($reservation);
    $details = \App\Services\PortalRoutes::accountUrl('reservation', null, $reservation->getKey());
@endphp
<article class="flex flex-col gap-4 rounded-md border border-line bg-white p-4 sm:flex-row sm:items-center" data-account-reservation="{{ $reservation->getKey() }}">
    <div class="flex size-14 shrink-0 flex-col items-center justify-center rounded-md bg-b50 text-b700">
        <span class="font-display text-[20px] font-semibold leading-none">{{ $start?->format('j') }}</span>
        <span class="text-[11px] font-semibold uppercase">{{ $start?->isoFormat('MMM') }}</span>
    </div>

    <div class="min-w-0 flex-1">
        <h3 class="font-semibold text-ink">
            {{ $reservation->fishery?->name }} · {{ $terms?->position_snapshot['name'] ?? $reservation->position?->name ?? $reservation->kind->label() }}@if ($reservation->isDay() && $reservation->kind->hasPosition()) · {{ $reservation->kind->label() }}@endif
        </h3>
        <p class="text-[13.5px] text-muted">
            <span data-account-stay>{{ $stay?->line() ?? trans_choice(':count night|:count nights', $reservation->nights, ['count' => $reservation->nights]) }}</span>
            @if ($terms)
                · {{ trans_choice(':count angler|:count anglers', $terms->anglers, ['count' => $terms->anglers]) }}
                @if ($terms->companions > 0)
                    + {{ trans_choice(':count companion|:count companions', $terms->companions, ['count' => $terms->companions]) }}
                @endif
            @endif
            @if ($reservation->cancelled_at && $refundPercent !== null)
                · {{ __('cancelled on :date', ['date' => $reservation->local($reservation->cancelled_at)?->format('d.m.Y')]) }}
                · {{ __('refund :percent%', ['percent' => $refundPercent]) }}
            @endif
        </p>
        <div class="mt-2 flex flex-wrap gap-2">
            @include('portal.account.partials.tag', ['label' => \App\Services\AnglerReservationView::statusLabel($reservation), 'tone' => \App\Services\AnglerReservationView::statusTone($reservation)])
            @if ($payment)
                @include('portal.account.partials.tag', ['label' => $payment, 'tone' => $reservation->payment_status === \App\Enums\PaymentStatus::Paid ? 'ok' : 'muted'])
            @endif
        </div>
    </div>

    <div class="flex items-center gap-3 sm:flex-col sm:items-end">
        @if ($terms)
            <span class="font-semibold text-ink">{{ \App\Services\AmountFormatter::forVisitor($terms->total_cents, $terms->currency) }}</span>
        @endif
        <div class="flex gap-2">
            @if (\App\Services\AnglerReservationView::canConfirm($reservation))
                <form method="POST" action="{{ route(\App\Services\PortalRoutes::accountRouteName('reservation', app()->getLocale()).'.confirm', ['reservation' => $reservation->getKey()]) }}">
                    @csrf
                    <button type="submit" class="rounded-md bg-b600 px-3.5 py-1.5 text-[13.5px] font-semibold text-white hover:bg-b700">{{ __('Confirm') }}</button>
                </form>
            @endif
            <a href="{{ $details }}" class="rounded-md border border-line px-3.5 py-1.5 text-[13.5px] font-semibold text-ink hover:border-b300">{{ __('Details') }}</a>
        </div>
    </div>
</article>
