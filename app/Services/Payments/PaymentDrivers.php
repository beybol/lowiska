<?php

namespace App\Services\Payments;

/**
 * JEDYNE miejsce rozstrzygające, który sterownik płatności działa w tym środowisku (zadanie 075, R65, ADR-037).
 *
 * | `payments.driver` | poza produkcją              | `APP_ENV=production`            |
 * |-------------------|-----------------------------|---------------------------------|
 * | puste             | atrapa `fake` (tryb demo)   | płatności wyłączone             |
 * | `fake`            | atrapa `fake` (tryb demo)   | start przerwany (bramka startu) |
 * | znany operator    | ten operator                | ten operator                    |
 * | nieznana nazwa    | start przerwany             | start przerwany                 |
 *
 * ⚠️ Dwie warstwy naraz: bramka startu (`AppServiceProvider::assertPaymentDriverIsSafe()`) przerywa start przy
 * błędnej konfiguracji, a `resolve()` niezależnie od niej NIGDY nie zwraca atrapy na produkcji — gdyby bramka nie
 * zadziałała, płatności są wyłączone, a nie darmowe.
 *
 * Pytają tędy: `OnlineSale::availableIn()` (czy zakup online w ogóle działa), `PaymentCheckout`, strona atrapy
 * i podsumowanie zakupu (oznaczenie trybu demonstracyjnego).
 */
final class PaymentDrivers
{
    public const PRODUCTION = 'production';

    /**
     * Sterowniki znane aplikacji: nazwa → klasa. Prawdziwy operator dochodzi tutaj (etap 6).
     *
     * @var array<string, class-string<PaymentDriver>>
     */
    private const DRIVERS = [
        FakePaymentDriver::NAME => FakePaymentDriver::class,
    ];

    /** Czy aplikacja zna sterownik o tej nazwie. */
    public static function knows(string $name): bool
    {
        return isset(self::DRIVERS[$name]);
    }

    /**
     * Nazwa działającego sterownika albo `null`, gdy płatności są wyłączone. Czysta funkcja — bez `config()`
     * i `app()` — testowana bez podnoszenia aplikacji.
     */
    public static function resolve(string $environment, ?string $configured): ?string
    {
        $configured = trim((string) $configured);
        $production = $environment === self::PRODUCTION;

        if ($configured === '') {
            return $production ? null : FakePaymentDriver::NAME;
        }

        if (! self::knows($configured) || ($production && $configured === FakePaymentDriver::NAME)) {
            return null;
        }

        return $configured;
    }

    /** Nazwa sterownika działającego w tym środowisku albo `null`. */
    public static function activeName(): ?string
    {
        $configured = config('payments.driver');

        return self::resolve((string) app()->environment(), is_string($configured) ? $configured : null);
    }

    /** Sterownik działający w tym środowisku albo `null`, gdy płatności są wyłączone. */
    public static function active(): ?PaymentDriver
    {
        $name = self::activeName();

        return $name === null ? null : app(self::DRIVERS[$name]);
    }

    /** Czy w tym środowisku da się zapłacić — warunek zakupu online (`OnlineSale`). */
    public static function enabled(): bool
    {
        return self::activeName() !== null;
    }

    /** Tryb demonstracyjny: działa atrapa, płatność jest symulowana (oznaczenie w koszyku i na stronie atrapy, R66). */
    public static function isDemo(): bool
    {
        return self::activeName() === FakePaymentDriver::NAME;
    }
}
