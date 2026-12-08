<?php

namespace App\Services\Booking;

use App\Enums\BookingProblem;
use App\Models\Position;

/**
 * Pojemność stanowiska — walidacja składu, nie zajętość (ADR-025 pkt 8): łowiący ponad `max_anglers` albo wszystkie
 * osoby ponad `max_people` to odmowa bez wyjątku operatora. Jedna reguła dla pobytu i dniówki (zadanie 084);
 * wejściówka nie ma stanowiska, więc pojemności nie sprawdza.
 */
final class BookingCapacity
{
    public static function refusal(Position $position, int $anglers, int $companions): ?BookingOutcome
    {
        $tooManyAnglers = $position->max_anglers !== null && $anglers > (int) $position->max_anglers;
        $tooManyPeople = $position->max_people !== null && $anglers + $companions > (int) $position->max_people;

        return $tooManyAnglers || $tooManyPeople ? BookingOutcome::problem(BookingProblem::CapacityExceeded) : null;
    }
}
