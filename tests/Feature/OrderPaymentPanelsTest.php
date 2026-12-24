<?php

namespace Tests\Feature;

use App\Enums\BookingProblem;
use App\Enums\PaymentEventKind;
use App\Enums\PaymentState;
use App\Enums\PaymentStatus;
use App\Enums\ReservationSource;
use App\Filament\Resources\OrderResource;
use App\Filament\Resources\OrderResource\Pages\ListOrders;
use App\Filament\Resources\OrderResource\Pages\ViewOrder;
use App\Filament\Resources\PermitPurchaseResource;
use App\Filament\Resources\ReservationResource\Pages\ViewReservation;
use App\Models\Order;
use App\Models\Reservation;
use App\Models\User;
use App\Services\AmountFormatter;
use App\Services\Booking\ReservationBooking;
use App\Services\Payments\FakePaymentDriver;
use App\Services\Payments\PaymentCheckout;
use App\Services\Payments\PaymentNotifications;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Date;
use Livewire\Livewire;
use Tests\Support\OrderFixtures;
use Tests\Support\ReservationFixtures;

/**
 * Płatność w panelach (zadanie 075): znacznik „symulowana" w sekcji „Zakup online" rezerwacji i w zamówieniach
 * admina z dziennikiem zdarzeń; status płatności rezerwacji z zakupu online bez zmiany ręcznej (R64, R162).
 *
 * Realizatorów pozycji jeszcze nie ma (076, 077) — rezerwacja „z zakupu online" to rezerwacja operatora przepięta
 * w teście na źródło `Online` i na pozycję opłaconego zamówienia.
 */
beforeEach(function () {
    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:00', 'Europe/Warsaw'));
    config(['orders.hold_minutes' => 15, 'orders.payment_extension_minutes' => 15]);
});

afterEach(function () {
    Date::setTestNow();
});

/**
 * Zamówienie opłacone atrapą i rezerwacja, która „z niego powstała".
 *
 * @return array{0: Order, 1: Reservation, 2: User}
 */
function paidOnlineReservation(): array
{
    [$fishery, $position, $owner] = OrderFixtures::shop();
    $order = OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position, '2026-05-13', 2));
    $calls = [];
    OrderFixtures::stubFulfillers($calls);
    $payment = app(PaymentCheckout::class)->begin($order)->payment;
    $driver = app(FakePaymentDriver::class);
    app(PaymentNotifications::class)->handle($driver, $driver->paidNotification($payment));

    $reservation = ReservationFixtures::book($position, '2026-05-13', 2);
    $reservation->forceFill(['source' => ReservationSource::Online, 'payment_status' => PaymentStatus::Paid])->saveQuietly();
    $order->items[0]->forceFill(['reservation_id' => $reservation->id])->saveQuietly();

    return [$order->fresh(), $reservation->fresh(), $owner];
}

test('the operator can not change the payment status of a reservation bought online', function () {
    [, $online] = paidOnlineReservation();

    foreach ([PaymentStatus::Unpaid, PaymentStatus::OnSite, PaymentStatus::Paid] as $status) {
        $outcome = (new ReservationBooking)->setPaymentStatus($online, $status);

        expect($outcome->succeeded)->toBeFalse()
            ->and($outcome->problem)->toBe(BookingProblem::PaidOnline);
    }

    expect($online->fresh()->payment_status)->toBe(PaymentStatus::Paid)
        ->and($online->manualPaymentProblem(PaymentStatus::Unpaid))->toBe(BookingProblem::PaidOnline);
});

test('a reservation entered by the operator keeps the manual payment status', function () {
    [, $position] = ReservationFixtures::bookableFishery();
    $reservation = ReservationFixtures::book($position, '2026-05-13');

    expect($reservation->isOnlinePurchase())->toBeFalse()
        ->and($reservation->manualPaymentProblem(PaymentStatus::Paid))->toBeNull()
        ->and($reservation->manualPaymentProblem(PaymentStatus::Refund))->toBe(BookingProblem::NotActive)
        ->and((new ReservationBooking)->setPaymentStatus($reservation, PaymentStatus::Paid)->succeeded)->toBeTrue()
        ->and((new ReservationBooking)->setPaymentStatus($reservation, PaymentStatus::Refund)->problem)->toBe(BookingProblem::NotActive);
});

