{{--
    Nagłówek konta wędkarza (zadanie 066, makieta ekran 2) — „Moje konto", powitanie i nawigacja konta. Na telefonie
    zakładki są przewijanym paskiem. „Pozwolenia" (068, R20/R89) widoczne zawsze; „Dane dodatkowe" (072); płatności i statystyki — kolejne
    pozycje `$tabs`. Parametr: `$active` — klucz strony konta (zakładki, nie podstrony).
--}}
@php
    $tabs = [
        'reservations' => __('My reservations'),
        'permits' => __('Permits'),
        'details' => __('Additional details'),
        'profile' => __('Profile'),
    ];
@endphp
<section class="border-b border-line bg-surface">
    <div class="mx-auto max-w-5xl px-4 pt-8 sm:px-6">
        <p class="text-[11px] font-semibold uppercase tracking-[.14em] text-b600">{{ __('My account') }}</p>
        <h1 class="mt-1 font-display text-[28px] font-semibold leading-tight tracking-tight">{{ __('Hello, :name', ['name' => $user->name]) }}</h1>
        <nav class="mt-5 flex gap-1 overflow-x-auto text-[14px] font-semibold" aria-label="{{ __('My account') }}">
            @foreach ($tabs as $page => $label)
                <a href="{{ \App\Services\PortalRoutes::accountUrl($page) }}"
                   @class([
                       'whitespace-nowrap border-b-2 px-3 py-2.5',
                       'border-b600 text-b700' => $active === $page,
                       'border-transparent text-muted hover:text-b700' => $active !== $page,
                   ])
                   @if ($active === $page) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    </div>
</section>

@if (session('account_notice'))
    <div class="mx-auto max-w-5xl px-4 pt-6 sm:px-6">
        <div class="rounded-md border border-line bg-b50 px-4 py-3 text-[14px] text-ink" role="status" data-account-notice>{{ session('account_notice') }}</div>
    </div>
@endif
