<?php

namespace Tests\Feature;

use App\Filament\Resources\FisheryResource;
use App\Filament\Resources\FisheryResource\Pages\ManageLongTermPermits;
use App\Filament\Resources\LongTermPermitResource;
use App\Filament\Resources\LongTermPermitResource\Pages\CreateLongTermPermit;
use App\Filament\Resources\LongTermPermitResource\Pages\EditLongTermPermit;
use App\Filament\Resources\LongTermPermitResource\Pages\ListLongTermPermits;
use App\Models\Fishery;
use App\Models\LongTermPermit;
use App\Models\User;
use App\Rules\FisheriesBelongToOrganization;
use App\Services\LongTermPermitScope;
use App\Services\OrganizationProvisioner;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;

/**
 * Rodzaje pozwoleń długookresowych (zadanie 057, ADR-031 opcja C): pozwolenie należy do organizacji
 * i obejmuje zakres łowisk. Bramki zakresu N:M — R-B1 (`autoryzacja.md` §4).
 *
 * ⚠️ Panel ustawiany jawnie — `Livewire::test()` bez tego testuje panel domyślny (admin).
 */
function permitOperator(string $name = 'Operator'): User
{
    $user = User::factory()->create(['name' => $name]);
    OrganizationProvisioner::forOwner($user);

    return $user;
}

/**
 * @return array{0: User, 1: Fishery, 2: Fishery}
 */
function permitOperatorWithTwoFisheries(): array
{
    $owner = permitOperator();
    $first = Fishery::factory()->forUser($owner)->create(['name' => 'Jezioro Gackie']);
    $second = Fishery::factory()->forUser($owner)->create(['name' => 'Jezioro Lesne']);

    test()->actingAs($owner);
    Filament::setCurrentPanel('owner');

    return [$owner, $first, $second];
}

/**
 * Administrator z uprawnieniami zasobu pozwoleń — `createSuperAdmin()` nadaje wszystkie istniejące uprawnienia.
 */
function permitAdmin(): User
{
    foreach (['view_any', 'view', 'create', 'update', 'delete'] as $ability) {
        Permission::firstOrCreate(['name' => "{$ability}:long_term_permit"]);
    }

    return (fn (): User => $this->createSuperAdmin())->call(test());
}

/**
 * @return array<string, mixed>
 */
function permitFormData(array $overrides = []): array
{
    return [
        'name' => 'Roczne 2027',
        'valid_from' => '2027-01-01',
        'valid_to' => '2027-12-31',
        'price' => '490,00',
        'sales_limit' => '',
        ...$overrides,
    ];
}

/**
 * Atrybuty modelu dla fabryki — sezon poprawny, żeby ponowny zapis formularza przeszedł walidację.
 *
 * @return array<string, mixed>
 */
function permitAttributes(): array
{
    return ['name' => 'Roczne 2027', 'valid_from' => '2027-01-01', 'valid_to' => '2027-12-31', 'price' => 490];
}

/**
 * @return list<int>
 */
function storedScope(LongTermPermit $permit): array
{
    return LongTermPermitScope::storedFisheryIds($permit);
}

test('an owner creates a single-fishery permit from the fishery and returns to its section', function () {
    [, $fishery] = permitOperatorWithTwoFisheries();

    $page = Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test(CreateLongTermPermit::class)
        ->fillForm(permitFormData(['is_for_child' => true]))
        ->call('create')
        ->assertHasNoFormErrors();

    $permit = LongTermPermit::query()->sole();

    expect($permit->organization_id)->toBe($fishery->organization_id)
        ->and(storedScope($permit))->toBe([$fishery->id])
        ->and($permit->priceInCents())->toBe(49000)
        // R5: puste pole limitu = bez limitu, zapisane jako NULL.
        ->and($permit->sales_limit)->toBeNull()
        ->and($permit->is_for_child)->toBeTrue();

    $page->assertRedirect(FisheryResource::getUrl('long-term-permits', ['record' => $fishery]));
});

