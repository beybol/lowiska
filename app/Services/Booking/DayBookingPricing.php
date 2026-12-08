<?php

namespace App\Services\Booking;

use App\Enums\BookingProblem;
use App\Enums\SaleUnavailabilityReason;
use App\Enums\TermsExceptionKind;
use App\Services\DayOffer;
use App\Services\DayOfferVerdict;
use App\Services\DayPriceBreakdown;
use App\Services\ReservationTermsSnapshot;

/**
 * Cena zapisu DNIA z wyjątkami operatora (zadanie 084) — odpowiednik `BookingPricing` pobytu, bez efektów ubocznych:
 * zwraca odmowę (`BookingOutcome`) albo wynik, nie rzuca.
 *
 * - dzień dostępny — cena z oferty dnia; cena uzgodniona tylko z powodem i tylko w kanale operatora;
 * - brak stawki (`NoDayPrice`) — zastępuje go wyłącznie cena uzgodniona;
 * - odmowa z reguł sprzedaży dnia — kanał operatora przekracza ją wyjątkiem z powodem (`BookingExceptions::forSale()`),
 *   a cenę bierze z cennika dnia wprost (`DayOffer::priced()`); kanał wędkarza — odmowa;
 * - zajętość i pozostałe odmowy — zawsze odmowa.
 */
final readonly class DayBookingPricing
{
    public function __construct(private BookingExceptions $exceptions) {}

    public function resolve(DayBookingRequest $request, DayOffer $offer, DayOfferVerdict $verdict): BookingOutcome|DayBookingPricingResult
    {
        if ($verdict->available) {
            return $this->withAgreedPrice($request, $verdict->breakdown, []);
        }

        $reason = $verdict->reason ?? SaleUnavailabilityReason::NoDayPrice;

        if ($verdict->isUnpriced()) {
            return $this->withAgreedPrice($request, null, [], BookingOutcome::refused($reason));
        }

        if (! $verdict->fromSaleRules || $reason->isOccupancy() || $verdict->window === null) {
            return BookingOutcome::refused($reason, $verdict->window?->date, $verdict->heldUntil);
        }

        $added = $this->waive($request, $reason, $verdict);

        if ($added instanceof BookingOutcome) {
            return $added;
        }

        $priced = $offer->priced($request->kind, $verdict->window, $request->anglers, $request->companions);

        return $priced->available
            ? $this->withAgreedPrice($request, $priced->breakdown, $added)
            : $this->withAgreedPrice($request, null, $added, BookingOutcome::refused(SaleUnavailabilityReason::NoDayPrice));
    }

    /**
     * @return list<array<string, mixed>>|BookingOutcome
     */
    private function waive(DayBookingRequest $request, SaleUnavailabilityReason $reason, DayOfferVerdict $verdict): array|BookingOutcome
    {
        if (! $request->source->allowsExceptions()) {
            return BookingOutcome::refused($reason, $verdict->window?->date);
        }

        return $this->exceptions->forSale($reason, $request->exceptionReason, $request->actor, $verdict->window?->date)
            ?? BookingOutcome::problem(BookingProblem::ExceptionReasonRequired, $reason, $verdict->window?->date);
    }

    /**
     * @param  list<array<string, mixed>>  $exceptions
     */
    private function withAgreedPrice(DayBookingRequest $request, ?DayPriceBreakdown $breakdown, array $exceptions, ?BookingOutcome $unpriced = null): BookingOutcome|DayBookingPricingResult
    {
        if ($request->agreedTotalCents === null) {
            return $unpriced ?? new DayBookingPricingResult($breakdown, $exceptions);
        }

        if (! $request->source->allowsExceptions() || trim((string) $request->agreedPriceReason) === '') {
            return BookingOutcome::problem(BookingProblem::AgreedPriceReasonRequired);
        }

        return new DayBookingPricingResult($breakdown, [...$exceptions, ReservationTermsSnapshot::exception(
            TermsExceptionKind::AgreedPrice,
            (string) $request->agreedPriceReason,
            $request->actor,
            ['computed_total_cents' => $breakdown?->totalInCents(), 'agreed_total_cents' => $request->agreedTotalCents],
        )]);
    }
}
