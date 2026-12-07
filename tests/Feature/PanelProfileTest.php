<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\EditProfile;
use App\Models\User;
use App\Services\OrganizationProvisioner;
use App\Services\PortalRoutes;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

/**
 * Profile kont w panelach i koniec Breeze `/profile` (zadanie 066, R3).
 */
function panelMember066(): User
{
    $user = User::factory()->create(['name' => 'Jan', 'surname' => 'Kowalski', 'email' => 'jan@lowisko.example', 'password' => Hash::make('Stare-Haslo-123')]);
    OrganizationProvisioner::forOwner($user);

    return $user->fresh();
}

test('/profile leads to the profile that belongs to the account', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $member = panelMember066();
    $angler = User::factory()->create(['locale' => 'en']);

    $this->get('/profile')->assertRedirect(route('login'));
    $this->actingAs($admin)->get('/profile')->assertRedirect(Filament::getPanel('admin')->getProfileUrl());
    $this->actingAs($member)->get('/profile')->assertRedirect(Filament::getPanel('owner')->getProfileUrl());
    $this->actingAs($angler)->get('/profile')->assertRedirect(PortalRoutes::accountUrl('profile', 'en'));

    expect(Route::has('profile.edit'))->toBeFalse()
        ->and(Route::has('profile.update'))->toBeFalse()
        ->and(Route::has('profile.destroy'))->toBeFalse();
});

test('both panels have the profile page', function (string $panel) {
    $user = $panel === 'admin' ? User::factory()->create(['is_admin' => true]) : panelMember066();

    $this->actingAs($user)->get(Filament::getPanel($panel)->getProfileUrl())->assertOk();
})->with(['admin', 'owner']);

test('the panel profile saves details, language and password but never the email', function (string $panel) {
    $user = panelMember066();

    if ($panel === 'admin') {
        $user->forceFill(['is_admin' => true])->save();
    }

    Filament::setCurrentPanel($panel);
    $this->actingAs($user);

    Livewire::test(EditProfile::class)
        ->assertSchemaStateSet(['email' => 'jan@lowisko.example'])
        ->fillForm([
            'name' => 'Janusz',
            'surname' => 'Nowak',
            'email' => 'przejety@example.com',
            'phone' => '+48 504 107 024',
            'locale' => 'en',
            'password' => 'Nowe-Haslo-456',
            'passwordConfirmation' => 'Nowe-Haslo-456',
            'currentPassword' => 'Stare-Haslo-123',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $user->refresh();
    expect($user->name)->toBe('Janusz')
        ->and($user->surname)->toBe('Nowak')
        ->and($user->phone)->toBe('+48 504 107 024')
        ->and($user->locale)->toBe('en')
        ->and($user->email)->toBe('jan@lowisko.example')
        ->and(Hash::check('Nowe-Haslo-456', $user->password))->toBeTrue();
})->with(['admin', 'owner']);

test('the panel profile asks for the current password, except for an account without one', function () {
    $user = panelMember066();
    Filament::setCurrentPanel('owner');
    $this->actingAs($user);

    Livewire::test(EditProfile::class)
        ->fillForm(['password' => 'Nowe-Haslo-456', 'passwordConfirmation' => 'Nowe-Haslo-456', 'currentPassword' => 'zle-haslo'])
        ->call('save')
        ->assertHasFormErrors(['currentPassword']);

    $user->forceFill(['has_password' => false])->save();

    Livewire::test(EditProfile::class)
        ->assertFormFieldHidden('currentPassword')
        ->fillForm(['password' => 'Nowe-Haslo-456', 'passwordConfirmation' => 'Nowe-Haslo-456'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Hash::check('Nowe-Haslo-456', $user->fresh()->password))->toBeTrue()
        ->and($user->fresh()->has_password)->toBeTrue();
});
