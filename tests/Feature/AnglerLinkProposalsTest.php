<?php

namespace Tests\Feature;

use App\Enums\AnglerLinkStatus;
use App\Enums\ConfirmationSource;
use App\Enums\ConsentContext;
use App\Enums\DocumentType;
use App\Enums\PermitPurchaseStatus;
use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Filament\Resources\FisheryResource\Pages\ManageAnglers;
use App\Mail\AnglerLinkRejectedMail;
use App\Mail\ReservationRequestMail;
use App\Models\ConsentEvent;
use App\Models\Document;
use App\Models\Fishery;
use App\Models\FisheryAngler;
use App\Models\LongTermPermit;
use App\Models\PermitPurchase;
use App\Models\Reservation;
use App\Models\User;
use App\Services\AnglerDetails;
use App\Services\AnglerLinking;
use App\Services\AnglerLinkProposals;
use App\Services\FisheryAnglerResolver;
use App\Services\Permits\PermitSale;
use App\Services\Permits\PermitSaleRequest;
use App\Services\PortalRoutes;
use App\Services\ReservationConfirmation;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use LogicException;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\ReservationFixtures;

/**
 * „Do połączenia" w koncie wędkarza — propozycje, „Przekaż dane do łowiska" i „To nie moje" (zadanie 067, TODO-7,
 * ADR-024 z aktualizacją 2026-12-08, ADR-028).
 */
beforeEach(function () {
    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:00', 'Europe/Warsaw'));
    Mail::fake();
});

afterEach(function () {
    Date::setTestNow();
});

/**
 * Łowisko z oczekującą rezerwacją wpisaną przez operatora na `jan@example.com` (bez konta) — bez maila z prośbą.
 *
 * @return array{0: Reservation, 1: Fishery}
 */
function proposal067(array $fishery = ['email' => 'biuro@lowisko.example']): array
{
    [$shop, $position] = ReservationFixtures::bookableFishery($fishery);
    $reservation = ReservationFixtures::book($position, '2026-05-13', 2, [
        'confirmBy' => CarbonImmutable::now()->addDays(2),
        'angler' => new AnglerDetails('Jan Operatorski', 'jan@example.com', '+48500100200', 'Notatka łowiska o kliencie'),
    ]);

    return [$reservation->fresh(), $shop];
}

function owner067(array $attributes = []): User
{
    return User::factory()->create($attributes + ['name' => 'Jan', 'surname' => 'Kowalski', 'email' => 'jan@example.com', 'phone' => '+48601222333']);
}

function permit067(Fishery $fishery): PermitPurchase
{
    $type = LongTermPermit::factory()->forFishery($fishery)->create([
        'name' => 'Roczne 2026',
        'is_active' => true,
        'valid_from' => '2026-05-01',
        'valid_to' => '2026-12-31',
        'price' => 450,
        'sales_limit' => null,
        'is_for_child' => false,
    ]);
    $outcome = (new PermitSale)->sell(new PermitSaleRequest(
        fishery: $fishery,
        permit: $type,
        angler: new AnglerDetails('Jan Operatorski', 'jan@example.com', '+48500100200'),
        source: ReservationSource::Operator,
    ));

    if (! $outcome->succeeded || $outcome->purchase === null) {
        throw new LogicException('Fixture permit sale failed: '.$outcome->message());
    }

    return $outcome->purchase->fresh();
}

function fisheryTerms067(Fishery $fishery): Document
{
    return Document::factory()->create([
        'fishery_id' => $fishery->id,
        'type' => DocumentType::Terms,
        'title' => 'Regulamin łowiska',
        'effective_from' => '2026-01-01',
        'required_at_registration' => true,
    ]);
}

test('the verified owner of the address sees the fishery name and the counts — and nothing from the record', function () {
    [$reservation, $fishery] = proposal067();
    permit067($fishery);
    $user = owner067();

    $response = $this->actingAs($user)->get(PortalRoutes::accountUrl('reservations', 'pl'));

    $response->assertOk()
        ->assertSee('data-account-proposal="'.$reservation->fishery_angler_id.'"', false)
        ->assertSee($fishery->name)
        ->assertSee('1 rezerwacja')
        ->assertSee('1 pozwolenie')
        // Przed połączeniem: ani danych od operatora, ani szczegółów rezerwacji (R11).
        ->assertDontSee('Jan Operatorski')
        ->assertDontSee('500100200')
        ->assertDontSee('Notatka łowiska')
        ->assertDontSee($reservation->position->name)
        ->assertDontSee('data-account-reservation="'.$reservation->id.'"', false);
});