test('a multi-fishery permit is created from the same form and listed in every covered fishery', function () {
    [, $first, $second] = permitOperatorWithTwoFisheries();

    Livewire::withQueryParams(['fishery' => $first->id])
        ->test(CreateLongTermPermit::class)
        ->fillForm(permitFormData([
            'name' => '2 jeziora',
            LongTermPermitScope::TOGGLE => true,
            LongTermPermitScope::FIELD => [$second->id],
        ]))
        ->call('create')
        ->assertHasNoFormErrors();

    $permit = LongTermPermit::query()->sole();

    expect(storedScope($permit))->toBe([$first->id, $second->id]);

    foreach ([$first, $second] as $fishery) {
        Livewire::test(ManageLongTermPermits::class, ['record' => $fishery->getKey()])
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$permit])
            ->assertSee('2 jeziora')
            // Edycja prowadzi na pełną stronę z łowiskiem-kontekstem (R-B1).
            ->assertSee("/owner/long-term-permits/{$permit->id}/edit?fishery={$fishery->id}");
    }
});

test('the toggle off ignores fisheries left in the field state', function () {
    [, $first, $second] = permitOperatorWithTwoFisheries();

    Livewire::withQueryParams(['fishery' => $first->id])
        ->test(CreateLongTermPermit::class)
        ->fillForm(permitFormData())
        ->set('data.'.LongTermPermitScope::FIELD, [$second->id])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(storedScope(LongTermPermit::query()->sole()))->toBe([$first->id]);
});

test('a fishery of another organization can not enter the scope, also with tampered component state', function () {
    [, $first] = permitOperatorWithTwoFisheries();
    $foreign = Fishery::factory()->forUser(permitOperator('Obcy'))->create();

    Livewire::withQueryParams(['fishery' => $first->id])
        ->test(CreateLongTermPermit::class)
        ->fillForm(permitFormData([LongTermPermitScope::TOGGLE => true]))
        ->set('data.'.LongTermPermitScope::FIELD, [$foreign->id])
        ->call('create')
        ->assertHasErrors();

    expect(LongTermPermit::query()->count())->toBe(0)
        ->and(DB::table('fishery_long_term_permit')->where('fishery_id', $foreign->id)->exists())->toBeFalse();
});

test('the scope rule checks values, not only the rendered options', function () {
    [, $first, $second] = permitOperatorWithTwoFisheries();
    $foreign = Fishery::factory()->forUser(permitOperator('Obcy'))->create();
    $organizationId = (int) $first->organization_id;

    $passes = fn (mixed $value, ?int $context = null): bool => Validator::make(
        ['scope' => $value],
        ['scope' => [new FisheriesBelongToOrganization($organizationId, $context)]],
    )->passes();

    expect($passes([$first->id, $second->id], $first->id))->toBeTrue()
        // Pusty zakres — odrzucony.
        ->and($passes([]))->toBeFalse()
        // Cudze łowisko — odrzucone.
        ->and($passes([$first->id, $foreign->id], $first->id))->toBeFalse()
        // Łowisko-kontekst musi zostać w zakresie.
        ->and($passes([$second->id], $first->id))->toBeFalse()
        // Wartości nieliczbowe — odrzucone, nie pominięte.
        ->and($passes([$first->id, 'abc']))->toBeFalse();

    // Łowisko usunięte miękko nie wchodzi do zakresu z formularza.
    $second->delete();

    expect($passes([$first->id, $second->id], $first->id))->toBeFalse();
});

test('the current fishery stays in the scope when edited from it', function () {
    [, $first, $second] = permitOperatorWithTwoFisheries();
    $permit = LongTermPermit::factory()->forFisheries([$first, $second])->create(permitAttributes());

    Livewire::withQueryParams(['fishery' => $first->id])
        ->test(EditLongTermPermit::class, ['record' => $permit->getKey()])
        ->assertSchemaStateSet([
            LongTermPermitScope::CONTEXT => $first->id,
            LongTermPermitScope::TOGGLE => true,
            LongTermPermitScope::FIELD => [$second->id],
        ])
        // Odznaczenie drugiego łowiska — bez komunikatu; bieżącego nie ma na liście do odznaczenia.
        ->set('data.'.LongTermPermitScope::FIELD, [])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(storedScope($permit))->toBe([$first->id]);
});

test('turning the toggle off with other fisheries selected asks for confirmation', function () {
    [, $first, $second] = permitOperatorWithTwoFisheries();
    $permit = LongTermPermit::factory()->forFisheries([$first, $second])->create(permitAttributes());

    $page = Livewire::withQueryParams(['fishery' => $first->id])
        ->test(EditLongTermPermit::class, ['record' => $permit->getKey()])
        ->set('data.'.LongTermPermitScope::TOGGLE, false)
        ->assertActionMounted('limitScope')
        // Przed potwierdzeniem przełącznik zostaje włączony (anulowanie niczego nie zmienia).
        ->assertSet('data.'.LongTermPermitScope::TOGGLE, true)
        ->callMountedAction()
        ->assertSet('data.'.LongTermPermitScope::TOGGLE, false)
        ->assertSet('data.'.LongTermPermitScope::FIELD, []);

    $page->call('save')->assertHasNoFormErrors();

    expect(storedScope($permit))->toBe([$first->id]);
});

