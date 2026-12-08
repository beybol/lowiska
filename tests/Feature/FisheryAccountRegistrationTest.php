<?php

namespace Tests\Feature;

use App\Enums\ConsentContext;
use App\Enums\DocumentType;
use App\Enums\PlatformAudience;
use App\Filament\Pages\Auth\Login;
use App\Filament\Resources\PlatformDocumentResource\Pages\CreatePlatformDocument;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\ConsentEvent;
use App\Models\Fishery;
use App\Models\FisheryAngler;
use App\Models\PlatformDocument;
use App\Models\User;
use App\Services\ConsentRegistry;
use App\Services\FisheryAccountRegistration;
use App\Services\OrganizationProvisioner;
use App\Services\OwnerRoleProvisioner;
use App\Services\PanelHome;
use App\Services\PlatformDocuments;
use App\Services\PortalRoutes;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

/**
 * Rozdzielenie kont wędkarzy i właścicieli łowisk (zadanie 065, ADR-030 „Aktualizacja", ADR-035).
 *
 * - wejście do `/owner` = członkostwo w organizacji; konto bez organizacji wraca do portalu z komunikatem;
 * - rolę `owner` nadaje wyłącznie założenie członkostwa (strona „Załóż konto łowiska", akcja administratora);
 * - dokumenty Fisherya mają adresata — rejestracja wędkarza i łowiska pytają o różne zestawy.
 */
function audienceDocument065(PlatformAudience $audience, DocumentType $type = DocumentType::Terms, string $effectiveFrom = '2026-01-01'): PlatformDocument
{
    return PlatformDocument::query()->create([
        'audience' => $audience,
        'type' => $type,
        'title' => $audience === PlatformAudience::Fishery ? 'Regulamin dla łowisk' : 'Regulamin Fisherya',
        'effective_from' => $effectiveFrom,
        'content' => '<p>Treść</p>',
        'required_at_registration' => true,
    ]);
}

function fisheryRegistrationUrl065(): string
{
    return PortalRoutes::fisheryRegistrationUrl('pl');
}

function newFisheryAccount065(array $overrides = []): array
{
    return array_merge([
        'name' => 'Anna',
        'surname' => 'Łowiskowa',
        'email' => 'anna.lowisko@example.com',
        'password' => 'Haslo-Testowe-123', // gitleaks:allow
        'password_confirmation' => 'Haslo-Testowe-123', // gitleaks:allow
    ], $overrides);
}

// --- Bramka panelu właściciela -------------------------------------------------------------------------------

test('an account without an organization is sent from the owner panel to the portal with a notice', function () {
    $angler = User::factory()->create();

    $this->actingAs($angler)
        ->get('/owner')
        ->assertRedirect(PortalRoutes::homeUrl())
        ->assertSessionHas(PanelHome::NOTICE, 'no-fishery-access');

    $this->actingAs($angler)
        ->withSession([PanelHome::NOTICE => 'no-fishery-access'])
        ->get(PortalRoutes::homeUrl('pl'))
        ->assertOk()
        ->assertSee('data-portal-notice="no-fishery-access"', false)
        ->assertSee(PortalRoutes::pageUrl('for-fisheries', 'pl'), false);
});

test('the owner role alone does not open the owner panel — membership does', function () {
    $user = User::factory()->create();
    OwnerRoleProvisioner::addOwnerRole($user);

    expect($user->canAccessPanel(Filament::getPanel('owner')))->toBeFalse();
    $this->actingAs($user)->get('/owner')->assertRedirect(PortalRoutes::homeUrl());

    OrganizationProvisioner::forOwner($user);

    expect($user->canAccessPanel(Filament::getPanel('owner')))->toBeTrue()
        ->and($user->canAccessPanel(Filament::getPanel('admin')))->toBeFalse();
});

test('creating the membership grants the owner role, and only once', function () {
    $user = User::factory()->create();
    expect($user->hasRole(OwnerRoleProvisioner::ROLE))->toBeFalse();

    $first = OrganizationProvisioner::forOwner($user);
    $again = OrganizationProvisioner::forOwner($user->fresh());

    expect($user->fresh()->hasRole(OwnerRoleProvisioner::ROLE))->toBeTrue()
        ->and($again->is($first))->toBeTrue()
        ->and($user->fresh()->organizations()->count())->toBe(1);
});

