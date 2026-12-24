<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Policies\CompanyPolicy;
use App\Services\OrganizationProvisioner;

/** Granice organizacji w `CompanyPolicy`: uprawnienie Shielda nie wystarcza, liczy się członkostwo. */
function companyOwner(): User
{
    $owner = User::factory()->create();
    OrganizationProvisioner::forOwner($owner);

    return $owner->fresh();
}

test('an owner reaches companies of the own organization only', function (string $ability) {
    $owner = companyOwner();
    $policy = new CompanyPolicy;

    expect($policy->{$ability}($owner, Company::factory()->forUser($owner)->create()))->toBeTrue()
        ->and($policy->{$ability}($owner, Company::factory()->forUser(companyOwner())->create()))->toBeFalse();
})->with(['view', 'update', 'delete']);

test('an administrator reaches every company, also when holding the owner role', function (string $ability) {
    $admin = test()->createSuperAdmin();
    $company = Company::factory()->forUser(companyOwner())->create();
    $policy = new CompanyPolicy;
    expect($policy->{$ability}($admin, $company))->toBeTrue();

    $admin->assignRole('owner');
    expect($policy->{$ability}($admin->fresh(), $company))->toBeTrue();
})->with(['view', 'update', 'delete', 'managePaymentAccount']);

test('without the permission nobody reaches a company and the Tpay account is never for owners', function () {
    $owner = companyOwner();
    $company = Company::factory()->forUser($owner)->create();
    $stranger = User::factory()->create();
    $policy = new CompanyPolicy;

    expect($policy->view($stranger, $company))->toBeFalse()
        ->and($policy->update($stranger, $company))->toBeFalse()
        ->and($policy->delete($stranger, $company))->toBeFalse()
        ->and($policy->managePaymentAccount($owner, $company))->toBeFalse();
});
