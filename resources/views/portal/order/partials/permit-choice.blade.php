{{--
    Pozwolenie w konfiguratorze zakupu — wspólne dla pobytu (076) i dniówki (zadanie 086, wydzielone z konfiguratora
    rezerwacji): posiadaczowi pozwolenie dobiera system (073 R39), a stanowisko z wymogiem pokazuje pozwolenia do kupienia
    razem z rezerwacją (R38). Widok niczego nie liczy.

    Dane: `$usedPermit`, `$cards`, `$selected`, `$user`, `$permitParam`, `$box`.
--}}
        @if ($usedPermit !== null)
            {{-- Posiadacz: pozwolenie dobiera system (073 R39) — wędkarz go nie wybiera, widzi które. --}}
            <p class="rounded-md bg-ok-bg px-4 py-3 text-[14px] text-ok" role="status" data-permit-used="{{ $usedPermit->getKey() }}">
                {{ __('We will use your permit ":name" (no. :number) — you book at the permit holder price.', ['name' => $usedPermit->permit_name, 'number' => $usedPermit->number]) }}
            </p>
        @elseif ($cards !== [])
            <div class="{{ $box }}" data-permit-choice>
                <h2 class="font-semibold text-ink">{{ __('This position requires a permit') }}</h2>
                <p class="mt-1 text-[14px] text-ink2">
                    {{ $user === null
                        ? __('If you do not have a permit covering this fishery, choose one — you buy it together with the reservation and pay for the stay as a permit holder.')
                        : __('You do not have a permit covering this stay. Choose one — you buy it together with the reservation and pay for the stay as a permit holder.') }}
                </p>
                <ul class="mt-3 flex flex-col gap-2">
                    @foreach ($cards as $card)
                        @php
                            $chosen = $selected !== null && $selected->permit->is($card->permit);
                            $limits = $card->permit->reservationLimitsLabel();
                        @endphp
                        <li wire:key="permit-{{ $card->permit->getKey() }}">
                            <label class="flex cursor-pointer flex-wrap items-center justify-between gap-3 rounded-md border px-4 py-3 text-[14px] {{ $chosen ? 'border-b600 bg-b50' : 'border-line bg-white hover:border-b300' }}" data-permit-option="{{ $card->permit->getKey() }}">
                                <span class="flex items-start gap-3">
                                    <input type="radio" name="{{ $permitParam }}" value="{{ $card->permit->getKey() }}" class="mt-1" @checked($chosen) wire:model.live="permit">
                                    <span>
                                        <b>{{ $card->permit->name }}</b>
                                        <span class="block text-[13px] text-muted">
                                            {{ __('Season') }}: {{ $card->seasonLabel() }}@if ($card->fisheries !== []) · {{ implode(', ', $card->fisheries) }}@endif@if ($limits !== null) · {{ $limits }}@endif
                                        </span>
                                        @if ($card->lastUnits)
                                            <span class="block text-[13px] font-semibold text-warn">{{ __('Last units') }}</span>
                                        @endif
                                    </span>
                                </span>
                                <span class="whitespace-nowrap font-semibold">{{ $card->priceLabel() }}</span>
                            </label>
                        </li>
                    @endforeach
                </ul>
                <p class="mt-3 text-[13px] text-muted">{{ __('Without a permit this position can not be booked. A permit for a child is bought on the fishery page, in the "Permits" tab.') }}</p>
            </div>
        @endif
