<?php

namespace Tests\Unit;

use App\Services\WriteTransaction;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

uses(TestCase::class);

/*
 * Ścieżki zapisu chronione blokadą wiersza liczą PO blokadzie (limit pozwolenia, egzemplarze usług) — w REPEATABLE
 * READ widziałyby migawkę sprzed blokady. Testy funkcjonalne tego nie zobaczą: biegną wewnątrz transakcji
 * `RefreshDatabase`, gdzie poziomu izolacji nie da się zmienić (dostepnosc.md §6).
 */
test('a top-level write transaction runs in READ COMMITTED on MySQL', function () {
    DB::shouldReceive('transactionLevel')->once()->andReturn(0);
    DB::shouldReceive('getDriverName')->once()->andReturn('mysql');
    DB::shouldReceive('statement')->once()->ordered()->with('SET TRANSACTION ISOLATION LEVEL READ COMMITTED')->andReturn(true);
    DB::shouldReceive('transaction')->once()->ordered()->andReturnUsing(fn (callable $operation) => $operation());

    expect(WriteTransaction::run(fn () => 'done'))->toBe('done');
});

test('a nested write transaction keeps the isolation level of the outer one', function () {
    DB::shouldReceive('transactionLevel')->once()->andReturn(1);
    DB::shouldReceive('statement')->never();
    DB::shouldReceive('transaction')->once()->andReturnUsing(fn (callable $operation) => $operation());

    expect(WriteTransaction::run(fn () => 'done'))->toBe('done');
});

test('other drivers get no isolation statement', function () {
    DB::shouldReceive('transactionLevel')->once()->andReturn(0);
    DB::shouldReceive('getDriverName')->once()->andReturn('sqlite');
    DB::shouldReceive('statement')->never();
    DB::shouldReceive('transaction')->once()->andReturnUsing(fn (callable $operation) => $operation());

    expect(WriteTransaction::run(fn () => 'done'))->toBe('done');
});

test('reservation and permit write paths open transactions only through WriteTransaction', function () {
    $root = dirname(__DIR__, 2).'/app/Services';

    foreach (['Booking/ReservationBooking.php', 'Permits/PermitSale.php', 'Orders/OrderPlacement.php', 'Orders/OrderLifecycle.php', 'Orders/OrderFulfilment.php', 'Payments/PaymentCheckout.php', 'Payments/PaymentNotifications.php'] as $file) {
        expect(str_contains(file_get_contents($root.'/'.$file), 'WriteTransaction::run('))->toBeTrue($file);
    }

    // Każda klasa ścieżek zapisu z blokadą wiersza — także przyszła — idzie przez `WriteTransaction` (dostepnosc.md §6).
    $offenders = [];

    foreach ((new Finder)->files()->in([$root.'/Booking', $root.'/Permits', $root.'/Orders', $root.'/Payments'])->name('*.php') as $file) {
        if (preg_match('/DB::(transaction|beginTransaction)\b/', $file->getContents()) === 1) {
            $offenders[] = $file->getRelativePathname();
        }
    }

    expect($offenders)->toBe([]);
});
