{{--
    Szczegóły rezerwacji w koncie wędkarza (zadanie 066, makieta ekran 3). Wszystko o pobycie i cenie z ZAMROŻONYCH
    warunków (ADR-026) — to, co wędkarz kupił; kontakt łowiska — z bieżących danych łowiska (M4). Id rezerwacji
    widoczne (M5). ⚠️ Nigdy notatek łowiska, źródła, autora ani wyjątków operatora.
--}}
@extends('portal.layout', ['noCanonical' => true])

@php
    $terms = $reservation->terms;
    $positionName = $terms?->position_snapshot['name'] ?? $reservation->position?->name ?? $reservation->kind->label();
    // Przyjazd i wyjazd z godzinami — z ZAPISANEGO przedziału rezerwacji, nie z bieżących godzin doby (zadanie 080, R281).
    $stay = \App\Services\StayDescription::ofReservation($reservation);
    $payment = \App\Services\AnglerReservationView::paymentLabel($reservation);
    $price = $terms ? \App\Services\AnglerReservationView::priceLines($terms) : null;
    $features = $terms ? \App\Services\AnglerReservationView::positionFeatures($terms) : [];
    $documents = $terms ? \App\Services\AnglerReservationView::documents($terms) : collect();
    $money = fn (int $cents): string => \App\Services\AmountFormatter::forVisitor($cents, $terms?->currency);
    $fisheryPhone = $angler ? \App\Services\AnglerReservationView::fisheryPhone($angler, $user) : null;
    $fisheryUrl = $fishery?->isPublished() ? \App\Services\PortalRoutes::fisheryUrl($fishery) : null;
@endphp

@section('title', $fishery?->name.' · '.$positionName)
@section('description', __('My reservations'))

