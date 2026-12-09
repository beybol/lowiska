<?php

namespace Tests\Feature;

use App\Enums\BlockEffect;
use App\Enums\BookingProblem;
use App\Enums\CancellationReason;
use App\Enums\ConfigurationChangeKind;
use App\Enums\DocumentType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PermitPurchaseStatus;
use App\Enums\PermitSaleProblem;
use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Enums\SelectionKind;
use App\Filament\Resources\FisheryResource\Pages\ManageCalendar;
use App\Filament\Resources\FisheryResource\Pages\ManagePermitPurchases;
use App\Filament\Resources\FisheryResource\Pages\ManageReservations;
use App\Filament\Resources\FisheryResource\Pages\ResolveCollisions;
use App\Filament\Resources\ReservationResource;
use App\Filament\Resources\ReservationResource\Pages\ViewReservation;
use App\Mail\OrderPaidMail;
use App\Mail\OrderSoldMail;
use App\Models\Document;
use App\Models\Fishery;
use App\Models\LongTermPermit;
use App\Models\Order;
use App\Models\PermitPurchase;
use App\Models\Position;
use App\Models\Reservation;
use App\Models\User;
use App\Services\AnglerDetails;
use App\Services\AnglerLinking;
use App\Services\Booking\CancellationRequest;
use App\Services\Booking\ReservationBooking;
use App\Services\CollisionDrafts;
use App\Services\ConfigurationChange;
use App\Services\Orders\OrderPermitRequest;
use App\Services\Orders\OrderStayRequest;
use App\Services\Payments\FakePaymentDriver;
use App\Services\Payments\PaymentCheckout;
use App\Services\Payments\PaymentNotifications;
use App\Services\Permits\PermitSale;
use App\Services\Permits\PermitSaleRequest;
use App\Services\PortalRoutes;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use RuntimeException;
use Tests\Support\OrderFixtures;
use Tests\Support\ReservationFixtures;

/**
 * Potwierdzenie zakupu online (zadanie 078): ekran potwierdzenia, mail do wędkarza (raz, po powiadomieniu o płatności,
 * w języku konta) i do łowiska (adres z „Kontaktu", brak — tylko panel), sprzedaż online w panelu (znacznik, filtr
 * „Źródło", 🛒 w kalendarzu) i blokada anulacji oraz zmiany warunków przez łowisko (R72, R73, R150).
 *
 * „Dziś" = 01.04.2026 12:00 (Warszawa); pobyt wzorcowy 13–15.05 (2 doby, 140 zł); pozwolenie 450 zł.
 */
beforeEach(function () {
    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:00', 'Europe/Warsaw'));
    config(['orders.hold_minutes' => 15, 'orders.payment_extension_minutes' => 15]);
    Mail::fake();
});

afterEach(function () {
    Date::setTestNow();
});

/**
 * Łowisko z zakupem online i adresem w sekcji „Kontakt".
 *
 * @return array{0: Fishery, 1: Position, 2: User}
 */
function shop078(?string $email = 'kontakt@lowisko.test'): array
{
    [$fishery, $position, $owner] = OrderFixtures::shop();
    $fishery->update(['email' => $email]);

    return [$fishery->fresh(), $position, $owner];
}

/**
 * Zamówienie z płatnością rozpoczętą atrapą — czeka na powiadomienie.
 *
 * @param  list<LongTermPermit>  $permits
 * @param  array<string, int|null>|null  $documents
 */
function started078(User $angler, Fishery $fishery, ?OrderStayRequest $stay, array $permits = [], ?array $documents = null): Order
{
    $order = OrderFixtures::place($angler, $fishery, $stay, $permits);
    app(PaymentCheckout::class)->begin($order, $documents);

    return $order->fresh();
}

/** Powiadomienie atrapy „opłacona" — ten sam kod obsługi co prawdziwy operator. */
function notify078(Order $order): void
{
    $payment = $order->fresh()->payments()->firstOrFail();
    $driver = app(FakePaymentDriver::class);
    app(PaymentNotifications::class)->handle($driver, $driver->paidNotification($payment));
}