test('the owner panel login lets an angler account through to the second factor, the admin login does not', function () {
    Notification::fake();
    $angler = User::factory()->create();

    Filament::setCurrentPanel('owner');
    Livewire::test(Login::class)
        ->fillForm(['email' => $angler->email, 'password' => 'password'])
        ->call('authenticate');

    expect($angler->fresh()->two_factor_code)->not->toBeNull();

    auth()->logout();
    $other = User::factory()->create();
    Filament::setCurrentPanel('admin');
    Livewire::test(Login::class)
        ->fillForm(['email' => $other->email, 'password' => 'password'])
        ->call('authenticate')
        ->assertHasFormErrors(['email']);

    expect($other->fresh()->two_factor_code)->toBeNull();
});

test('an angler account signs in to the owner panel login and lands in the portal after two-factor', function () {
    Notification::fake();
    $angler = User::factory()->create();
    $angler->generateTwoFactorCode();

    // Po kodzie 2FA ze źródłem panelu właściciela — panel odsyła konto bez organizacji do portalu.
    $this->actingAs($angler)
        ->withSession(['two_factor_source' => 'filament_owner'])
        ->post(route('verify.store'), ['two_factor_code' => $angler->fresh()->two_factor_code])
        ->assertRedirect(url('owner'));

    $this->actingAs($angler->fresh())->get('/owner')->assertRedirect(PortalRoutes::homeUrl());
});

// --- Strona „Załóż konto łowiska" --------------------------------------------------------------------------

test('a guest sees the fishery registration form with the documents for fisheries only', function () {
    $anglerTerms = audienceDocument065(PlatformAudience::Angler);
    $fisheryTerms = audienceDocument065(PlatformAudience::Fishery);

    $this->get(fisheryRegistrationUrl065())
        ->assertOk()
        ->assertSee('data-fishery-registration="register"', false)
        ->assertSee('consents['.$fisheryTerms->id.']', false)
        ->assertDontSee('consents['.$anglerTerms->id.']', false)
        ->assertSee(PortalRoutes::pageUrl('fishery-terms', 'pl'), false);
});

test('a guest creates a fishery account: organization, membership, role and consents, then the wizard', function () {
    Notification::fake();
    $fisheryTerms = audienceDocument065(PlatformAudience::Fishery);

    $this->post(route(PortalRoutes::fisheryRegistrationRouteName('pl').'.submit'), newFisheryAccount065([
        'consents' => [$fisheryTerms->id => '1'],
    ]))->assertRedirect(route('filament.owner.resources.fisheries.create'));

    $user = User::query()->where('email', 'anna.lowisko@example.com')->sole();

    expect($user->hasOrganization())->toBeTrue()
        ->and($user->hasRole(OwnerRoleProvisioner::ROLE))->toBeTrue()
        ->and($user->email_verified_at)->toBeNull()
        ->and(auth()->id())->toBe($user->id)
        ->and((new ConsentRegistry)->hasAccepted($user, $fisheryTerms))->toBeTrue()
        ->and(ConsentEvent::query()->where('user_id', $user->id)->sole()->context)->toBe(ConsentContext::FisheryRegistration);
});

test('the fishery registration refuses without the documents for fisheries and creates nothing', function () {
    $fisheryTerms = audienceDocument065(PlatformAudience::Fishery);

    $this->post(route(PortalRoutes::fisheryRegistrationRouteName('pl').'.submit'), newFisheryAccount065())
        ->assertSessionHasErrors('consents.'.$fisheryTerms->id);

    expect(User::query()->where('email', 'anna.lowisko@example.com')->exists())->toBeFalse();
});

test('a signed-in angler turns the account into a fishery account and keeps the fishery relations', function () {
    $fisheryTerms = audienceDocument065(PlatformAudience::Fishery);
    $angler = User::factory()->create();
    $fishery = Fishery::factory()->create();
    $relation = FisheryAngler::query()->create(['fishery_id' => $fishery->id, 'user_id' => $angler->id, 'given_name' => 'Jan']);

    $this->actingAs($angler)
        ->get(fisheryRegistrationUrl065())
        ->assertOk()
        ->assertSee('data-fishery-registration="confirm"', false)
        ->assertSee($angler->email);

    $this->actingAs($angler)
        ->post(route(PortalRoutes::fisheryRegistrationRouteName('pl').'.submit'), ['consents' => [$fisheryTerms->id => '1']])
        ->assertRedirect(route('filament.owner.resources.fisheries.create'));

    $angler = $angler->fresh();

    expect($angler->hasOrganization())->toBeTrue()
        ->and($angler->hasRole(OwnerRoleProvisioner::ROLE))->toBeTrue()
        ->and($relation->fresh()->user_id)->toBe($angler->id)
        ->and($angler->belongsToOrganization($fishery->organization_id))->toBeFalse();
});