test('the edit page needs a context fishery from the current scope', function () {
    [$owner, $first, $second] = permitOperatorWithTwoFisheries();
    $outside = Fishery::factory()->forUser($owner)->create();
    $foreign = Fishery::factory()->forUser(permitOperator('Obcy'))->create();
    $permit = LongTermPermit::factory()->forFisheries([$first, $second])->create();
    $url = "/owner/long-term-permits/{$permit->id}/edit";

    $this->get("{$url}?fishery={$first->id}")->assertStatus(200);
    $this->get("{$url}?fishery={$second->id}")->assertStatus(200);
    // Własne łowisko spoza zakresu, cudze łowisko, brak łowiska i śmieci — 404.
    $this->get("{$url}?fishery={$outside->id}")->assertStatus(404);
    $this->get("{$url}?fishery={$foreign->id}")->assertStatus(404);
    $this->get($url)->assertStatus(404);
    $this->get("{$url}?fishery=abc")->assertStatus(404);
});

test('a tampered context fishery is rejected when saving', function () {
    [$owner, $first, $second] = permitOperatorWithTwoFisheries();
    $outside = Fishery::factory()->forUser($owner)->create();
    $permit = LongTermPermit::factory()->forFisheries([$first, $second])->create(permitAttributes());

    // Kontekst spoza zakresu przy zapisie — żądanie Livewire nie niesie `?fishery`, liczy się pole.
    Livewire::withQueryParams(['fishery' => $first->id])
        ->test(EditLongTermPermit::class, ['record' => $permit->getKey()])
        ->set('data.name', 'Podmienione')
        ->set('data.'.LongTermPermitScope::CONTEXT, $outside->id)
        ->set('data.'.LongTermPermitScope::FIELD, [])
        ->call('save');

    expect($permit->fresh()->name)->not->toBe('Podmienione')
        ->and(storedScope($permit))->toBe([$first->id, $second->id]);

    // Kontrola POZYTYWNA: ten sam zapis z poprawnym kontekstem przechodzi.
    Livewire::withQueryParams(['fishery' => $first->id])
        ->test(EditLongTermPermit::class, ['record' => $permit->getKey()])
        ->set('data.name', 'Poprawione')
        ->call('save')
        ->assertHasNoFormErrors();

    expect($permit->fresh()->name)->toBe('Poprawione');
});

test('creating needs a context fishery of the owner, verified again when saving', function () {
    [$owner, $first] = permitOperatorWithTwoFisheries();
    $foreign = Fishery::factory()->forUser(permitOperator('Obcy'))->create();

    $this->get('/owner/long-term-permits/create')->assertStatus(404);
    $this->get("/owner/long-term-permits/create?fishery={$foreign->id}")->assertStatus(404);
    $this->get("/owner/long-term-permits/create?fishery={$first->id}")->assertStatus(200);

    Livewire::withQueryParams(['fishery' => $first->id])
        ->test(CreateLongTermPermit::class)
        ->fillForm(permitFormData())
        ->set('data.'.LongTermPermitScope::CONTEXT, $foreign->id)
        ->call('create');

    expect(LongTermPermit::query()->count())->toBe(0);
});

test('an owner does not see permits of another organization', function () {
    [, $first] = permitOperatorWithTwoFisheries();
    $own = LongTermPermit::factory()->forFishery($first)->create();
    $foreignFishery = Fishery::factory()->forUser(permitOperator('Obcy'))->create();
    $foreign = LongTermPermit::factory()->forFishery($foreignFishery)->create(['name' => 'Cudze pozwolenie']);

    expect(LongTermPermitResource::getEloquentQuery()->find($foreign->id))->toBeNull()
        ->and(LongTermPermitResource::getEloquentQuery()->find($own->id))->not->toBeNull();

    $this->get("/owner/long-term-permits/{$foreign->id}/edit?fishery={$foreignFishery->id}")->assertStatus(404);

    // Podmiana łowiska listy na cudze nie odsłania jego pozwoleń.
    $tampered = Livewire::withQueryParams(['fishery' => $first->id])
        ->test(ListLongTermPermits::class)
        ->set('fisheryId', $foreignFishery->id);

    expect($tampered->html())->not->toContain('Cudze pozwolenie');
});

