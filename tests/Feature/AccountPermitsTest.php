<?php

namespace Tests\Feature;

use App\Enums\AnglerLinkStatus;
use App\Enums\CancellationReason;
use App\Enums\ConfirmationSource;
use App\Enums\HolderPriceMode;
use App\Enums\PaymentStatus;
use App\Enums\PermitPurchaseStatus;
use App\Enums\PermitSaleProblem;
use App\Enums\PositionStatus;
use App\Enums\ReservationSource;
use App\Mail\PermitNoticeMail;
use App\Models\Fishery;
use App\Models\LongTermPermit;
use App\Models\PermitPurchase;
use App\Models\Position;
use App\Models\SalePeriod;
use App\Models\User;
use App\Services\AnglerDetails;
use App\Services\Booking\CancellationRequest;
use App\Services\Booking\ReservationBooking;
use App\Services\Permits\AnglerPermitView;
use App\Services\Permits\PermitLimits;
use App\Services\Permits\PermitLinking;
use App\Services\Permits\PermitSale;
use App\Services\Permits\PermitSaleRequest;
use App\Services\PortalRoutes;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Mail;
use LogicException;
use Tests\Support\ReservationFixtures;
use Tests\Support\StayFixtures;

/**
 * „Moje pozwolenia" w koncie wędkarza (zadanie 068): zakres odczytu, limit z liczenia zapisu rezerwacji, „Potwierdź" /
 * „To nie ja", rezygnacja z blokadą przy rezerwacjach i płatności online (R84/R85) oraz łowiska zakresu do połączenia (R17).
 */
beforeEach(function () {
    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:00', 'Europe/Warsaw'));
    Mail::fake();
});

afterEach(function () {
    Date::setTestNow();
});

/**
 * Łowisko (cena posiadacza „opłata zniesiona") z rodzajem pozwolenia maj–grudzień 2026.
 *
 * @param  array<string, mixed>  $kind
 * @param  array<string, mixed>  $fishery
 * @return array{0: Fishery, 1: Position, 2: LongTermPermit}
 */
function shop068(array $kind = [], array $fishery = []): array
{
    [$shop, $position] = ReservationFixtures::bookableFishery(['holder_price_mode' => HolderPriceMode::Waived->value] + $fishery);
    $type = LongTermPermit::factory()->forFishery($shop)->create(array_merge([
        'name' => 'Roczne 2026',
        'is_active' => true,
        'valid_from' => '2026-05-01',
        'valid_to' => '2026-12-31',
        'price' => 450,
        'sales_limit' => null,
        'is_for_child' => false,
        'max_active_reservations' => null,
        'max_nights_per_month' => null,
    ], $kind));

    return [$shop->fresh(), $position, $type->fresh()];
}

/**
 * @param  array<string, mixed>  $overrides  nazwane argumenty `PermitSaleRequest`
 */
function sold068(Fishery $fishery, LongTermPermit $type, array $overrides = []): PermitPurchase
{
    $outcome = (new PermitSale)->sell(new PermitSaleRequest(...array_merge([
        'fishery' => $fishery,
        'permit' => $type,
        'angler' => new AnglerDetails('Jan Kowalski', 'jan@example.com', '+48500100200'),
        'source' => ReservationSource::Operator,
    ], $overrides)));

    if (! $outcome->succeeded || $outcome->purchase === null) {
        throw new LogicException('Fixture permit sale failed: '.$outcome->message());
    }

    return $outcome->purchase->fresh();
}

function angler068(array $attributes = []): User
{
    return User::factory()->create($attributes + ['name' => 'Jan', 'surname' => 'Kowalski', 'email' => 'jan@example.com']);
}

/** Relacja posiadacza pozwolenia połączona z kontem. */
function link068(PermitPurchase $permit, User $user): PermitPurchase
{
    $permit->angler->forceFill(['user_id' => $user->id, 'status' => AnglerLinkStatus::Linked, 'linked_at' => CarbonImmutable::now()])->save();

    return $permit->fresh();
}

/**
 * Drugie łowisko tej samej organizacji z sezonem 2026 i stanowiskiem.
 *
 * @return array{0: Fishery, 1: Position}
 */
