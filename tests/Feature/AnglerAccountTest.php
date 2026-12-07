<?php

namespace Tests\Feature;

use App\Enums\AnglerLinkStatus;
use App\Enums\CancellationReason;
use App\Enums\ConfirmationSource;
use App\Enums\ConsentChannel;
use App\Enums\ConsentDecision;
use App\Enums\ConsentKind;
use App\Enums\ConsentSender;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Mail\ReservationCancelledMail;
use App\Mail\ReservationRequestMail;
use App\Models\ConsentEvent;
use App\Models\Reservation;
use App\Models\User;
use App\Services\AnglerDetails;
use App\Services\AnglerLinking;
use App\Services\ConsentRegistry;
use App\Services\NotificationPreferences;
use App\Services\OrganizationProvisioner;
use App\Services\PortalRoutes;
use App\Services\ReservationConfirmation;
use App\Services\ReservationMailer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\ReservationFixtures;

/**
 * Konto wędkarza w portalu — „Moje rezerwacje", rezygnacja i potwierdzenie z konta, profil (zadanie 066).
 */
beforeEach(function () {
    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:00', 'Europe/Warsaw'));
    Mail::fake();
});

afterEach(function () {
    Date::setTestNow();
});

/** Rezerwacja, której relacja wędkarza jest połączona z kontem `$user`. */
function linkedReservation066(User $user, string $startsOn = '2026-05-13', array $overrides = []): Reservation
{
    [, $position] = ReservationFixtures::bookableFishery();
    $reservation = ReservationFixtures::book($position, $startsOn, 2, $overrides);
    $reservation->angler->forceFill([
        'user_id' => $user->id,
        'status' => AnglerLinkStatus::Linked,
        'linked_at' => CarbonImmutable::now(),
    ])->save();

    return $reservation->fresh();
}

function angler066(array $attributes = []): User
{
    return User::factory()->create(['name' => 'Tomasz', 'surname' => 'Nowak', 'phone' => '+48601222333'] + $attributes);
}

test('a guest is sent to sign in', function () {
    $this->get(PortalRoutes::accountUrl('reservations', 'pl'))->assertRedirect(route('login'));
});