test('a permit whose fisheries are all soft-deleted disappears and comes back unchanged after restore', function () {
    [, $first] = permitOperatorWithTwoFisheries();
    $permit = LongTermPermit::factory()->forFishery($first)->create(['is_active' => true]);

    expect(ManageLongTermPermits::badgeFor($first))->toBe('1');

    $first->delete();

    expect(LongTermPermit::query()->withLiveScope()->find($permit->id))->toBeNull()
        ->and(LongTermPermit::query()->isActive()->find($permit->id))->toBeNull()
        ->and(LongTermPermitResource::getEloquentQuery()->find($permit->id))->toBeNull()
        // Stan liczony, nie zapisywany (R3): wiersz zakresu i `is_active` zostają.
        ->and(storedScope($permit))->toBe([$first->id])
        ->and($permit->fresh()->is_active)->toBeTrue();

    $first->restore();

    expect(LongTermPermit::query()->isActive()->find($permit->id))->not->toBeNull()
        ->and(ManageLongTermPermits::badgeFor($first->fresh()))->toBe('1');
});

test('editing keeps scope rows of soft-deleted fisheries', function () {
    [, $first, $second] = permitOperatorWithTwoFisheries();
    $permit = LongTermPermit::factory()->forFisheries([$first, $second])->create(permitAttributes());

    $second->delete();

    Livewire::withQueryParams(['fishery' => $first->id])
        ->test(EditLongTermPermit::class, ['record' => $permit->getKey()])
        ->set('data.name', 'Po edycji')
        ->call('save')
        ->assertHasNoFormErrors();

    expect(storedScope($permit))->toBe([$first->id, $second->id]);
});

test('a scope change is logged on the permit and a save without it is not', function () {
    [, $first, $second] = permitOperatorWithTwoFisheries();
    $permit = LongTermPermit::factory()->forFishery($first)->create(permitAttributes());

    $scopeEntries = fn (): int => Activity::query()
        ->where('subject_type', LongTermPermit::class)
        ->where('subject_id', $permit->id)
        ->get()
        ->filter(fn (Activity $entry): bool => array_key_exists(
            LongTermPermitScope::FIELD,
            (array) ($entry->attribute_changes['attributes'] ?? []),
        ))
        ->count();

    $before = $scopeEntries();

    Livewire::withQueryParams(['fishery' => $first->id])
        ->test(EditLongTermPermit::class, ['record' => $permit->getKey()])
        ->set('data.name', 'Bez zmiany zakresu')
        ->call('save')
        ->assertHasNoFormErrors();

    expect($scopeEntries())->toBe($before);

    Livewire::withQueryParams(['fishery' => $first->id])
        ->test(EditLongTermPermit::class, ['record' => $permit->getKey()])
        ->set('data.'.LongTermPermitScope::TOGGLE, true)
        ->set('data.'.LongTermPermitScope::FIELD, [$second->id])
        ->call('save')
        ->assertHasNoFormErrors();

    $entry = Activity::query()
        ->where('subject_type', LongTermPermit::class)
        ->where('subject_id', $permit->id)
        ->latest('id')
        ->first();

    expect($scopeEntries())->toBe($before + 1)
        ->and($entry->attribute_changes['old'][LongTermPermitScope::FIELD])->toBe([$first->id])
        ->and($entry->attribute_changes['attributes'][LongTermPermitScope::FIELD])->toBe([$first->id, $second->id]);
});

test('the sales limit rejects zero and the season end before its start', function () {
    [, $first] = permitOperatorWithTwoFisheries();

    Livewire::withQueryParams(['fishery' => $first->id])
        ->test(CreateLongTermPermit::class)
        ->fillForm(permitFormData(['sales_limit' => '0', 'valid_to' => '2026-12-31']))
        ->call('create')
        ->assertHasFormErrors(['sales_limit', 'valid_to']);

    expect(LongTermPermit::query()->count())->toBe(0);
});

test('the price is stored as a number and formatted by the amount formatter in both languages', function () {
    $permit = LongTermPermit::factory()->create(['price' => 1300]);

    foreach (['pl', 'en'] as $locale) {
        app()->setLocale($locale);

        expect($permit->fresh()->priceLabel('PLN'))->toBe('1 300,00 PLN');
    }

    expect($permit->fresh()->getRawOriginal('price'))->toBe('1300.00');
});

