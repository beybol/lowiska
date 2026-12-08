<?php

namespace App\Services\Payments;

/**
 * JEDYNE miejsce rozstrzygające, który sterownik płatności działa w tym środowisku (zadanie 075, R65, ADR-037).
 *
 * | `payments.driver` | `local`, `testing`, `staging` | każde inne środowisko           |
 * |-------------------|-------------------------------|---------------------------------|
 * | puste             | atrapa `fake` (tryb demo)     | płatności wyłączone             |
 * | `fake`            | atrapa `fake` (tryb demo)     | start przerwany (bramka startu) |
 * | znany operator    | ten operator                  | ten operator                    |
 * | nieznana nazwa    | start przerwany               | start przerwany                 |
 *
 * ⚠️ Atrapa działa wyłącznie na LIŚCIE DOZWOLONEJ (`FAKE_ENVIRONMENTS`, dokładne porównanie) — nie „poza produkcją”.
 * Literówka albo inna wielkość liter w `APP_ENV` (`prod`, `Production`) oznacza płatności wyłączone, nie darmowe.
 *
 * ⚠️ Dwie warstwy naraz: bramka startu (`AppServiceProvider::assertPaymentDriverIsSafe()`) przerywa start przy
 * błędnej konfiguracji, a `resolve()` niezależnie od niej NIGDY nie zwraca atrapy poza listą dozwoloną — gdyby bramka
 * nie zadziałała, płatności są wyłączone, a nie darmowe.
 *
 * Pytają tędy: `OnlineSale::availableIn()` (czy zakup online w ogóle działa), `PaymentCheckout`, strona atrapy
 * i podsumowanie zakupu (oznaczenie trybu demonstracyjnego).
 */
final class PaymentDrivers
{
    /**
     * Środowiska, w których wolno działać atrapie płatności (zadanie 075, R263). JEDYNA kopia tej listy — czyta ją
     * także bramka startu. Każde inne środowisko bez sterownika = płatności wyłączone.
     *
     * @var list<string>
     */
    public const FAKE_ENVIRONMENTS = ['local', 'testing', 'staging'];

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

    /** Czy atrapa płatności może działać w tym środowisku — dokładne porównanie z listą dozwoloną. */
    public static function allowsFake(string $environment): bool
    {
        return in_array($environment, self::FAKE_ENVIRONMENTS, true);
    }

    /**
     * Nazwa działającego sterownika albo `null`, gdy płatności są wyłączone. Czysta funkcja — bez `config()`
     * i `app()` — testowana bez podnoszenia aplikacji.
     */
    public static function resolve(string $environment, ?string $configured): ?string
    {
        $configured = trim((string) $configured);
        $fakeAllowed = self::allowsFake($environment);

        if ($configured === '') {
            return $fakeAllowed ? FakePaymentDriver::NAME : null;
        }

        if (! self::knows($configured) || (! $fakeAllowed && $configured === FakePaymentDriver::NAME)) {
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
