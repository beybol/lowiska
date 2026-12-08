<?php

namespace Tests\Unit;

use App\Providers\AppServiceProvider;
use App\Services\Payments\FakePaymentDriver;
use App\Services\Payments\PaymentDrivers;

/**
 * Zadanie 075 (R65, R159): atrapa płatności nigdy na produkcji. Dwie warstwy — bramka startu przerywa start przy
 * błędnej konfiguracji, a `PaymentDrivers::resolve()` niezależnie od niej nie zwraca atrapy na produkcji.
 *
 * Testy jednostkowe (nie dziedziczą po Tests\TestCase): czyste funkcje z syntetycznymi wartościami, bez podnoszenia
 * aplikacji — jak `UploadDiskGuardTest`.
 */
test('an environment without payment configuration starts everywhere', function (string $environment) {
    AppServiceProvider::assertPaymentDriverIsSafe($environment, null);
    AppServiceProvider::assertPaymentDriverIsSafe($environment, '');
    AppServiceProvider::assertPaymentDriverIsSafe($environment, '  ');
})->with(['local', 'testing', 'staging', 'production'])->throwsNoExceptions();

test('the fake driver may be named explicitly outside production', function (string $environment) {
    AppServiceProvider::assertPaymentDriverIsSafe($environment, 'fake');
})->with(['local', 'testing', 'staging'])->throwsNoExceptions();

test('refuses to boot on production with the fake driver enabled explicitly', function () {
    AppServiceProvider::assertPaymentDriverIsSafe('production', 'fake');
})->throws(\RuntimeException::class, 'Fake payment driver is not allowed in production.');

test('refuses to boot with a driver the application does not know', function (string $environment) {
    AppServiceProvider::assertPaymentDriverIsSafe($environment, 'no-such-operator');
})->with(['staging', 'production'])->throws(\RuntimeException::class);

test('without configuration: demo mode outside production, payments disabled on production', function () {
    expect(PaymentDrivers::resolve('local', null))->toBe(FakePaymentDriver::NAME)
        ->and(PaymentDrivers::resolve('testing', ''))->toBe(FakePaymentDriver::NAME)
        ->and(PaymentDrivers::resolve('staging', null))->toBe(FakePaymentDriver::NAME)
        ->and(PaymentDrivers::resolve('production', null))->toBeNull()
        ->and(PaymentDrivers::resolve('production', ''))->toBeNull()
        ->and(PaymentDrivers::resolve('production', ' '))->toBeNull();
});

test('the fake driver never resolves on production, even when the boot gate did not run', function () {
    expect(PaymentDrivers::resolve('production', 'fake'))->toBeNull()
        ->and(PaymentDrivers::resolve('staging', 'fake'))->toBe(FakePaymentDriver::NAME)
        ->and(PaymentDrivers::resolve('staging', ' fake '))->toBe(FakePaymentDriver::NAME);
});

test('an unknown driver resolves to no payments at all', function () {
    expect(PaymentDrivers::resolve('staging', 'no-such-operator'))->toBeNull()
        ->and(PaymentDrivers::resolve('production', 'no-such-operator'))->toBeNull()
        ->and(PaymentDrivers::knows('fake'))->toBeTrue()
        ->and(PaymentDrivers::knows('no-such-operator'))->toBeFalse();
});