test('an account with an unverified address sees no proposals and no proposal page', function () {
    [$reservation] = proposal067();
    $user = owner067(['email_verified_at' => null]);

    $this->actingAs($user)->get(PortalRoutes::accountUrl('reservations', 'pl'))
        ->assertOk()
        ->assertSee('data-account-unverified', false)
        ->assertDontSee('data-account-proposal', false);

    $this->get(PortalRoutes::accountUrl('link', 'pl', $reservation->fishery_angler_id))->assertRedirect(route('verification.notice'));
    $this->post(PortalRoutes::accountUrl('reject', 'pl', $reservation->fishery_angler_id))->assertRedirect(route('verification.notice'));

    expect((new AnglerLinkProposals)->forUser($user))->toBeEmpty();
});

test('a record linked with another account, an accent-variant address or a fishery the account already knows is never proposed', function () {
    [$taken] = proposal067();
    $taken->angler->forceFill(['user_id' => owner067(['email' => 'inny@example.com'])->id, 'status' => AnglerLinkStatus::Linked])->save();

    [, $position] = ReservationFixtures::bookableFishery();
    ReservationFixtures::book($position, '2026-05-20', 1, ['angler' => new AnglerDetails('José', 'josé@example.com', null)]);

    [$known, $knownFishery] = proposal067();
    $user = owner067();
    FisheryAngler::query()->create([
        'fishery_id' => $knownFishery->id,
        'user_id' => $user->id,
        'status' => AnglerLinkStatus::Linked,
        'given_name' => 'Jan',
        'given_email' => 'jan.drugi@example.com',
    ]);
    $jose = owner067(['email' => 'jose@example.com']);

    expect((new AnglerLinkProposals)->forUser($user))->toBeEmpty()
        ->and((new AnglerLinkProposals)->forUser($jose))->toBeEmpty();

    foreach ([$taken->fishery_angler_id, $known->fishery_angler_id] as $id) {
        $this->actingAs($user)->get(PortalRoutes::accountUrl('link', 'pl', $id))->assertNotFound();
        $this->actingAs($user)->post(PortalRoutes::accountUrl('link', 'pl', $id))->assertNotFound();
        $this->actingAs($user)->get(PortalRoutes::accountUrl('reject', 'pl', $id))->assertNotFound();
        $this->actingAs($user)->post(PortalRoutes::accountUrl('reject', 'pl', $id))->assertNotFound();
    }

    expect($taken->angler->fresh()->user_id)->not->toBe($user->id);
});

test('sharing details requires the fishery documents and gives the same result as linking from the mail', function () {
    [$reservation, $fishery] = proposal067();
    $terms = fisheryTerms067($fishery);
    $user = owner067();
    $proposal = $reservation->fishery_angler_id;

    $this->actingAs($user)->get(PortalRoutes::accountUrl('link', 'pl', $proposal))
        ->assertOk()
        ->assertSee('Regulamin łowiska')
        ->assertSee('+48601222333')
        ->assertDontSee('Notatka łowiska')
        ->assertDontSee('Jan Operatorski');
    expect($this->get(PortalRoutes::accountUrl('link', 'pl', $proposal))->headers->get('Cache-Control'))->toContain('no-store');

    $this->post(PortalRoutes::accountUrl('link', 'pl', $proposal))->assertSessionHasErrors('consents.'.$terms->id);
    expect($reservation->angler->fresh()->status)->toBe(AnglerLinkStatus::Unlinked);

    $this->post(PortalRoutes::accountUrl('link', 'pl', $proposal), ['consents' => [$terms->id => '1'], 'phone' => 'profile'])
        ->assertRedirect(PortalRoutes::accountUrl('reservations', 'pl'));

    $angler = $reservation->angler->fresh();
    $event = ConsentEvent::query()->sole();

    expect($angler->status)->toBe(AnglerLinkStatus::Linked)
        ->and($angler->user_id)->toBe($user->id)
        ->and($angler->linked_at)->not->toBeNull()
        ->and($event->context)->toBe(ConsentContext::AnglerLink)
        ->and($event->fishery_angler_id)->toBe($angler->id)
        ->and($reservation->fresh()->status)->toBe(ReservationStatus::Confirmed)
        ->and($reservation->fresh()->confirmation_source)->toBe(ConfirmationSource::Account)
        ->and(Activity::query()->where('subject_id', $angler->id)->where('event', 'linked_from_account')->exists())->toBeTrue();

    // Łowisko nie dostaje maila o połączeniu (decyzja autora 07.12.2026).
    Mail::assertNothingSent();

    $this->get(PortalRoutes::accountUrl('reservations', 'pl'))
        ->assertSee('data-account-reservation="'.$reservation->id.'"', false)
        ->assertDontSee('data-account-proposal', false);
});

