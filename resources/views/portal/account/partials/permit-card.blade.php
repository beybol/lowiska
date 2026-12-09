{{--
    Karta aktywnego pozwolenia w „Moich pozwoleniach" (zadanie 068, makieta ekran 1). Nazwa, sezon i zakres łowisk
    z danych ZAMROŻONYCH w zakupie; pozostały limit — `AnglerPermitView::limits()` (to samo liczenie co zapis
    rezerwacji). Rodzaj bez limitów — bez pasków, „bez limitu rezerwacji" (R18). „Zarezerwuj stanowisko" prowadzi do
    strony łowiska sprzedaży (R88). Nieopłacone (087) — bez pasków, z informacją o braku uprawnień. Parametr: `$permit`.
--}}
@php
    $limits = \App\Services\Permits\AnglerPermitView::limits($permit);
    $unpaid = \App\Services\Permits\AnglerPermitView::unpaidNotice($permit);
    $scope = $permit->coveredFisheries->pluck('name')->sort()->values();
    $fisheryUrl = $permit->fishery?->isPublished() ? \App\Services\PortalRoutes::fisheryUrl($permit->fishery) : null;
    $percent = fn (array $limit): int => $limit['max'] > 0 ? (int) min(100, round(100 * $limit['used'] / $limit['max'])) : 100;
@endphp
<article class="relative overflow-hidden rounded-[18px] bg-gradient-to-br from-b800 to-b600 px-5 py-5 text-white sm:px-6" data-account-permit="{{ $permit->getKey() }}">
    <span class="inline-flex rounded-full bg-white/15 px-2.5 py-0.5 text-[12px] font-semibold">{{ __('Long-term permit') }} · {{ __('No. :number', ['number' => $permit->number]) }}</span>
    <h3 class="mt-2.5 font-display text-[22px] font-semibold leading-tight">{{ $permit->permit_name }}</h3>
    <p class="mt-0.5 text-[13.5px] text-b200">
        {{ $scope->implode(', ') }} · {{ __('valid :season', ['season' => $permit->seasonLabel()]) }} · {{ __('bought at: :fishery', ['fishery' => $permit->fishery?->name]) }}
    </p>
    <p class="mt-2 text-[13px]" data-permit-payment="{{ $permit->payment_status->value }}">{{ __('Payment') }}: <b>{{ $permit->payment_status->label() }}</b></p>

    @if ($unpaid !== null)
        <p class="mt-3 rounded-md bg-white/15 px-3 py-2 text-[13.5px] font-semibold" data-permit-unpaid>{{ $unpaid }}</p>
    @elseif ($limits === null)
        <p class="mt-3 text-[13.5px] font-semibold" data-permit-unlimited>{{ __('no reservation limit') }}</p>
    @else
        <div class="mt-4 grid gap-4 sm:grid-cols-2" data-permit-limits>
            @if ($limits['active'])
                <div data-permit-limit="active">
                    <b class="font-display text-[26px] font-semibold">{{ $limits['active']['left'] }}</b>
                    <small class="block text-[12.5px] text-b200">{{ __('of :max active reservations at a time left (:used in use)', ['max' => $limits['active']['max'], 'used' => $limits['active']['used']]) }}</small>
                    <div class="mt-1.5 h-1.5 rounded-full bg-white/25"><div class="h-1.5 rounded-full bg-a500" style="width: {{ $percent($limits['active']) }}%"></div></div>
                </div>
            @endif
            @if ($limits['nights'])
                <div data-permit-limit="nights">
                    <b class="font-display text-[26px] font-semibold">{{ $limits['nights']['left'] }}</b>
                    <small class="block text-[12.5px] text-b200">{{ __('of :max nights left in :month', ['max' => $limits['nights']['max'], 'month' => \App\Services\Permits\AnglerPermitView::monthLabel($limits['nights']['month'])]) }}</small>
                    <div class="mt-1.5 h-1.5 rounded-full bg-white/25"><div class="h-1.5 rounded-full bg-a500" style="width: {{ $percent($limits['nights']) }}%"></div></div>
                </div>
            @endif
        </div>
    @endif

    <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
        <span class="text-[12.5px] text-b200">
            @if ($limits !== null && $scope->count() > 1)
                {{ __('The limits count jointly for all fisheries of the permit.') }}
            @endif
        </span>
        <div class="flex flex-wrap gap-2">
            <a href="{{ \App\Services\PortalRoutes::accountUrl('permit', null, $permit->getKey()) }}" class="rounded-md border border-white bg-white px-3.5 py-1.5 text-[13.5px] font-semibold text-b800">{{ __('Details') }}</a>
            @if ($fisheryUrl)
                <a href="{{ $fisheryUrl }}" class="rounded-md border border-white bg-white px-3.5 py-1.5 text-[13.5px] font-semibold text-b800" data-permit-book>{{ __('Book a position') }}</a>
            @endif
        </div>
    </div>
</article>