test('the fishery list of permits has no N+1 on the scope and price columns', function () {
    [$owner, $first] = permitOperatorWithTwoFisheries();

    $queries = function () use ($first): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test(ManageLongTermPermits::class, ['record' => $first->getKey()])->call('loadTable');
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $other = Fishery::factory()->forUser($owner)->create();
    LongTermPermit::factory()->forFisheries([$first, $other])->create();
    // Pierwszy render rozgrzewa pamięć uprawnień Shielda — mierzymy dopiero kolejne.
    $queries();
    $withOne = $queries();

    LongTermPermit::factory()->count(4)->forFisheries([$first, $other])->create();
    $withFive = $queries();

    expect($withFive)->toBe($withOne);
});

test('an admin works on permits only from a fishery, like the owner', function () {
    $admin = permitAdmin();
    $owner = permitOperator();
    $first = Fishery::factory()->forUser($owner)->create();
    $second = Fishery::factory()->forUser($owner)->create();

    $this->actingAs($admin);
    Filament::setCurrentPanel('admin');

    Livewire::withQueryParams(['fishery' => $first->id])
        ->test(CreateLongTermPermit::class)
        ->fillForm(permitFormData([
            LongTermPermitScope::TOGGLE => true,
            LongTermPermitScope::FIELD => [$second->id],
        ]))
        ->call('create')
        ->assertHasNoFormErrors();

    $permit = LongTermPermit::query()->sole();

    expect($permit->organization_id)->toBe($first->organization_id)
        ->and(storedScope($permit))->toBe([$first->id, $second->id]);

    // Bez łowiska w adresie — nie ma tworzenia, edycji ani listy (decyzja autora, 04.12.2026).
    $this->get('/admin/long-term-permits/create')->assertStatus(404);
    $this->get("/admin/long-term-permits/{$permit->id}/edit")->assertStatus(404);
    $this->get('/admin/long-term-permits')->assertStatus(404);
    $this->get("/admin/long-term-permits/{$permit->id}/edit?fishery={$second->id}")->assertStatus(200);
});

test('long term permits have no main menu item in either panel', function () {
    foreach (['admin', 'owner'] as $panel) {
        Filament::setCurrentPanel($panel);

        expect(LongTermPermitResource::shouldRegisterNavigation())->toBeFalse();
    }

    $this->actingAs(permitAdmin())
        ->get('/admin')
        ->assertOk()
        ->assertDontSee('/admin/long-term-permits', false);
});

test('the multiple fisheries option is hidden when the owner has only one fishery', function () {
    $owner = permitOperator();
    $only = Fishery::factory()->forUser($owner)->create();
    $this->actingAs($owner);
    Filament::setCurrentPanel('owner');

    Livewire::withQueryParams(['fishery' => $only->id])
        ->test(CreateLongTermPermit::class)
        ->assertFormFieldHidden(LongTermPermitScope::TOGGLE)
        ->assertSee(__('The permit applies at fishery :name.', ['name' => $only->name]));

    $permit = LongTermPermit::factory()->forFishery($only)->create(permitAttributes());

    Livewire::withQueryParams(['fishery' => $only->id])
        ->test(EditLongTermPermit::class, ['record' => $permit->getKey()])
        ->assertFormFieldHidden(LongTermPermitScope::TOGGLE);

    // Drugie łowisko tego samego właściciela — opcja się pojawia.
    Fishery::factory()->forUser($owner)->create();

    Livewire::withQueryParams(['fishery' => $only->id])
        ->test(CreateLongTermPermit::class)
        ->assertFormFieldVisible(LongTermPermitScope::TOGGLE);
});

