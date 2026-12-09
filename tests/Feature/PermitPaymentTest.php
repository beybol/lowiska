<?php

namespace Tests\Feature;

use App\Enums\AnglerLinkStatus;
use App\Enums\CancellationReason;
use App\Enums\ConfirmationSource;
use App\Enums\HolderPriceMode;
use App\Enums\PaymentStatus;
use App\Enums\PermitPurchaseStatus;
use App\Enums\PermitSaleProblem;
use App\Enums\ReservationSource;
use App\Enums\SaleUnavailabilityReason;
use App\Enums\ServiceUnavailabilityReason;
use App\Filament\Resources\FisheryResource\Pages\ManageAnglers;
use App\Filament\Resources\FisheryResource\Pages\ManagePermitPurchases;
use App\Filament\Resources\PermitPurchaseResource\Pages\CreatePermitPurchase;
use App\Models\Fishery;
use App\Models\LongTermPermit;
use App\Models\PermitPurchase;
use App\Models\Position;
use App\Models\User;
use App\Services\AdditionalServiceSync;
use App\Services\AnglerDetails;
use App\Services\Booking\ReservationBooking;
use App\Services\Orders\StayConfigurator;
use App\Services\Orders\StayPurchaseState;
use App\Services\Permits\PermitEntitlements;
use App\Services\Permits\PermitOffer;
use App\Services\Permits\PermitOfferCard;
use App\Services\Permits\PermitSale;
use App\Services\Permits\PermitSaleRequest;
use App\Services\PortalRoutes;
use App\Services\PositionPermitRequirement;
use App\Services\PositionServices;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\Support\OrderFixtures;
use Tests\Support\ReservationFixtures;

/**
 * Płatność pozwolenia wędkarza (zadanie 087): status płatności, potwierdzenie wpłatą, uprawnienia tylko z pozwolenia
 * wpłaconego (R77, R80), powód „pozwolenie nieopłacone" (R82), zmiana rezerwacji (R81), zakup online (R85), anulacja
 * z „do zwrotu" zamiast stanu „zwrócone" (R76, R83, R84) i ekrany.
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
 * Łowisko z ceną posiadacza „opłata zniesiona" (70 zł bez pozwolenia) i rodzajem maj–grudzień 2026.
 *
 * @param  array<string, mixed>  $fishery
 * @return array{0: Fishery, 1: Position, 2: LongTermPermit, 3: User}
 */
function shop087(array $fishery = []): array
{
    [$shop, $position, $owner] = OrderFixtures::shop(['holder_price_mode' => HolderPriceMode::Waived->value] + $fishery);

    return [$shop, $position, OrderFixtures::permit($shop), $owner];
}

/**
 * Pozwolenie Jana Kowalskiego (jan@example.com) wpisane przez operatora.
 *
 * @param  array<string, mixed>  $overrides  nazwane argumenty `PermitSaleRequest`
 */
function sold087(Fishery $fishery, LongTermPermit $kind, array $overrides = []): PermitPurchase
{
    $outcome = (new PermitSale)->sell(new PermitSaleRequest(...array_merge([
        'fishery' => $fishery,
        'permit' => $kind,
        'angler' => new AnglerDetails('Jan Kowalski', 'jan@example.com', '+48500100200'),
        'source' => ReservationSource::Operator,
    ], $overrides)));
    expect($outcome->succeeded)->toBeTrue($outcome->message() ?? '');

    return $outcome->purchase->fresh();
}

function person087(PermitPurchase $permit): int
{
    return (int) $permit->angler->organization_angler_id;
}

function requires087(Position $position, LongTermPermit $kind): Position
{
    PositionPermitRequirement::sync($position, [$kind->id]);

    return $position->fresh();
}

test('a permit is unpaid by default, a child permit has its own payment and a refund can not be entered', function () {
    [$fishery, , $kind] = shop087();
    $child = OrderFixtures::permit($fishery, ['name' => 'Dziecięce 2026', 'price' => 100, 'is_for_child' => true]);

    $own = sold087($fishery, $kind, ['paymentStatus' => PaymentStatus::Paid]);
    $kid = sold087($fishery, $child, ['childName' => 'Ola Kowalska']);

    expect(sold087($fishery, OrderFixtures::permit($fishery, ['name' => 'Inne']))->payment_status)->toBe(PaymentStatus::Unpaid)
        ->and($own->payment_status)->toBe(PaymentStatus::Paid)
        ->and($kid->payment_status)->toBe(PaymentStatus::Unpaid);

    expect(fn () => new PermitSaleRequest($fishery, $kind, new AnglerDetails('X', 'x@example.com'), ReservationSource::Operator, paymentStatus: PaymentStatus::Refund))
        ->toThrow(\InvalidArgumentException::class);
});

