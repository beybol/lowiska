<?php

namespace Tests\Feature;

use App\Filament\Resources\CompanyResource\Pages\CreateCompany;
use App\Filament\Resources\CompanyResource\Pages\EditCompany;
use App\Filament\Resources\FisheryResource;
use App\Filament\Resources\FisheryResource\Pages\CreateFishery;
use App\Filament\Resources\FisheryResource\Pages\EditFishery;
use App\Filament\Resources\FisheryResource\Pages\ListFisheries;
use App\Models\Company;
use App\Models\Fishery;
use App\Models\State;
use App\Models\User;
use App\Services\OwnerRoleProvisioner;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

/**
 * Właściciel łowiska = właściciel jego firmy (zadanie 054).
 *
 * Błąd ze stagingu (Flare #9527406): admin bez własnej firmy tworzył łowisko w `/admin`, a zapis
 * wchodził w gałąź „nowa firma" kreatora i wstawiał pusty rekord `Company`. Do tego `user_id`
 * łowiska dostawał id admina, więc operator, do którego należała wybrana firma, łowiska nie widział.
 *
 * ⚠️ Panel ustawiany jawnie w każdym teście — `Livewire::test()` bez tego testuje panel domyślny
 * (`panel-wlasciciela.md` §5).
 */
function ownershipOwner(string $name = 'Operator'): User
{
    $owner = User::factory()->create(['name' => $name]);
    OwnerRoleProvisioner::addOwnerRole($owner);

    return $owner;
}

function actingAsAdminInAdminPanel(): User
{
    $admin = test()->createSuperAdmin();
    test()->actingAs($admin);
    Filament::setCurrentPanel('admin');

    return $admin;
}

/**
 * @return array<string, mixed>
 */
function ownershipCompanyData(State $state): array
{
    return [
        'name' => 'Firma Testowa',
        'street' => 'Polna',
        'house_number' => '5',
        'postal_code' => '11-111',
        'city' => 'Kraków',
        'state_id' => $state->id,
    ];
}

