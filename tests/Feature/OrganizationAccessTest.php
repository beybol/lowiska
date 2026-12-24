<?php

namespace Tests\Feature;

use App\Filament\Resources\CompanyResource\Pages\CreateCompany;
use App\Filament\Resources\CompanyResource\Pages\ListCompanies;
use App\Filament\Resources\FisheryResource\Pages\ListFisheries;
use App\Models\Company;
use App\Models\Fishery;
use App\Models\Organization;
use App\Models\State;
use App\Models\User;
use App\Services\OrganizationProvisioner;
use Database\Factories\CompanyFactory;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/**
 * Własność przez organizację (zadanie 056, ADR-030): dostęp wynika z członkostwa w organizacji
 * łowiska i firmy, nie z konta, które je założyło. Jeden dom tej odpowiedzi: `User::organizationIds()`.
 *
 * ⚠️ Panel ustawiany jawnie — `Livewire::test()` bez tego testuje panel domyślny (`panel-wlasciciela.md` §5).
 */
function organizationOperator(string $name = 'Operator'): User
{
    $user = User::factory()->create(['name' => $name]);
    OrganizationProvisioner::forOwner($user);

    return $user;
}

function actingInOwnerPanel(User $user): void
{
    test()->actingAs($user);
    Filament::setCurrentPanel('owner');
}

test('the first company of an operator creates the organization and the next ones join it', function () {
    $operator = organizationOperator();
    actingInOwnerPanel($operator);
    $state = State::factory()->create();
    $data = fn (string $name): array => [
        'name' => $name,
        'tin' => CompanyFactory::taxId(),
        'street' => 'Polna',
        'house_number' => '5',
        'postal_code' => '11-111',
        'city' => 'Kraków',
        'state_id' => $state->id,
    ];

    // Konto łowiska ma organizację od założenia (zadanie 065) — firmy dołączają do niej.
    expect($operator->organizations()->count())->toBe(1);

    Livewire::test(CreateCompany::class)->fillForm($data('Pierwsza'))->call('create')->assertHasNoFormErrors();
    Livewire::test(CreateCompany::class)->fillForm($data('Druga'))->call('create')->assertHasNoFormErrors();

    $organizations = $operator->organizations()->get();
    expect($organizations)->toHaveCount(1);
    expect($organizations->first()->pivot->role)->toBe(Organization::ROLE_OWNER);
    expect(Company::query()->pluck('organization_id')->unique()->all())->toBe([$organizations->first()->id]);
});

test('access follows organization membership, not the account that created the records', function () {
    $founder = organizationOperator('Zalozyciel');
    $fishery = Fishery::factory()->forUser($founder)->create();
    $organization = $fishery->organization;

    // Drugi członek tej samej organizacji (np. nowy zarząd stowarzyszenia) widzi jej dane.
    $member = organizationOperator('Czlonek');
    $organization->users()->attach($member->id, ['role' => Organization::ROLE_OWNER]);
    $outsider = organizationOperator('Obcy');
    Fishery::factory()->forUser($outsider)->create();

    actingInOwnerPanel($member);
    Livewire::test(ListFisheries::class)->assertCanSeeTableRecords([$fishery])->assertCountTableRecords(1);
    Livewire::test(ListCompanies::class)->assertCanSeeTableRecords([$fishery->company])->assertCountTableRecords(1);
    expect($member->can('update', $fishery))->toBeTrue();

    actingInOwnerPanel($outsider);
    Livewire::test(ListFisheries::class)->assertCanNotSeeTableRecords([$fishery]);
    Livewire::test(ListCompanies::class)->assertCanNotSeeTableRecords([$fishery->company]);
    expect($outsider->can('view', $fishery))->toBeFalse();
    expect($outsider->can('update', $fishery->company))->toBeFalse();
});

test('an account in several organizations sees the records of all of them', function () {
    $operator = organizationOperator();
    $own = Fishery::factory()->forUser($operator)->create();
    $other = Fishery::factory()->forUser(organizationOperator('Inny'))->create();
    $other->organization->users()->attach($operator->id, ['role' => Organization::ROLE_OWNER]);

    actingInOwnerPanel($operator);

    Livewire::test(ListFisheries::class)->assertCanSeeTableRecords([$own, $other]);
});

test('an account without an organization sees nothing', function () {
    Fishery::factory()->forUser(organizationOperator('Inny'))->create();
    $newcomer = organizationOperator('Nowy');

    actingInOwnerPanel($newcomer);

    expect(Fishery::query()->forCurrentUser()->count())->toBe(0);
    expect(Company::query()->forCurrentUser()->count())->toBe(0);
});

test('memberships are read once per account instance and refreshed by the provisioner', function () {
    $operator = organizationOperator();
    $fishery = Fishery::factory()->forUser($operator)->create();
    $operator = $operator->fresh();

    DB::enableQueryLog();
    foreach (range(1, 20) as $ignored) {
        $operator->belongsToOrganization($fishery->organization_id);
    }
    $membershipQueries = collect(DB::getQueryLog())
        ->filter(fn (array $entry): bool => str_contains($entry['query'], 'organization_user'))
        ->count();
    DB::disableQueryLog();

    expect($membershipQueries)->toBe(1);

    // Pamięć nie może przeżyć założenia organizacji przez provisioner.
    $newcomer = User::factory()->create(['name' => 'Nowy']);
    expect($newcomer->organizationIds())->toBe([]);
    $organization = OrganizationProvisioner::forOwner($newcomer);
    expect($newcomer->organizationIds())->toBe([$organization->id]);
});