test('paid and pay on site confirm a pending permit with the payment source, unpaid does not (R75, R84)', function (PaymentStatus $status) {
    [$fishery, , $kind] = shop087(['manual_reservation_confirmation_required' => true]);
    $permit = sold087($fishery, $kind);
    $other = sold087($fishery, OrderFixtures::permit($fishery, ['name' => 'Inne']));

    expect($permit->status)->toBe(PermitPurchaseStatus::Pending)
        ->and((new PermitSale)->setPaymentStatus($other, PaymentStatus::Unpaid)->succeeded)->toBeTrue()
        ->and($other->fresh()->status)->toBe(PermitPurchaseStatus::Pending)
        ->and((new PermitSale)->setPaymentStatus($permit, $status)->succeeded)->toBeTrue();

    $permit->refresh();
    expect($permit->status)->toBe(PermitPurchaseStatus::Active)
        ->and($permit->payment_status)->toBe($status)
        ->and($permit->confirmation_source)->toBe(ConfirmationSource::Payment)
        ->and($permit->confirmed_at)->not->toBeNull()
        // Wpłata przy wpisie potwierdza od razu — ta sama reguła.
        ->and(sold087($fishery, OrderFixtures::permit($fishery, ['name' => 'Trzecie']), ['paymentStatus' => $status])->status)->toBe(PermitPurchaseStatus::Active);
})->with([PaymentStatus::Paid, PaymentStatus::OnSite]);

test('the payment can not be set to a refund by hand nor changed on a cancelled permit', function () {
    [$fishery, , $kind] = shop087();
    $permit = sold087($fishery, $kind);
    $sale = new PermitSale;

    expect($sale->setPaymentStatus($permit, PaymentStatus::Refund)->problem)->toBe(PermitSaleProblem::NotLive)
        ->and($sale->cancel($permit, CancellationReason::FisheryDecision)->succeeded)->toBeTrue()
        ->and($sale->setPaymentStatus($permit->fresh(), PaymentStatus::Paid)->problem)->toBe(PermitSaleProblem::NotLive)
        ->and($permit->fresh()->payment_status)->toBe(PaymentStatus::Unpaid);
});

test('an unpaid permit gives no holder price and no access to a required position; paid and on site do (R77, R80, R82)', function () {
    [$fishery, $position, $kind] = shop087();
    $permit = sold087($fishery, $kind);
    $free = PermitEntitlements::resolve(person087($permit), $position, '2026-05-13', 2);
    $required = requires087($position, $kind);

    $refused = PermitEntitlements::resolve(person087($permit), $required, '2026-05-13', 2);
    $stranger = PermitEntitlements::resolve(null, $required, '2026-05-13', 2);

    expect($free->permit)->toBeNull()
        ->and($free->refusal)->toBeNull()
        ->and($free->unpaid?->id)->toBe($permit->id)
        ->and($refused->refusal)->toBe(SaleUnavailabilityReason::PermitUnpaid)
        ->and($refused->unpaid?->id)->toBe($permit->id)
        ->and($refused->heldPermitIds)->toBe([])
        ->and($refused->unpaidPermitIds)->toBe([$kind->id])
        // Bez pozwolenia — dawny powód, odróżniony od „nieopłacone".
        ->and($stranger->refusal)->toBe(SaleUnavailabilityReason::PermitHoldersOnly);

    $attempt = ReservationFixtures::attempt($required, '2026-05-13', 2);
    expect($attempt->succeeded)->toBeFalse();

    foreach ([PaymentStatus::OnSite, PaymentStatus::Paid] as $status) {
        (new PermitSale)->setPaymentStatus($permit, $status);
        $paid = PermitEntitlements::resolve(person087($permit), $required, '2026-05-13', 2);

        expect($paid->permit?->id)->toBe($permit->id)
            ->and($paid->refusal)->toBeNull()
            ->and($paid->unpaid)->toBeNull();
    }

    $reservation = ReservationFixtures::book($required, '2026-05-13', 2);
    expect($reservation->permit_purchase_id)->toBe($permit->id)
        ->and($reservation->terms->stay_total_cents)->toBe(0);
});

