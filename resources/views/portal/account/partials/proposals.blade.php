{{--
    „Do połączenia" (zadanie 067, makieta ekran 1) — łowiska z rekordami na zweryfikowany adres konta, nad listą rezerwacji.
    ⚠️ Wyłącznie nazwa łowiska i liczby rezerwacji / pozwoleń (R11, R80) — NIC z rekordu łowiska (imię, telefon,
    terminy, kwoty) przed połączeniem. Konto z niezweryfikowanym adresem widzi tylko zachętę do weryfikacji (ekran 4).
    Dane: `$user`, `$proposals` (z `AnglerLinkProposals::forUser()`).
--}}
@if (! $user->hasVerifiedEmail())
    <div class="rounded-md border border-line bg-surface px-5 py-4 text-[14.5px] text-ink2" data-account-unverified>
        <p>{{ __('Confirm your email address to check whether fisheries have reservations under your address.') }}</p>
        <form method="POST" action="{{ route('verification.send') }}" class="mt-2">
            @csrf
            <button type="submit" class="font-semibold text-b600 hover:underline">{{ __('Resend the verification link') }}</button>
        </form>
    </div>
@elseif ($proposals->isNotEmpty())
    <div data-account-proposals>
        <h2 class="font-display text-[22px] font-semibold">{{ __('To link') }}</h2>
        <p class="mt-1 max-w-[70ch] text-[14.5px] text-ink2">{{ __('These fisheries have saved reservations or permits under :email. You will see the details after you share your account details with the fishery.', ['email' => $user->email]) }}</p>
        <div class="mt-4 flex flex-col gap-3">
            @foreach ($proposals as $proposal)
                @php
                    $counts = collect([
                        $proposal->reservations_count > 0 ? trans_choice(':count reservation|:count reservations', $proposal->reservations_count, ['count' => $proposal->reservations_count]) : null,
                        $proposal->permit_purchases_count > 0 ? trans_choice(':count permit|:count permits', $proposal->permit_purchases_count, ['count' => $proposal->permit_purchases_count]) : null,
                    ])->filter()->implode(' · ');
                @endphp
                <div class="flex flex-wrap items-center gap-4 rounded-md border border-line bg-white px-5 py-4" data-account-proposal="{{ $proposal->getKey() }}">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-b50 font-display text-[17px] font-semibold text-b700" aria-hidden="true">{{ mb_strtoupper(mb_substr((string) $proposal->fishery->name, 0, 1)) }}</span>
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold text-ink">{{ $proposal->fishery->name }}</p>
                        <p class="text-[14px] text-muted">{{ $counts !== '' ? $counts : __('No reservations or permits yet') }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <a href="{{ \App\Services\PortalRoutes::accountUrl('reject', null, $proposal->getKey()) }}" class="rounded-md border border-line bg-white px-4 py-2 font-semibold text-ink hover:bg-surface">{{ __('Not mine') }}</a>
                        <a href="{{ \App\Services\PortalRoutes::accountUrl('link', null, $proposal->getKey()) }}" class="rounded-md bg-b600 px-4 py-2 font-semibold text-white hover:bg-b700">{{ __('Share details with the fishery') }}</a>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@endif
