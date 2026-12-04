<?php

namespace Tests\Unit;

use App\Services\OrganizationOwnershipMigrator;

/**
 * Plan migracji własności na organizacje (zadanie 056). Testowany jako czysta funkcja — migracji
 * nie da się uruchomić na zasianych danych, bo `RefreshDatabase` migruje w `setUp()`
 * (`dziennik-zmian.md` §2).
 */
test('one organization per account, shared by its companies and fisheries', function () {
    $plan = OrganizationOwnershipMigrator::plan(
        companies: [
            ['id' => 1, 'user_id' => 10],
            ['id' => 2, 'user_id' => 10],
            ['id' => 3, 'user_id' => 20],
        ],
        fisheries: [
            ['id' => 100, 'user_id' => 10, 'company_id' => 1],
            ['id' => 101, 'user_id' => 10, 'company_id' => 2],
            ['id' => 102, 'user_id' => 20, 'company_id' => 3],
        ],
    );

    expect($plan['organizations'])->toBe(['user:10' => 10, 'user:20' => 20]);
    expect($plan['companies'])->toBe([1 => 'user:10', 2 => 'user:10', 3 => 'user:20']);
    expect($plan['fisheries'])->toBe([100 => 'user:10', 101 => 'user:10', 102 => 'user:20']);
    expect($plan['mismatched_fisheries'])->toBe([]);
});

test('a fishery inconsistent with its company goes to the organization of the company', function () {
    $plan = OrganizationOwnershipMigrator::plan(
        companies: [['id' => 1, 'user_id' => 10]],
        fisheries: [['id' => 100, 'user_id' => 99, 'company_id' => 1]],
    );

    expect($plan['fisheries'])->toBe([100 => 'user:10']);
    expect($plan['mismatched_fisheries'])->toBe([100]);
    // Konto 99 ma tylko niespójne łowisko — nie dostaje organizacji.
    expect($plan['organizations'])->toBe(['user:10' => 10]);
});

test('a fishery without a company keeps the organization of its own account', function () {
    $plan = OrganizationOwnershipMigrator::plan(
        companies: [],
        fisheries: [['id' => 100, 'user_id' => 30, 'company_id' => null]],
    );

    expect($plan['organizations'])->toBe(['user:30' => 30]);
    expect($plan['fisheries'])->toBe([100 => 'user:30']);
});

test('records without an account get their own organization without members', function () {
    $plan = OrganizationOwnershipMigrator::plan(
        companies: [['id' => 1, 'user_id' => null]],
        fisheries: [
            ['id' => 100, 'user_id' => null, 'company_id' => 1],
            ['id' => 101, 'user_id' => null, 'company_id' => null],
        ],
    );

    expect($plan['organizations'])->toBe(['company:1' => null, 'fishery:101' => null]);
    expect($plan['companies'])->toBe([1 => 'company:1']);
    expect($plan['fisheries'])->toBe([100 => 'company:1', 101 => 'fishery:101']);
    expect($plan['mismatched_fisheries'])->toBe([]);
});

test('a fishery pointing at a missing company keeps the organization of its account, the next ones are still planned', function () {
    $plan = OrganizationOwnershipMigrator::plan(
        companies: [['id' => 1, 'user_id' => 10]],
        fisheries: [
            ['id' => 100, 'user_id' => 10, 'company_id' => 1],
            ['id' => 101, 'user_id' => 30, 'company_id' => 999],
            ['id' => 102, 'user_id' => 10, 'company_id' => 1],
        ],
    );

    expect($plan['fisheries'])->toBe([100 => 'user:10', 101 => 'user:30', 102 => 'user:10']);
    expect($plan['organizations'])->toBe(['user:10' => 10, 'user:30' => 30]);
    expect($plan['mismatched_fisheries'])->toBe([]);
});
