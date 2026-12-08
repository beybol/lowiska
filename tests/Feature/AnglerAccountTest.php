<?php

namespace Tests\Feature;

use App\Enums\AnglerLinkStatus;
use App\Enums\BookingProblem;
use App\Enums\CancellationReason;
use App\Enums\ConfirmationSource;
use App\Enums\ConsentChannel;
use App\Enums\ConsentDecision;
use App\Enums\ConsentKind;
use App\Enums\ConsentSender;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Mail\PasswordChangedMail;
use App\Mail\ReservationCancelledMail;
use App\Mail\ReservationRequestMail;
use App\Models\ConsentEvent;
use App\Models\PriceRule;
use App\Models\Reservation;
use App\Models\ReservationTerms;
use App\Models\User;
use App\Services\AnglerDetails;
use App\Services\AnglerLinking;
use App\Services\AnglerReservationView;
use App\Services\ConsentRegistry;
use App\Services\NotificationPreferences;
use App\Services\OrganizationProvisioner;
use App\Services\PortalRoutes;
use App\Services\ReservationConfirmation;
use App\Services\ReservationMailer;
use App\Services\ReservationTermsSnapshot;
use App\Services\StayPriceExplanation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\ReservationFixtures;
use Tests\Support\StayFixtures;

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

test('resigning and confirming from the account re-check under the lock that the relation is still linked with this account', function () {
    $user = angler066();
    $other = angler066(['email' => 'inny@example.com']);
    $reservation = linkedReservation066($user, overrides: ['confirmBy' => CarbonImmutable::now()->addDays(2)]);
    $linking = app(AnglerLinking::class);

    // Cudze konto — także wtedy, gdy kontroler by je przepuścił.
    $foreign = $linking->resignFromAccount($reservation, $other, 'Nie moja');

    expect($foreign->succeeded)->toBeFalse()
        ->and($foreign->problem)->toBe(BookingProblem::NotActive)
        ->and($linking->confirmFromAccount($reservation, $other))->toBeFalse();

    // Relacja odłączona między wczytaniem strony a kliknięciem.
    $reservation->angler->forceFill(['status' => AnglerLinkStatus::Unlinked, 'user_id' => null])->save();

    $unlinked = $linking->resignFromAccount($reservation, $user);

    expect($unlinked->succeeded)->toBeFalse()
        ->and($unlinked->problem)->toBe(BookingProblem::NotActive)
        ->and($linking->confirmFromAccount($reservation, $user))->toBeFalse();

    $fresh = $reservation->fresh();

    expect($fresh->status)->toBe(ReservationStatus::Pending)
        ->and($fresh->confirmation_source)->toBeNull()
        ->and($fresh->cancel_reason)->toBeNull()
        ->and($fresh->slots()->count())->toBe(2);

    // Ta sama relacja połączona ponownie z kontem — obie czynności działają.
    $reservation->angler->forceFill(['status' => AnglerLinkStatus::Linked, 'user_id' => $user->id])->save();

    expect($linking->confirmFromAccount($reservation, $user))->toBeTrue()
        ->and($linking->resignFromAccount($reservation->fresh(), $user, 'Zmiana planów')->succeeded)->toBeTrue()
        ->and($reservation->fresh()->status)->toBe(ReservationStatus::Cancelled);
});