test('admin without own company creates a fishery for a company of another user', function () {
    $admin = actingAsAdminInAdminPanel();
    $operator = ownershipOwner();
    $company = Company::factory()->forUser($operator)->create();
    $state = State::factory()->create();
    $companiesBefore = Company::count();

    Livewire::test(CreateFishery::class)
        ->fillForm([
            'company_id' => $company->id,
            'name' => 'Lowisko Admina',
            'state_id' => $state->id,
            'town' => 'Warszawa',
            'street' => 'Kwiatowa',
            'zip_code' => '00-001',
            'area' => 5,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $fishery = Fishery::latest('id')->first();

    expect($fishery->company_id)->toBe($company->id);
    expect($fishery->user_id)->toBe($operator->id);
    expect($fishery->user_id)->not->toBe($admin->id);
    // Admin nie przechodzi przez gałąź „nowa firma" kreatora.
    expect(Company::count())->toBe($companiesBefore);
});

test('a fishery created by the admin is visible to the owner of its company', function () {
    $operator = ownershipOwner();
    $company = Company::factory()->forUser($operator)->create();
    actingAsAdminInAdminPanel();
    $state = State::factory()->create();

    Livewire::test(CreateFishery::class)
        ->fillForm([
            'company_id' => $company->id,
            'name' => 'Lowisko Dla Operatora',
            'state_id' => $state->id,
            'town' => 'Warszawa',
            'street' => 'Kwiatowa',
            'zip_code' => '00-001',
            'area' => 5,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $fishery = Fishery::latest('id')->first();

    test()->actingAs($operator);
    Filament::setCurrentPanel('owner');

    Livewire::test(ListFisheries::class)->assertCanSeeTableRecords([$fishery]);

    test()->get(FisheryResource::getUrl('manage', ['record' => $fishery], panel: 'owner'))->assertOk();
});

test('the fishery owner follows the company and ignores a submitted user id', function () {
    $operator = ownershipOwner();
    $stranger = ownershipOwner('Obcy');
    $company = Company::factory()->forUser($operator)->create();

    $fishery = Fishery::factory()->create(['company_id' => $company->id, 'user_id' => $stranger->id]);

    expect($fishery->fresh()->user_id)->toBe($operator->id);

    $fishery->update(['user_id' => $stranger->id]);

    expect($fishery->fresh()->user_id)->toBe($operator->id);
});

test('admin form ignores a user id smuggled into the fishery form state', function () {
    $admin = actingAsAdminInAdminPanel();
    $operator = ownershipOwner();
    $company = Company::factory()->forUser($operator)->create();
    $state = State::factory()->create();

    Livewire::test(CreateFishery::class)
        ->fillForm([
            'company_id' => $company->id,
            'name' => 'Lowisko Podmiana',
            'state_id' => $state->id,
            'town' => 'Warszawa',
            'street' => 'Kwiatowa',
            'zip_code' => '00-001',
            'area' => 5,
        ])
        ->set('data.user_id', $admin->id)
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Fishery::latest('id')->first()->user_id)->toBe($operator->id);
});

test('a fishery without a company keeps its owner', function () {
    $operator = ownershipOwner();
    $company = Company::factory()->forUser($operator)->create();
    $fishery = Fishery::factory()->create(['company_id' => $company->id]);

    // Usunięcie firmy zeruje `company_id` (`set null`) — łowisko nie może stracić właściciela.
    $company->delete();
    $fishery->refresh();
    $fishery->update(['name' => 'Lowisko Bez Firmy']);

    expect($fishery->fresh()->company_id)->toBeNull();
    expect($fishery->fresh()->user_id)->toBe($operator->id);
});

test('changing the company of a fishery moves it to the owner of the new company', function () {
    actingAsAdminInAdminPanel();
    $first = ownershipOwner('Pierwszy');
    $second = ownershipOwner('Drugi');
    $fishery = Fishery::factory()->forUser($first)->create();
    $newCompany = Company::factory()->forUser($second)->create();

    Livewire::test(EditFishery::class, ['record' => $fishery->getRouteKey()])
        ->fillForm(['company_id' => $newCompany->id])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($fishery->fresh()->user_id)->toBe($second->id);

    $entry = Activity::query()
        ->where('subject_type', $fishery->getMorphClass())
        ->where('subject_id', $fishery->id)
        ->where('event', 'updated')
        ->latest('id')
        ->first();

    expect($entry->attribute_changes['old']['user_id'] ?? null)->toBe($first->id);
    expect($entry->attribute_changes['attributes']['user_id'] ?? null)->toBe($second->id);
});

test('changing the owner of a company moves all its fisheries including soft deleted ones', function () {
    actingAsAdminInAdminPanel();
    $first = ownershipOwner('Pierwszy');
    $second = ownershipOwner('Drugi');
    $company = Company::factory()->forUser($first)->create(['is_verified' => true]);
    $active = Fishery::factory()->create(['company_id' => $company->id]);
    $trashed = Fishery::factory()->create(['company_id' => $company->id]);
    $trashed->delete();

    Livewire::test(EditCompany::class, ['record' => $company->getRouteKey()])
        ->fillForm(['user_id' => $second->id])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($company->fresh()->user_id)->toBe($second->id);
    expect((bool) $company->fresh()->is_verified)->toBeTrue();

    foreach ([$active, $trashed] as $fishery) {
        $fresh = Fishery::withTrashed()->find($fishery->id);
        expect($fresh->user_id)->toBe($second->id);

        $entry = Activity::query()
            ->where('subject_type', $fishery->getMorphClass())
            ->where('subject_id', $fishery->id)
            ->where('event', 'updated')
            ->latest('id')
            ->first();

        expect($entry->attribute_changes['attributes']['user_id'] ?? null)->toBe($second->id);
    }
});

test('admin creates a company for a chosen owner', function () {
    actingAsAdminInAdminPanel();
    $operator = ownershipOwner();
    $state = State::factory()->create();

    Livewire::test(CreateCompany::class)
        ->fillForm(['user_id' => $operator->id, ...ownershipCompanyData($state)])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Company::latest('id')->first()->user_id)->toBe($operator->id);
});

test('admin must choose a company owner and only accounts with the owner role qualify', function () {
    actingAsAdminInAdminPanel();
    $withoutRole = User::factory()->create();
    // Konto z INNĄ rolą odróżnia filtr po roli `owner` od samego „ma jakąkolwiek rolę".
    $withOtherRole = User::factory()->create();
    $withOtherRole->assignRole(Role::firstOrCreate(['name' => 'other']));
    $state = State::factory()->create();

    Livewire::test(CreateCompany::class)
        ->fillForm(ownershipCompanyData($state))
        ->call('create')
        ->assertHasFormErrors(['user_id' => 'required']);

    foreach ([$withoutRole, $withOtherRole] as $user) {
        Livewire::test(CreateCompany::class)
            ->fillForm(['user_id' => $user->id, ...ownershipCompanyData($state)])
            ->call('create')
            ->assertHasFormErrors(['user_id']);
    }

    expect(Company::count())->toBe(0);
});

test('owner panel company form still assigns the company to the signed in owner', function () {
    $operator = ownershipOwner();
    $stranger = ownershipOwner('Obcy');
    test()->actingAs($operator);
    Filament::setCurrentPanel('owner');
    $state = State::factory()->create();

    Livewire::test(CreateCompany::class)
        ->fillForm(ownershipCompanyData($state))
        ->set('data.user_id', $stranger->id)
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Company::latest('id')->first()->user_id)->toBe($operator->id);
});

test('wizard rejects a company of another owner smuggled into the form state', function () {
    $operator = ownershipOwner();
    $stranger = ownershipOwner('Obcy');
    Company::factory()->forUser($operator)->create();
    $foreign = Company::factory()->forUser($stranger)->create();
    test()->actingAs($operator);
    Filament::setCurrentPanel('owner');
    $state = State::factory()->create();

    Livewire::test(CreateFishery::class)
        ->fillForm([
            'company_mode' => 'existing',
            'company_id' => $foreign->id,
            'name' => 'Lowisko Podmiana',
            'state_id' => $state->id,
            'town' => 'Warszawa',
            'street' => 'Kwiatowa',
            'zip_code' => '00-001',
            'area' => 5,
        ])
        ->call('create')
        ->assertHasFormErrors(['company_id']);

    expect(Fishery::where('company_id', $foreign->id)->exists())->toBeFalse();
    expect(Fishery::where('user_id', $stranger->id)->exists())->toBeFalse();
});

/**
 * Edycja w `/owner` ma pole firmy (`FisheryResource::form()`, `withCompany: true`), a firma wyznacza właściciela.
 * Dziś chroni zawężenie opcji z walidacją `in` — ten test pilnuje, żeby przeróbka pola tego nie zgubiła.
 */
test('owner panel edit rejects a company of another owner smuggled into the form state', function () {
    $operator = ownershipOwner();
    $stranger = ownershipOwner('Obcy');
    $fishery = Fishery::factory()->forUser($operator)->create();
    $foreign = Company::factory()->forUser($stranger)->create();
    test()->actingAs($operator);
    Filament::setCurrentPanel('owner');

    Livewire::test(EditFishery::class, ['record' => $fishery->getRouteKey()])
        ->fillForm(['company_id' => $foreign->id])
        ->call('save')
        ->assertHasFormErrors(['company_id']);

    expect($fishery->fresh()->company_id)->not->toBe($foreign->id);
    expect($fishery->fresh()->user_id)->toBe($operator->id);
});

test('wizard gives the owner both the new company and the fishery', function () {
    $operator = ownershipOwner();
    test()->actingAs($operator);
    Filament::setCurrentPanel('owner');
    $state = State::factory()->create();

    Livewire::test(CreateFishery::class)
        ->fillForm([
            'company_mode' => 'new',
            'company' => ownershipCompanyData($state),
            'name' => 'Lowisko Kreatora',
            'state_id' => $state->id,
            'town' => 'Warszawa',
            'street' => 'Kwiatowa',
            'zip_code' => '00-001',
            'area' => 5,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $fishery = Fishery::latest('id')->first();

    expect($fishery->company->user_id)->toBe($operator->id);
    expect($fishery->user_id)->toBe($operator->id);
});

test('fishery and company forms label the owner field as owner', function () {
    actingAsAdminInAdminPanel();
    $fishery = Fishery::factory()->forUser(ownershipOwner())->create();

    expect(Livewire::test(EditFishery::class, ['record' => $fishery->getRouteKey()])->html())
        ->toContain(__('Owner'));
    expect(Livewire::test(EditCompany::class, ['record' => $fishery->company->getRouteKey()])->html())
        ->toContain(__('Owner'));
    expect(Livewire::test(FisheryResource\Pages\ManageFishery::class, ['record' => $fishery->getRouteKey()])->html())
        ->toContain(__('Owner'));
});
