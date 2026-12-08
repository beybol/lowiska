<?php

namespace App\Services\Booking;

use App\Models\Reservation;
use App\Services\StayServicesQuote;
use InvalidArgumentException;

/**
 * Zmiana warunków istniejącej rezerwacji (ADR-026 pkt 3): zablokowana rezerwacja, jej pola kształtujące
 * warunki SPRZED zmiany i powód. Stan „przed" powstaje przy konstrukcji — zanim zapis zaktualizuje wiersz.
 */
final readonly class BookingChange
{
    /** Pola rezerwacji kształtujące warunki — porównywane przy zmianie warunków i zapisywane w dzienniku. */
    public const TERMS_DRIVERS = ['position_id', 'first_night_on', 'nights', 'fishery_angler_id'];

    /** @var array<string, mixed> */
    public array $before;

    public function __construct(
        public Reservation $reservation,
        public string $reason,
    ) {
        // Zmiana warunków przelicza POBYT w dobach — dniówka i wejściówka nie mają tu jeszcze swojej ścieżki
        // (zadanie 084); bez tej bramki zmiana zapisałaby dzień jako doby.
        if ($reservation->isDay()) {
            throw new InvalidArgumentException('The terms of a day reservation can not change through the stay write path.');
        }

        $this->before = $reservation->only(self::TERMS_DRIVERS);
    }

    /**
     * Czy zmiana zostawia cenę zamrożoną (047, C2): nie zmieniło się nic, co ją kształtuje — stanowisko, termin,
     * liczba dób, skład i usługi (z obowiązkowymi, po wycenie `$quote`). Zmiana samej ceny uzgodnionej, notatki
     * czy kontaktu nie przelicza ceny po dzisiejszym cenniku — i nie dobiera od nowa pozwolenia, które tę cenę
     * wyznaczyło (zadanie 064).
     */
    public function keepsPrice(BookingRequest $request, BookingStay $stay, StayServicesQuote $quote): bool
    {
        return self::unchanged(
            $this->reservation,
            $this->before,
            [(int) $stay->position->getKey(), $stay->first->toDateString(), $request->nights, $request->anglers, $request->companions],
            $quote,
        );
    }

    /**
     * Ta sama reguła dla podglądu — formularz edycji (`ReservationFormQuote::for()`) pyta przed zapisem, więc porównuje
     * z rezerwacją jeszcze niezmienioną. Jeden dom reguły: formularz i zapis nie mogą się rozjechać (przegląd 058–064).
     */
    public static function keepsPriceOf(Reservation $reservation, int $positionId, string $firstNightOn, int $nights, int $anglers, int $companions, StayServicesQuote $quote): bool
    {
        return self::unchanged(
            $reservation,
            $reservation->only(self::TERMS_DRIVERS),
            [$positionId, $firstNightOn, $nights, $anglers, $companions],
            $quote,
        );
    }

    /**
     * @param  array<string, mixed>  $before  pola `TERMS_DRIVERS` sprzed zmiany
     * @param  array{0: int, 1: string, 2: int, 3: int, 4: int}  $after  stanowisko, pierwsza doba (Y-m-d), doby, wędkarze, osoby towarzyszące
     */
    private static function unchanged(Reservation $reservation, array $before, array $after, StayServicesQuote $quote): bool
    {
        $old = $reservation->terms;

        if ($old === null) {
            return false;
        }

        [$positionId, $firstNightOn, $nights, $anglers, $companions] = $after;
        $newServices = [];

        foreach ($quote->chosen() as $line) {
            $newServices[(int) $line->service->getKey()] = $line->quantity;
        }

        ksort($newServices);

        return (int) $before['position_id'] === $positionId
            && $before['first_night_on']->toDateString() === $firstNightOn
            && (int) $before['nights'] === $nights
            && $old->anglers === $anglers
            && $old->companions === $companions
            && $old->serviceQuantities() === $newServices;
    }
}