test('a phone conflict hides the fishery number and the override applies only to this fishery', function () {
    [$reservation] = proposal067();
    $user = owner067();

    $this->actingAs($user)->get(PortalRoutes::accountUrl('link', 'pl', $reservation->fishery_angler_id))
        ->assertSee('name="phone" value="fishery"', false)
        ->assertDontSee('+48500100200');

    $this->post(PortalRoutes::accountUrl('link', 'pl', $reservation->fishery_angler_id), ['phone' => 'fishery']);

    expect($reservation->angler->fresh()->phone_override)->toBe('+48500100200')
        ->and($user->fresh()->phone)->toBe('+48601222333');
});

test('linking from the account never copies the number given to the fishery into a profile without a phone', function () {
    [$reservation] = proposal067();
    $user = owner067(['phone' => null]);

    // Numer wpisał operator, a konto dowiodło wyłącznie adresu e-mail (R167) — inaczej niż przy linku z maila,
    // gdzie profil bez telefonu przejmuje numer podany łowisku.
    $this->actingAs($user)->get(PortalRoutes::accountUrl('link', 'pl', $reservation->fishery_angler_id))
        ->assertOk()
        ->assertDontSee('+48500100200');

    $this->post(PortalRoutes::accountUrl('link', 'pl', $reservation->fishery_angler_id))
        ->assertRedirect(PortalRoutes::accountUrl('reservations', 'pl'));

    $angler = $reservation->angler->fresh();

    expect($angler->status)->toBe(AnglerLinkStatus::Linked)
        ->and($angler->user_id)->toBe($user->id)
        ->and($user->fresh()->phone)->toBeNull();
});

test('linking joins the person already known in the organization', function () {
    [$reservation, $fishery] = proposal067();
    $user = owner067();
    $other = Fishery::factory()->create(['company_id' => $fishery->company_id]);
    $known = FisheryAngler::query()->create([
        'fishery_id' => $other->id,
        'user_id' => $user->id,
        'status' => AnglerLinkStatus::Linked,
        'given_name' => 'Jan',
        'given_email' => 'jan@example.com',
    ]);

    expect((new AnglerLinking)->linkFromAccount($reservation->angler, $user, []))->not->toBeNull()
        ->and($reservation->angler->fresh()->organization_angler_id)->toBe($known->fresh()->organization_angler_id);
});

test('"not mine" marks the relation rejected, mails the fishery, sends records to contact and never comes back by itself', function () {
    [$reservation, $fishery] = proposal067();
    $permit = permit067($fishery);
    $reservation->forceFill(['manage_token_hash' => AnglerLinking::hash('token-rezerwacji')])->save();
    $reservation->angler->forceFill(['link_token_hash' => AnglerLinking::hash('token-prosby'), 'link_expires_at' => CarbonImmutable::now()->addDays(3), 'status' => AnglerLinkStatus::Pending])->save();
    $user = owner067();
    $proposal = $reservation->fishery_angler_id;

    $this->actingAs($user)->get(PortalRoutes::accountUrl('reject', 'pl', $proposal))->assertOk()->assertSee($fishery->name);
    $this->post(PortalRoutes::accountUrl('reject', 'pl', $proposal))->assertRedirect(PortalRoutes::accountUrl('reservations', 'pl'));

    $angler = $reservation->angler->fresh();

    expect($angler->status)->toBe(AnglerLinkStatus::Unlinked)
        ->and($angler->user_id)->toBeNull()
        ->and($angler->link_rejected_at)->not->toBeNull()
        ->and($angler->isLinkRejected())->toBeTrue()
        ->and($angler->accountLabel())->toBe(__('Rejected by the address owner'))
        ->and($angler->link_token_hash)->toBeNull()
        ->and($reservation->fresh()->manage_token_hash)->toBeNull()
        ->and($reservation->fresh()->needsContact())->toBeTrue()
        ->and($reservation->fresh()->status)->toBe(ReservationStatus::Pending)
        ->and($permit->fresh()->needsContact())->toBeTrue()
        ->and($permit->fresh()->status)->not->toBe(PermitPurchaseStatus::Cancelled)
        ->and(Activity::query()->where('subject_id', $angler->id)->where('event', 'link_rejected')->exists())->toBeTrue();

    Mail::assertSent(AnglerLinkRejectedMail::class, fn (AnglerLinkRejectedMail $mail): bool => $mail->hasTo('biuro@lowisko.example')
        && str_contains($mail->panelUrl, '/owner/'));

    $this->get(PortalRoutes::accountUrl('reservations', 'pl'))->assertDontSee('data-account-proposal', false);
    $this->post(PortalRoutes::accountUrl('reject', 'pl', $proposal))->assertNotFound();
    $this->post(PortalRoutes::accountUrl('link', 'pl', $proposal))->assertNotFound();
    expect((new AnglerLinking)->linkFromAccount($angler, $user, []))->toBeNull();
});

