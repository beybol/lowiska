{{--
    Konfigurator po żądaniu aktualizacji, którego stanu nie da się już rozpoznać (stanowisko wycofane ze sprzedaży
    w trakcie konfiguracji) — komponent przekierowuje do kalendarza łowiska, a ten widok jest tylko treścią na czas
    przekierowania i dla przeglądarki bez skryptu (zadanie 080).
--}}
<section class="mx-auto max-w-3xl px-4 py-10 sm:px-6" data-stay-gone>
    <p class="rounded-md bg-warn-bg px-4 py-3 text-[14.5px] text-warn" role="alert">{{ __('This position can no longer be booked online.') }}</p>
    <a href="{{ $url }}" class="mt-4 inline-block rounded-md border border-line bg-white px-5 py-2.5 font-semibold text-ink">{{ __('Back to the calendar') }}</a>
</section>