test('a service that requires a permit says the permit is unpaid instead of missing (R82)', function () {
    [$fishery, $position, $kind] = shop087();
    $boat = ReservationFixtures::service($fishery, $position, ['name' => 'Łódka RC']);
    AdditionalServiceSync::syncRequiredPermits($boat, [$kind->id]);
    sold087($fishery, $kind);
    $entitlement = PermitEntitlements::resolve(person087(PermitPurchase::query()->sole()), $position, '2026-05-13', 1);

    $problems = fn (PositionServices $services): array => collect($services->forNight($position, '2026-05-13'))
        ->first(fn ($status): bool => (int) $status->service->getKey() === $boat->id)
        ->problems;

    expect($problems(new PositionServices($fishery, $entitlement->heldPermitIds, $entitlement->unpaidPermitIds))[0]->reason)->toBe(ServiceUnavailabilityReason::PermitUnpaid)
        ->and($problems(new PositionServices($fishery))[0]->reason)->toBe(ServiceUnavailabilityReason::PermitRequired)
        ->and(ReservationFixtures::attempt($position, '2026-05-13', 1, ['services' => [$boat->id => 1], 'source' => ReservationSource::Online])->succeeded)->toBeFalse();

    (new PermitSale)->setPaymentStatus(PermitPurchase::query()->sole(), PaymentStatus::Paid);

    expect(ReservationFixtures::attempt($position, '2026-05-13', 1, ['services' => [$boat->id => 1], 'source' => ReservationSource::Online])->succeeded)->toBeTrue();
});

test('an unpaid permit gives no day discount and no day ticket on a required position (R77, R82)', function () {
    [$fishery, $position, $kind] = shop087();
    $permit = sold087($fishery, $kind);
    $required = requires087($position, $kind);

    $pass = PermitEntitlements::forDay(person087($permit), $fishery->id, '2026-05-13');
    $ticket = PermitEntitlements::forDay(person087($permit), $fishery->id, '2026-05-13', $required);

    expect($pass->permit)->toBeNull()
        ->and($pass->refusal)->toBeNull()
        ->and($pass->unpaid?->id)->toBe($permit->id)
        ->and($ticket->refusal)->toBe(SaleUnavailabilityReason::PermitUnpaid)
        ->and(PermitEntitlements::forDay(null, $fishery->id, '2026-05-13', $required)->refusal)->toBe(SaleUnavailabilityReason::PermitHoldersOnly);

    (new PermitSale)->setPaymentStatus($permit, PaymentStatus::OnSite);

    expect(PermitEntitlements::forDay(person087($permit), $fishery->id, '2026-05-13', $required)->permit?->id)->toBe($permit->id)
        ->and(PermitEntitlements::forDay(person087($permit), $fishery->id, '2026-05-13')->permit?->id)->toBe($permit->id);
});

test('a change that keeps the price keeps the frozen permit; a change of dates picks again and an unpaid permit does not count (R81)', function () {
    [$fishery, $position, $kind] = shop087();
    $permit = sold087($fishery, $kind, ['paymentStatus' => PaymentStatus::Paid]);
    $reservation = ReservationFixtures::book($position, '2026-05-13');
    expect($reservation->permit_purchase_id)->toBe($permit->id);

    (new PermitSale)->setPaymentStatus($permit, PaymentStatus::Unpaid);
    $booking = new ReservationBooking;

    $kept = $booking->rebook($reservation, ReservationFixtures::request($position, '2026-05-13', 1, [
        'angler' => $reservation->angler,
        'agreedTotalCents' => 0,
        'agreedPriceReason' => 'Stały klient',
    ]), 'Rabat');
    expect($kept->succeeded)->toBeTrue($kept->message() ?? '')
        ->and($kept->reservation->permit_purchase_id)->toBe($permit->id)
        ->and($kept->reservation->terms->permit['purchase_id'])->toBe($permit->id);

    $moved = $booking->rebook($kept->reservation->fresh(), ReservationFixtures::request($position, '2026-05-20', 1, ['angler' => $reservation->angler]), 'Zmiana terminu');
    expect($moved->succeeded)->toBeTrue($moved->message() ?? '')
        ->and($moved->reservation->permit_purchase_id)->toBeNull()
        ->and($moved->reservation->terms->permit)->toBeNull()
        ->and($moved->reservation->terms->stay_total_cents)->toBe(7000);

    // Stanowisko z wymogiem: zmiana terminu z nieopłaconym pozwoleniem — odmowa.
    $required = requires087($position, $kind);
    $refused = $booking->rebook($moved->reservation->fresh(), ReservationFixtures::request($required, '2026-05-27', 1, ['angler' => $reservation->angler]), 'Zmiana terminu');
    expect($refused->succeeded)->toBeFalse();
});