/**
 * @param  list<LongTermPermit>  $permits
 */
function paid078(User $angler, Fishery $fishery, ?OrderStayRequest $stay, array $permits = []): Order
{
    $order = started078($angler, $fishery, $stay, $permits);
    notify078($order);

    return $order->fresh();
}

// ---------------------------------------------------------------------------------------------------------------
// Maile
// ---------------------------------------------------------------------------------------------------------------

test('the purchase mails go out once, after the payment notification, not on the customer return', function () {
    [$fishery, $position] = shop078();
    $angler = OrderFixtures::angler();
    $angler->forceFill(['locale' => 'en'])->save();
    $order = started078($angler, $fishery, OrderFixtures::stay($position));

    // Powrót klienta przed powiadomieniem niczego nie wysyła.
    $this->actingAs($angler)->get(PortalRoutes::orderUrl('status', $order->routeNumber(), 'pl'))
        ->assertOk()
        ->assertSeeHtml('data-order-stage="processing"')
        ->assertSeeHtml('http-equiv="refresh"');
    Mail::assertNothingSent();

    notify078($order);

    expect($order->fresh()->status)->toBe(OrderStatus::Paid);

    // Wędkarz — w języku konta (R153); łowisko — na adres z „Kontaktu", w języku domyślnym portalu.
    Mail::assertSent(OrderPaidMail::class, 1);
    Mail::assertSent(OrderPaidMail::class, fn (OrderPaidMail $mail): bool => $mail->hasTo($angler->email) && $mail->locale === 'en');
    Mail::assertSent(OrderSoldMail::class, 1);
    Mail::assertSent(OrderSoldMail::class, fn (OrderSoldMail $mail): bool => $mail->hasTo('kontakt@lowisko.test') && $mail->locale === PortalRoutes::DEFAULT_LOCALE);

    // Powtórzone powiadomienie i kolejny powrót — bez drugiego maila (R151).
    notify078($order);
    $this->actingAs($angler)->get(PortalRoutes::orderUrl('status', $order->routeNumber(), 'pl'))->assertOk();

    Mail::assertSent(OrderPaidMail::class, 1);
    Mail::assertSent(OrderSoldMail::class, 1);

    // Maile zakupu nie zużywają limitów próśb o powiązanie (R152).
    expect(RateLimiter::attempts(AnglerLinking::emailKey((string) $angler->email)))->toBe(0);
});

test('the angler mail lists every item with its amount, the refund rules and document versions, without the simulated mark', function () {
    [$fishery, $position] = shop078();
    $permit = OrderFixtures::permit($fishery);
    $terms = Document::factory()->create(['fishery_id' => $fishery->id, 'type' => DocumentType::Terms, 'title' => 'Regulamin łowiska', 'effective_from' => '2026-01-01']);
    $angler = OrderFixtures::angler();
    $order = started078($angler, $fishery, OrderFixtures::stay($position), [$permit], ['terms' => $terms->id]);
    notify078($order);

    $reservation = Reservation::query()->sole();
    $purchase = PermitPurchase::query()->sole();

    /** @var OrderPaidMail|null $sent */
    $sent = null;
    Mail::assertSent(OrderPaidMail::class, function (OrderPaidMail $mail) use (&$sent): bool {
        $sent = $mail;

        return true;
    });

    $html = $sent->render();
    $text = $sent->renderText();

    expect($sent->locale)->toBe('pl')
        ->and($sent->prefixedSubject())->toContain('Potwierdzenie zakupu '.$order->number)
        ->and($html)->toContain($position->name)
        ->and($html)->toContain('Roczne 2026')
        ->and($html)->toContain('rezerwacja nr '.$reservation->id)
        ->and($html)->toContain('pozwolenie nr '.$purchase->number)
        ->and($html)->toContain('Zasady zwrotu dla tego zakupu')
        ->and($html)->toContain('Regulamin łowiska')
        ->and($html)->toContain('wersja z 01.01.2026')
        ->and($html)->toContain(e((string) PortalRoutes::documentUrl($terms, 'pl')))
        ->and($html)->toContain(PortalRoutes::accountUrl('reservations', 'pl'))
        ->and($html)->not->toContain('symulowan')
        // Bez rozbicia na doby (R70).
        ->and($html)->not->toContain('data-stay-night')
        ->and($text)->toContain('rezerwacja nr '.$reservation->id)
        ->and($text)->toContain('Zapłacono');
});

