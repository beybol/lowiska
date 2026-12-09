<?php

namespace Tests\Feature;

use App\Enums\AnglerLinkStatus;
use App\Enums\CancellationReason;
use App\Enums\ConfirmationSource;
use App\Enums\PaymentStatus;
use App\Enums\PermitPurchaseStatus;
use App\Enums\PermitSaleProblem;
use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Filament\Resources\FisheryResource;
use App\Filament\Resources\FisheryResource\Pages\EditFishery;
use App\Filament\Resources\FisheryResource\Pages\ManageAnglers;
use App\Filament\Resources\FisheryResource\Pages\ManageCalendar;
use App\Filament\Resources\FisheryResource\Pages\ManagePermitPurchases;
use App\Filament\Resources\FisheryResource\Pages\ManageToContact;
use App\Filament\Resources\LongTermPermitResource\Pages\ListLongTermPermits;
use App\Filament\Resources\PermitPurchaseResource\Pages\CreatePermitPurchase;
use App\Mail\PermitNoticeMail;
use App\Mail\PermitRequestMail;
use App\Models\Fishery;
use App\Models\FisheryAngler;
use App\Models\LongTermPermit;
use App\Models\PermitPurchase;
use App\Models\User;
use App\Services\AnglerDetails;
use App\Services\Permits\PermitGuardians;
use App\Services\Permits\PermitLinking;
use App\Services\Permits\PermitSale;
use App\Services\Permits\PermitSaleOutcome;
use App\Services\Permits\PermitSaleRequest;
use App\Services\Permits\PermitTransferWarning;
use App\Services\ReservationConfirmation;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\ReservationFixtures;

/**
 * Pozwolenia wędkarzy — wpis przez operatora, potwierdzenie mechanizmem rezerwacji, rezygnacja i „To nie ja",
 * „Do kontaktu" (zadanie 062, ADR-033).
 */
beforeEach(function () {
    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:00', 'Europe/Warsaw'));
    Filament::setCurrentPanel('owner');
    Mail::fake();
});

afterEach(function () {
    Date::setTestNow();
});

/**
 * Łowisko z rodzajem pozwolenia (sezon maj–grudzień 2026, 450 zł) obejmującym to łowisko.
 *
 * @param  array<string, mixed>  $permit
 * @param  array<string, mixed>  $fishery
 * @return array{0: Fishery, 1: LongTermPermit, 2: User}
 */
function permitShop(array $permit = [], array $fishery = []): array
{
    [$shop, , $owner] = ReservationFixtures::bookableFishery($fishery);
    $type = LongTermPermit::factory()->forFishery($shop)->create(array_merge([
        'name' => 'Roczne 2026',
        'is_active' => true,
        'valid_from' => '2026-05-01',
        'valid_to' => '2026-12-31',
        'price' => 450,
        'sales_limit' => null,
        'is_for_child' => false,
    ], $permit));

    return [$shop->fresh(), $type->fresh(), $owner];
}

/**
 * @param  array<string, mixed>  $overrides  nazwane argumenty `PermitSaleRequest`
 */
function permitSell(Fishery $fishery, LongTermPermit $permit, array $overrides = []): PermitSaleOutcome
{
    return (new PermitSale)->sell(new PermitSaleRequest(...array_merge([
        'fishery' => $fishery,
        'permit' => $permit,
        'angler' => new AnglerDetails('Jan Kowalski', 'jan@example.com', '+48500100200'),
        'source' => ReservationSource::Operator,
    ], $overrides)));
}

/**
 * @param  array<string, mixed>  $overrides
 */
function permitSold(Fishery $fishery, LongTermPermit $permit, array $overrides = []): PermitPurchase
{
    $outcome = permitSell($fishery, $permit, $overrides);
    expect($outcome->succeeded)->toBeTrue($outcome->message() ?? '');

    return $outcome->purchase->fresh();
}