test('portal: with an unpaid permit of the required kind the configurator says so and the kind is not offered for sale (R85)', function () {
    [$fishery, $position, $kind] = shop087();
    $required = requires087($position, $kind);
    $angler = OrderFixtures::angler('jan@example.com');
    $permit = sold087($fishery, $kind);
    $permit->angler->forceFill(['user_id' => $angler->id, 'status' => AnglerLinkStatus::Linked, 'linked_at' => now()])->save();

    $configuration = StayConfigurator::configure($fishery, new StayPurchaseState((int) $required->getKey(), '2026-05-13', 2), $angler);
    $card = collect(PermitOffer::for($fishery->fresh(), $angler))->first(fn (PermitOfferCard $card): bool => $card->permit->id === $kind->id);

    expect($configuration->entitlement->refusal)->toBe(SaleUnavailabilityReason::PermitUnpaid)
        ->and($configuration->cards)->toBe([])
        ->and($configuration->needsPermitChoice())->toBeFalse()
        ->and($configuration->refusal())->toBe(SaleUnavailabilityReason::PermitUnpaid->label())
        ->and($configuration->canOrder())->toBeFalse()
        ->and($card->state)->toBe(PermitOfferCard::OWNED_UNPAID)
        ->and($card->canBuy())->toBeFalse();

    $this->actingAs($angler)->get(PortalRoutes::fisheryUrl($fishery, 'pl'))
        ->assertSee('data-permit-unpaid', false)
        ->assertSee(__('You have this permit — unpaid'));

    (new PermitSale)->setPaymentStatus($permit, PaymentStatus::Paid);

    expect(collect(PermitOffer::for($fishery->fresh(), $angler))->first(fn (PermitOfferCard $card): bool => $card->permit->id === $kind->id)->state)->toBe(PermitOfferCard::OWNED)
        ->and(StayConfigurator::configure($fishery, new StayPurchaseState((int) $required->getKey(), '2026-05-13', 2), $angler)->entitlement->refusal)->toBeNull();
});

test('cancelling a paid permit marks a refund and puts it on to contact; children follow by their own payment (R76, R79, R84)', function () {
    [$fishery, , $kind] = shop087();
    $childKind = OrderFixtures::permit($fishery, ['name' => 'Dziecięce 2026', 'price' => 100, 'is_for_child' => true]);
    $own = sold087($fishery, $kind, ['paymentStatus' => PaymentStatus::Paid]);
    $paidChild = sold087($fishery, $childKind, ['childName' => 'Ola Kowalska', 'paymentStatus' => PaymentStatus::OnSite]);
    $unpaidChild = sold087($fishery, $childKind, ['childName' => 'Staś Kowalski']);

    expect((new PermitSale)->cancel($own, CancellationReason::FisheryDecision)->succeeded)->toBeTrue();

    foreach ([$own, $paidChild] as $permit) {
        expect($permit->fresh()->status)->toBe(PermitPurchaseStatus::Cancelled)
            ->and($permit->fresh()->payment_status)->toBe(PaymentStatus::Refund)
            ->and($permit->fresh()->needsContact())->toBeTrue();
    }

    expect($unpaidChild->fresh()->status)->toBe(PermitPurchaseStatus::Cancelled)
        ->and($unpaidChild->fresh()->payment_status)->toBe(PaymentStatus::Unpaid)
        ->and($unpaidChild->fresh()->needsContact())->toBeFalse()
        ->and(PermitPurchaseStatus::tryFrom('refunded'))->toBeNull();
});

test('an angler resigning always lands on to contact, also from an unpaid permit (R83)', function () {
    [$fishery, , $kind] = shop087();
    $unpaid = sold087($fishery, $kind);
    $paid = sold087($fishery, OrderFixtures::permit($fishery, ['name' => 'Inne']), ['paymentStatus' => PaymentStatus::Paid]);

    expect((new PermitSale)->resignByAngler($unpaid)->succeeded)->toBeTrue()
        ->and((new PermitSale)->resignByAngler($paid)->succeeded)->toBeTrue()
        ->and($unpaid->fresh()->needsContact())->toBeTrue()
        ->and($unpaid->fresh()->payment_status)->toBe(PaymentStatus::Unpaid)
        ->and($paid->fresh()->needsContact())->toBeTrue()
        ->and($paid->fresh()->payment_status)->toBe(PaymentStatus::Refund);
});