test('the list shows only reservations of relations linked with the account', function () {
    $user = angler066();
    $mine = linkedReservation066($user);
    $foreign = linkedReservation066(angler066(['email' => 'inny@example.com']), '2026-05-20');
    [, $position] = ReservationFixtures::bookableFishery();
    $unlinked = ReservationFixtures::book($position, '2026-05-27', 1);

    $response = $this->actingAs($user)->get(PortalRoutes::accountUrl('reservations', 'pl'));

    $response->assertOk()
        ->assertSee('data-account-reservation="'.$mine->id.'"', false)
        ->assertDontSee('data-account-reservation="'.$foreign->id.'"', false)
        ->assertDontSee('data-account-reservation="'.$unlinked->id.'"', false)
        ->assertSee(__('Upcoming'));
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

test('a foreign reservation id gives 404 on every account page and action', function () {
    $user = angler066();
    $foreign = linkedReservation066(angler066(['email' => 'inny@example.com']));
    [, $position] = ReservationFixtures::bookableFishery();
    $unlinked = ReservationFixtures::book($position, '2026-05-27', 1);
    $this->actingAs($user);

    foreach ([$foreign, $unlinked] as $reservation) {
        $this->get(PortalRoutes::accountUrl('reservation', 'pl', $reservation->id))->assertNotFound();
        $this->get(PortalRoutes::accountUrl('resign', 'pl', $reservation->id))->assertNotFound();
        $this->post(PortalRoutes::accountUrl('resign', 'pl', $reservation->id))->assertNotFound();
        $this->post(PortalRoutes::accountUrl('reservation', 'pl', $reservation->id).'/confirm')->assertNotFound();
    }

    expect($foreign->fresh()->status)->toBe(ReservationStatus::Confirmed);
});

test('a relation whose access was revoked no longer shows its reservations', function () {
    $user = angler066();
    $reservation = linkedReservation066($user);
    $reservation->angler->forceFill(['status' => AnglerLinkStatus::Revoked])->save();

    $this->actingAs($user)->get(PortalRoutes::accountUrl('reservation', 'pl', $reservation->id))->assertNotFound();
});

test('an account without linked fisheries — also a fishery owner — sees the empty state', function () {
    $owner = angler066();
    OrganizationProvisioner::forOwner($owner);

    $this->actingAs($owner)->get(PortalRoutes::accountUrl('reservations', 'pl'))
        ->assertOk()
        ->assertSee('data-account-empty', false)
        ->assertSee(__('You have no reservations in your account yet'));
});

test('the details come from the frozen terms and never show the fishery note', function () {
    $user = angler066();
    $reservation = linkedReservation066($user, overrides: ['internalNote' => 'Notatka tylko dla łowiska']);
    $reservation->terms->forceFill(['position_snapshot' => ['name' => 'Stanowisko z chwili rezerwacji'] + $reservation->terms->position_snapshot])->save();
    $reservation->position->update(['name' => 'Nowa nazwa stanowiska']);

    $this->actingAs($user)->get(PortalRoutes::accountUrl('reservation', 'pl', $reservation->id))
        ->assertOk()
        ->assertSee('Stanowisko z chwili rezerwacji')
        ->assertDontSee('Nowa nazwa stanowiska')
        ->assertDontSee('Notatka tylko dla łowiska')
        ->assertSee(__('Reservation #:id', ['id' => $reservation->id]))
        ->assertSee('data-account-price', false)
        ->assertSee(__('Cancel the reservation'));
});

test('resigning from the account takes the same path as the mail link', function () {
    $user = angler066();
    $fromAccount = linkedReservation066($user);
    $fromMail = linkedReservation066($user, '2026-05-20');
    $token = Str::random(48);
    $fromMail->forceFill(['manage_token_hash' => AnglerLinking::hash($token)])->save();

    $this->actingAs($user)->get(PortalRoutes::accountUrl('resign', 'pl', $fromAccount->id))
        ->assertOk()
        ->assertSee('data-account-refund', false);
    $this->post(PortalRoutes::accountUrl('resign', 'pl', $fromAccount->id), ['reason' => 'Zmiana planów'])
        ->assertRedirect(PortalRoutes::accountUrl('reservation', 'pl', $fromAccount->id));
    $this->post(PortalRoutes::reservationUrl('manage', $token, 'pl'), ['action' => 'resign', 'reason' => 'Zmiana planów'])->assertOk();

    $account = $fromAccount->fresh();
    $mail = $fromMail->fresh();

    foreach ([$account, $mail] as $reservation) {
        expect($reservation->status)->toBe(ReservationStatus::Cancelled)
            ->and($reservation->cancel_reason)->toBe(CancellationReason::Angler)
            ->and($reservation->cancel_message)->toBe('Zmiana planów')
            ->and($reservation->getRawOriginal('manage_token_hash'))->toBeNull()
            ->and($reservation->slots()->count())->toBe(0);
    }

    expect($account->payment_status)->toBe($mail->payment_status);
});

test('the refund preview warns about no refund and the button disappears once the stay started', function () {
    $user = angler066();
    $reservation = linkedReservation066($user);
    $reservation->fishery->update(['refund_policy' => [['days' => 30, 'percent' => 100]]]);
    $reservation->terms->forceFill(['refund_policy' => [['days' => 60, 'percent' => 100]]])->save();
    $reservation->forceFill(['payment_status' => PaymentStatus::Paid])->save();

    $this->actingAs($user)->get(PortalRoutes::accountUrl('resign', 'pl', $reservation->id))
        ->assertOk()
        ->assertSee('data-account-no-refund', false);

    Date::setTestNow(CarbonImmutable::parse('2026-05-13 16:00', 'Europe/Warsaw'));

    $this->get(PortalRoutes::accountUrl('reservation', 'pl', $reservation->id))->assertOk()
        ->assertDontSee(PortalRoutes::accountUrl('resign', 'pl', $reservation->id));
    $this->get(PortalRoutes::accountUrl('resign', 'pl', $reservation->id))
        ->assertRedirect(PortalRoutes::accountUrl('reservation', 'pl', $reservation->id));
    $this->post(PortalRoutes::accountUrl('resign', 'pl', $reservation->id));

    expect($reservation->fresh()->status)->toBe(ReservationStatus::Confirmed);
});

test('a pending reservation is confirmed from the account', function () {
    $user = angler066();
    $reservation = linkedReservation066($user, overrides: ['confirmBy' => CarbonImmutable::now()->addDays(2)]);
    expect($reservation->status)->toBe(ReservationStatus::Pending);

    $this->actingAs($user)->get(PortalRoutes::accountUrl('reservations', 'pl'))->assertSee(__('Awaiting your confirmation'));
    $this->post(PortalRoutes::accountUrl('reservation', 'pl', $reservation->id).'/confirm')->assertRedirect();

    $fresh = $reservation->fresh();
    expect($fresh->status)->toBe(ReservationStatus::Confirmed)
        ->and($fresh->confirmation_source)->toBe(ConfirmationSource::Account);
});

test('the profile saves the details and the account language but never the email', function () {
    $user = angler066(['email' => 'tomasz@example.com']);

    $this->actingAs($user)->get(PortalRoutes::accountUrl('profile', 'pl'))->assertOk()->assertSee('tomasz@example.com');
    $this->post(PortalRoutes::accountUrl('profile', 'pl').'/details', [
        'name' => 'Tomek', 'surname' => 'Nowak', 'phone' => '+48 700 800 900', 'locale' => 'en', 'email' => 'przejety@example.com',
    ])->assertRedirect(PortalRoutes::accountUrl('profile', 'pl'));

    $user->refresh();
    expect($user->name)->toBe('Tomek')
        ->and($user->phone)->toBe('+48 700 800 900')
        ->and($user->locale)->toBe('en')
        ->and($user->email)->toBe('tomasz@example.com');

    $this->post(PortalRoutes::accountUrl('profile', 'pl').'/details', ['name' => 'Tomek', 'surname' => 'Nowak', 'locale' => 'de'])
        ->assertSessionHasErrorsIn('details', 'locale');
});

test('changing the password needs the current one unless the account has no password', function () {
    $user = angler066(['password' => Hash::make('Stare-Haslo-123')]);
    $this->actingAs($user);

    $this->post(PortalRoutes::accountUrl('profile', 'pl').'/password', ['password' => 'Nowe-Haslo-456', 'password_confirmation' => 'Nowe-Haslo-456'])
        ->assertSessionHasErrorsIn('password', 'current_password');
    $this->post(PortalRoutes::accountUrl('profile', 'pl').'/password', [
        'current_password' => 'Stare-Haslo-123', 'password' => 'Nowe-Haslo-456', 'password_confirmation' => 'Nowe-Haslo-456',
    ])->assertSessionHasNoErrors();
    expect(Hash::check('Nowe-Haslo-456', $user->fresh()->password))->toBeTrue();

    $google = angler066(['email' => 'google@example.com']);
    $google->forceFill(['has_password' => false])->save();
    $this->actingAs($google)->get(PortalRoutes::accountUrl('profile', 'pl'))->assertSee(__('Set password'))->assertDontSee('name="current_password"', false);
    $this->post(PortalRoutes::accountUrl('profile', 'pl').'/password', ['password' => 'Nowe-Haslo-456', 'password_confirmation' => 'Nowe-Haslo-456'])
        ->assertSessionHasNoErrors();
    expect($google->fresh()->has_password)->toBeTrue();
});

test('a marketing consent change appends a new event and never rewrites the previous one', function () {
    $user = angler066();
    $this->actingAs($user);
    $url = PortalRoutes::accountUrl('profile', 'pl').'/consents';
    $events = fn () => ConsentEvent::query()->where('user_id', $user->id)->where('kind', ConsentKind::Marketing->value)->orderBy('id')->get();

    $this->post($url, ['marketing' => ['email' => '1']])->assertRedirect();
    $this->post($url, ['marketing' => ['email' => '1']])->assertRedirect();
    $this->post($url, [])->assertRedirect();

    expect($events()->map(fn (ConsentEvent $event): string => $event->channel->value.':'.$event->decision->value)->all())
        ->toBe(['email:granted', 'email:withdrawn'])
        ->and($events()->first()->clause_version)->toBe(ConsentRegistry::PLATFORM_MARKETING_CLAUSE_VERSION)
        ->and($events()->first()->sender)->toBe(ConsentSender::Fisherya)
        ->and((new ConsentRegistry)->marketingAllowed($user, ConsentSender::Fisherya, ConsentChannel::Email))->toBeFalse()
        ->and($events()->last()->decision)->toBe(ConsentDecision::Withdrawn);
});

test('the SMS notification preference is saved and push is not offered', function () {
    $user = angler066();

    $this->actingAs($user)->get(PortalRoutes::accountUrl('profile', 'pl'))
        ->assertSee('name="notifications[sms]"', false)
        ->assertDontSee('name="notifications[push]"', false);
    $this->post(PortalRoutes::accountUrl('profile', 'pl').'/notifications', ['notifications' => ['sms' => '1', 'push' => '1']])->assertRedirect();

    expect((new NotificationPreferences)->allows($user, ConsentChannel::Sms))->toBeTrue()
        ->and((new NotificationPreferences)->allows($user, ConsentChannel::Push))->toBeFalse();
});

test('linked fisheries show the fishery phone only when it differs from the profile', function () {
    $user = angler066();
    $reservation = linkedReservation066($user);
    $reservation->angler->forceFill(['phone_override' => '+48 600 000 111'])->save();

    $this->actingAs($user)->get(PortalRoutes::accountUrl('profile', 'pl'))
        ->assertSee($reservation->fishery->name)
        ->assertSee('+48 600 000 111');
});

test('the account pages exist in English with a language counterpart', function () {
    $user = angler066();
    $reservation = linkedReservation066($user);

    $this->actingAs($user)->get(PortalRoutes::accountUrl('reservation', 'en', $reservation->id))
        ->assertOk()
        ->assertSee('My reservations')
        ->assertSee(PortalRoutes::accountUrl('reservation', 'pl', $reservation->id));
    $this->get('/pl/moje-konto/profil')->assertOk()->assertSee('Język konta')->assertSee(url('en/my-account/profile'));
});

test('the portal header shows the account menu with the panels the account may enter', function () {
    $angler = angler066();
    $member = angler066(['email' => 'czlonek@example.com']);
    OrganizationProvisioner::forOwner($member);

    // Stopka ma „Panel łowiska" zawsze (zadanie 065) — menu konta dokłada go członkowi organizacji (M1), w obu menu.
    $angler = $this->actingAs($angler)->get(PortalRoutes::homeUrl('pl'))
        ->assertSee('data-portal-account-menu', false)
        ->assertSee(__('My account'))
        ->assertDontSee('data-portal-guest-links', false)
        ->assertDontSee(__('Admin panel'));
    $member = $this->actingAs($member)->get(PortalRoutes::homeUrl('pl'));

    expect(substr_count($member->getContent(), __('Fishery panel')) - substr_count($angler->getContent(), __('Fishery panel')))->toBe(2);
});

test('a mail to an angler with an account goes in the account language', function () {
    App::setLocale('pl');
    $english = linkedReservation066(angler066(['locale' => 'en', 'email' => 'en@example.com']));
    $polish = linkedReservation066(angler066(['email' => 'pl@example.com']), '2026-05-20');
    [, $position] = ReservationFixtures::bookableFishery();
    $withoutAccount = ReservationFixtures::book($position, '2026-05-27', 1, ['angler' => new AnglerDetails('Bez Konta', 'bez@example.com', null)]);

    foreach ([$english, $polish, $withoutAccount] as $reservation) {
        (new ReservationMailer)->cancellation($reservation);
    }

    Mail::assertSent(ReservationCancelledMail::class, fn (ReservationCancelledMail $mail): bool => $mail->hasTo('en@example.com') && $mail->locale === 'en');
    Mail::assertSent(ReservationCancelledMail::class, fn (ReservationCancelledMail $mail): bool => $mail->hasTo('pl@example.com') && $mail->locale === 'pl');
    Mail::assertSent(ReservationCancelledMail::class, fn (ReservationCancelledMail $mail): bool => $mail->hasTo('bez@example.com') && $mail->locale === 'pl');
});

test('the confirmation request to a linked English account links to English pages', function () {
    App::setLocale('pl');
    $user = angler066(['locale' => 'en']);
    $reservation = linkedReservation066($user, overrides: ['confirmBy' => CarbonImmutable::now()->addDays(2)]);

    ReservationConfirmation::afterBooking($reservation);

    Mail::assertSent(ReservationRequestMail::class, fn (ReservationRequestMail $mail): bool => $mail->locale === 'en'
        && str_contains($mail->manageUrl, '/en/reservation/manage/'));
});