test('a permit entered without required confirmation is active at once, numbered and frozen with its scope', function () {
    [$fishery, $permit] = permitShop();
    $second = Fishery::factory()->create(['company_id' => $fishery->company_id]);
    $permit->fisheries()->attach($second);

    $first = permitSold($fishery, $permit);
    $next = permitSold($fishery, $permit, ['angler' => new AnglerDetails('Anna Nowak', 'anna@example.com')]);

    expect($first->status)->toBe(PermitPurchaseStatus::Active)
        ->and($first->number)->toBe('2026/0001')
        ->and($next->number)->toBe('2026/0002')
        ->and($first->permit_name)->toBe('Roczne 2026')
        ->and($first->valid_from->toDateString())->toBe('2026-05-01')
        ->and($first->valid_to->toDateString())->toBe('2026-12-31')
        ->and($first->price_cents)->toBe(45000)
        ->and($first->angler->fishery_id)->toBe($fishery->id)
        ->and($first->coveredFisheries()->pluck('fisheries.id')->sort()->values()->all())->toBe(collect([$fishery->id, $second->id])->sort()->values()->all());

    // Zmiana rodzaju po wpisie nie zmienia zamrożonych pól ani zakresu.
    $permit->update(['name' => 'Inne', 'price' => 999, 'valid_from' => '2026-06-01', 'valid_to' => '2026-06-30']);
    $permit->fisheries()->detach($second);
    $frozen = $first->fresh();

    expect($frozen->permit_name)->toBe('Roczne 2026')
        ->and($frozen->price_cents)->toBe(45000)
        ->and($frozen->valid_to->toDateString())->toBe('2026-12-31')
        ->and($frozen->coveredFisheries()->count())->toBe(2);
});

test('the write locks the permit type row and then the organization row, so parallel entries are serialized', function () {
    [$fishery, $permit] = permitShop(['sales_limit' => 5]);
    $locks = [];
    DB::listen(function ($query) use (&$locks): void {
        if (str_contains(strtolower($query->sql), 'for update')) {
            $locks[] = $query->sql;
        }
    });

    permitSold($fishery, $permit);

    $typeLock = collect($locks)->search(fn (string $sql): bool => str_contains($sql, 'from `long_term_permits`'));
    $organizationLock = collect($locks)->search(fn (string $sql): bool => str_contains($sql, 'from `organizations`'));

    expect($typeLock)->not->toBeFalse()
        ->and($organizationLock)->not->toBeFalse()
        ->and($typeLock)->toBeLessThan($organizationLock);
});

test('a manual number from a paper permit is kept and must be unique in the organization', function () {
    [$fishery, $permit] = permitShop();

    $paper = permitSold($fishery, $permit, ['number' => '2026/0001']);
    $taken = permitSell($fishery, $permit, ['angler' => new AnglerDetails('Anna', 'anna@example.com'), 'number' => ' 2026/0001 ']);
    $auto = permitSold($fishery, $permit, ['angler' => new AnglerDetails('Ewa', 'ewa@example.com')]);

    expect($paper->number)->toBe('2026/0001')
        ->and($paper->number_sequence)->toBeNull()
        ->and($taken->problem)->toBe(PermitSaleProblem::NumberTaken)
        // Automat omija numer ręczny, który wygląda jak automatyczny.
        ->and($auto->number)->toBe('2026/0002');
});

test('the sales limit counts pending and active permits, and a cancelled one frees its place', function () {
    [$fishery, $permit] = permitShop(['sales_limit' => 2], ['manual_reservation_confirmation_required' => true]);

    $pending = permitSold($fishery, $permit);
    permitSold($fishery, $permit, ['angler' => new AnglerDetails('Anna', 'anna@example.com')]);
    $refused = permitSell($fishery, $permit, ['angler' => new AnglerDetails('Ewa', 'ewa@example.com')]);

    expect($pending->status)->toBe(PermitPurchaseStatus::Pending)
        ->and($refused->problem)->toBe(PermitSaleProblem::SalesLimitReached)
        ->and($permit->fresh()->soldLabel())->toBe('2 / 2');

    (new PermitSale)->cancel($pending, CancellationReason::FisheryDecision);

    expect(permitSell($fishery, $permit, ['angler' => new AnglerDetails('Ewa', 'ewa@example.com')])->succeeded)->toBeTrue();
});

test('one permit of a type per person: an adult once, a guardian for several children but each child once', function () {
    [$fishery, $adult] = permitShop();
    [, $child] = [null, LongTermPermit::factory()->forFishery($fishery)->create([
        'name' => 'Dziecięce 2026', 'is_active' => true, 'valid_from' => '2026-05-01', 'valid_to' => '2026-12-31',
        'price' => 50, 'sales_limit' => null, 'is_for_child' => true,
    ])];

    // Bez własnego pozwolenia opiekun nie kupi pozwolenia dziecku.
    expect(permitSell($fishery, $child, ['childName' => 'Ola Kowalska'])->problem)->toBe(PermitSaleProblem::GuardianWithoutPermit);

    $own = permitSold($fishery, $adult);
    $angler = $own->angler;

    expect(permitSell($fishery, $adult, ['angler' => $angler])->problem)->toBe(PermitSaleProblem::AlreadyHolds)
        ->and(permitSell($fishery, $child, ['angler' => $angler])->problem)->toBe(PermitSaleProblem::ChildNameRequired);

    $ola = permitSold($fishery, $child, ['angler' => $angler, 'childName' => 'Ola  Kowalska']);
    permitSold($fishery, $child, ['angler' => $angler, 'childName' => 'Piotr Kowalski']);

    expect($ola->holderName())->toBe('Ola  Kowalska')
        ->and($ola->is_for_child)->toBeTrue()
        ->and(permitSell($fishery, $child, ['angler' => $angler, 'childName' => 'ola kowalska'])->problem)->toBe(PermitSaleProblem::AlreadyHolds);
});