test('a fishery moved to another organization leaves the scope of the previous one, logged on the permit', function () {
    [$owner, $first, $second] = permitOperatorWithTwoFisheries();
    $permit = LongTermPermit::factory()->forFisheries([$first, $second])->create(permitAttributes());
    $other = permitOperator('Nowy właściciel');
    $otherOrganization = Fishery::factory()->forUser($other)->create()->organization_id;

    // Przepięcie firmy łowiska na inne konto (CompanyResource → hak `Company::updated`).
    $second->company->update(['organization_id' => $otherOrganization]);

    $entry = Activity::query()
        ->where('subject_type', LongTermPermit::class)
        ->where('subject_id', $permit->id)
        ->latest('id')
        ->first();

    expect($second->fresh()->organization_id)->toBe($otherOrganization)
        ->and(storedScope($permit))->toBe([$first->id])
        ->and($entry->attribute_changes['old'][LongTermPermitScope::FIELD])->toBe([$first->id, $second->id])
        ->and($entry->attribute_changes['attributes'][LongTermPermitScope::FIELD])->toBe([$first->id]);

    // Nowy właściciel nie widzi cudzego pozwolenia w sekcji przejętego łowiska.
    $this->actingAs($other);
    Livewire::test(ManageLongTermPermits::class, ['record' => $second->getKey()])
        ->assertSuccessful()
        ->assertCanNotSeeTableRecords([$permit]);
    expect(ManageLongTermPermits::badgeFor($second->fresh()))->toBeNull();

    // Poprzedni zapisuje pozwolenie bez przeszkody — w stanie formularza nie ma obcego łowiska.
    $this->actingAs($owner);
    Livewire::withQueryParams(['fishery' => $first->id])
        ->test(EditLongTermPermit::class, ['record' => $permit->getKey()])
        ->assertSet('data.'.LongTermPermitScope::FIELD, [])
        ->call('save')
        ->assertHasNoFormErrors();
});

test('the fishery section lists and counts only permits of the fishery organization', function () {
    [, $first] = permitOperatorWithTwoFisheries();
    $own = LongTermPermit::factory()->forFishery($first)->create(['is_active' => true]);
    $foreign = LongTermPermit::factory()
        ->forFishery(Fishery::factory()->forUser(permitOperator('Obcy'))->create())
        ->create(['is_active' => true]);

    // Wiersz zakresu wstawiony z pominięciem `LongTermPermitScope` — drugi bezpiecznik ma go nie pokazać.
    DB::table('fishery_long_term_permit')->insert(['fishery_id' => $first->id, 'long_term_permit_id' => $foreign->id]);

    Livewire::test(ManageLongTermPermits::class, ['record' => $first->getKey()])
        ->assertCanSeeTableRecords([$own])
        ->assertCanNotSeeTableRecords([$foreign]);

    expect(ManageLongTermPermits::badgeFor($first))->toBe('1');
});

test('the permit policy lets edit and delete only owners of its organization or holders of the permission', function () {
    [$owner, $first] = permitOperatorWithTwoFisheries();
    $permit = LongTermPermit::factory()->forFishery($first)->create();
    $stranger = permitOperator('Obcy');
    Fishery::factory()->forUser($stranger)->create();

    // Członek organizacji bez roli `owner` — sama przynależność nie wystarcza.
    $member = User::factory()->create();
    $member->organizations()->attach($first->organization_id, ['role' => 'owner']);

    foreach (['update', 'delete'] as $ability) {
        expect($owner->can($ability, $permit))->toBeTrue()
            ->and($stranger->can($ability, $permit))->toBeFalse()
            ->and($member->can($ability, $permit))->toBeFalse()
            // Administrator z uprawnieniem zasobu — niezależnie od organizacji.
            ->and(permitAdmin()->can($ability, $permit))->toBeTrue();
    }
});

test('the scope rule rejects a permit without organization and accepts repeated fisheries', function () {
    [, $first] = permitOperatorWithTwoFisheries();

    $passes = fn (mixed $value, ?int $organizationId): bool => Validator::make(
        ['scope' => $value],
        ['scope' => [new FisheriesBelongToOrganization($organizationId, $first->id)]],
    )->passes();

    expect($passes([$first->id], null))->toBeFalse()
        ->and($passes([$first->id, $first->id], (int) $first->organization_id))->toBeTrue();
});

test('saving an unchanged scope from a fishery other than the first logs nothing', function () {
    [, $first, $second] = permitOperatorWithTwoFisheries();
    $permit = LongTermPermit::factory()->forFisheries([$first, $second])->create(permitAttributes());

    $scopeEntries = fn (): int => Activity::query()
        ->where('subject_type', LongTermPermit::class)
        ->where('subject_id', $permit->id)
        ->get()
        ->filter(fn (Activity $entry): bool => array_key_exists(
            LongTermPermitScope::FIELD,
            (array) ($entry->attribute_changes['attributes'] ?? []),
        ))
        ->count();

    $before = $scopeEntries();

    // Z łowiska-kontekstu `second` zakres składa się jako [second, first] — zapis musi go znormalizować.
    Livewire::withQueryParams(['fishery' => $second->id])
        ->test(EditLongTermPermit::class, ['record' => $permit->getKey()])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($scopeEntries())->toBe($before)
        ->and(storedScope($permit))->toBe([$first->id, $second->id]);
});
