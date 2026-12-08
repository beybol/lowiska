<?php

namespace App\Enums;

/**
 * Typ rezerwacji (zadanie 084, ADR-039, 084-R2): pobyt w dobach, dniówka (jeden dzień na stanowisku, w godzinach dnia
 * łowiska) albo wejściówka (dzień bez stanowiska — bez gwarancji miejsca i bez slotu).
 *
 * ⚠️ Termin dnia mieszka w tych samych kolumnach co pobyt (084-R1): `first_night_on` = data dnia, `nights` = 1, godziny
 * dnia w `starts_at`/`ends_at`. Typ mówi, jak czytać te pola — tam, gdzie „doba" znaczy dla dnia coś innego (opis
 * terminu, rozbicie ceny, limity pozwolenia), decyduje typ, nie liczba dób.
 */
enum ReservationKind: string
{
    case Stay = 'stay';

    case DayTicket = 'day_ticket';

    case DayPass = 'day_pass';

    public function label(): string
    {
        return match ($this) {
            self::Stay => __('Stay'),
            self::DayTicket => __('Day ticket'),
            self::DayPass => __('Day pass'),
        };
    }

    /** Dniówka albo wejściówka — sprzedaż na dzień, nie na doby. */
    public function isDay(): bool
    {
        return $this !== self::Stay;
    }

    /** Rezerwacja zajmuje stanowisko — wejściówka nie ma ani stanowiska, ani slotu. */
    public function hasPosition(): bool
    {
        return $this !== self::DayPass;
    }

    /**
     * Typ z zamrożonych warunków (`reservation_terms.day.kind`, 084-R10) — warunki pobytu nie niosą bloku dnia.
     *
     * @param  array<string, mixed>  $terms
     */
    public static function ofTerms(array $terms): self
    {
        return self::tryFrom((string) ($terms['day']['kind'] ?? '')) ?? self::Stay;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return array_column(array_map(fn (self $kind): array => [$kind->value, $kind->label()], self::cases()), 1, 0);
    }
}
