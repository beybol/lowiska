<?php

namespace App\Services\Booking;

use App\Enums\BookingProblem;
use App\Services\StayServiceLine;
use App\Services\StayServicesQuote;

/**
 * Krok 7 zapisu rezerwacji, część bez blokad (zadanie 061): usługi nieznane i niedostępne na stanowisku.
 *
 * Usługa nieoferowana na stanowisku albo bez wymaganej cechy to wyjątek operatora z powodem (047, B6).
 * ⚠️ Wyczerpany limit egzemplarzy wyjątku NIE ma — sprawdza go `ReservationBooking` pod blokadą wiersza
 * usługi, dla każdego kanału. Ta klasa zwraca tylko listę usług z limitem do sprawdzenia.
 *
 * Klasa tylko decyduje — nie pisze, nie blokuje i nie rzuca `BookingRefused` (zadanie 061, R1).
 */
final readonly class BookingServiceCheck
{
    public function check(StayServicesQuote $quote, BookingRequest $request, BookingExceptions $exceptions): BookingServiceCheckResult
    {
        if ($quote->unknownServiceIds !== []) {
            return BookingServiceCheckResult::refused(BookingOutcome::problem(BookingProblem::ServiceUnavailable, serviceId: $quote->unknownServiceIds[0]));
        }

        $added = [];
        $limited = [];

        foreach ($quote->chosen() as $line) {
            if (! $line->isAvailable()) {
                $waived = $this->waive($line, $request, $exceptions);

                if ($waived instanceof BookingOutcome) {
                    return BookingServiceCheckResult::refused($waived);
                }

                array_push($added, ...$waived);
            }

            if ($line->availableCount !== null) {
                $limited[(int) $line->service->getKey()] = $line;
            }
        }

        ksort($limited);

        return BookingServiceCheckResult::passed($added, $limited);
    }

    /**
     * @return list<array<string, mixed>>|BookingOutcome
     */
    private function waive(StayServiceLine $line, BookingRequest $request, BookingExceptions $exceptions): array|BookingOutcome
    {
        $serviceId = (int) $line->service->getKey();

        if (! $request->source->allowsExceptions()) {
            return BookingOutcome::problem(BookingProblem::ServiceUnavailable, serviceId: $serviceId);
        }

        return $exceptions->forService($line, $request->serviceExceptionReason, $request->actor)
            ?? BookingOutcome::problem(BookingProblem::ServiceExceptionReasonRequired, serviceId: $serviceId);
    }
}