test('a permit type that is inactive, ended, from another organization or not covering the fishery is refused', function () {
    [$fishery, $permit] = permitShop();
    [$otherFishery, $foreignPermit] = permitShop();
    $sameOrgElsewhere = Fishery::factory()->create(['company_id' => $fishery->company_id]);

    expect(permitSell($fishery, $foreignPermit)->problem)->toBe(PermitSaleProblem::PermitInactive)
        ->and(permitSell($sameOrgElsewhere->fresh(), $permit)->problem)->toBe(PermitSaleProblem::NotCovering);

    $permit->update(['is_active' => false]);
    expect(permitSell($fishery, $permit)->problem)->toBe(PermitSaleProblem::PermitInactive);

    $permit->update(['is_active' => true]);
    Date::setTestNow(CarbonImmutable::parse('2026-12-31 23:30', 'Europe/Warsaw'));
    expect(permitSell($fishery, $permit)->succeeded)->toBeTrue();

    Date::setTestNow(CarbonImmutable::parse('2027-01-01 00:30', 'Europe/Warsaw'));
    expect(permitSell($fishery, $permit, ['angler' => new AnglerDetails('Anna', 'anna@example.com')])->problem)->toBe(PermitSaleProblem::SeasonOver)
        ->and($otherFishery)->not->toBeNull();
});

test('an agreed price needs a reason and replaces the type price', function () {
    [$fishery, $permit] = permitShop();

    expect(permitSell($fishery, $permit, ['agreedPriceCents' => 30000])->problem)->toBe(PermitSaleProblem::AgreedPriceReasonRequired);

    $purchase = permitSold($fishery, $permit, ['agreedPriceCents' => 30000, 'agreedPriceReason' => 'Członek klubu']);

    expect($purchase->totalCents())->toBe(30000)
        ->and($purchase->price_cents)->toBe(45000)
        ->and($purchase->agreed_price_reason)->toBe('Członek klubu');
});

test('cancel only before the validity starts; a paid permit is cancelled for a refund, an unpaid one without (087)', function () {
    [$fishery, $permit] = permitShop();
    $sale = new PermitSale;
    $cancelled = permitSold($fishery, $permit);
    $refunded = permitSold($fishery, $permit, ['angler' => new AnglerDetails('Anna', 'anna@example.com'), 'paymentStatus' => PaymentStatus::OnSite]);
    $late = permitSold($fishery, $permit, ['angler' => new AnglerDetails('Ewa', 'ewa@example.com')]);

    expect($sale->cancel($cancelled, CancellationReason::FisheryDecision)->succeeded)->toBeTrue()
        ->and($cancelled->fresh()->status)->toBe(PermitPurchaseStatus::Cancelled)
        ->and($cancelled->fresh()->payment_status)->toBe(PaymentStatus::Unpaid)
        ->and($cancelled->fresh()->needsContact())->toBeFalse()
        // „Płatne na miejscu" jak „opłacone" (R84): anulacja daje „do zwrotu" i sprawę na „Do kontaktu".
        ->and($sale->cancel($refunded, CancellationReason::FisheryDecision)->succeeded)->toBeTrue()
        ->and($refunded->fresh()->status)->toBe(PermitPurchaseStatus::Cancelled)
        ->and($refunded->fresh()->payment_status)->toBe(PaymentStatus::Refund)
        ->and($refunded->fresh()->needsContact())->toBeTrue();

    // Dzień rozpoczęcia ważności (strefa łowiska) już się nie kwalifikuje.
    Date::setTestNow(CarbonImmutable::parse('2026-05-01 00:10', 'Europe/Warsaw'));

    expect($sale->cancel($late, CancellationReason::FisheryDecision)->problem)->toBe(PermitSaleProblem::ValidityStarted)
        ->and($late->fresh()->status)->toBe(PermitPurchaseStatus::Active)
        ->and($sale->cancel($cancelled, CancellationReason::FisheryDecision)->problem)->toBe(PermitSaleProblem::NotLive);
});

