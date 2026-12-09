{{--
    „Do zapłaty" w konfiguratorze zakupu — wspólne dla pobytu (076) i dnia (zadanie 086): rozbicie w kształcie
    `AnglerReservationView::priceLines()`, pozwolenie kupowane razem z rezerwacją i suma.

    Dane: `$price`, `$money`, `$selected`, `$totalCents`, `$prefix` (przedrostek atrybutów `data-*`), `$box`.
--}}
        <div class="{{ $box }} mt-6" data-{{ $prefix }}-price>
            <h2 class="font-semibold text-ink">{{ __('To pay') }}</h2>
            <dl class="mt-3 flex flex-col gap-2 text-[14.5px]">
                @foreach ($price['nights'] as $night)
                    <div data-{{ $prefix }}-night>
                        <div class="flex justify-between gap-3 font-semibold"><dt>{{ $night['label'] }}</dt><dd class="whitespace-nowrap">{{ $money($night['total_cents']) }}</dd></div>
                        @foreach ($night['lines'] as $line)
                            <div class="flex justify-between gap-3 pl-3 text-[13px] text-muted"><dt>{{ $line['label'] }}</dt><dd class="whitespace-nowrap">{{ $money($line['amount_cents']) }}</dd></div>
                        @endforeach
                    </div>
                @endforeach
                @foreach ($price['services'] as $line)
                    <div class="flex justify-between gap-3" data-{{ $prefix }}-service-line><dt>{{ $line['label'] }}</dt><dd class="whitespace-nowrap">{{ $money($line['amount_cents']) }}</dd></div>
                @endforeach
                @if ($selected !== null)
                    <div class="flex justify-between gap-3" data-{{ $prefix }}-permit-line>
                        <dt>{{ __('Permit') }} · {{ $selected->permit->name }}</dt>
                        <dd class="whitespace-nowrap">{{ $selected->priceLabel() }}</dd>
                    </div>
                @endif
                <div class="flex justify-between gap-3 border-t border-line pt-2 font-semibold" data-{{ $prefix }}-total>
                    <dt>{{ __('Total') }}</dt>
                    <dd class="whitespace-nowrap">{{ $money($totalCents) }}</dd>
                </div>
            </dl>
        </div>
