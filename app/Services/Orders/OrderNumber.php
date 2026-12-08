<?php

namespace App\Services\Orders;

use App\Models\Order;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Numer zamówienia (073 R48, R103): rok + 6 losowych znaków — `2027/K7Q2XM`, w adresie `2027-K7Q2XM`.
 *
 * Numer jest LOSOWY, nie kolejny: nie pozwala oszacować sprzedaży łowiska ani systemu. Alfabet to wielkie litery
 * i cyfry bez znaków mylących (0/O, 1/I/L) — 31 znaków. Rok wg strefy aplikacji. Unikalność wymusza indeks
 * `orders.number`; `unique()` losuje do skutku (31^6 ≈ 887 mln numerów na rok).
 */
final class OrderNumber
{
    public const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public const LENGTH = 6;

    /** Numer, którego nie ma jeszcze w bazie. Wyścig dwóch losowań zamyka indeks unikalny. */
    public static function unique(?CarbonInterface $now = null): string
    {
        do {
            $number = self::generate($now);
        } while (Order::query()->where('number', $number)->exists());

        return $number;
    }

    public static function generate(?CarbonInterface $now = null): string
    {
        $year = CarbonImmutable::instance($now ?? now())->setTimezone((string) config('app.timezone'))->format('Y');
        $code = '';

        for ($index = 0; $index < self::LENGTH; $index++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $year.'/'.$code;
    }

    public static function toRoute(string $number): string
    {
        return str_replace('/', '-', $number);
    }

    /** Numer z adresu albo `null`, gdy nie ma kształtu numeru — dane od klienta nie trafiają do zapytania surowe. */
    public static function fromRoute(string $routeNumber): ?string
    {
        $pattern = '/^(\d{4})-(['.self::ALPHABET.']{'.self::LENGTH.'})$/';

        return preg_match($pattern, $routeNumber, $parts) === 1 ? $parts[1].'/'.$parts[2] : null;
    }
}