test('with confirmation required one click on the shared confirm page confirms pending reservations and permits', function () {
    [$fishery, $permit] = permitShop([], ['manual_reservation_confirmation_required' => true]);
    $position = $fishery->positions()->first();
    $reservation = ReservationFixtures::book($position, '2026-05-13', 1, ['confirmBy' => CarbonImmutable::now()->addDays(2)]);
    ReservationConfirmation::afterBooking($reservation);

    $purchase = permitSold($fishery, $permit, ['angler' => $reservation->angler]);
    expect((new PermitLinking)->requestConfirmation($purchase))->toBeTrue();

    $mail = null;
    Mail::assertSent(PermitRequestMail::class, function (PermitRequestMail $sent) use (&$mail): bool {
        $mail = $sent;

        return true;
    });

    expect($mail->hasTo('jan@example.com'))->toBeTrue()
        ->and($mail->manageUrl)->toContain('/pl/pozwolenie/rezygnacja/')
        ->and($purchase->fresh()->getRawOriginal('manage_token_hash'))->toBe(hash('sha256', basename($mail->manageUrl)))
        ->and($mail->render())->toContain(__('Confirm permit'))->toContain('2026/0001');

    $this->get($mail->confirmUrl)->assertOk()->assertSee('Roczne 2026')->assertSee(__('Confirm reservation'));
    $this->post($mail->confirmUrl.'', ['action' => 'confirm'])->assertOk();

    expect($purchase->fresh()->status)->toBe(PermitPurchaseStatus::Active)
        ->and($purchase->fresh()->confirmation_source)->toBe(ConfirmationSource::Link)
        ->and($reservation->fresh()->status)->toBe(ReservationStatus::Confirmed)
        ->and(Activity::query()->where('event', 'permits_confirmed')->exists())->toBeTrue();
});

test('an active permit gets a notice with only the cancel / not me link; a phone-only angler gets nothing', function () {
    [$fishery, $permit] = permitShop();
    $purchase = permitSold($fishery, $permit);

    expect((new PermitLinking)->requestConfirmation($purchase))->toBeTrue();

    Mail::assertSent(PermitNoticeMail::class, fn (PermitNoticeMail $mail): bool => $mail->hasTo('jan@example.com')
        && str_contains($mail->render(), __('Cancel / this is not me'))
        && ! str_contains($mail->render(), __('Confirm permit')));
    Mail::assertNotSent(PermitRequestMail::class);

    $phoneOnly = permitSold($fishery, $permit, ['angler' => new AnglerDetails('Tel', null, '+48600')]);

    expect((new PermitLinking)->requestConfirmation($phoneOnly))->toBeFalse()
        ->and($phoneOnly->fresh()->getRawOriginal('manage_token_hash'))->toBeNull();
});

test('the angler resigns before validity — the permit is cancelled and lands on the to-contact list', function () {
    [$fishery, $permit] = permitShop();
    $purchase = permitSold($fishery, $permit);
    (new PermitLinking)->requestConfirmation($purchase);
    $url = null;
    Mail::assertSent(PermitNoticeMail::class, function (PermitNoticeMail $mail) use (&$url): bool {
        $url = $mail->manageUrl;

        return true;
    });

    $this->get($url)->assertOk()->assertSee(__('Cancel the permit'))->assertSee('2026/0001');
    $this->post($url, ['action' => 'resign', 'reason' => 'Zmiana planów'])->assertOk()->assertSee(__('Permit cancelled'));

    $fresh = $purchase->fresh();

    expect($fresh->status)->toBe(PermitPurchaseStatus::Cancelled)
        ->and($fresh->cancel_reason)->toBe(CancellationReason::Angler)
        ->and($fresh->cancel_message)->toBe('Zmiana planów')
        ->and($fresh->needsContact())->toBeTrue()
        ->and($fresh->getRawOriginal('manage_token_hash'))->toBeNull();

    $this->get($url)->assertNotFound();
});

