{{--
    Komunikat portalu z sesji (`PanelHome::NOTICE`, zadanie 065). Dziś jeden: konto bez organizacji weszło na `/owner`
    (`PanelHome::withoutFisheryAccess()`) — z odsyłaczem do landingu „Dla łowisk".
--}}
@if (session(\App\Services\PanelHome::NOTICE) === 'no-fishery-access')
    <div class="border-b border-line bg-a100" role="status" data-portal-notice="no-fishery-access">
        <div class="mx-auto max-w-6xl px-4 py-3 text-[14px] text-ink sm:px-6">
            {{ __('This account has no access to the fishery panel.') }}
            <a href="{{ \App\Services\PortalRoutes::pageUrl('for-fisheries') }}" class="font-semibold text-b700 hover:underline">{{ __('How to create a fishery account') }}</a>
        </div>
    </div>
@endif
