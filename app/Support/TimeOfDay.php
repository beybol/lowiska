<?php

namespace App\Support;

/**
 * Pora dnia jako liczba minut od północy — do porównywania godzin z pól formularza i kolumn `TIME`.
 *
 * Stan pola godziny bywa `15:00`, `15:00:00` albo pełną datą z godziną (`2026-12-08 15:00:00`), a kolumna `TIME`
 * wraca z bazy jako `HH:MM:SS`. Porównanie tekstów działa tylko dla jednego z tych kształtów, więc porównuje się
 * minuty.
 */
final class TimeOfDay
{
    /**
     * @return int|null minuty od północy (0–1439); `null`, gdy wartość jest pusta albo nie jest godziną
     */
    public static function minutes(mixed $time): ?int
    {
        if (! is_string($time) || ! preg_match('/(\d{1,2}):(\d{2})(?::\d{2})?\s*$/', trim($time), $parts)) {
            return null;
        }

        $hours = (int) $parts[1];
        $minutes = (int) $parts[2];

        return $hours > 23 || $minutes > 59 ? null : $hours * 60 + $minutes;
    }
}