test('after validity starts the page offers only "not me", which withdraws the request and flags the permit', function () {
    [$fishery, $permit] = permitShop([], ['manual_reservation_confirmation_required' => true]);
    $purchase = permitSold($fishery, $permit);
    (new PermitLinking)->requestConfirmation($purchase);
    $mail = null;
    Mail::assertSent(PermitRequestMail::class, function (PermitRequestMail $sent) use (&$mail): bool {
        $mail = $sent;

        return true;
    });

    Date::setTestNow(CarbonImmutable::parse('2026-05-02 10:00', 'Europe/Warsaw'));

    $this->get($mail->manageUrl)->assertOk()->assertDontSee(__('Cancel the permit'))->assertSee(__('This is not me'));
    $this->post($mail->manageUrl, ['action' => 'resign'])->assertStatus(409);
    expect($purchase->fresh()->status)->toBe(PermitPurchaseStatus::Pending);

    $this->post($mail->manageUrl, ['action' => 'not_me'])->assertOk();

    $fresh = $purchase->fresh();
    $angler = $fresh->angler;

    expect($fresh->needsContact())->toBeTrue()
        ->and($fresh->status)->toBe(PermitPurchaseStatus::Pending)
        ->and($angler->link_token_hash)->toBeNull()
        ->and($angler->status)->toBe(AnglerLinkStatus::Unlinked);

    // Link „Potwierdź" przestał działać razem z prośbą.
    $this->get($mail->confirmUrl)->assertNotFound();
});

test('the operator adds a permit for a new angler from the full-page form and sees it in the list', function () {
    [$fishery, $permit, $owner] = permitShop();
    $this->actingAs($owner);

    Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test(CreatePermitPurchase::class)
        ->fillForm([
            'angler_name' => 'Marek Nowy',
            'angler_email' => 'marek@example.com',
            'long_term_permit_id' => $permit->id,
            'agreed' => true,
            'agreed_total' => '400.00',
            'agreed_reason' => 'Rabat klubowy',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $purchase = PermitPurchase::query()->sole();

    expect($purchase->angler->given_name)->toBe('Marek Nowy')
        ->and($purchase->agreed_price_cents)->toBe(40000)
        ->and($purchase->created_by)->toBe($owner->id)
        ->and($purchase->source)->toBe(ReservationSource::Operator);
    Mail::assertSent(PermitNoticeMail::class);

    Livewire::test(ManagePermitPurchases::class, ['record' => $fishery->getKey()])
        ->assertCanSeeTableRecords([$purchase])
        ->filterTable('status', PermitPurchaseStatus::Cancelled->value)
        ->assertCanNotSeeTableRecords([$purchase]);
});

test('a refusal keeps the form open with the reason and saves nothing', function () {
    [$fishery, $permit, $owner] = permitShop(['sales_limit' => 1]);
    permitSold($fishery, $permit);
    $this->actingAs($owner);

    Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test(CreatePermitPurchase::class)
        ->fillForm(['angler_name' => 'Marek', 'long_term_permit_id' => $permit->id])
        ->call('create')
        ->assertNotified(__('The permit was not saved'));

    expect(PermitPurchase::query()->count())->toBe(1);
});

test('the operator never sees nor changes permits of another organization', function () {
    [$fishery, $permit, $owner] = permitShop();
    [$foreignFishery, $foreignPermit] = permitShop();
    $mine = permitSold($fishery, $permit);
    $foreign = permitSold($foreignFishery, $foreignPermit, ['angler' => new AnglerDetails('Obcy', 'obcy@example.com')]);
    $this->actingAs($owner);

    expect(Gate::allows('view', $foreign))->toBeFalse()
        ->and(Gate::allows('update', $foreign))->toBeFalse()
        ->and(Gate::allows('update', $mine))->toBeTrue();

    Livewire::test(ManagePermitPurchases::class, ['record' => $fishery->getKey()])
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$foreign]);

    // Obce łowisko w adresie formularza i obcy rodzaj w danych — odmowa, nic się nie zapisuje.
    Livewire::withQueryParams(['fishery' => $foreignFishery->id])->test(CreatePermitPurchase::class)->assertStatus(404);

    Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test(CreatePermitPurchase::class)
        ->fillForm(['angler_name' => 'X', 'long_term_permit_id' => $foreignPermit->id])
        ->call('create')
        ->assertHasFormErrors(['long_term_permit_id']);

    expect(PermitPurchase::query()->count())->toBe(2);

    $this->get(FisheryResource::getUrl('angler-permits', ['record' => $foreignFishery], panel: 'owner'))->assertNotFound();
    $this->get(FisheryResource::getUrl('to-contact', ['record' => $foreignFishery], panel: 'owner'))->assertNotFound();
});

