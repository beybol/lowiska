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
 * Konwencja klas decyzyjnych zapisu: odmowa to `BookingOutcome`, sukces to obiekt wyniku.
 */
final readonly class BookingServiceCheck
{
    public function __construct(private BookingExceptions $exceptions) {}

    public function check(StayServicesQuote $quote, BookingRequest $request): BookingOutcome|BookingServiceCheckResult
    {
        if ($quote->unknownServiceIds !== []) {
            return BookingOutcome::problem(BookingProblem::ServiceUnavailable, serviceId: $quote->unknownServiceIds[0]);
        }

        $added = [];
        $limited = [];

        foreach ($quote->chosen() as $line) {
            if (! $line->isAvailable()) {
                $waived = $this->waive($line, $request);

                if ($waived instanceof BookingOutcome) {
                    return $waived;
                }

                array_push($added, ...$waived);
            }

            if ($line->availableCount !== null) {
                $limited[(int) $line->service->getKey()] = $line;
            }
        }

        ksort($limited);

        return new BookingServiceCheckResult($added, $limited);
    }

    /**
     * @return list<array<string, mixed>>|BookingOutcome
     */
    private function waive(StayServiceLine $line, BookingRequest $request): array|BookingOutcome
    {
        $serviceId = (int) $line->service->getKey();

        if (! $request->source->allowsExceptions()) {
            return BookingOutcome::problem(BookingProblem::ServiceUnavailable, serviceId: $serviceId);
        }

        return $this->exceptions->forService($line, $request->serviceExceptionReason, $request->actor)
            ?? BookingOutcome::problem(BookingProblem::ServiceExceptionReasonRequired, serviceId: $serviceId);
    }
}
