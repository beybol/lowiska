<?php

namespace App\Services\Booking;

use App\Enums\BookingProblem;
use App\Enums\PricingFailure;
use App\Enums\SaleUnavailabilityReason;
use App\Models\Position;
use App\Services\StayOfferVerdict;
use App\Services\StayPricing;
use Carbon\CarbonImmutable;

/**
 * Kroki 5–6 zapisu rezerwacji (zadanie 061): oferta, czyli sprzedawalność, potem cena, z wyjątkami
 * operatora, i cena uzgodniona.
 *
 * Klasa tylko decyduje — nie pisze, nie blokuje i nie rzuca `BookingRefused` (zadanie 061, R1). Odmowę
 * zwraca w wyniku; zamienia ją na wycofanie transakcji `ReservationBooking`.
 */
final readonly class BookingPricing
{
    public function __construct(private Position $position) {}

    public function resolve(
        BookingRequest $request,
        CarbonImmutable $first,
        StayOfferVerdict $verdict,
        BookingExceptions $exceptions,
        ?int $previousAgreedTotalCents,
    ): BookingPricingResult {
        $result = $verdict->available
            ? BookingPricingResult::priced($verdict->breakdown)
            : $this->waive($request, $first, $verdict, $exceptions);

        if ($result->refusal !== null) {
            return $result;
        }

        return $this->checkAgreedPrice($request, $result, $previousAgreedTotalCents);
    }

    /**
     * Krok 5: pobyt nieoferowany. Niesprzedawalny — wyjątek operatora z powodem, a cena wyliczona
     * wprost z cennika; niewyceniony — brak ceny, który może zastąpić cena uzgodniona.
     */
    private function waive(BookingRequest $request, CarbonImmutable $first, StayOfferVerdict $verdict, BookingExceptions $exceptions): BookingPricingResult
    {
        $reason = $verdict->reason ?? SaleUnavailabilityReason::NoPriceDefined;

        if ($verdict->sellability === null) {
            return BookingPricingResult::unpriced(BookingOutcome::refused($reason, $verdict->unpricedNight));
        }

        $night = $verdict->sellability->day?->startsOn;

        if (! $request->source->allowsExceptions()) {
            return BookingPricingResult::refused(BookingOutcome::refused($reason, $night));
        }

        $added = $exceptions->forSale($reason, $request->exceptionReason, $request->actor, $night);

        if ($added === null) {
            return BookingPricingResult::refused(BookingOutcome::problem(BookingProblem::ExceptionReasonRequired, $reason, $night));
        }

        // Pobyt niesprzedawalny warstwa oferty pomija przy wycenie — wyjątek operatora
        // potrzebuje ceny wyliczonej, więc pyta cennik wprost.
        $breakdown = (new StayPricing($this->position))->breakdown($first, $request->nights, $request->anglers, $request->companions);

        if (! $breakdown->isPriced()) {
            return BookingPricingResult::unpriced(BookingOutcome::refused(
                $breakdown->failure === PricingFailure::NoCompanionPrice
                    ? SaleUnavailabilityReason::NoCompanionPrice
                    : SaleUnavailabilityReason::NoPriceDefined,
                $breakdown->failedNight,
            ), $added);
        }

        return BookingPricingResult::priced($breakdown, $added);
    }

    /**
     * Krok 6: cena uzgodniona — tylko kanał operatora, zawsze z powodem; cena wyliczona zostaje obok.
     * Ta sama kwota co dotąd przy zmianie warunków nie wymaga ponownego powodu (047, C2). Bez ceny
     * uzgodnionej brak ceny z kroku 5 jest odmową.
     */
    private function checkAgreedPrice(BookingRequest $request, BookingPricingResult $result, ?int $previousAgreedTotalCents): BookingPricingResult
    {
        $reasonGiven = trim((string) $request->agreedPriceReason) !== '';
        $unchanged = $request->agreedTotalCents !== null && $request->agreedTotalCents === $previousAgreedTotalCents && ! $reasonGiven;

        if ($request->agreedTotalCents === null) {
            return $result->unpriced !== null ? BookingPricingResult::refused($result->unpriced) : $result;
        }

        if (! $request->source->allowsExceptions() || (! $reasonGiven && ! $unchanged)) {
            return BookingPricingResult::refused(BookingOutcome::problem(BookingProblem::AgreedPriceReasonRequired));
        }

        return $result->withAgreedPriceUnchanged($unchanged);
    }
}