test('the reservation page hides the payment action for an online purchase and shows the simulated payment', function () {
    [$order, $online, $owner] = paidOnlineReservation();
    $manual = ReservationFixtures::book($online->position, '2026-06-10');
    Filament::setCurrentPanel('owner');
    $this->actingAs($owner);

    Livewire::test(ViewReservation::class, ['record' => $online->getKey()])
        ->assertSuccessful()
        ->assertActionHidden('reservationPayment')
        ->assertSee(__('Online purchase'))
        ->assertSee($order->number)
        ->assertSee('140,00')
        ->assertSee('01.04.2026 12:00')
        ->assertSee(__('simulated'))
        ->assertSee(__('Set by the online payment — it can not be changed manually.'));

    Livewire::test(ViewReservation::class, ['record' => $manual->getKey()])
        ->assertSuccessful()
        ->assertActionVisible('reservationPayment')
        ->assertDontSee(__('Online purchase'))
        ->assertDontSee(__('simulated'));
});

test('the order summary of a payment: amount, time of payment in the fishery zone and the simulated mark', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $order = OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position, '2026-05-13', 2));

    $amount = AmountFormatter::cents(14000, $order->currency);

    expect($order->fresh()->paymentSummary())->toBeNull();

    $payment = app(PaymentCheckout::class)->begin($order)->payment;

    expect($order->fresh()->paymentSummary())->toBe($amount.' · '.PaymentState::Started->label().' · '.__('simulated'));

    // Operator inny niż atrapa nie dostaje znacznika.
    $payment->forceFill(['driver' => 'operator', 'status' => PaymentState::Paid, 'paid_at' => CarbonImmutable::now()])->saveQuietly();

    expect($order->fresh()->paymentSummary())->toBe($amount.' · 01.04.2026 12:00')
        ->and($payment->fresh()->isSimulated())->toBeFalse()
        ->and($payment->fresh()->driverLabel())->toBe('operator');
});

test('the admin sees the payment in the order list and the payment with its event journal in the order details', function () {
    [$order] = paidOnlineReservation();
    $payment = $order->payments->sole();
    $driver = app(FakePaymentDriver::class);
    // Powtórzone powiadomienie zostaje w dzienniku jako „bez skutku".
    app(PaymentNotifications::class)->handle($driver, $driver->paidNotification($payment));
    Filament::setCurrentPanel('admin');
    $this->actingAs($this->createSuperAdmin());

    Livewire::test(ListOrders::class)
        ->assertCanSeeTableRecords([$order])
        ->assertSee(__('simulated'));

    Livewire::test(ViewOrder::class, ['record' => $order->getKey()])
        ->assertSuccessful()
        ->assertSee($order->number)
        ->assertSee(__('Demo (simulated)'))
        ->assertSee(PaymentState::Paid->label())
        ->assertSee($payment->provider_reference)
        ->assertSee($order->fishery->company->name)
        ->assertSee(PaymentEventKind::Started->label())
        ->assertSee(PaymentEventKind::Notification->label())
        ->assertSee(__('repeated — no effect'))
        // Pola powiadomienia z listy dozwolonej sterownika.
        ->assertSee('"simulated":true');

    $this->get(OrderResource::getUrl('view', ['record' => $order]))->assertOk();

    expect($payment->events)->toHaveCount(3);
});

test('the order details stay an admin-only, read-only page', function () {
    [$order, , $owner] = paidOnlineReservation();

    $this->actingAs($owner)->get('/admin/orders/'.$order->getKey())->assertForbidden();

    expect(OrderResource::canEdit($order))->toBeFalse()
        ->and(OrderResource::canDelete($order))->toBeFalse();
});

test('the permit list loads the order payments up front', function () {
    expect(PermitPurchaseResource::eagerLoads())->toContain('orderItem.order.payments', 'orderItem.order.fishery');
});