test('a fishery without a contact address gets no mail, only the panel; an account without a language gets Polish', function () {
    [$fishery, $position] = shop078(null);
    $angler = OrderFixtures::angler();

    paid078($angler, $fishery, OrderFixtures::stay($position));

    Mail::assertSent(OrderPaidMail::class, fn (OrderPaidMail $mail): bool => $mail->locale === PortalRoutes::DEFAULT_LOCALE);
    Mail::assertNotSent(OrderSoldMail::class);
});

test('the fishery mail says who bought what and links to the reservation in the panel', function () {
    [$fishery, $position] = shop078();
    $angler = OrderFixtures::angler();

    paid078($angler, $fishery, OrderFixtures::stay($position));
    $reservation = Reservation::query()->sole();

    Mail::assertSent(OrderSoldMail::class, function (OrderSoldMail $mail) use ($position, $reservation, $angler): bool {
        $html = $mail->render();

        return str_contains($mail->prefixedSubject(), 'Nowa sprzedaż online')
            && str_contains($html, $position->name)
            && str_contains($html, $angler->name)
            && str_contains($html, e(ReservationResource::getUrl('view', ['record' => $reservation->id], panel: 'owner')));
    });
});

test('a failed mail does not undo the fulfilment', function () {
    [$fishery, $position] = shop078();
    $angler = OrderFixtures::angler();
    $order = started078($angler, $fishery, OrderFixtures::stay($position));

    Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP down'));

    notify078($order);

    expect($order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and(Reservation::query()->sole()->source)->toBe(ReservationSource::Online);
});

test('a mail that can not be built or sent is reported and does not stop the other one', function () {
    [$fishery, $position] = shop078();
    $angler = OrderFixtures::angler();
    $order = started078($angler, $fishery, OrderFixtures::stay($position));
    $sent = [];

    Exceptions::fake();
    // Mail do wędkarza pada (adres, budowa treści, wysyłka — cały krok jest pod jedną osłoną), mail do łowiska idzie.
    Mail::shouldReceive('to')->twice()->andReturnUsing(function (string $email) use ($angler, &$sent) {
        if ($email === $angler->email) {
            throw new RuntimeException('The angler mail can not be built');
        }

        return new class($sent)
        {
            /** @param  list<object>  $sent */
            public function __construct(private array &$sent) {}

            public function send(object $mail): void
            {
                $this->sent[] = $mail;
            }
        };
    });

    notify078($order);

    Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'The angler mail can not be built');

    expect($order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and($sent)->toHaveCount(1)
        ->and($sent[0])->toBeInstanceOf(OrderSoldMail::class);
});

// ---------------------------------------------------------------------------------------------------------------
// Ekran potwierdzenia
// ---------------------------------------------------------------------------------------------------------------

test('the confirmation screen shows what was bought, the amount and the links to the account', function () {
    [$fishery, $position] = shop078();
    $permit = OrderFixtures::permit($fishery);
    $angler = OrderFixtures::angler();
    $order = paid078($angler, $fishery, OrderFixtures::stay($position), [$permit]);
    $reservation = Reservation::query()->sole();
    $purchase = PermitPurchase::query()->sole();

    $this->actingAs($angler)->get(PortalRoutes::orderUrl('status', $order->routeNumber(), 'pl'))
        ->assertOk()
        ->assertSeeHtml('data-order-stage="paid"')
        ->assertSee($position->name.' jest Twoje')
        ->assertSee('Potwierdzenie wysłaliśmy na '.$angler->email)
        ->assertSee('rezerwacja nr '.$reservation->id)
        ->assertSee('pozwolenie nr '.$purchase->number)
        ->assertSeeHtml('data-order-line-status')
        ->assertSeeHtml('data-order-my-reservations')
        ->assertSeeHtml('data-order-my-permits')
        ->assertDontSeeHtml('http-equiv="refresh"');
});

// ---------------------------------------------------------------------------------------------------------------
// Opis pobytu z zapisanego przedziału (zadanie 080, R281)
// ---------------------------------------------------------------------------------------------------------------

/*
 * ⚠️ Zwykły test tego nie złapie: dopóki łowisko nie zmieni godzin doby, opis z bieżących ustawień i opis
 * z zapisanego przedziału są identyczne. Dlatego doba jest tu przestawiana PO zakupie.
 */
test('the summary describes the stay with the hours it was ordered with, also after the fishery moves its fishing day', function () {
    [$fishery, $position] = shop078();
    $angler = OrderFixtures::angler();
    $order = OrderFixtures::place($angler, $fishery, OrderFixtures::stay($position));

    $fishery->update(['day_start_time' => '10:00:00', 'day_end_time' => '09:00:00']);

    $this->actingAs($angler)->get(PortalRoutes::orderUrl('summary', $order->routeNumber(), 'pl'))
        ->assertOk()
        ->assertSee('śr 13.05.2026 od 15:00 → pt 15.05.2026 do 15:00 · 2 doby · 1 łowiący')
        ->assertDontSee('od 10:00')
        ->assertDontSee('do 09:00');

    $this->actingAs($angler)->get(PortalRoutes::orderUrl('summary', $order->routeNumber(), 'en'))
        ->assertOk()
        ->assertSee('Wed 13.05.2026 from 15:00 → Fri 15.05.2026 until 15:00 · 2 nights');
});

test('the confirmation, both mails and "My reservations" keep the hours of the paid stay after the fishery moves its fishing day', function () {
    [$fishery, $position] = shop078();
    $angler = OrderFixtures::angler();
    $order = paid078($angler, $fishery, OrderFixtures::stay($position));
    $reservation = Reservation::query()->sole();
    $stay = 'śr 13.05.2026 od 15:00 → pt 15.05.2026 do 15:00 · 2 doby';

    $fishery->update(['day_start_time' => '10:00:00', 'day_end_time' => '09:00:00']);

    $this->actingAs($angler)->get(PortalRoutes::orderUrl('status', $order->routeNumber(), 'pl'))
        ->assertOk()
        ->assertSee($stay)
        ->assertDontSee('od 10:00');

    foreach ([OrderPaidMail::class, OrderSoldMail::class] as $class) {
        Mail::assertSent($class, function (OrderPaidMail|OrderSoldMail $mail) use ($stay): bool {
            return str_contains($mail->render(), $stay)
                && str_contains($mail->renderText(), $stay)
                && ! str_contains($mail->render(), 'od 10:00');
        });
    }

    $this->actingAs($angler)->get(PortalRoutes::accountUrl('reservations', 'pl'))
        ->assertOk()
        ->assertSeeHtml('data-account-stay')
        ->assertSee($stay)
        ->assertDontSee('od 10:00');

    $this->actingAs($angler)->get(PortalRoutes::accountUrl('reservation', 'pl', $reservation->id))
        ->assertOk()
        ->assertSee('śr 13.05.2026 od 15:00')
        ->assertSee('pt 15.05.2026 do 15:00')
        ->assertDontSee('od 10:00')
        ->assertDontSee('do 09:00');
});

// ---------------------------------------------------------------------------------------------------------------
// Panel łowiska
// ---------------------------------------------------------------------------------------------------------------

test('the fishery can not cancel or move a reservation paid online, only change its note', function () {
    [$fishery, $position, $owner] = shop078();
    $order = paid078(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position));
    $online = Reservation::query()->sole();

    $cancel = (new ReservationBooking)->cancel($online, new CancellationRequest(reason: CancellationReason::FisheryDecision, actor: $owner));
    $rebook = (new ReservationBooking)->rebook($online, ReservationFixtures::request($position, '2026-05-20', 2), 'Zmiana terminu');

    expect($cancel->succeeded)->toBeFalse()
        ->and($cancel->problem)->toBe(BookingProblem::OnlinePurchaseLocked)
        ->and($rebook->succeeded)->toBeFalse()
        ->and($rebook->problem)->toBe(BookingProblem::OnlinePurchaseLocked)
        ->and($online->fresh()->status)->toBe(ReservationStatus::Confirmed)
        ->and($online->fresh()->first_night_on->toDateString())->toBe('2026-05-13');

    Filament::setCurrentPanel('owner');
    $this->actingAs($owner);

    Livewire::test(ViewReservation::class, ['record' => $online->getKey()])
        ->assertSuccessful()
        ->assertActionHidden('cancelReservation')
        ->assertActionHidden('fullEditReservation')
        ->assertActionVisible('quickEditReservation')
        ->assertSee($order->number)
        ->assertSee(__('Paid online — cancelling the reservation and changing its term, position, party or services is not available yet (it would change the amount paid). Only the internal note can be edited.'))
        ->callAction('quickEditReservation', ['internal_note' => 'Przyjedzie wieczorem'])
        ->assertHasNoActionErrors();

    expect($online->fresh()->internal_note)->toBe('Przyjedzie wieczorem')
        ->and($online->fresh()->first_night_on->toDateString())->toBe('2026-05-13');

    $this->get(ReservationResource::getUrl('edit', ['record' => $online], panel: 'owner'))->assertNotFound();

    // Rezerwacja wpisana przez łowisko — bez zmian.
    $manual = ReservationFixtures::book($position, '2026-06-10');
    Livewire::test(ViewReservation::class, ['record' => $manual->getKey()])
        ->assertActionVisible('cancelReservation')
        ->assertActionVisible('fullEditReservation');
});

