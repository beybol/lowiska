{{--
    Wejście do zamówienia w konfiguratorze zakupu — wspólne dla pobytu (076) i dnia (zadanie 086): gość loguje się
    z powrotem na ten adres, konto bez potwierdzonego adresu je potwierdza, a reszta wysyła „Dalej" z ROZPOZNANYM stanem
    pod kluczami technicznymi — serwer liczy wszystko od nowa (R229).

    Dane: `$user`, `$signInUrl`, `$registerUrl`, `$storeUrl`, `$hidden` (nazwa pola → wartość), `$backUrl`,
    `$holdsPosition` (czy „Dalej" blokuje stanowisko), `$prefix`, `$box`.
--}}
        @if ($user === null)
            <div class="{{ $box }} mt-5" data-{{ $prefix }}-sign-in>
                <h2 class="font-semibold text-ink">{{ __('Log in to book') }}</h2>
                <p class="mt-1 text-[14px] text-ink2">{{ __('A reservation is made from an angler account. After logging in you will come back here with your choice kept.') }}</p>
                <div class="mt-4 flex flex-wrap gap-3">
                    <a href="{{ $signInUrl }}" rel="nofollow" class="rounded-md bg-b600 px-5 py-2.5 font-semibold text-white hover:bg-b700">{{ __('Log in') }}</a>
                    <a href="{{ $registerUrl }}" rel="nofollow" class="rounded-md border border-line bg-white px-5 py-2.5 font-semibold text-ink">{{ __('Create an account') }}</a>
                </div>
            </div>
        @elseif (! $user->hasVerifiedEmail())
            <div class="{{ $box }} mt-5" data-{{ $prefix }}-verify>
                <h2 class="font-semibold text-ink">{{ __('Confirm your email address') }}</h2>
                <p class="mt-1 text-[14px] text-ink2">{{ __('Buying online needs a confirmed email address. Use the link we sent you and come back here.') }}</p>
                <a href="{{ route('verification.notice') }}" class="mt-4 inline-block rounded-md bg-b600 px-5 py-2.5 font-semibold text-white hover:bg-b700">{{ __('Confirm the address') }}</a>
            </div>
        @else
            {{-- „Dalej" niesie ROZPOZNANY stan pod kluczami technicznymi; serwer liczy wszystko od nowa (R229). --}}
            <form method="POST" action="{{ $storeUrl }}" class="mt-5 flex flex-col gap-3" data-{{ $prefix }}-order>
                @csrf
                @foreach ($hidden as $hiddenName => $hiddenValue)
                    <input type="hidden" name="{{ $hiddenName }}" value="{{ $hiddenValue }}">
                @endforeach

                <div class="flex flex-wrap items-center gap-3">
                    <button type="submit" class="rounded-md bg-b600 px-5 py-2.5 font-semibold text-white hover:bg-b700" data-{{ $prefix }}-next>{{ __('Next — summary') }}</button>
                    <a href="{{ $backUrl }}" rel="nofollow" class="rounded-md border border-line bg-white px-5 py-2.5 font-semibold text-ink">{{ __('Back to the calendar') }}</a>
                </div>
                <p class="text-[13px] text-muted">{{ $holdsPosition
                    ? __('After you click Next we hold the position for you for :minutes minutes — nothing is charged yet.', ['minutes' => (int) config('orders.hold_minutes')])
                    : __('After you click Next you see the summary — nothing is charged yet.') }}</p>
            </form>
        @endif
