<?php

namespace App\Services;

use App\Models\Fishery;

/**
 * Stawki dzienne łowiska w groszach — jedyny odczyt kolumn `day_ticket_*_price` i `day_pass_*_price`
 * (zadanie 083, 083-R1, R6).
 *
 * ⚠️ **Dwie różne puste wartości** (083-R3, jak w cenniku dób — `cennik.md` §6):
 * - stawka ŁOWIĄCEGO pusta = **brak ceny**: produktu nie da się sprzedać (`null`); `0` to darmowy produkt, nie brak;
 * - stawka OSOBY TOWARZYSZĄCEJ pusta = **0 zł** — towarzyszący nie płaci (nie `null`).
 *
 * Klasa tylko odczytuje konfigurację. Wycenę dnia — razem z opłatą rezerwacyjną, ulgą posiadacza i odmową „brak
 * ceny" — liczy warstwa oferty dnia (zadanie 084); drugi literał przeliczenia kwoty na grosze to defekt.
 */
final class DayRates
{
    public function __construct(private readonly Fishery $fishery) {}

    /** Dniówka, łowiący — `null` = brak ceny, dniówki nie da się sprzedać. */
    public function ticketAngler(): ?int
    {
        return self::cents($this->fishery->day_ticket_angler_price);
    }

    /** Dniówka, osoba towarzysząca — puste znaczy 0. */
    public function ticketCompanion(): int
    {
        return self::cents($this->fishery->day_ticket_companion_price) ?? 0;
    }

    /** Wejściówka, łowiący — `null` = brak ceny, wejściówki nie da się sprzedać. */
    public function passAngler(): ?int
    {
        return self::cents($this->fishery->day_pass_angler_price);
    }

    /** Wejściówka, osoba towarzysząca — puste znaczy 0. */
    public function passCompanion(): int
    {
        return self::cents($this->fishery->day_pass_companion_price) ?? 0;
    }

    /** Opłata rezerwacyjna dniówki (082, R298) — 0, gdy łowisko jej nie pobiera; wejściówka opłaty nie ma. */
    public function ticketReservationFee(): int
    {
        return self::cents($this->fishery->day_ticket_reservation_fee) ?? 0;
    }

    private static function cents(mixed $amount): ?int
    {
        return $amount === null || $amount === '' ? null : (int) round(((float) $amount) * 100);
    }
}