test('the permit list shows the payment under the status, filters it and marks permits as paid one by one and in bulk', function () {
    [$fishery, , $kind, $owner] = shop087(['manual_reservation_confirmation_required' => true]);
    $first = sold087($fishery, $kind);
    $second = sold087($fishery, $kind, ['angler' => new AnglerDetails('Anna', 'anna@example.com')]);
    $third = sold087($fishery, $kind, ['angler' => new AnglerDetails('Ewa', 'ewa@example.com')]);
    $this->actingAs($owner);

    Livewire::test(ManagePermitPurchases::class, ['record' => $fishery->getKey()])
        ->assertSee(__('Payment').': '.PaymentStatus::Unpaid->label())
        ->filterTable('payment_status', PaymentStatus::Unpaid->value)
        ->assertCanSeeTableRecords([$first, $second, $third])
        ->callAction(TestAction::make('markPermitPaid')->table($first))
        ->callAction(TestAction::make('permitPayment')->table($second), data: ['payment_status' => PaymentStatus::OnSite->value]);

    expect($first->fresh()->payment_status)->toBe(PaymentStatus::Paid)
        ->and($first->fresh()->status)->toBe(PermitPurchaseStatus::Active)
        ->and($second->fresh()->payment_status)->toBe(PaymentStatus::OnSite);

    Livewire::test(ManagePermitPurchases::class, ['record' => $fishery->getKey()])
        ->filterTable('payment_status', PaymentStatus::Unpaid->value)
        ->assertCanSeeTableRecords([$third])
        ->assertCanNotSeeTableRecords([$first, $second])
        ->callTableBulkAction('bulkMarkPermitsPaid', collect([$third]));

    expect($third->fresh()->payment_status)->toBe(PaymentStatus::Paid)
        ->and($third->fresh()->confirmation_source)->toBe(ConfirmationSource::Payment);
});

test('the add permit form has a payment field, unpaid by default', function () {
    [$fishery, , $kind, $owner] = shop087();
    $this->actingAs($owner);

    Livewire::withQueryParams(['fishery' => $fishery->getKey()])
        ->test(CreatePermitPurchase::class)
        ->assertFormFieldExists('payment_status')
        ->assertFormSet(['payment_status' => PaymentStatus::Unpaid->value])
        ->fillForm([
            'angler_name' => 'Jan Kowalski',
            'angler_email' => 'jan@example.com',
            'long_term_permit_id' => $kind->id,
            'payment_status' => PaymentStatus::OnSite->value,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(PermitPurchase::query()->sole()->payment_status)->toBe(PaymentStatus::OnSite);
});

test('the angler card shows the permit payment', function () {
    [$fishery, , $kind, $owner] = shop087();
    $permit = sold087($fishery, $kind, ['paymentStatus' => PaymentStatus::OnSite]);
    $this->actingAs($owner);

    $page = Livewire::test(ManageAnglers::class, ['record' => $fishery->getKey()])->mountTableAction('preview', $permit->angler);
    $component = $page->instance();
    $html = (new \ReflectionMethod($component, 'getMountedActionSchema'))->invoke($component)->toHtml();

    expect($html)->toContain(e(__('Payment').': '.PaymentStatus::OnSite->label()));
});

test('my permits show the payment and an unpaid permit shows no limits but says it gives no rights', function () {
    [$fishery] = shop087();
    $kind = OrderFixtures::permit($fishery, ['name' => 'Z limitem', 'max_active_reservations' => 2]);
    $user = OrderFixtures::angler('jan@example.com');
    $permit = sold087($fishery, $kind);
    $permit->angler->forceFill(['user_id' => $user->id, 'status' => AnglerLinkStatus::Linked, 'linked_at' => now()])->save();
    $this->actingAs($user);

    $this->get(PortalRoutes::accountUrl('permits', 'pl'))
        ->assertSee('data-permit-payment="unpaid"', false)
        ->assertSee('data-permit-unpaid', false)
        ->assertSee(__('It gives no rights until it is paid at the fishery.'))
        ->assertDontSee('data-permit-limits', false);
    $this->get(PortalRoutes::accountUrl('permit', 'pl', $permit->id))
        ->assertSee('data-permit-unpaid', false)
        ->assertDontSee('data-account-permit-limits', false);

    (new PermitSale)->setPaymentStatus($permit, PaymentStatus::Paid);

    $this->get(PortalRoutes::accountUrl('permits', 'pl'))
        ->assertSee('data-permit-payment="paid"', false)
        ->assertDontSee('data-permit-unpaid', false)
        ->assertSee('data-permit-limits', false);
});
