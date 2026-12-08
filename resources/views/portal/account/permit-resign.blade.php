{{--
    Rezygnacja z pozwolenia z poziomu konta (zadanie 068, makieta ekran 2 — okno „Zrezygnować z pozwolenia?") — ta sama
    reguła i zapis co „Zrezygnuj" z maila (`PermitLinking::resign()`): tylko przed rozpoczęciem ważności, bez rezerwacji
    na pozwoleniu i bez płatności online (R84/R85). Zwrot wpłaty rozlicza łowisko. Rezygnacja opiekuna anuluje
    zależne pozwolenia dzieci — strona wymienia je przed kliknięciem.
--}}
@extends('portal.layout', ['noCanonical' => true])

@section('title', __('Resign from the permit?'))
@section('description', __('Resign from the permit?'))

@section('content')
    @include('portal.account.partials.hero', ['active' => 'permits'])

    <section class="mx-auto max-w-2xl px-4 py-8 sm:px-6">
        <h2 class="font-display text-[26px] font-semibold leading-tight">{{ __('Resign from the permit?') }}</h2>
        <p class="mt-1 text-ink2">{{ $permit->permit_name }} · {{ __('No. :number', ['number' => $permit->number]) }} · {{ __('valid :season', ['season' => $permit->seasonLabel()]) }}</p>

        <dl class="mt-5 flex flex-col gap-2 rounded-md border border-line bg-white p-5 text-[14.5px]">
            <div class="flex justify-between gap-3"><dt>{{ __('Cancellation possible until') }}</dt><dd>{{ \App\Services\Permits\AnglerPermitView::resignDeadline($permit) }}</dd></div>
            <div class="flex justify-between gap-3"><dt>{{ __('Price') }}</dt><dd>{{ $permit->totalLabel() }}</dd></div>
        </dl>

        <p class="mt-3 rounded-md bg-warn-bg px-4 py-3 text-[14px] text-warn">{{ __('The fishery refunds the payment. Contact it if you paid on site.') }}</p>

        @if ($childrenNotice)
            <p class="mt-3 rounded-md border border-line bg-surface px-4 py-3 text-[14px] text-ink" data-children-notice>{{ $childrenNotice }}</p>
        @endif

        <form method="POST" action="{{ route(\App\Services\PortalRoutes::accountRouteName('permit-resign', app()->getLocale()).'.submit', ['permit' => $permit->getKey()]) }}" class="mt-6 flex flex-col gap-4">
            @csrf
            <label class="flex flex-col gap-1">
                <span class="font-semibold text-ink">{{ __('Reason (optional)') }}</span>
                <textarea name="reason" rows="3" maxlength="1000" class="rounded-md border border-line bg-white px-3 py-2">{{ old('reason') }}</textarea>
                @error('reason')<span class="text-sm text-err">{{ $message }}</span>@enderror
            </label>
            <div class="flex flex-wrap gap-3">
                <button type="submit" class="rounded-md bg-err px-5 py-2.5 font-semibold text-white">{{ __('Resign from the permit') }}</button>
                <a href="{{ \App\Services\PortalRoutes::accountUrl('permit', null, $permit->getKey()) }}" class="rounded-md border border-line bg-white px-5 py-2.5 font-semibold text-ink">{{ __('Back') }}</a>
            </div>
        </form>
    </section>
@endsection
