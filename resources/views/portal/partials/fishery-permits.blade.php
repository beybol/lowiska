{{--
    Oferta pozwoleń łowiska — treść zakładki „Pozwolenia" (zadanie 077, makieta 073 §3). Karty układa `PermitOffer`
    (`$permitOffer`: lista `PermitOfferCard`); widok niczego nie liczy i niczego nie rozstrzyga — stan karty to
    podpowiedź, reguły sprzedaży sprawdza zapis zamówienia.
    „Kup pozwolenie" to zwykły link do strony zakupu (GET) — strona łowiska niczego nie zapisuje.
--}}
@use('App\Services\PortalRoutes')
@use('App\Services\Permits\PermitOfferCard')
<div class="grid gap-4 sm:grid-cols-2" data-permit-offer>
    @foreach ($permitOffer as $card)
        <div class="flex flex-col rounded-lg border border-line bg-white px-4 py-4" data-permit-card="{{ $card->permit->getKey() }}" data-permit-state="{{ $card->state }}">
            <div class="flex flex-wrap items-start justify-between gap-x-3 gap-y-1">
                <h3 class="font-display text-[17px] font-semibold leading-snug">{{ $card->permit->name }}</h3>
                @if ($card->permit->is_for_child)
                    <span class="rounded-full bg-b100 px-2 py-0.5 text-[11.5px] font-semibold text-b800">{{ __('for a child') }}</span>
                @endif
            </div>

            <p class="mt-2 font-display text-[22px] font-semibold leading-none">{{ $card->priceLabel() }}</p>

            <dl class="mt-3 flex flex-col gap-1 text-[13.5px] text-ink2">
                <div class="flex gap-2"><dt class="text-muted">{{ __('Season') }}:</dt><dd>{{ $card->seasonLabel() }}</dd></div>
                @if ($card->fisheries !== [])
                    <div class="flex gap-2"><dt class="text-muted">{{ __('Covers') }}:</dt><dd>{{ implode(', ', $card->fisheries) }}</dd></div>
                @endif
            </dl>

            {{-- Opis z edytora — wyłącznie przez `PortalFisheryPage::html()` (oczyszczony HTML). --}}
            @if (($permitDescription = $page->html($card->permit->description)) !== null)
                <div class="prose-portal mt-2 text-[13px] leading-relaxed text-ink2">{{ $permitDescription }}</div>
            @endif

            <div class="mt-auto pt-4">
                @if ($card->state === PermitOfferCard::OWNED)
                    <p class="rounded-md bg-ok-bg px-3 py-2 text-[13.5px] font-semibold text-ok" data-permit-owned>{{ __('You have this permit') }}</p>
                @elseif ($card->state === PermitOfferCard::OWNED_UNPAID)
                    {{-- Zadanie 087, R85: drugiego tego rodzaju kupić nie można, a uprawnienia da opłacenie w łowisku. --}}
                    <p class="rounded-md bg-warn-bg px-3 py-2 text-[13.5px] font-semibold text-warn" data-permit-owned data-permit-unpaid>{{ __('You have this permit — unpaid') }}</p>
                    <p class="mt-1.5 text-[12.5px] text-muted">{{ __('Pay for it at the fishery to use its benefits.') }}</p>
                @elseif ($card->state === PermitOfferCard::SOLD_OUT)
                    <p class="rounded-md bg-surface px-3 py-2 text-[13.5px] font-semibold text-muted" data-permit-sold-out>{{ __('Sold out') }}</p>
                @else
                    @if ($card->lastUnits)
                        <p class="mb-2 text-[12.5px] font-semibold text-warn" data-permit-last-units>{{ __('Last units') }}</p>
                    @endif
                    <a href="{{ PortalRoutes::permitPurchaseUrl($fishery, (int) $card->permit->getKey()) }}" rel="nofollow"
                       class="inline-block rounded-md bg-b600 px-4 py-2 text-[14px] font-semibold text-white hover:bg-b700" data-permit-buy>{{ __('Buy the permit') }}</a>
                @endif
            </div>
        </div>
    @endforeach
</div>
<p class="text-[12px] text-muted">{{ __('The permit is sold by the fishery. A permit for a child is bought by a guardian who has their own valid permit.') }}</p>