function sister068(Fishery $fishery): array
{
    $sister = Fishery::factory()->create([
        'company_id' => $fishery->company_id,
        'day_start_time' => '15:00:00',
        'day_end_time' => '15:00:00',
        'timezone' => 'Europe/Warsaw',
    ]);
    SalePeriod::factory()->create(['fishery_id' => $sister->id, 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31']);
    $position = Position::factory()->create(['fishery_id' => $sister->id, 'status' => PositionStatus::Available]);
    StayFixtures::rate($sister);

    return [$sister->fresh(), $position->fresh()];
}

test('the permits tab is always there and shows the empty state without permits', function () {
    $user = angler068();

    $this->actingAs($user)->get(PortalRoutes::accountUrl('reservations', 'pl'))
        ->assertOk()
        ->assertSee(PortalRoutes::accountUrl('permits', 'pl'));

    $response = $this->actingAs($user)->get(PortalRoutes::accountUrl('permits', 'pl'));

    $response->assertOk()
        ->assertSee('data-account-permits-empty', false)
        ->assertSee(__('You have no long-term permits'));
    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(PortalRoutes::accountUrl('permits', 'pl'))->toEndWith('/pl/moje-konto/pozwolenia')
        ->and(PortalRoutes::accountUrl('permit', 'en', 7))->toEndWith('/en/my-account/permits/7');
});

test('the list shows own permits and permits for children of linked relations only, in groups', function () {
    $user = angler068();
    [$fishery, , $type] = shop068();
    $mine = link068(sold068($fishery, $type), $user);
    $childType = LongTermPermit::factory()->forFishery($fishery)->create([
        'name' => 'Junior 2026', 'is_active' => true, 'valid_from' => '2026-05-01', 'valid_to' => '2026-12-31',
        'price' => 100, 'sales_limit' => null, 'is_for_child' => true,
    ]);
    $child = sold068($fishery, $childType, ['childName' => 'Zosia Kowalska']);
    $foreign = link068(sold068($fishery, $type, ['angler' => new AnglerDetails('Anna Obca', 'anna@example.com', '+48500100300')]), angler068(['email' => 'anna@example.com']));
    $unlinked = sold068($fishery, $type, ['angler' => new AnglerDetails('Piotr', 'piotr@example.com', '+48500100400')]);

    $this->actingAs($user)->get(PortalRoutes::accountUrl('permits', 'pl'))
        ->assertOk()
        ->assertSee('data-account-permit="'.$mine->id.'"', false)
        ->assertSee('data-account-permit="'.$child->id.'"', false)
        ->assertSee('data-account-permit-group="children"', false)
        ->assertSee('Zosia Kowalska')
        ->assertDontSee('data-account-permit="'.$foreign->id.'"', false)
        ->assertDontSee('data-account-permit="'.$unlinked->id.'"', false);
});

test('a foreign permit id gives 404 on every permit page and action', function () {
    $user = angler068();
    [$fishery, , $type] = shop068([], ['manual_reservation_confirmation_required' => true]);
    $foreign = link068(sold068($fishery, $type, ['angler' => new AnglerDetails('Anna Obca', 'anna@example.com', '+48500100300')]), angler068(['email' => 'anna@example.com']));
    $unlinked = sold068($fishery, $type);
    $revoked = link068(sold068($fishery, $type, ['angler' => new AnglerDetails('Ola', 'ola@example.com', '+48500100500')]), $user);
    $revoked->angler->forceFill(['status' => AnglerLinkStatus::Revoked])->save();
    $this->actingAs($user);

    foreach ([$foreign, $unlinked, $revoked] as $permit) {
        $this->get(PortalRoutes::accountUrl('permit', 'pl', $permit->id))->assertNotFound();
        $this->get(PortalRoutes::accountUrl('permit-resign', 'pl', $permit->id))->assertNotFound();
        $this->post(PortalRoutes::accountUrl('permit-resign', 'pl', $permit->id))->assertNotFound();
        $this->post(PortalRoutes::accountUrl('permit', 'pl', $permit->id).'/confirm')->assertNotFound();
        $this->post(PortalRoutes::accountUrl('permit', 'pl', $permit->id).'/not-me')->assertNotFound();
        expect($permit->fresh()->status)->toBe(PermitPurchaseStatus::Pending)
            ->and($permit->fresh()->needsContact())->toBeFalse();
    }
});

test('the limit left comes from the same counting as the reservation write path', function () {
    [$fishery, $position, $type] = shop068(['max_active_reservations' => 2, 'max_nights_per_month' => 5]);
    $user = angler068();
    $permit = link068(sold068($fishery, $type, ['paymentStatus' => PaymentStatus::Paid]), $user);
    Date::setTestNow(CarbonImmutable::parse('2026-05-02 12:00', 'Europe/Warsaw'));
    $reservation = ReservationFixtures::book($position, '2026-05-13', 2);
    expect($reservation->permit_purchase_id)->toBe($permit->id);

    $standing = AnglerPermitView::limits($permit->fresh());
    $now = CarbonImmutable::now();
    // Zapis rezerwacji: limit pozostały PO kolejnym pobycie 1 doby w maju.
    $afterNext = (new PermitLimits(PermitLimits::nightsPerMonth('2026-05-20', 1), null, $now))->remaining($permit->fresh());

    expect($standing['active'])->toBe(['used' => 1, 'max' => 2, 'left' => 1])
        ->and($standing['nights'])->toBe(['month' => '2026-05', 'used' => 2, 'max' => 5, 'left' => 3])
        ->and($afterNext['active'])->toBe($standing['active']['left'] - 1)
        ->and($afterNext['months']['2026-05'])->toBe($standing['nights']['left'] - 1);

    $this->actingAs($user)->get(PortalRoutes::accountUrl('permits', 'pl'))
        ->assertOk()
        ->assertSee('data-permit-limit="active"', false)
        ->assertSee('data-permit-limit="nights"', false)
        ->assertDontSee('data-permit-unlimited', false);

    $this->actingAs($user)->get(PortalRoutes::accountUrl('permit', 'pl', $permit->id))
        ->assertOk()
        ->assertSee('data-account-permit-reservations', false)
        ->assertSee(PortalRoutes::accountUrl('reservation', 'pl', $reservation->id));
});

test('a permit without reservation limits shows no bars but "no reservation limit"', function () {
    [$fishery, , $type] = shop068();
    $user = angler068();
    link068(sold068($fishery, $type, ['paymentStatus' => PaymentStatus::Paid]), $user);

    $this->actingAs($user)->get(PortalRoutes::accountUrl('permits', 'pl'))
        ->assertOk()
        ->assertSee('data-permit-unlimited', false)
        ->assertDontSee('data-permit-limits', false)
        ->assertSee(__('no reservation limit'));
});

test('confirm from the account activates the pending permit with the account as the source', function () {
    [$fishery, , $type] = shop068([], ['manual_reservation_confirmation_required' => true]);
    $user = angler068();
    $permit = link068(sold068($fishery, $type), $user);
    expect($permit->status)->toBe(PermitPurchaseStatus::Pending);

    $this->actingAs($user)->get(PortalRoutes::accountUrl('permits', 'pl'))->assertOk()->assertSee('data-account-permit-group="pending"', false);
    $this->actingAs($user)->post(PortalRoutes::accountUrl('permit', 'pl', $permit->id).'/confirm')
        ->assertRedirect()
        ->assertSessionHas('account_notice', __('Permit confirmed.'));

    expect($permit->fresh()->status)->toBe(PermitPurchaseStatus::Active)
        ->and($permit->fresh()->confirmation_source)->toBe(ConfirmationSource::Account);

    // Drugi raz — pozwolenie nie czeka już na potwierdzenie.
    $this->actingAs($user)->post(PortalRoutes::accountUrl('permit', 'pl', $permit->id).'/confirm')
        ->assertSessionHas('account_notice', __('This permit can no longer be confirmed.'));
});

test('not me from the account flags the pending permit for the fishery without cancelling it', function () {
    [$fishery, , $type] = shop068([], ['manual_reservation_confirmation_required' => true]);
    $user = angler068();
    $permit = link068(sold068($fishery, $type), $user);

    $this->actingAs($user)->post(PortalRoutes::accountUrl('permit', 'pl', $permit->id).'/not-me')->assertRedirect(PortalRoutes::accountUrl('permits', 'pl'));

    $fresh = $permit->fresh();
    expect($fresh->status)->toBe(PermitPurchaseStatus::Pending)
        ->and($fresh->needsContact())->toBeTrue()
        ->and($fresh->angler->status)->toBe(AnglerLinkStatus::Linked);
});

test('the account actions check the relation again under the lock', function () {
    [$fishery, , $type] = shop068([], ['manual_reservation_confirmation_required' => true]);
    $user = angler068();
    $permit = link068(sold068($fishery, $type), $user);
    $other = angler068(['email' => 'inny@example.com']);
    $linking = new PermitLinking;

    expect($linking->confirmFromAccount($permit, $other))->toBeFalse()
        ->and($linking->notMeFromAccount($permit, $other))->toBeFalse()
        ->and($linking->resignFromAccount($permit, $other)->problem)->toBe(PermitSaleProblem::NotLive)
        ->and($permit->fresh()->status)->toBe(PermitPurchaseStatus::Pending)
        ->and($permit->fresh()->needsContact())->toBeFalse();
});

test('resigning from the account before validity works like the mail link; after the start there is no button', function () {
    [$fishery, , $type] = shop068();
    $user = angler068();
    $permit = link068(sold068($fishery, $type), $user);
    $this->actingAs($user);

    $this->get(PortalRoutes::accountUrl('permit', 'pl', $permit->id))->assertOk()
        ->assertSee(PortalRoutes::accountUrl('permit-resign', 'pl', $permit->id))
        ->assertSee(__('You can cancel the permit until :date.', ['date' => '30.04.2026']));
    $this->get(PortalRoutes::accountUrl('permit-resign', 'pl', $permit->id))->assertOk()->assertSee(__('Resign from the permit?'));
    $this->post(PortalRoutes::accountUrl('permit-resign', 'pl', $permit->id), ['reason' => 'Zmiana planów'])
        ->assertRedirect(PortalRoutes::accountUrl('permit', 'pl', $permit->id));

    $fresh = $permit->fresh();
    expect($fresh->status)->toBe(PermitPurchaseStatus::Cancelled)
        ->and($fresh->cancel_reason)->toBe(CancellationReason::Angler)
        ->and($fresh->cancel_message)->toBe('Zmiana planów')
        ->and($fresh->needsContact())->toBeTrue();

    $started = link068(sold068($fishery, $type), $user);
    Date::setTestNow(CarbonImmutable::parse('2026-05-01 08:00', 'Europe/Warsaw'));

    $this->get(PortalRoutes::accountUrl('permit', 'pl', $started->id))->assertOk()
        ->assertDontSee(PortalRoutes::accountUrl('permit-resign', 'pl', $started->id))
        ->assertDontSee('data-account-permit-resign', false);
    $this->get(PortalRoutes::accountUrl('permit-resign', 'pl', $started->id))->assertRedirect(PortalRoutes::accountUrl('permit', 'pl', $started->id));
    $this->post(PortalRoutes::accountUrl('permit-resign', 'pl', $started->id))->assertRedirect();

    expect($started->fresh()->status)->toBe(PermitPurchaseStatus::Active);
});

test('with reservations on the permit the resignation is blocked from the account and from the mail link (R84)', function () {
    [$fishery, $position, $type] = shop068();
    $user = angler068();
    $permit = link068(sold068($fishery, $type, ['paymentStatus' => PaymentStatus::Paid]), $user);
    (new PermitLinking)->requestConfirmation($permit);
    $url = null;
    Mail::assertSent(PermitNoticeMail::class, function (PermitNoticeMail $mail) use (&$url): bool {
        $url = $mail->manageUrl;

        return true;
    });
    $reservation = ReservationFixtures::book($position, '2026-05-13', 2);
    expect($reservation->permit_purchase_id)->toBe($permit->id)
        ->and($permit->fresh()->anglerResignProblem())->toBe(PermitSaleProblem::HasReservations);

    $this->actingAs($user)->get(PortalRoutes::accountUrl('permit', 'pl', $permit->id))->assertOk()
        ->assertSee('data-resign-blocked', false)
        ->assertDontSee(PortalRoutes::accountUrl('permit-resign', 'pl', $permit->id));
    $this->actingAs($user)->post(PortalRoutes::accountUrl('permit-resign', 'pl', $permit->id))
        ->assertSessionHas('account_notice', AnglerPermitView::resignBlockedMessage(PermitSaleProblem::HasReservations));
    expect($permit->fresh()->status)->toBe(PermitPurchaseStatus::Active);

    auth()->logout();
    $this->get($url)->assertOk()->assertSee('data-resign-blocked', false)->assertDontSee(__('Resign from the permit'));
    $this->post($url, ['action' => 'resign'])->assertStatus(409);
    expect($permit->fresh()->status)->toBe(PermitPurchaseStatus::Active);

    // Po odwołaniu rezerwacji rezygnacja znów jest możliwa.
    (new ReservationBooking)->cancel($reservation, new CancellationRequest(reason: CancellationReason::Angler));
    $this->post($url, ['action' => 'resign'])->assertOk()->assertSee(__('Permit cancelled'));
    expect($permit->fresh()->status)->toBe(PermitPurchaseStatus::Cancelled);
});

test('a permit paid online cannot be resigned by the angler (R85)', function () {
    [$fishery, , $type] = shop068();
    $user = angler068();
    $permit = link068(sold068($fishery, $type, ['source' => ReservationSource::Online]), $user);

    $this->actingAs($user)->get(PortalRoutes::accountUrl('permit', 'pl', $permit->id))->assertOk()
        ->assertSee(__('The permit was paid online. To cancel it, contact the fishery.'))
        ->assertDontSee(PortalRoutes::accountUrl('permit-resign', 'pl', $permit->id));

    $outcome = (new PermitLinking)->resign($permit);

    expect($outcome->problem)->toBe(PermitSaleProblem::PaidOnline)
        ->and($permit->fresh()->status)->toBe(PermitPurchaseStatus::Active);
});

test('the operator still cancels a permit with reservations on it', function () {
    [$fishery, $position, $type] = shop068();
    $permit = sold068($fishery, $type);
    ReservationFixtures::book($position, '2026-05-13', 2);

    $outcome = (new PermitSale)->cancel($permit, CancellationReason::FisheryDecision);

    expect($outcome->succeeded)->toBeTrue($outcome->message() ?? '');
});

test('a fishery of the scope not linked with the account gets a card only with a record on the verified address (R17)', function () {
    [$fishery, , $type] = shop068();
    [$sister, $sisterPosition] = sister068($fishery);
    $type->fisheries()->attach($sister);
    $user = angler068();
    $permit = link068(sold068($fishery, $type), $user);

    // Bez rekordu w drugim łowisku — nie ma czego łączyć.
    $this->actingAs($user)->get(PortalRoutes::accountUrl('permit', 'pl', $permit->id))->assertOk()
        ->assertDontSee('data-account-permit-unlinked', false);

    $there = ReservationFixtures::book($sisterPosition, '2026-05-20', 1);
    expect($there->angler->user_id)->toBeNull();

    $this->actingAs($user)->get(PortalRoutes::accountUrl('permit', 'pl', $permit->id))->assertOk()
        ->assertSee('data-account-permit-unlinked="'.$sister->id.'"', false)
        ->assertSee(PortalRoutes::accountUrl('link', 'pl', $there->fishery_angler_id));

    // Konto z niezweryfikowanym adresem nie dostaje propozycji.
    $user->forceFill(['email_verified_at' => null])->save();
    $this->actingAs($user->fresh())->get(PortalRoutes::accountUrl('permit', 'pl', $permit->id))->assertOk()
        ->assertDontSee('data-account-permit-unlinked', false);
});

test('the account menu has my permits next to my reservations', function () {
    $user = angler068();

    $this->actingAs($user)->get(PortalRoutes::accountUrl('profile', 'pl'))
        ->assertOk()
        ->assertSee(__('My permits'));
});