test('a repeated "create a fishery account" of the same account records the consents and the organization once', function () {
    audienceDocument065(PlatformAudience::Fishery);
    $registration = app(FisheryAccountRegistration::class);
    $first = User::factory()->create();
    // Drugie żądanie (dwuklik, druga karta) wczytało konto, zanim pierwsze założyło organizację.
    $second = User::query()->findOrFail($first->id);
    expect($second->hasOrganization())->toBeFalse();

    $organization = $registration->grant($first, $registration->documents(), '10.0.0.1');
    $again = $registration->grant($second, $registration->documents(), '10.0.0.1');

    expect($again->is($organization))->toBeTrue()
        ->and($first->fresh()->organizations()->count())->toBe(1)
        ->and(ConsentEvent::query()->where('user_id', $first->id)->where('context', ConsentContext::FisheryRegistration)->count())->toBe(1);
});

test('the fishery registration validates the phone number', function () {
    $terms = audienceDocument065(PlatformAudience::Fishery);

    $this->post(route(PortalRoutes::fisheryRegistrationRouteName('pl').'.submit'), [
        'name' => 'Jan',
        'surname' => 'Kowalski',
        'email' => 'jan@lowisko.example',
        'phone' => 'zadzwonię sam',
        'password' => 'Tajne-haslo-123!',
        'password_confirmation' => 'Tajne-haslo-123!',
        'consents' => [$terms->id => '1'],
    ])->assertSessionHasErrors('phone');

    expect(User::query()->where('email', 'jan@lowisko.example')->exists())->toBeFalse();
});

test('an account with an organization goes straight to the owner panel', function () {
    $owner = User::factory()->create();
    OrganizationProvisioner::forOwner($owner);

    $this->actingAs($owner)->get(fisheryRegistrationUrl065())->assertRedirect(url('owner'));
    $this->actingAs($owner)->post(route(PortalRoutes::fisheryRegistrationRouteName('pl').'.submit'))->assertRedirect(url('owner'));

    expect($owner->fresh()->organizations()->count())->toBe(1);
});

