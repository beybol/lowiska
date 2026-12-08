<?php

namespace App\Services\Booking;

use App\Enums\ReservationKind;
use App\Enums\ReservationSource;
use App\Models\Fishery;
use App\Models\FisheryAngler;
use App\Models\Position;
use App\Models\User;
use App\Services\AnglerDetails;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Żądanie zapisu DNIA — dniówki albo wejściówki (zadanie 084) — wejście jedynej ścieżki zapisu
 * (`ReservationBooking::bookDay()` / `holdDay()`). Odpowiednik `BookingRequest` pobytu.
 *
 * `date` to data dnia w strefie łowiska. Dniówka ma stanowisko łowiska, wejściówka — nie ma (ADR-039).
 *
 * ⚠️ Wyjątki (`exceptionReason`, cena uzgodniona) przyjmuje wyłącznie kanał operatora i admina — jak przy pobycie
 * (`ReservationSource::allowsExceptions()`). Usług dodatkowych dnia ścieżka zapisu w 084 nie przyjmuje.
 */
final readonly class DayBookingRequest
{
    public function __construct(
        public ReservationKind $kind,
        public Fishery $fishery,
        public ?Position $position,
        public string $date,
        public AnglerDetails|FisheryAngler $angler,
        public ReservationSource $source,
        public ?User $actor = null,
        public int $anglers = 1,
        public int $companions = 0,
        public ?int $agreedTotalCents = null,
        public ?string $agreedPriceReason = null,
        public ?string $exceptionReason = null,
        public ?string $internalNote = null,
        public ?CarbonImmutable $confirmBy = null,
    ) {
        if (! $kind->isDay()) {
            throw new InvalidArgumentException('A stay is booked through BookingRequest.');
        }

        if ($anglers < 1 || $companions < 0) {
            throw new InvalidArgumentException('A day needs at least one angler.');
        }

        if ($kind->hasPosition() !== ($position !== null)) {
            throw new InvalidArgumentException('A day ticket needs a position and a day pass has none.');
        }

        if ($position !== null && (int) $position->fishery_id !== (int) $fishery->getKey()) {
            throw new InvalidArgumentException('The position belongs to another fishery.');
        }
    }
}