test('a fishery without a contact address learns about the rejection only in the panel', function () {
    [$reservation] = proposal067(['email' => null]);

    expect((new AnglerLinkProposals)->reject($reservation->angler, owner067()))->toBeTrue();
    Mail::assertNothingSent();
});

test('a new confirmation request or a corrected address brings the rejected proposal back', function () {
    [$reservation, $fishery] = proposal067();
    $user = owner067();
    (new AnglerLinkProposals)->reject($reservation->angler, $user);

    // Kolejna rezerwacja z prośbą o potwierdzenie (R76) — zwykły mail i propozycja wraca.
    $next = ReservationFixtures::book($reservation->position, '2026-06-10', 1, [
        'angler' => new AnglerDetails('Jan Operatorski', 'jan@example.com', '+48500100200'),
    ]);
    ReservationConfirmation::afterBooking($next);

    Mail::assertSent(ReservationRequestMail::class);
    expect($reservation->angler->fresh()->link_rejected_at)->toBeNull()
        ->and((new AnglerLinkProposals)->forUser($user)->pluck('id')->all())->toBe([$reservation->fishery_angler_id]);

    // Poprawka adresu przez operatora też zeruje odrzucenie — to już inny adres.
    (new AnglerLinkProposals)->reject($reservation->angler->fresh(), $user);
    $angler = $reservation->angler->fresh();
    FisheryAnglerResolver::applyContact($angler, new AnglerDetails('Jan Operatorski', 'jan.poprawiony@example.com', null), fn () => throw new LogicException('taken'));

    expect($angler->fresh()->link_rejected_at)->toBeNull()
        ->and($fishery->id)->toBe($angler->fishery_id);
});

test('the action re-checks the proposal under the row lock — a record linked meanwhile is not linked again', function () {
    [$reservation] = proposal067();
    $user = owner067();
    $angler = $reservation->angler;
    $angler->forceFill(['user_id' => owner067(['email' => 'inny@example.com'])->id, 'status' => AnglerLinkStatus::Linked])->save();

    expect((new AnglerLinking)->linkFromAccount($reservation->angler, $user, []))->toBeNull()
        ->and((new AnglerLinkProposals)->reject($reservation->angler, $user))->toBeFalse();

    Mail::assertNothingSent();
});

test('the panel shows the rejected state with a hint and filters it', function () {
    [$shop, $position, $owner] = ReservationFixtures::bookableFishery(['email' => 'biuro@lowisko.example']);
    $reservation = ReservationFixtures::book($position, '2026-05-13', 1, ['angler' => new AnglerDetails('Jan Operatorski', 'jan@example.com')]);
    (new AnglerLinkProposals)->reject($reservation->angler, owner067());
    Filament::setCurrentPanel('owner');
    $this->actingAs($owner);

    Livewire::test(ManageAnglers::class, ['record' => $shop->getKey()])
        ->assertSee(__('Rejected by the address owner'))
        ->filterTable('data_state', 'rejected')
        ->assertCanSeeTableRecords([$reservation->angler])
        ->filterTable('data_state', 'provided')
        ->assertCanNotSeeTableRecords([$reservation->angler]);
});

test('the proposal pages exist in English with a language counterpart', function () {
    [$reservation] = proposal067();
    $url = PortalRoutes::accountUrl('link', 'en', $reservation->fishery_angler_id);

    expect($url)->toContain('/en/my-account/fisheries/'.$reservation->fishery_angler_id.'/share-details');

    $this->actingAs(owner067())->get($url)
        ->assertOk()
        ->assertSee(PortalRoutes::accountUrl('link', 'pl', $reservation->fishery_angler_id), false);
});

test('the rejection mail renders in both variants', function () {
    [$reservation] = proposal067();
    $mail = new AnglerLinkRejectedMail($reservation->angler->load('fishery'), 'https://example.com/owner', 'pl');

    expect($mail->render())->toContain('Jan Operatorski')->toContain('jan@example.com')
        ->and($mail->renderText())->toContain('https://example.com/owner');
});
