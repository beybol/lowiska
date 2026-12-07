<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\Login;
use App\Models\User;
use App\Notifications\SendTwoFactorCode;
use App\Services\OrganizationProvisioner;
use Filament\Facades\Filament;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

/**
 * Logowanie paneli i portalu — luki wskazane testami mutacyjnymi przy przeglądzie zadań 054/055 (2026-10-31).
 *
 * ⚠️ Logowanie do panelu MUSI uruchomić drugi składnik. `TwoFactorMiddleware` pusty kod traktuje jak „brak
 * oczekującego wyzwania" (`autoryzacja.md` §6), więc `Login::authenticate()` bez `generateTwoFactorCode()`
 * wpuszczałby do panelu samym hasłem — i żaden test tego nie widział.
 */
function portalFailedLoginMessage(): ?string
{
    return data_get(session('errors'), 'default.messages.email.0');
}

function failPortalLogin(string $email, string $ip = '198.51.100.10'): ?string
{
    test()->withServerVariables(['REMOTE_ADDR' => $ip])
        ->post('/login', ['email' => $email, 'password' => 'wrong-password']);

    return portalFailedLoginMessage();
}

// ─── Panel: drugi składnik po haśle ──────────────────────────────────────────────

test('panel login starts the second factor and remembers the panel it came from', function (string $panel, string $source) {
    Notification::fake();
    $user = $panel === 'admin' ? test()->createSuperAdmin() : User::factory()->create();
    if ($panel === 'owner') {
        OrganizationProvisioner::forOwner($user);
    }
    Filament::setCurrentPanel($panel);

    Livewire::test(Login::class)
        ->fillForm(['email' => $user->email, 'password' => 'password'])
        // Przekierowanie na 2FA leci wyjątkiem `HttpResponseException`, którego `Livewire::test()` nie zamienia
        // na efekt `redirect` — skutki sprawdzamy na koncie i w sesji.
        ->call('authenticate');

    expect($user->fresh()->two_factor_code)->not->toBeNull()
        ->and($user->fresh()->two_factor_expires_at)->not->toBeNull()
        ->and(session('two_factor_source'))->toBe($source);
    Notification::assertSentTo($user, SendTwoFactorCode::class);
})->with([
    'admin panel' => ['admin', 'filament'],
    'owner panel' => ['owner', 'filament_owner'],
]);

test('a failed panel login does not start the second factor', function () {
    Notification::fake();
    $user = User::factory()->create();
    Filament::setCurrentPanel('owner');

    Livewire::test(Login::class)
        ->fillForm(['email' => $user->email, 'password' => 'wrong-password'])
        ->call('authenticate')
        ->assertHasFormErrors(['email']);

    expect($user->fresh()->two_factor_code)->toBeNull();
    Notification::assertNothingSent();
});

// ─── Portal: limit e-mail|IP ─────────────────────────────────────────────────────

test('a failed portal login reports wrong credentials', function () {
    $user = User::factory()->create();

    expect(failPortalLogin($user->email))->toBe(trans('auth.failed'));
});

test('the portal address limit allows five failures and throttles the sixth', function () {
    Event::fake([Lockout::class]);
    $user = User::factory()->create();

    for ($i = 1; $i <= 5; $i++) {
        expect(failPortalLogin($user->email))->toBe(trans('auth.failed'));
    }

    Event::assertNotDispatched(Lockout::class);
    expect(failPortalLogin($user->email))->not->toBe(trans('auth.failed'));
    Event::assertDispatched(Lockout::class);
});

test('the portal address limit counts per e-mail and address pair', function () {
    $first = User::factory()->create();
    $second = User::factory()->create();

    for ($i = 1; $i <= 5; $i++) {
        failPortalLogin($first->email, '198.51.100.20');
    }

    // Ten sam adres, inne konto — własny licznik.
    expect(failPortalLogin($second->email, '198.51.100.20'))->toBe(trans('auth.failed'));
    // To samo konto, inny adres — własny licznik (limit konta to 10, więc jeszcze nie działa).
    expect(failPortalLogin($first->email, '198.51.100.21'))->toBe(trans('auth.failed'));
});

test('a successful portal login clears the address counter', function () {
    $user = User::factory()->create();

    for ($i = 1; $i <= 4; $i++) {
        failPortalLogin($user->email);
    }

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.10'])
        ->post('/login', ['email' => $user->email, 'password' => 'password']);
    $this->assertAuthenticatedAs($user);
    auth()->logout();

    // Bez wyzerowania licznik stałby na 4 i druga porażka byłaby już limitem.
    expect(failPortalLogin($user->email))->toBe(trans('auth.failed'))
        ->and(failPortalLogin($user->email))->toBe(trans('auth.failed'));
});