test('the price lines list the reservation fee, the rates, the holder discount and the discount of every night', function () {
    $terms = (new ReservationTerms)->forceFill([
        'price_breakdown' => ['holder_price_mode' => 'percent', 'nights' => [
            [
                'night' => '2026-05-13',
                'total_cents' => 10500,
                'reservation_fee_cents' => 1000,
                // Etykieta stawki z cennika nie jest nazwą składnika dla wędkarza — nazwa idzie z roli (R290).
                'items' => [
                    ['role' => 'angler', 'kind' => 'rate', 'label' => 'Stawka majowa', 'people' => 2, 'amount_cents' => 14000],
                    ['role' => 'companion', 'kind' => 'rate', 'label' => 'Stawka majowa', 'people' => 1, 'amount_cents' => 2000],
                    ['role' => 'angler', 'kind' => 'surcharge', 'label' => 'Weekend', 'people' => 2, 'amount_cents' => 1000],
                    ['role' => 'angler', 'kind' => 'surcharge', 'label' => null, 'people' => 1, 'amount_cents' => 0],
                ],
                'holder_discount_cents' => 7000,
                'discount_cents' => -500,
            ],
            // Doba bez opłaty i bez zniżek — pozycje zerowe znikają; pozycja bez roli i rodzaju zostaje przy swojej etykiecie.
            ['night' => '2026-05-14', 'total_cents' => 7000, 'items' => [['label' => 'Wędkarz', 'amount_cents' => 7000]], 'holder_discount_cents' => 0],
        ]],
        'services' => [['name' => 'Łódka', 'quantity' => 2, 'amount_cents' => 6000]],
        'total_cents' => 22500,
        'agreed_total_cents' => null,
    ]);

    App::setLocale('pl');
    $price = AnglerReservationView::priceLines($terms);

    expect($price['nights'])->toHaveCount(2)
        ->and($price['nights'][0]['total_cents'])->toBe(10500)
        ->and($price['nights'][0]['lines'])->toBe([
            ['label' => 'Opłata rezerwacyjna', 'amount_cents' => 1000],
            ['label' => 'Łowiący × 2', 'amount_cents' => 14000],
            ['label' => 'Osoba towarzysząca', 'amount_cents' => 2000],
            ['label' => 'Weekend × 2', 'amount_cents' => 1000],
            ['label' => 'Dopłata', 'amount_cents' => 0],
            ['label' => 'Posiadacz pozwolenia — opłata stanowiskowa obniżona', 'amount_cents' => -7000],
            ['label' => 'Obniżka przedsprzedażowa', 'amount_cents' => -500],
        ])
        ->and($price['nights'][1]['lines'])->toBe([['label' => 'Wędkarz', 'amount_cents' => 7000]])
        ->and($price['services'])->toBe([['label' => 'Łódka × 2', 'amount_cents' => 6000]])
        ->and($price['total_cents'])->toBe(22500)
        ->and($price['agreed'])->toBeFalse()
        ->and(AnglerReservationView::priceLines($terms->forceFill(['agreed_total_cents' => 20000]))['agreed'])->toBeTrue()
        ->and(AnglerReservationView::priceLines(new ReservationTerms))->toBe(['nights' => [], 'services' => [], 'total_cents' => 0, 'agreed' => false]);

    // Opłata stanowiskowa zniesiona nazywa się inaczej niż obniżona — z trybu zapisanego w rozbiciu.
    $waived = AnglerReservationView::priceLines($terms->forceFill(['price_breakdown' => ['holder_price_mode' => 'waived'] + $terms->price_breakdown]));

    expect(array_column($waived['nights'][0]['lines'], 'label'))->toContain('Posiadacz pozwolenia — opłata stanowiskowa zniesiona');
});

/*
 * Jedno brzmienie składnika ceny (zadanie 080, R290): panel zaznaczenia w kalendarzu składa linie pobytu
 * (`StayPriceExplanation`), konfigurator, podsumowanie i „Moje rezerwacje" — linie doby (`priceLines()`). Układ jest
 * inny, nazwa składnika ta sama: każda nazwa z doby otwiera którąś linię pobytu.
 */
test('a price component is named the same in the selection panel and in the per-night breakdown', function () {
    [$fishery, $position] = ReservationFixtures::bookableFishery(['reservation_fee' => '10.00']);
    $position->update(['max_anglers' => 2, 'max_people' => 3]);
    PriceRule::query()->where('fishery_id', $fishery->id)->update(['label' => 'Stawka z cennika', 'amount_companion' => '15.00']);
    StayFixtures::surcharge($fishery, 20.00, 'Weekend majowy');

    App::setLocale('pl');
    $breakdown = StayFixtures::offer($position)->offer(CarbonImmutable::parse('2026-05-13', 'Europe/Warsaw'), 2, 2, 1)->breakdown;

    $perStay = array_column(StayPriceExplanation::of($breakdown)->stayLines, 'label');
    $perNight = AnglerReservationView::priceLines((new ReservationTerms)->forceFill([
        'price_breakdown' => ReservationTermsSnapshot::breakdown($breakdown),
    ]))['nights'];

    $names = collect($perNight)->flatMap(fn (array $night): array => array_column($night['lines'], 'label'))
        ->map(fn (string $label): string => preg_replace('/ × \\d+$/u', '', $label))
        ->unique()->values()->all();

    expect($names)->toBe(['Opłata rezerwacyjna', 'Łowiący', 'Osoba towarzysząca', 'Weekend majowy'])
        ->and($perStay)->toBe(['Opłata rezerwacyjna × 2 doby', 'Łowiący × 2 × 2 doby', 'Osoba towarzysząca × 2 doby', 'Weekend majowy × 2 × 2 doby'])
        ->and(implode(' ', [...$names, ...$perStay]))->not->toContain('Stawka z cennika');
});