test('"Sign in" on the fishery registration page returns there after signing in', function () {
    $this->get(route(PortalRoutes::fisheryRegistrationRouteName('pl').'.sign-in'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('url.intended', fisheryRegistrationUrl065());
});

test('the registration page has its counterpart in the other language', function () {
    $this->get(PortalRoutes::fisheryRegistrationUrl('en'))
        ->assertOk()
        ->assertSee(PortalRoutes::fisheryRegistrationUrl('pl'), false);
});

// --- Rejestracja wędkarza ----------------------------------------------------------------------------------

test('the portal registration asks for the angler documents only and grants no role', function () {
    Notification::fake();
    $anglerTerms = audienceDocument065(PlatformAudience::Angler);
    $fisheryTerms = audienceDocument065(PlatformAudience::Fishery);

    $this->get('/register')
        ->assertOk()
        ->assertSee('consents['.$anglerTerms->id.']', false)
        ->assertDontSee('consents['.$fisheryTerms->id.']', false);

    $this->post('/register', newFisheryAccount065(['consents' => [$anglerTerms->id => '1']]))
        ->assertRedirect(PortalRoutes::accountUrl('reservations', 'pl'));

    $user = User::query()->where('email', 'anna.lowisko@example.com')->sole();

    expect($user->hasRole(OwnerRoleProvisioner::ROLE))->toBeFalse()
        ->and($user->hasOrganization())->toBeFalse();
});

// --- Dokumenty Fisherya z adresatem -----------------------------------------------------------------------

test('the version in force is chosen separately for each audience', function () {
    $this->travelTo(now()->setDate(2026, 6, 1));
    $angler = audienceDocument065(PlatformAudience::Angler, effectiveFrom: '2026-01-01');
    $fishery = audienceDocument065(PlatformAudience::Fishery, effectiveFrom: '2026-02-01');

    $documents = new PlatformDocuments;

    expect($documents->current(DocumentType::Terms)?->is($angler))->toBeTrue()
        ->and($documents->current(DocumentType::Terms, PlatformAudience::Fishery)?->is($fishery))->toBeTrue()
        ->and($documents->current(DocumentType::PrivacyPolicy, PlatformAudience::Fishery))->toBeNull()
        ->and(PortalRoutes::documentUrl($fishery, 'pl'))->toBe(PortalRoutes::pageUrl('fishery-terms', 'pl'))
        ->and(PortalRoutes::documentUrl($angler, 'pl'))->toBe(PortalRoutes::pageUrl('terms', 'pl'));

    $this->get(PortalRoutes::pageUrl('fishery-terms', 'pl'))->assertOk()->assertSee('Regulamin dla łowisk');
});

test('a new platform document without an audience is a document for anglers', function () {
    $document = PlatformDocument::query()->create([
        'type' => DocumentType::Terms,
        'title' => 'Regulamin',
        'effective_from' => '2026-01-01',
        'content' => '<p>Treść</p>',
    ]);

    expect($document->fresh()->audience)->toBe(PlatformAudience::Angler);
});

test('the admin may plan the same day for two audiences but not twice for one', function () {
    $admin = $this->createSuperAdmin();
    $this->actingAs($admin);
    Filament::setCurrentPanel('admin');
    $day = now()->addDays(20)->toDateString();
    audienceDocument065(PlatformAudience::Angler, effectiveFrom: $day);

    $data = fn (PlatformAudience $audience): array => [
        'audience' => $audience->value,
        'type' => DocumentType::Terms->value,
        'locale' => 'pl',
        'title' => 'Regulamin',
        'effective_from' => $day,
        'change_kind' => 'notice',
        'content' => '<p>Treść</p>',
    ];

    Livewire::test(CreatePlatformDocument::class)
        ->fillForm($data(PlatformAudience::Fishery))
        ->call('create')
        ->assertHasNoFormErrors();

    Livewire::test(CreatePlatformDocument::class)
        ->fillForm($data(PlatformAudience::Angler))
        ->call('create')
        ->assertHasFormErrors(['effective_from']);

    expect(PlatformDocument::query()->where('audience', PlatformAudience::Fishery->value)->count())->toBe(1);
});

// --- Ścieżka administratora --------------------------------------------------------------------------------

test('the admin grants fishery panel access to an angler account', function () {
    $admin = $this->createSuperAdmin();
    $this->actingAs($admin);
    Filament::setCurrentPanel('admin');
    $angler = User::factory()->create();
    $member = User::factory()->create();
    OrganizationProvisioner::forOwner($member);

    Livewire::test(ListUsers::class)
        ->assertActionHidden(TestAction::make('grantFisheryAccess')->table($member))
        ->callAction(TestAction::make('grantFisheryAccess')->table($angler));

    $angler = $angler->fresh();

    expect($angler->hasOrganization())->toBeTrue()
        ->and($angler->hasRole(OwnerRoleProvisioner::ROLE))->toBeTrue()
        ->and($member->fresh()->organizations()->count())->toBe(1);
});

// --- Portal: nagłówek, stopka, landing --------------------------------------------------------------------

test('the portal header is for anglers and the fishery registration is linked from the landing only', function () {
    $home = $this->get(PortalRoutes::homeUrl('pl'))->assertOk()->getContent();
    [$header, $rest] = explode('</header>', $home, 2);

    expect($header)->toContain('data-portal-guest-links')
        ->and($header)->toContain(route('login'))
        ->and($header)->toContain(route('register'))
        ->and($header)->not->toContain(PortalRoutes::pageUrl('for-fisheries', 'pl'))
        ->and($home)->not->toContain(fisheryRegistrationUrl065())
        // Stopka prowadzi do landingu.
        ->and($rest)->toContain(PortalRoutes::pageUrl('for-fisheries', 'pl'));

    $this->get(PortalRoutes::pageUrl('for-fisheries', 'pl'))
        ->assertOk()
        ->assertSee('data-registration-steps', false)
        ->assertSee('data-fishery-registration-link', false)
        ->assertSee(fisheryRegistrationUrl065(), false);
});

test('a signed-in visitor does not see the guest sign-in links', function () {
    $this->actingAs(User::factory()->create())
        ->get(PortalRoutes::homeUrl('pl'))
        ->assertOk()
        ->assertDontSee('data-portal-guest-links', false);
});

// --- Migracja danych -----------------------------------------------------------------------------------

test('the data migration removes the owner role from accounts without an organization only', function () {
    $orphan = User::factory()->create();
    OwnerRoleProvisioner::addOwnerRole($orphan);
    $member = User::factory()->create();
    OrganizationProvisioner::forOwner($member);

    $migration = require database_path('migrations/2026_12_09_110000_revoke_owner_role_without_organization.php');
    $migration->up();

    expect($orphan->fresh()->hasRole(OwnerRoleProvisioner::ROLE))->toBeFalse()
        ->and($member->fresh()->hasRole(OwnerRoleProvisioner::ROLE))->toBeTrue();
});
