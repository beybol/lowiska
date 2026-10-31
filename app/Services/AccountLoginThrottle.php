<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Limit nieudanych logowań na KONTO, sumowany ze wszystkich adresów IP (zadanie 055, R1) — jedyny dom tej
 * reguły dla logowania portalu (`LoginRequest`) i obu paneli (`App\Filament\Pages\Auth\Login`).
 *
 * ⚠️ Klucz to konto dopasowane w bazie, nie tekst wpisany w formularzu. Kolacja `utf8mb4_unicode_ci` zrównuje
 * akcenty i znaki pełnej szerokości (`ｊohn@…` loguje do wiersza `john@…`), więc klucz z wpisanego tekstu dawał
 * każdemu wariantowi świeży licznik. Adres bez konta dostaje hash — i ten sam komunikat, żeby limit nie zdradzał,
 * czy konto istnieje.
 *
 * ⚠️ Licznik rośnie PRZED próbą (`attempt()`), a udane logowanie go zeruje (`clear()`). „Sprawdź, potem zwiększ"
 * przepuszczałoby równoległe żądania ponad limit.
 */
final class AccountLoginThrottle
{
    public const MAX_FAILED_ATTEMPTS = 10;

    public const DECAY_SECONDS = 15 * 60;

    public static function key(string $email): string
    {
        $userId = User::query()->where('email', $email)->value('id');

        return $userId !== null
            ? 'login-account:'.$userId
            : 'login-address:'.hash('sha256', Str::lower(trim($email)));
    }

    /**
     * Liczy próbę i mówi, czy wolno ją wykonać.
     */
    public static function attempt(string $key): bool
    {
        return RateLimiter::hit($key, self::DECAY_SECONDS) <= self::MAX_FAILED_ATTEMPTS;
    }

    public static function clear(string $key): void
    {
        RateLimiter::clear($key);
    }

    public static function availableIn(string $key): int
    {
        return RateLimiter::availableIn($key);
    }
}