test('the position features read as words: option, yes/no, value with unit, list — and nothing for an empty one', function () {
    $terms = (new ReservationTerms)->forceFill(['position_snapshot' => ['name' => 'Stanowisko 1', 'attributes' => [
        ['name' => 'Dno', 'option' => 'muliste', 'value' => 3],
        ['name' => 'Pomost', 'value' => true],
        ['name' => 'Prąd', 'value' => false],
        ['name' => 'Głębokość', 'value' => 3, 'unit' => 'm'],
        ['name' => 'Metody', 'value' => ['spławik', 'grunt']],
        ['name' => 'Opis', 'value' => 'zatoka'],
        ['name' => 'Brak', 'value' => null],
        ['name' => 'Pusta', 'value' => ''],
    ]]]);

    expect(AnglerReservationView::positionFeatures($terms))->toBe([
        'Dno: muliste',
        'Pomost',
        'Głębokość: 3 m',
        'Metody: spławik, grunt',
        'Opis: zatoka',
    ])->and(AnglerReservationView::positionFeatures(new ReservationTerms))->toBe([]);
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

/*
 * Poprawka po przeglądzie bezpieczeństwa (R265): zmiana i ustawienie hasła kończą sesje na innych urządzeniach
 * i wysyłają mail do właściciela adresu w języku konta.
 */

test('changing the password ends other sessions, renews the current one and sends a mail in the account language', function () {
    config(['session.driver' => 'database']);
    $user = angler066(['password' => Hash::make('Stare-Haslo-123'), 'locale' => 'en']);
    $user->forceFill(['remember_token' => 'stary-token'])->save();
    $other = angler066(['email' => 'inny@example.com']);

    DB::table('sessions')->insert([
        ['id' => 'inne-urzadzenie', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
        ['id' => 'cudza-sesja', 'user_id' => $other->id, 'payload' => '', 'last_activity' => time()],
    ]);

    $this->actingAs($user)->get(PortalRoutes::accountUrl('profile', 'pl'))->assertOk();
    $before = session()->getId();

    $this->post(PortalRoutes::accountUrl('profile', 'pl').'/password', [
        'current_password' => 'Stare-Haslo-123', 'password' => 'Nowe-Haslo-456', 'password_confirmation' => 'Nowe-Haslo-456',
    ])->assertSessionHasNoErrors();

    $fresh = $user->fresh();

    expect(Hash::check('Nowe-Haslo-456', $fresh->password))->toBeTrue()
        ->and($fresh->remember_token)->not->toBe('stary-token')
        ->and(session()->getId())->not->toBe($before)
        ->and(DB::table('sessions')->where('id', 'inne-urzadzenie')->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('id', 'cudza-sesja')->exists())->toBeTrue()
        ->and(DB::table('sessions')->where('id', $before)->exists())->toBeFalse();

    Mail::assertSent(PasswordChangedMail::class, fn (PasswordChangedMail $mail): bool => $mail->hasTo($user->email)
        && $mail->locale === 'en'
        && ! $mail->wasSet);
});

test('setting a password on an account without one sends the "password set" mail', function () {
    $google = angler066(['email' => 'google@example.com']);
    $google->forceFill(['has_password' => false])->save();

    $this->actingAs($google)->post(PortalRoutes::accountUrl('profile', 'pl').'/password', ['password' => 'Nowe-Haslo-456', 'password_confirmation' => 'Nowe-Haslo-456'])
        ->assertSessionHasNoErrors();

    Mail::assertSent(PasswordChangedMail::class, fn (PasswordChangedMail $mail): bool => $mail->hasTo('google@example.com') && $mail->wasSet);
    expect((new PasswordChangedMail(true, 'pl'))->prefixedSubject())->toContain('Dla Twojego konta ustawiono hasło');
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