test('row actions confirm and cancel through the service; one cancel action for paid and unpaid (087)', function () {
    [$fishery, $permit, $owner] = permitShop([], ['manual_reservation_confirmation_required' => true]);
    $pending = permitSold($fishery, $permit);
    $other = permitSold($fishery, $permit, ['angler' => new AnglerDetails('Anna', 'anna@example.com'), 'paymentStatus' => PaymentStatus::Paid]);
    $this->actingAs($owner);

    Livewire::test(ManagePermitPurchases::class, ['record' => $fishery->getKey()])
        ->callAction(TestAction::make('confirmPermit')->table($pending))
        ->callAction(TestAction::make('cancelPermit')->table($other), data: ['message' => 'Oddano gotówkę']);

    expect($pending->fresh()->status)->toBe(PermitPurchaseStatus::Active)
        ->and($pending->fresh()->confirmation_source)->toBe(ConfirmationSource::Operator)
        ->and($other->fresh()->status)->toBe(PermitPurchaseStatus::Cancelled)
        ->and($other->fresh()->payment_status)->toBe(PaymentStatus::Refund)
        ->and($other->fresh()->cancelled_by)->toBe($owner->id);

    Date::setTestNow(CarbonImmutable::parse('2026-06-01 10:00', 'Europe/Warsaw'));

    Livewire::test(ManagePermitPurchases::class, ['record' => $fishery->getKey()])
        ->assertActionHidden(TestAction::make('cancelPermit')->table($pending->fresh()));
});

test('the to-contact list joins reservations and permits of this fishery only and marks them handled', function () {
    [$fishery, $permit, $owner] = permitShop();
    [$foreignFishery, $foreignPermit] = permitShop();
    $position = $fishery->positions()->first();
    $reservation = ReservationFixtures::book($position, '2026-05-13', 1, ['angler' => new AnglerDetails('Pan Telefon', null, '+48600')]);
    $reservation->update(['needs_contact_at' => now()]);
    $purchase = permitSold($fishery, $permit);
    (new PermitSale)->markNeedsContact($purchase);
    $foreign = permitSold($foreignFishery, $foreignPermit, ['angler' => new AnglerDetails('Obcy', 'obcy@example.com')]);
    (new PermitSale)->markNeedsContact($foreign);
    $this->actingAs($owner);

    expect(ManageToContact::badgeFor($fishery))->toBe('2');

    Livewire::test(ManageToContact::class, ['record' => $fishery->getKey()])
        ->assertSee('Pan Telefon')
        ->assertSee('2026/0001')
        ->assertDontSee('Obcy')
        ->callAction(TestAction::make('markHandled')->table('permit-'.$purchase->getKey()))
        ->callAction(TestAction::make('markHandled')->table('reservation-'.$reservation->getKey()));

    expect($purchase->fresh()->needsContact())->toBeFalse()
        ->and($reservation->fresh()->needsContact())->toBeFalse()
        ->and(ManageToContact::badgeFor($fishery))->toBeNull()
        ->and($foreign->fresh()->needsContact())->toBeTrue();
});

test('the to-contact list shows each type only to someone who may list it', function () {
    [$fishery, $permit, $owner] = permitShop();
    $position = $fishery->positions()->first();
    $reservation = ReservationFixtures::book($position, '2026-05-13', 1, ['angler' => new AnglerDetails('Pan Telefon', null, '+48600')]);
    $reservation->update(['needs_contact_at' => now()]);
    $purchase = permitSold($fishery, $permit, ['angler' => new AnglerDetails('Pani Pozwolenie', 'pani@example.com')]);
    (new PermitSale)->markNeedsContact($purchase);
    // Węższa rola (dziś jej nie ma): łowisko i rezerwacje, bez listy pozwoleń — danych wędkarzy z pozwoleń nie widzi.
    Gate::before(fn ($user, string $ability, array $arguments) => $ability === 'viewAny' && ($arguments[0] ?? null) === PermitPurchase::class ? false : null);
    $this->actingAs($owner);

    Livewire::test(ManageToContact::class, ['record' => $fishery->getKey()])
        ->assertSee('Pan Telefon')
        ->assertDontSee('Pani Pozwolenie')
        ->assertDontSee('pani@example.com');
});

test('a foreign row key on the to-contact page changes nothing', function () {
    [$fishery, , $owner] = permitShop();
    [$foreignFishery, $foreignPermit] = permitShop();
    $foreign = permitSold($foreignFishery, $foreignPermit);
    (new PermitSale)->markNeedsContact($foreign);
    $this->actingAs($owner);

    try {
        Livewire::test(ManageToContact::class, ['record' => $fishery->getKey()])
            ->callAction(TestAction::make('markHandled')->table('permit-'.$foreign->getKey()));
    } catch (\Throwable) {
        // Odmowa (brak wiersza albo 404) — oba wyniki są poprawne, liczy się stan poniżej.
    }

    expect($foreign->fresh()->needsContact())->toBeTrue();
});