test('the fishery can not cancel a permit paid online nor change its payment, and the permit is paid (087)', function () {
    [$fishery, , $owner] = shop078();
    $permit = OrderFixtures::permit($fishery);
    paid078(OrderFixtures::angler(), $fishery, null, [$permit]);
    $online = PermitPurchase::query()->sole();

    $outcome = (new PermitSale)->cancel($online, CancellationReason::FisheryDecision, $owner);

    expect($outcome->succeeded)->toBeFalse()
        ->and($outcome->problem)->toBe(PermitSaleProblem::OnlineCancellation)
        ->and($online->fresh()->status)->toBe(PermitPurchaseStatus::Active)
        // Realizacja opłaconego zamówienia ustawia płatność; ręcznie się jej nie zmienia (087).
        ->and($online->fresh()->payment_status)->toBe(PaymentStatus::Paid)
        ->and((new PermitSale)->setPaymentStatus($online, PaymentStatus::Unpaid)->problem)->toBe(PermitSaleProblem::PaidOnline)
        ->and($online->fresh()->payment_status)->toBe(PaymentStatus::Paid);

    Filament::setCurrentPanel('owner');
    $this->actingAs($owner);

    Livewire::test(ManagePermitPurchases::class, ['record' => $fishery->getKey()])
        ->assertActionHidden(TestAction::make('cancelPermit')->table($online))
        ->assertActionHidden(TestAction::make('permitPayment')->table($online))
        ->assertActionHidden(TestAction::make('markPermitPaid')->table($online));
});

