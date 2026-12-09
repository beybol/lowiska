{{--
    Lista wejściówek jednego dnia — okno po kliknięciu liczby w wierszu „Wejściówki" kalendarza (zadanie 085, R16).
    Rezerwacje przychodzą z `ReservationCalendarDayPasses::on()` (tylko to łowisko); widok niczego nie liczy.
--}}
<div class="flex flex-col divide-y divide-gray-200 text-sm dark:divide-white/10" data-day-pass-list>
    @forelse ($reservations as $reservation)
        @php
            $contact = $reservation->angler?->effectiveContact() ?? [];
            $people = (int) ($reservation->terms->anglers ?? 1) + (int) ($reservation->terms->companions ?? 0);
            $total = $reservation->terms?->total_cents;
        @endphp
        <a href="{{ \App\Filament\Resources\ReservationResource::getUrl('view', ['record' => $reservation]) }}" class="flex items-center justify-between gap-3 py-2 hover:bg-gray-50 dark:hover:bg-white/5" data-day-pass="{{ $reservation->id }}">
            <span class="min-w-0">
                <strong class="block truncate">{{ $contact['name'] ?? $reservation->terms?->contact_snapshot['name'] ?? '#'.$reservation->id }}</strong>
                <span class="text-xs text-gray-500">
                    {{ trans_choice(':count person|:count people', $people, ['count' => $people]) }}
                    @if (filled($contact['phone'] ?? null)) · {{ $contact['phone'] }} @endif
                </span>
            </span>
            <span class="shrink-0 text-end text-xs">
                <x-filament::badge :color="\App\Filament\Resources\ReservationResource::statusColor($reservation->status)">{{ \App\Filament\Resources\ReservationResource::statusLabel($reservation) }}</x-filament::badge>
                @if ($total !== null)
                    <span class="mt-0.5 block text-gray-500">{{ \App\Services\AmountFormatter::cents($total, $currency) }}</span>
                @endif
            </span>
        </a>
    @empty
        <p class="py-2 text-gray-500">{{ __('No day passes on this day.') }}</p>
    @endforelse
</div>