test('the sub-navigation shows angler permits after reservations and to-contact after angler permits', function () {
    [$fishery, , $owner] = permitShop();
    $this->actingAs($owner);
    $page = Livewire::test(ManageCalendar::class, ['record' => $fishery->getKey()])->instance();
    $labels = collect(FisheryResource::getRecordSubNavigation($page))->map(fn ($item) => $item->getLabel())->values()->all();

    // Pełny układ grup sprawdza `FisherySubNavigationTest` (zadanie 079).
    expect(array_search(__('Angler permits'), $labels, true))->toBe(array_search(__('Reservations'), $labels, true) + 1)
        ->and(array_search(__('To contact'), $labels, true))->toBe(array_search(__('Angler permits'), $labels, true) + 1);
});

test('the angler card lists the permits and the permit types show sold / limit', function () {
    [$fishery, $permit, $owner] = permitShop(['sales_limit' => 10]);
    $purchase = permitSold($fishery, $permit);
    $this->actingAs($owner);

    // Modal akcji nie wchodzi do `html()` komponentu w teście — schemat zamontowanej akcji renderujemy wprost.
    $page = Livewire::test(ManageAnglers::class, ['record' => $fishery->getKey()]);
    $page->mountTableAction('preview', $purchase->angler);
    $component = $page->instance();
    $html = (new \ReflectionMethod($component, 'getMountedActionSchema'))->invoke($component)->toHtml();

    expect($html)->toContain('2026/0001')->toContain('Roczne 2026');

    Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test(ListLongTermPermits::class)
        ->assertSee('1 / 10');
});

test('the to-contact filter on the anglers page includes anglers with a permit to contact', function () {
    [$fishery, $permit, $owner] = permitShop();
    $purchase = permitSold($fishery, $permit);
    (new PermitSale)->markNeedsContact($purchase);
    $quiet = FisheryAngler::query()->create(['fishery_id' => $fishery->id, 'given_name' => 'Cichy']);
    $this->actingAs($owner);

    Livewire::test(ManageAnglers::class, ['record' => $fishery->getKey()])
        ->filterTable('to_contact', true)
        ->assertCanSeeTableRecords([$purchase->angler])
        ->assertCanNotSeeTableRecords([$quiet]);
});

test('moving a fishery to another owner warns about its live permits but is not blocked', function () {
    [$shop, $type] = permitShop();
    permitSold($shop, $type);
    $cancelled = permitSold($shop, $type, ['angler' => new AnglerDetails('Anna Nowak', 'anna@example.com')]);
    (new PermitSale)->cancel($cancelled, CancellationReason::FisheryDecision);
    [$other] = ReservationFixtures::bookableFishery();
    $admin = test()->createSuperAdmin();
    test()->actingAs($admin);
    Filament::setCurrentPanel('admin');

    expect(PermitTransferWarning::livePermits([$shop->id]))->toBe(1)
        ->and(PermitTransferWarning::message([(int) $other->id]))->toBeNull();

    Livewire::test(EditFishery::class, ['record' => $shop->getRouteKey()])
        ->assertDontSee(__('Moving to another owner'))
        ->fillForm(['company_id' => $other->company_id])
        ->assertSee(PermitTransferWarning::message([$shop->id]))
        ->call('save')
        ->assertHasNoFormErrors();

    expect($shop->fresh()->organization_id)->toBe($other->organization_id);
});