test('a guardian permit can not be cancelled or resigned while a child permit paid online depends on it', function () {
    [$fishery, , $owner] = shop078();
    $own = OrderFixtures::permit($fishery);
    $child = OrderFixtures::permit($fishery, ['name' => 'Dziecięce 2026', 'price' => 100, 'is_for_child' => true]);
    $angler = OrderFixtures::angler();

    paid078($angler, $fishery, null, [$own]);
    $guardian = PermitPurchase::query()->sole();
    // Pozwolenie opiekuna jak z wpisu operatora — samo anulacji nie blokuje; blokuje ją pozwolenie dziecka z zakupu online.
    $guardian->forceFill(['source' => ReservationSource::Operator])->save();

    $order = OrderFixtures::place($angler, $fishery, null, [new OrderPermitRequest($child, 'Jaś Wędkarz')]);
    app(PaymentCheckout::class)->begin($order);
    notify078($order);

    $childPermit = PermitPurchase::query()->where('is_for_child', true)->sole();

    expect($childPermit->isOnlinePurchase())->toBeTrue()
        ->and($guardian->fresh()->isOnlinePurchase())->toBeFalse();

    $outcome = (new PermitSale)->cancel($guardian->fresh(), CancellationReason::FisheryDecision, $owner);

    expect($outcome->succeeded)->toBeFalse()
        ->and($outcome->problem)->toBe(PermitSaleProblem::OnlineCancellation);

    $resignation = (new PermitSale)->resignByAngler($guardian->fresh());

    expect($resignation->succeeded)->toBeFalse()
        ->and($resignation->problem)->toBe(PermitSaleProblem::OnlineCancellation)
        ->and($guardian->fresh()->status)->toBe(PermitPurchaseStatus::Active)
        ->and($childPermit->fresh()->status)->toBe(PermitPurchaseStatus::Active);
});

