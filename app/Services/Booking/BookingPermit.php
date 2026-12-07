<?php

namespace App\Services\Booking;

use App\Enums\BookingProblem;
use App\Services\Permits\PermitEntitlement;

/**
 * Krok pozwolenia w zapisie rezerwacji (zadanie 064) — między pojemnością a ofertą: wymóg pozwolenia stanowiska
 * i limity rodzaju (058) z wyjątkiem operatora (R2).
 *
 * Co pozwolenia wędkarza dają w pobycie, ustala `PermitEntitlements` (po blokadzie wierszy pozwoleń w
 * `ReservationBooking`); tu zapada wyłącznie: przechodzi, wyjątek z powodem albo odmowa.
 *
 * - wymóg niespełniony (brak rodzaju, sezon nie obejmuje pobytu) i przekroczony wyjątkiem — rezerwacja bez pozwolenia,
 *   cena bez zniżki;
 * - limit wyczerpany i przekroczony wyjątkiem — rezerwacja NA tym pozwoleniu, ponad limit, z ceną posiadacza.
 *
 * Klasa tylko decyduje — nie pisze, nie blokuje i nie rzuca `BookingRefused` (zadanie 061, R1).
 */
final readonly class BookingPermit
{
    public function __construct(private BookingExceptions $exceptions) {}

    public function check(PermitEntitlement $entitlement, BookingRequest $request): BookingOutcome|BookingPermitResult
    {
        $reason = $entitlement->refusal;

        if ($reason === null) {
            return new BookingPermitResult($entitlement, $entitlement->permit, []);
        }

        if (! $request->source->allowsExceptions()) {
            return BookingOutcome::refused($reason);
        }

        $waived = $this->exceptions->forPermit($reason, $request->exceptionReason, $request->actor);

        return $waived === null
            ? BookingOutcome::problem(BookingProblem::ExceptionReasonRequired, $reason)
            : new BookingPermitResult($entitlement, $entitlement->exhausted, $waived);
    }
}