test('cancelling the guardian permit cancels the dependent permits for children, unless another own permit keeps them', function () {
    [$fishery, $adult] = permitShop();
    $child = LongTermPermit::factory()->forFishery($fishery)->create([
        'name' => 'Dziecięce 2026', 'is_active' => true, 'valid_from' => '2026-05-01', 'valid_to' => '2026-12-31',
        'price' => 50, 'sales_limit' => null, 'is_for_child' => true,
    ]);
    $own = permitSold($fishery, $adult);
    $ola = permitSold($fishery, $child, ['angler' => $own->angler, 'childName' => 'Ola Kowalska']);
    $this->actingAs(test()->createSuperAdmin());

    expect(PermitGuardians::notice($own))->toContain('Ola Kowalska')
        ->and(PermitGuardians::dependentChildren($ola))->toBeEmpty();

    // Komunikat dla wędkarza w języku portalu, nie w języku sesji operatora.
    app()->setLocale('en');
    $outcome = (new PermitSale)->cancel($own, CancellationReason::FisheryDecision);
    app()->setLocale('pl');

    expect($outcome->succeeded)->toBeTrue()
        ->and($ola->fresh()->status)->toBe(PermitPurchaseStatus::Cancelled)
        ->and($ola->fresh()->cancel_message)->toBe('Anulowane razem z pozwoleniem opiekuna '.$own->number.'.');

    // Drugie własne pozwolenie opiekuna (inny rodzaj, ten sam sezon) uzasadnia pozwolenie dziecka — kaskady nie ma.
    $second = LongTermPermit::factory()->forFishery($fishery)->create([
        'name' => 'Weekendowe 2026', 'is_active' => true, 'valid_from' => '2026-05-01', 'valid_to' => '2026-12-31',
        'price' => 200, 'sales_limit' => null, 'is_for_child' => false,
    ]);
    $again = permitSold($fishery, $adult, ['angler' => $own->angler]);
    permitSold($fishery, $second, ['angler' => $own->angler]);
    $piotr = permitSold($fishery, $child, ['angler' => $own->angler, 'childName' => 'Piotr Kowalski']);

    expect(PermitGuardians::notice($again))->toBeNull();

    (new PermitSale)->cancel($again, CancellationReason::FisheryDecision);

    expect($piotr->fresh()->status)->toBe(PermitPurchaseStatus::Active);
});

test('the resign page warns the guardian that the permits of their children are cancelled too', function () {
    [$fishery, $adult] = permitShop();
    $child = LongTermPermit::factory()->forFishery($fishery)->create([
        'name' => 'Dziecięce 2026', 'is_active' => true, 'valid_from' => '2026-05-01', 'valid_to' => '2026-12-31',
        'price' => 50, 'sales_limit' => null, 'is_for_child' => true,
    ]);
    $own = permitSold($fishery, $adult);
    (new PermitLinking)->requestConfirmation($own);
    $url = null;
    Mail::assertSent(PermitNoticeMail::class, function (PermitNoticeMail $mail) use (&$url): bool {
        $url = $mail->manageUrl;

        return true;
    });

    $this->get($url)->assertOk()->assertDontSee('data-children-notice', false);

    $ola = permitSold($fishery, $child, ['angler' => $own->angler, 'childName' => 'Ola Kowalska']);

    $this->get($url)->assertOk()->assertSee('data-children-notice', false)->assertSee('Ola Kowalska');
    $this->post($url, ['action' => 'resign', 'reason' => 'Zmiana planów'])->assertOk();

    expect($ola->fresh()->status)->toBe(PermitPurchaseStatus::Cancelled)
        ->and($ola->fresh()->cancel_reason)->toBe(CancellationReason::Angler);
});

test('a permit that is no longer live can be neither confirmed nor cancelled again', function () {
    [$fishery, $permit] = permitShop([], ['manual_reservation_confirmation_required' => true]);
    $purchase = permitSold($fishery, $permit);
    expect((new PermitSale)->cancel($purchase, CancellationReason::FisheryDecision)->succeeded)->toBeTrue();

    expect((new PermitSale)->confirm($purchase, ConfirmationSource::Link)->problem)->toBe(PermitSaleProblem::NotLive)
        ->and((new PermitSale)->cancel($purchase, CancellationReason::FisheryDecision)->problem)->toBe(PermitSaleProblem::NotLive)
        ->and($purchase->fresh()->status)->toBe(PermitPurchaseStatus::Cancelled);
});

test('the manage link of a permit cancelled by the fishery says the link has expired', function () {
    [$fishery, $permit] = permitShop();
    $purchase = permitSold($fishery, $permit);
    (new PermitLinking)->requestConfirmation($purchase);
    $url = null;
    Mail::assertSent(PermitNoticeMail::class, function (PermitNoticeMail $mail) use (&$url): bool {
        $url = $mail->manageUrl;

        return true;
    });

    (new PermitSale)->cancel($purchase, CancellationReason::FisheryDecision);

    $this->get($url)->assertStatus(410)->assertSee(__('This link has expired'));
    $this->post($url, ['action' => 'resign'])->assertStatus(410);
    expect($purchase->fresh()->cancel_reason)->toBe(CancellationReason::FisheryDecision);
});

test('every permit sale problem has a message translated into Polish', function (PermitSaleProblem $problem) {
    app()->setLocale('en');
    $english = $problem->label();
    app()->setLocale('pl');

    expect($english)->not->toBe('')
        ->and($problem->label())->not->toBe($english);
})->with(PermitSaleProblem::cases());
