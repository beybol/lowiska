<?php

namespace Tests\Unit;

use App\Providers\AppServiceProvider;
use App\Services\Payments\FakePaymentDriver;
use App\Services\Payments\PaymentDrivers;

/**
 * Zadanie 075 (R65, R159, R263): atrapa płatności wyłącznie na liście dozwolonych środowisk (`local`, `testing`,
 * `staging`). Dwie warstwy — bramka startu przerywa start przy błędnej konfiguracji, a `PaymentDrivers::resolve()`
 * niezależnie od niej nie zwraca atrapy poza listą.
 *
 * Testy jednostkowe (nie dziedziczą po Tests\TestCase): czyste funkcje z syntetycznymi wartościami, bez podnoszenia
 * aplikacji — jak `UploadDiskGuardTest`.
 */
test('an environment without payment configuration starts everywhere', function (string $environment) {
    AppServiceProvider::assertPaymentDriverIsSafe($environment, null);
    AppServiceProvider::assertPaymentDriverIsSafe($environment, '');
    AppServiceProvider::assertPaymentDriverIsSafe($environment, '  ');
})->with(['local', 'testing', 'staging', 'production', 'prod', 'Production'])->throwsNoExceptions();

test('the fake driver may be named explicitly in the allowed environments', function (string $environment) {
    AppServiceProvider::assertPaymentDriverIsSafe($environment, 'fake');
})->with(['local', 'testing', 'staging'])->throwsNoExceptions();

test('refuses to boot with the fake driver enabled explicitly outside the allowed environments', function (string $environment) {
    AppServiceProvider::assertPaymentDriverIsSafe($environment, 'fake');
})->with(['production', 'prod', 'Production', 'Staging', 'demo', ''])
    ->throws(\RuntimeException::class, 'Fake payment driver is not allowed in the');

test('refuses to boot with a driver the application does not know', function (string $environment) {
    AppServiceProvider::assertPaymentDriverIsSafe($environment, 'no-such-operator');
})->with(['staging', 'production'])->throws(\RuntimeException::class);

test('the allowed list is exact: local, testing and staging only', function () {
    expect(PaymentDrivers::FAKE_ENVIRONMENTS)->toBe(['local', 'testing', 'staging'])
        ->and(PaymentDrivers::allowsFake('staging'))->toBeTrue()
        ->and(PaymentDrivers::allowsFake('Staging'))->toBeFalse()
        ->and(PaymentDrivers::allowsFake('prod'))->toBeFalse()
        ->and(PaymentDrivers::allowsFake('production'))->toBeFalse()
        ->and(PaymentDrivers::allowsFake(' local'))->toBeFalse();
});

test('without configuration: demo mode in the allowed environments, payments disabled anywhere else', function () {
    expect(PaymentDrivers::resolve('local', null))->toBe(FakePaymentDriver::NAME)
        ->and(PaymentDrivers::resolve('testing', ''))->toBe(FakePaymentDriver::NAME)
        ->and(PaymentDrivers::resolve('staging', null))->toBe(FakePaymentDriver::NAME)
        ->and(PaymentDrivers::resolve('production', null))->toBeNull()
        ->and(PaymentDrivers::resolve('production', ''))->toBeNull()
        ->and(PaymentDrivers::resolve('production', ' '))->toBeNull()
        ->and(PaymentDrivers::resolve('prod', null))->toBeNull()
        ->and(PaymentDrivers::resolve('Production', null))->toBeNull()
        ->and(PaymentDrivers::resolve('demo', null))->toBeNull();
});

test('the fake driver never resolves outside the allowed environments, even when the boot gate did not run', function () {
    expect(PaymentDrivers::resolve('production', 'fake'))->toBeNull()
        ->and(PaymentDrivers::resolve('prod', 'fake'))->toBeNull()
        ->and(PaymentDrivers::resolve('Production', 'fake'))->toBeNull()
        ->and(PaymentDrivers::resolve('staging', 'fake'))->toBe(FakePaymentDriver::NAME)
        ->and(PaymentDrivers::resolve('staging', ' fake '))->toBe(FakePaymentDriver::NAME);
});

test('an unknown driver resolves to no payments at all', function () {
    expect(PaymentDrivers::resolve('staging', 'no-such-operator'))->toBeNull()
        ->and(PaymentDrivers::resolve('production', 'no-such-operator'))->toBeNull()
        ->and(PaymentDrivers::knows('fake'))->toBeTrue()
        ->and(PaymentDrivers::knows('no-such-operator'))->toBeFalse();
});
