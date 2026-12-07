<?php

namespace App\Services\Booking;

use App\Enums\BookingProblem;
use App\Enums\PricingFailure;
use App\Enums\SaleUnavailabilityReason;
use App\Models\Position;
use App\Services\StayOfferVerdict;
use App\Services\StayPriceBreakdown;
use App\Services\StayPricing;
use Carbon\CarbonImmutable;

/**
 * Kroki 5–6 zapisu rezerwacji (zadanie 061): oferta, czyli sprzedawalność, potem cena, z wyjątkami
 * operatora, i cena uzgodniona.
 *
 * Klasa tylko decyduje — nie pisze, nie blokuje i nie rzuca `BookingRefused` (zadanie 061, R1).
 * Konwencja klas decyzyjnych zapisu: odmowa to `BookingOutcome`, sukces to obiekt wyniku.
 */
final readonly class BookingPricing
{
    public function __construct(
        private Position $position,
        private BookingExceptions $exceptions,
        private ?int $previousAgreedTotalCents = null,
        // Cena posiadacza pozwolenia — rozstrzyga krok pozwolenia (`BookingPermit`, zadanie 064).
        private bool $forHolder = false,
    ) {}

    public function resolve(BookingRequest $request, CarbonImmutable $first, StayOfferVerdict $verdict): BookingOutcome|BookingPricingResult
    {
        if ($verdict->available) {
            return $this->withAgreedPrice($request, $verdict->breakdown, []);
        }

        $reason = $verdict->reason ?? SaleUnavailabilityReason::NoPriceDefined;

        // Pobyt sprzedawalny, ale bez ceny — brak ceny może zastąpić cena uzgodniona.
        if ($verdict->isUnpriced()) {
            return $this->withAgreedPrice($request, null, [], BookingOutcome::refused($reason, $verdict->unpricedNight));
        }

        // Odmowa z wymogu pozwolenia stanowiska rozstrzyga krok pozwolenia, nie wycena — tu tylko odmowa (fail-closed).
        if ($verdict->sellability === null) {
            return BookingOutcome::refused($reason);
        }

        $added = $this->waive($request, $reason, $verdict->sellability->day?->startsOn);

        if ($added instanceof BookingOutcome) {
            return $added;
        }

        // Pobyt niesprzedawalny warstwa oferty pomija przy wycenie — wyjątek operatora
        // potrzebuje ceny wyliczonej, więc pyta cennik wprost.
        $breakdown = (new StayPricing($this->position, null, $this->forHolder))->breakdown($first, $request->nights, $request->anglers, $request->companions);

        return $breakdown->isPriced()
            ? $this->withAgreedPrice($request, $breakdown, $added)
            : $this->withAgreedPrice($request, null, $added, $this->unpricedRefusal($breakdown));
    }

    /**
     * Krok 5: pobyt niesprzedawalny zapisany jako wyjątek operatora z powodem. Kanał bez wyjątków
     * dostaje odmowę z pierwszym powodem.
     *
     * @return list<array<string, mixed>>|BookingOutcome
     */
    private function waive(BookingRequest $request, SaleUnavailabilityReason $reason, ?CarbonImmutable $night): array|BookingOutcome
    {
        if (! $request->source->allowsExceptions()) {
            return BookingOutcome::refused($reason, $night);
        }

        return $this->exceptions->forSale($reason, $request->exceptionReason, $request->actor, $night)
            ?? BookingOutcome::problem(BookingProblem::ExceptionReasonRequired, $reason, $night);
    }

    /**
     * Krok 6: cena uzgodniona — tylko kanał operatora, zawsze z powodem; cena wyliczona zostaje obok.
     * Ta sama kwota co dotąd przy zmianie warunków nie wymaga ponownego powodu (047, C2).
     *
     * ⚠️ Brak ceny z kroku 5 (`$unpriced`) staje się odmową DOPIERO tutaj i tylko bez ceny uzgodnionej —
     * wcześniej odmawiają brak powodu wyjątku i brak powodu ceny uzgodnionej.
     *
     * @param  list<array<string, mixed>>  $exceptions
     */
    private function withAgreedPrice(BookingRequest $request, ?StayPriceBreakdown $breakdown, array $exceptions, ?BookingOutcome $unpriced = null): BookingOutcome|BookingPricingResult
    {
        $reasonGiven = trim((string) $request->agreedPriceReason) !== '';
        $unchanged = $request->agreedTotalCents !== null && $request->agreedTotalCents === $this->previousAgreedTotalCents && ! $reasonGiven;

        if ($request->agreedTotalCents === null) {
            return $unpriced ?? new BookingPricingResult($breakdown, $exceptions, false);
        }

        if (! $request->source->allowsExceptions() || (! $reasonGiven && ! $unchanged)) {
            return BookingOutcome::problem(BookingProblem::AgreedPriceReasonRequired);
        }

        return new BookingPricingResult($breakdown, $exceptions, $unchanged);
    }

    private function unpricedRefusal(StayPriceBreakdown $breakdown): BookingOutcome
    {
        return BookingOutcome::refused(
            $breakdown->failure === PricingFailure::NoCompanionPrice
                ? SaleUnavailabilityReason::NoCompanionPrice
                : SaleUnavailabilityReason::NoPriceDefined,
            $breakdown->failedNight,
        );
    }
}