@section('content')
    @include('portal.account.partials.hero', ['active' => 'reservations'])

    <section class="mx-auto max-w-5xl px-4 py-8 sm:px-6">
        <a href="{{ \App\Services\PortalRoutes::accountUrl('reservations') }}" class="text-[14px] font-semibold text-b600 hover:underline">← {{ __('My reservations') }}</a>
        <h2 class="mt-3 font-display text-[26px] font-semibold leading-tight">{{ $fishery?->name }} · {{ $positionName }}</h2>
        <div class="mt-2 flex flex-wrap items-center gap-2">
            @include('portal.account.partials.tag', ['label' => \App\Services\AnglerReservationView::statusLabel($reservation), 'tone' => \App\Services\AnglerReservationView::statusTone($reservation)])
            @if ($payment)
                @include('portal.account.partials.tag', ['label' => $payment, 'tone' => $reservation->payment_status === \App\Enums\PaymentStatus::Paid ? 'ok' : 'muted'])
            @endif
            <span class="text-[13px] text-muted" data-reservation-id>{{ __('Reservation #:id', ['id' => $reservation->getKey()]) }}</span>
        </div>

        @if (\App\Services\AnglerReservationView::canConfirm($reservation))
            <form method="POST" action="{{ route(\App\Services\PortalRoutes::accountRouteName('reservation', app()->getLocale()).'.confirm', ['reservation' => $reservation->getKey()]) }}" class="mt-4">
                @csrf
                <button type="submit" class="rounded-md bg-b600 px-5 py-2.5 font-semibold text-white hover:bg-b700">{{ __('Confirm the reservation') }}</button>
            </form>
        @endif

        <div class="mt-6 grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
            <div class="flex flex-col gap-6">
                <div class="rounded-md border border-line bg-white p-5">
                    {{-- Dniówka i wejściówka (zadanie 086): typ i godziny dnia zamiast przyjazdu, wyjazdu i dób. --}}
                    <h3 class="font-semibold text-ink">{{ $reservation->isDay() ? $reservation->kind->label() : __('Stay') }}</h3>
                    <dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-6 gap-y-1.5 text-[14.5px]">
                        @if ($reservation->isDay())
                            <dt class="text-muted">{{ __('Day') }}</dt><dd data-account-day>{{ $stay?->range() }}</dd>
                        @else
                            <dt class="text-muted">{{ __('Arrival') }}</dt><dd data-account-arrival>{{ $stay?->arrivalLabel() }}</dd>
                            <dt class="text-muted">{{ __('Departure') }}</dt><dd data-account-departure>{{ $stay?->departureLabel() }}</dd>
                            <dt class="text-muted">{{ __('Nights') }}</dt><dd>{{ $reservation->nights }}</dd>
                        @endif
                        @if ($terms)
                            <dt class="text-muted">{{ __('People') }}</dt>
                            <dd>
                                {{ trans_choice(':count angler|:count anglers', $terms->anglers, ['count' => $terms->anglers]) }}
                                @if ($terms->companions > 0)
                                    + {{ trans_choice(':count companion|:count companions', $terms->companions, ['count' => $terms->companions]) }}
                                @endif
                            </dd>
                        @endif
                        @if ($reservation->kind->hasPosition())
                            <dt class="text-muted">{{ __('Position') }}</dt>
                            <dd>{{ collect([$positionName, ...$features])->filter()->implode(' · ') }}</dd>
                        @endif
                        @if (isset($terms->permit['name']))
                            <dt class="text-muted">{{ __('Permit') }}</dt>
                            <dd>{{ $terms->permit['name'] }} · {{ __('No. :number', ['number' => $terms->permit['number'] ?? '—']) }}</dd>
                        @endif
                    </dl>
                </div>

                @if ($price)
                    <div class="rounded-md border border-line bg-white p-5" data-account-price>
                        <h3 class="font-semibold text-ink">{{ __('Price') }}</h3>
                        <div class="mt-3 flex flex-col gap-3 text-[14.5px]">
                            @foreach ($price['nights'] as $night)
                                <div>
                                    <div class="flex justify-between font-semibold"><span>{{ $night['label'] }}</span><span>{{ $money($night['total_cents']) }}</span></div>
                                    @foreach ($night['lines'] as $line)
                                        <div class="flex justify-between pl-4 text-[13.5px] text-muted"><span>{{ $line['label'] }}</span><span>{{ $money($line['amount_cents']) }}</span></div>
                                    @endforeach
                                </div>
                            @endforeach
                            @foreach ($price['services'] as $line)
                                <div class="flex justify-between"><span>{{ $line['label'] }}</span><span>{{ $money($line['amount_cents']) }}</span></div>
                            @endforeach
                            <div class="flex justify-between border-t border-line pt-3 font-semibold text-ink">
                                <span>{{ __('Total') }}</span><span>{{ $money($price['total_cents']) }}</span>
                            </div>
                            @if ($price['agreed'])
                                <p class="text-[13px] text-muted">{{ __('Price agreed with the fishery.') }}</p>
                            @endif
                        </div>
                    </div>
                @endif

                <div class="rounded-md border border-line bg-white p-5">
                    <h3 class="font-semibold text-ink">{{ __('Refund policy') }}</h3>
                    <p class="text-[13.5px] text-muted">{{ __('As worded on the day of the reservation (:date).', ['date' => $reservation->local(\Carbon\CarbonImmutable::instance($reservation->created_at))?->format('d.m.Y')]) }}</p>
                    {{-- Brzmienie z `RefundPolicy::lines()` — dzień bez progów to „bez zwrotu" (zadanie 086). --}}
                    <ul class="mt-2 flex flex-col gap-1 text-[14.5px]">
                        @foreach (\App\Services\RefundPolicy::lines($terms->refund_policy ?? [], $reservation->isDay()) as $refundLine)
                            <li>{{ $refundLine }}</li>
                        @endforeach
                    </ul>

                    @if (\App\Services\AnglerReservationView::canResign($reservation))
                        @php($refund = \App\Services\AnglerReservationView::refundPreview($reservation))
                        <div class="mt-4 flex flex-wrap items-center gap-3 border-t border-line pt-4">
                            <a href="{{ \App\Services\PortalRoutes::accountUrl('resign', null, $reservation->getKey()) }}" class="rounded-md border border-err px-4 py-2 font-semibold text-err hover:bg-err-bg">{{ __('Cancel the reservation') }}</a>
                            <span class="text-[13.5px] text-muted">{{ __('Today: refund :percent%', ['percent' => $refund['percent']]) }}</span>
                        </div>
                    @elseif (($resignBlocked = \App\Services\AnglerReservationView::resignBlockedMessage($reservation)) !== null)
                        {{-- Rezerwacja opłacona online (076 R142): bez przycisku, tekst odsyła do łowiska. --}}
                        <p class="mt-4 border-t border-line pt-4 text-[13.5px] text-ink2" data-resign-blocked>{{ $resignBlocked }}</p>
                    @endif
                </div>
            </div>

            <aside class="flex flex-col gap-6">
                <div class="rounded-md border border-line bg-white p-5" data-account-fishery>
                    <h3 class="font-semibold text-ink">{{ __('Fishery') }}</h3>
                    <p class="mt-1 font-semibold">{{ $fishery?->name }}</p>
                    <dl class="mt-2 flex flex-col gap-1 text-[14px]">
                        @if ($fishery?->phone)
                            <div><dt class="inline text-muted">{{ __('Phone') }}:</dt> <dd class="inline"><a href="tel:{{ $fishery->phone }}" class="text-b600 hover:underline">{{ $fishery->phone }}</a></dd></div>
                        @endif
                        @if ($fishery?->email)
                            <div><dt class="inline text-muted">{{ __('Email') }}:</dt> <dd class="inline"><a href="mailto:{{ $fishery->email }}" class="text-b600 hover:underline">{{ $fishery->email }}</a></dd></div>
                        @endif
                        @if ($fisheryUrl)
                            <div><a href="{{ $fisheryUrl }}" class="font-semibold text-b600 hover:underline">{{ __('Fishery page') }}</a></div>
                        @endif
                    </dl>
                </div>

                <div class="rounded-md border border-line bg-white p-5">
                    <h3 class="font-semibold text-ink">{{ __('Your details in this reservation') }}</h3>
                    <dl class="mt-2 flex flex-col gap-1 text-[14px]">
                        <div><dt class="inline text-muted">{{ __('Name') }}:</dt> <dd class="inline">{{ $angler?->effectiveContact()['name'] ?? $terms?->contact_snapshot['name'] ?? '' }}</dd></div>
                        @if ($fisheryPhone)
                            <div><dt class="inline text-muted">{{ __('Phone for the fishery') }}:</dt> <dd class="inline">{{ $fisheryPhone }}</dd></div>
                            <p class="text-[13px] text-muted">{{ __('Different from your profile (:phone).', ['phone' => $user->phone ?: '—']) }}</p>
                        @endif
                    </dl>
                </div>

                @if ($documents->isNotEmpty())
                    <div class="rounded-md border border-line bg-white p-5">
                        <h3 class="font-semibold text-ink">{{ __('Documents') }}</h3>
                        <ul class="mt-2 flex flex-col gap-1 text-[14px]">
                            @foreach ($documents as $document)
                                @php($documentUrl = \App\Services\PortalRoutes::documentUrl($document))
                                <li>
                                    @if ($documentUrl)
                                        <a href="{{ $documentUrl }}" class="text-b600 hover:underline">{{ $document->variantFor(app()->getLocale())['title'] }}</a>
                                    @else
                                        {{ $document->variantFor(app()->getLocale())['title'] }}
                                    @endif
                                    <span class="text-muted">· {{ __('version of :date', ['date' => $document->effective_from?->format('d.m.Y')]) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </aside>
        </div>
    </section>
@endsection
