<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\SendTwoFactorCode;
use App\Services\OrganizationProvisioner;
use App\Services\PanelHome;
use App\Services\PortalRoutes;
use Illuminate\Support\Facades\Notification;

/**
 * Po logowaniu — panel zamiast pulpitu Breeze (zadanie 031, Rozstrzygnięcie 1).
 *
 * `is_admin` → panel administratora, członek organizacji → panel właściciela, pozostali (konta wędkarzy, zadanie 065)
 * → „Moje konto” w portalu, w języku konta (zadanie 066); jedna reguła w `PanelHome`.
 */
test('the panel home is the admin panel, the owner panel for a member and the portal for everyone else', function () {
    $member = User::factory()->create(['is_admin' => false]);
    OrganizationProvisioner::forOwner($member);

    expect(PanelHome::urlFor(User::factory()->create(['is_admin' => true])))->toBe(url('admin'))
        ->and(PanelHome::urlFor($member))->toBe(url('owner'))
        ->and(PanelHome::urlFor(User::factory()->create(['is_admin' => false])))->toBe(PortalRoutes::accountUrl('reservations'))
        ->and(PanelHome::urlFor(User::factory()->create(['is_admin' => false, 'locale' => 'en'])))->toBe(PortalRoutes::accountUrl('reservations', 'en'))
        ->and(PanelHome::urlFor(null))->toBe(PortalRoutes::homeUrl());
});

test('after the Breeze two-factor step an admin lands in the admin panel and an owner in the owner panel', function (bool $isAdmin, string $panel) {
    Notification::fake();
    $user = User::factory()->create(['is_admin' => $isAdmin]);
    OrganizationProvisioner::forOwner($user);
    $user->generateTwoFactorCode();

    $this->actingAs($user)
        ->post(route('verify.store'), ['two_factor_code' => $user->fresh()->two_factor_code])
        ->assertRedirect(url($panel));
})->with([
    'admin' => [true, 'admin'],
    'owner' => [false, 'owner'],
]);

test('a password login through Breeze goes to the two-factor step and then to the panel', function () {
    Notification::fake();
    $user = User::factory()->create(['is_admin' => true]);

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('verify.index'));

    Notification::assertSentTo($user, SendTwoFactorCode::class);

    $this->post(route('verify.store'), ['two_factor_code' => $user->fresh()->two_factor_code])
        ->assertRedirect(url('admin'));
});

test('a registration through Breeze creates an angler account and lands in the portal', function () {
    Notification::fake();

    $this->post('/register', [
        'name' => 'Jan',
        'surname' => 'Rejestrowany',
        'email' => 'jan.rejestrowany@example.com',
        'password' => 'Haslo-Testowe-123', // gitleaks:allow
        'password_confirmation' => 'Haslo-Testowe-123', // gitleaks:allow
    ])->assertRedirect(PortalRoutes::accountUrl('reservations', 'pl'));

    $user = User::query()->where('email', 'jan.rejestrowany@example.com')->firstOrFail();
    expect($user->hasRole('owner'))->toBeFalse()
        ->and($user->hasOrganization())->toBeFalse();
});
