<?php

namespace App\Services\Orders;

use Illuminate\Support\Facades\RateLimiter;

/**
 * Limit NOWYCH zamówień (poprawka po przeglądzie bezpieczeństwa, R264) — jedyny dom tej reguły; pyta o nią wyłącznie
 * `OrderPlacement::place()`. Zamówienie blokuje stanowisko, usługi i miejsce w limicie sprzedaży pozwoleń na kilkanaście
 * minut bez żadnej opłaty, więc bez limitu jedno konto (albo wiele kont z jednego adresu) mogło w kółko zajmować
 * terminy innym wędkarzom.
 *
 * Dwa liczniki naraz, okno godzinowe: konto (`config('orders.limits.per_account_per_hour')`) i adres IP klienta
 * (`config('orders.limits.per_ip_per_hour')`; IP wiarygodne dzięki `trustProxies` z zadania 055). Liczy się wyłącznie
 * zamówienie, które POWSTAŁO — odmowa z reguł sprzedaży nie zużywa limitu.
 *
 * Limit jest miękki: sprawdzenie i zliczenie to dwa kroki, więc równoległe żądania mogą go przekroczyć o kilka
 * zamówień. To wystarcza — cel to odcięcie blokowania na masową skalę, nie dokładny licznik.
 */
final class OrderPlacementLimit
{
    public const DECAY_SECONDS = 60 * 60;

    /** Czy żądanie mieści się w limicie — sprawdzane przed utworzeniem zamówienia. */
    public static function allows(OrderRequest $request): bool
    {
        foreach (self::counters($request) as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return false;
            }
        }

        return true;
    }

    /** Zlicza zamówienie, które właśnie powstało. */
    public static function record(OrderRequest $request): void
    {
        foreach (array_keys(self::counters($request)) as $key) {
            RateLimiter::hit($key, self::DECAY_SECONDS);
        }
    }

    /**
     * Klucz licznika → dopuszczalna liczba zamówień w oknie. Adres IP tylko wtedy, gdy żądanie go niesie.
     *
     * @return array<string, int>
     */
    private static function counters(OrderRequest $request): array
    {
        $counters = ['orders-account:'.$request->user->getKey() => (int) config('orders.limits.per_account_per_hour')];

        if ($request->ipAddress !== null && $request->ipAddress !== '') {
            $counters['orders-ip:'.hash('sha256', $request->ipAddress)] = (int) config('orders.limits.per_ip_per_hour');
        }

        return $counters;
    }
}