test('the lists mark online sales and filter by source; the calendar bar has a cart', function () {
    [$fishery, $position, $owner] = shop078();
    $permit = OrderFixtures::permit($fishery);
    $order = paid078(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position), [$permit]);
    $online = Reservation::query()->sole();
    $onlinePermit = PermitPurchase::query()->sole();
    $manual = ReservationFixtures::book($position, '2026-05-20');
    $manualPermit = (new PermitSale)->sell(new PermitSaleRequest(
        fishery: $fishery,
        permit: $permit,
        angler: new AnglerDetails('Jan Kowalski', 'jan@example.com', '+48500100200'),
        source: ReservationSource::Operator,
    ))->purchase;

    Filament::setCurrentPanel('owner');
    $this->actingAs($owner);

    Livewire::test(ManageReservations::class, ['record' => $fishery->getKey()])
        ->assertSee('🛒')
        ->assertSee($order->number)
        ->filterTable('source', ReservationSource::Online->value)
        ->assertCanSeeTableRecords([$online])
        ->assertCanNotSeeTableRecords([$manual])
        ->filterTable('source', ReservationSource::Operator->value)
        ->assertCanSeeTableRecords([$manual])
        ->assertCanNotSeeTableRecords([$online]);

    Livewire::test(ManagePermitPurchases::class, ['record' => $fishery->getKey()])
        ->assertSee('🛒')
        ->filterTable('source', ReservationSource::Online->value)
        ->assertCanSeeTableRecords([$onlinePermit])
        ->assertCanNotSeeTableRecords([$manualPermit]);

    Livewire::test(ManageCalendar::class, ['record' => $fishery->getKey()])
        ->set('windowStart', '2026-05-11')
        ->assertSeeHtml('data-bar-online');
});

test('a collision decision to cancel keeps a reservation paid online as an exception', function () {
    [$fishery, $position, $owner] = shop078();
    paid078(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position));
    $online = Reservation::query()->sole();
    $this->actingAs($owner);

    $fields = [
        'fishery_id' => $fishery->id,
        'effect' => BlockEffect::SaleBlocked->value,
        'position_attribute_id' => null,
        'starts_on' => '2026-05-13',
        'ends_on' => '2026-05-13',
        'reason' => 'Zawody',
        'reason_visible' => true,
        'selection_kind' => SelectionKind::Manual->value,
        'selection_label' => null,
    ];
    $token = CollisionDrafts::store(new ConfigurationChange(ConfigurationChangeKind::SaleBlock, $fishery->id, [$position->id], '2026-05-13', '2026-05-13', ['fields' => $fields]));

    Livewire::test(ResolveCollisions::class, ['record' => $fishery->getKey(), 'token' => $token])
        ->assertSeeHtml('data-collision-online')
        ->call('applyToAll', 'cancel')
        ->call('apply');

    expect($online->fresh()->status)->toBe(ReservationStatus::Confirmed)
        ->and($online->fresh()->terms->exceptions)->not->toBe([]);
});
