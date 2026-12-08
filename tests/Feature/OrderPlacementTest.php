<?php

namespace Tests\Feature;

use App\Actions\CleanActivityLogKeepingRetained;
use App\Enums\BookingProblem;
use App\Enums\OrderItemKind;
use App\Enums\OrderProblem;
use App\Enums\OrderStatus;
use App\Enums\PermitSaleProblem;
use App\Enums\PositionStatus;
use App\Enums\ReservationSource;
use App\Enums\SaleUnavailabilityReason;
use App\Models\FisheryAngler;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PermitPurchase;
use App\Models\Position;
use App\Models\Reservation;
use App\Models\ReservationServiceItem;
use App\Models\ReservationSlot;
use App\Services\AnglerDetails;
use App\Services\FishingDayCalendar;
use App\Services\Orders\OrderLifecycle;
use App\Services\Orders\OrderNumber;
use App\Services\Orders\OrderPermitRequest;
use App\Services\Orders\OrderPlacement;
use App\Services\Orders\OrderRequest;
use App\Services\Permits\PermitSale;
use App\Services\Permits\PermitSaleRequest;
use App\Services\Permits\PermitSalesCount;
use App\Services\PositionAvailability;
use App\Services\ServiceStock;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\OrderFixtures;
use Tests\Support\ReservationFixtures;
use Tests\Support\StayFixtures;

/**
 * Zamówienie i czasowa blokada zasobów (zadanie 074, ADR-036 opcja A).
 *
 * Kalendarz odniesienia jak w testach rezerwacji: doba 15:00 → 15:00 (Warszawa), sezon 2026,
 * „dziś" = 01.04.2026 12:00, blokada 15 + 15 minut.
 */
beforeEach(function () {
    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:00', 'Europe/Warsaw'));
    config(['orders.hold_minutes' => 15, 'orders.payment_extension_minutes' => 15]);
});

afterEach(function () {
    Date::setTestNow();
});

test('an order is created awaiting payment together with the hold and nothing the fishery could see', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $permit = OrderFixtures::permit($fishery);
    $angler = OrderFixtures::angler();

    $order = OrderFixtures::place($angler, $fishery, OrderFixtures::stay($position), [$permit]);

    expect($order->status)->toBe(OrderStatus::AwaitingPayment)
        ->and($order->number)->toMatch('/^2026\/['.OrderNumber::ALPHABET.']{6}$/')
        ->and($order->user_id)->toBe($angler->id)
        ->and($order->fishery_angler_id)->toBeNull()
        ->and($order->total_cents)->toBe(14000 + 45000)
        ->and($order->hold_expires_at->toIso8601String())->toBe('2026-04-01T10:15:00+00:00')
        ->and($order->items)->toHaveCount(2);

    $stay = $order->items->firstWhere('kind', OrderItemKind::Reservation);
    $bought = $order->items->firstWhere('kind', OrderItemKind::Permit);

    expect($stay->amount_cents)->toBe(14000)
        ->and($stay->position_id)->toBe($position->id)
        ->and($stay->first_night_on->toDateString())->toBe('2026-05-13')
        ->and($stay->nights)->toBe(2)
        ->and($stay->snapshot['terms']['total_cents'])->toBe(14000)
        ->and($stay->snapshot['terms']['price_breakdown']['nights'])->toHaveCount(2)
        ->and($stay->snapshot['terms']['contact_snapshot']['email'])->toBe('wedkarz@example.com')
        ->and($stay->snapshot['terms']['exceptions'])->toBe([])
        ->and($stay->snapshot['slots'])->toHaveCount(2)
        ->and($bought->amount_cents)->toBe(45000)
        ->and($bought->long_term_permit_id)->toBe($permit->id)
        ->and($bought->snapshot['permit_name'])->toBe('Roczne 2026')
        ->and($bought->snapshot['covered_fishery_ids'])->toBe([$fishery->id]);

    // Blokada: sloty należą do pozycji zamówienia i wygasają razem z nim.
    $slots = ReservationSlot::query()->orderBy('starts_at')->get();

    expect($slots)->toHaveCount(2)
        ->and($slots[0]->order_item_id)->toBe($stay->id)
        ->and($slots[0]->reservation_id)->toBeNull()
        ->and($slots[0]->hold_expires_at->equalTo($order->hold_expires_at))->toBeTrue();

    // Do opłacenia łowisko nie widzi wędkarza: ani relacji, ani rezerwacji, ani pozwolenia (R52, ADR-036).
    expect(Reservation::query()->count())->toBe(0)
        ->and(PermitPurchase::query()->count())->toBe(0)
        ->and(FisheryAngler::query()->count())->toBe(0);
});

test('a second order for the same term is refused and writes nothing', function () {
    [$fishery, $position] = OrderFixtures::shop();
    OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position));

    $second = OrderFixtures::attempt(OrderFixtures::angler('inny@example.com'), $fishery, OrderFixtures::stay($position, '2026-05-14', 2));

    expect($second->succeeded)->toBeFalse()
        ->and($second->problem)->toBe(OrderProblem::StayRefused)
        ->and($second->booking?->reason)->toBe(SaleUnavailabilityReason::HeldByOnlineOrder)
        ->and($second->booking?->night?->toDateString())->toBe('2026-05-14')
        ->and(Order::query()->count())->toBe(1)
        ->and(ReservationSlot::query()->count())->toBe(2);
});

test('the order locks the account and the position row before it reads and writes occupancy', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $angler = OrderFixtures::angler();
    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = strtolower($query->sql);
    });

    OrderFixtures::place($angler, $fishery, OrderFixtures::stay($position));

    $index = fn (callable $matches) => collect($queries)->search($matches);
    $userLock = $index(fn (string $sql): bool => str_contains($sql, 'from `users`') && str_contains($sql, 'for update'));
    $positionLock = $index(fn (string $sql): bool => str_contains($sql, 'from `positions`') && str_contains($sql, 'for update'));
    $slotRead = $index(fn (string $sql): bool => str_starts_with($sql, 'select') && str_contains($sql, 'from `reservation_slots`'));
    $slotWrite = $index(fn (string $sql): bool => str_starts_with($sql, 'insert into `reservation_slots`'));

    expect($userLock)->not->toBeFalse()
        ->and($userLock)->toBeLessThan($positionLock)
        ->and($positionLock)->toBeLessThan($slotRead)
        ->and($slotRead)->toBeLessThan($slotWrite);
});

test('an account has at most one pending order — a new one abandons the previous and frees its hold', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $angler = OrderFixtures::angler();
    $first = OrderFixtures::place($angler, $fishery, OrderFixtures::stay($position, '2026-05-13', 2));

    // Ten sam termin: poprzednia blokada tego konta zwalnia się w tej samej transakcji.
    $second = OrderFixtures::place($angler, $fishery, OrderFixtures::stay($position, '2026-05-14', 2));

    expect($first->fresh()->status)->toBe(OrderStatus::Abandoned)
        ->and($first->fresh()->abandoned_at)->not->toBeNull()
        ->and($second->status)->toBe(OrderStatus::AwaitingPayment)
        ->and($second->number)->not->toBe($first->number)
        ->and(Order::query()->where('user_id', $angler->id)->where('status', OrderStatus::AwaitingPayment->value)->count())->toBe(1)
        ->and(ReservationSlot::query()->pluck('order_item_id')->unique()->all())->toBe([$second->items[0]->id]);
});

test('a refused new order leaves the previous order and its hold untouched', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $angler = OrderFixtures::angler();
    $first = OrderFixtures::place($angler, $fishery, OrderFixtures::stay($position));
    ReservationFixtures::book($position, '2026-06-10', 2);

    $refused = OrderFixtures::attempt($angler, $fishery, OrderFixtures::stay($position, '2026-06-10', 2));

    expect($refused->booking?->reason)->toBe(SaleUnavailabilityReason::Occupied)
        ->and($first->fresh()->status)->toBe(OrderStatus::AwaitingPayment)
        ->and(ReservationSlot::query()->whereNotNull('order_item_id')->count())->toBe(2);
});

test('the operator can not book a held term, not even with an exception reason, and learns until when', function () {
    [$fishery, $position] = OrderFixtures::shop();
    OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position));

    $outcome = ReservationFixtures::attempt($position, '2026-05-13', 1, ['exceptionReason' => 'Stały klient']);

    expect($outcome->succeeded)->toBeFalse()
        ->and($outcome->reason)->toBe(SaleUnavailabilityReason::HeldByOnlineOrder)
        ->and($outcome->heldUntil?->format('H:i e'))->toBe('12:15 Europe/Warsaw')
        ->and($outcome->message())->toContain('12:15')
        ->and(Reservation::query()->count())->toBe(0);

    $availability = new PositionAvailability($position->fresh());

    expect($availability->availability('2026-05-13')->reason)->toBe(SaleUnavailabilityReason::HeldByOnlineOrder)
        ->and($availability->isOccupied('2026-05-13'))->toBeTrue()
        ->and($availability->isOccupied('2026-05-15'))->toBeFalse()
        ->and(SaleUnavailabilityReason::HeldByOnlineOrder->isOccupancy())->toBeTrue();
});

test('a reservation wins over a hold as the reason of occupancy', function () {
    [, $position] = OrderFixtures::shop();
    ReservationFixtures::book($position, '2026-05-13', 1);

    $availability = new PositionAvailability($position->fresh());

    expect($availability->occupancyReason('2026-05-13'))->toBe(SaleUnavailabilityReason::Occupied)
        ->and($availability->heldUntil('2026-05-13'))->toBeNull();
});

test('the hold stops counting when its time passes and the write path removes it', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $order = OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position));

    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:15:01', 'Europe/Warsaw'));

    // Rozstrzyga czas (R114): harmonogram jeszcze nie przebiegł, a termin już jest wolny.
    expect($order->fresh()->status)->toBe(OrderStatus::AwaitingPayment)
        ->and($order->fresh()->isHolding())->toBeFalse()
        ->and((new PositionAvailability($position->fresh()))->isOccupied('2026-05-13'))->toBeFalse();

    $reservation = ReservationFixtures::book($position, '2026-05-13', 2);

    expect($reservation->slots()->count())->toBe(2)
        ->and(ReservationSlot::query()->whereNotNull('order_item_id')->count())->toBe(0);
});

test('reservations:expire turns overdue orders into expired and frees their rows, exactly once', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $service = ReservationFixtures::service($fishery, $position, ['available_count' => 2]);
    $order = OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position, services: [$service->id => 1]));
    $fresh = OrderFixtures::place(OrderFixtures::angler('inny@example.com'), $fishery, OrderFixtures::stay($position, '2026-06-01', 1));

    $this->artisan('reservations:expire')->expectsOutputToContain('Expired orders: 0.')->assertSuccessful();
    expect($order->fresh()->status)->toBe(OrderStatus::AwaitingPayment);

    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:16', 'Europe/Warsaw'));
    $fresh->update(['hold_expires_at' => now()->addMinutes(5)]);

    $this->artisan('reservations:expire')->expectsOutputToContain('Expired orders: 1.')->assertSuccessful();

    expect($order->fresh()->status)->toBe(OrderStatus::Expired)
        ->and($order->fresh()->expired_at)->not->toBeNull()
        ->and($fresh->fresh()->status)->toBe(OrderStatus::AwaitingPayment)
        ->and(ReservationSlot::query()->where('order_item_id', $order->items[0]->id)->count())->toBe(0)
        ->and(ReservationServiceItem::query()->where('order_item_id', $order->items[0]->id)->count())->toBe(0)
        ->and(app(OrderLifecycle::class)->expire($order))->toBeFalse();

    $this->artisan('reservations:expire')->expectsOutputToContain('Expired orders: 0.')->assertSuccessful();
});

test('held service units count against the stock, also when another reservation is being changed (R112)', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $other = Position::factory()->create(['fishery_id' => $fishery->id, 'status' => PositionStatus::Available]);
    $service = ReservationFixtures::service($fishery, $position, ['available_count' => 1]);
    $other->additionalServices()->attach($service->id, ['is_required' => false]);
    $existing = ReservationFixtures::book($other, '2026-06-01', 1);

    $order = OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position, services: [$service->id => 1]));
    $nights = (new FishingDayCalendar($fishery))->daysBetween('2026-05-13', '2026-05-15');

    expect($order->items[0]->serviceItems()->count())->toBe(1)
        ->and($order->items[0]->snapshot['terms']['services'][0]['service_id'])->toBe($service->id)
        ->and(ServiceStock::remaining($service->fresh(), $nights))->toBe(0)
        // Pułapka `!=` na kolumnie z NULL-ami: zmieniana rezerwacja nie może zgubić blokady.
        ->and(ServiceStock::remaining($service->fresh(), $nights, $existing->id))->toBe(0);

    $refused = ReservationFixtures::attempt($other, '2026-05-13', 1, ['services' => [$service->id => 1]]);

    expect($refused->problem)->toBe(BookingProblem::ServiceLimitExceeded);

    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:16', 'Europe/Warsaw'));

    expect(ServiceStock::remaining($service->fresh(), $nights))->toBe(1)
        ->and(ReservationFixtures::attempt($other, '2026-05-13', 1, ['services' => [$service->id => 1]])->succeeded)->toBeTrue();
});

test('a held permit takes a place in the sales limit until the hold expires', function () {
    [$fishery] = OrderFixtures::shop();
    $permit = OrderFixtures::permit($fishery, ['sales_limit' => 1]);
    $order = OrderFixtures::place(OrderFixtures::angler(), $fishery, permits: [$permit]);
    $sale = fn () => (new PermitSale)->sell(new PermitSaleRequest($fishery->fresh(), $permit->fresh(), new AnglerDetails('Jan Kowalski', 'jan@example.com'), ReservationSource::Operator));

    expect(PermitSalesCount::held($permit))->toBe(1)
        ->and(PermitSalesCount::held($permit, excludingOrderId: $order->id))->toBe(0)
        ->and(PermitSalesCount::limitReached($permit))->toBeTrue()
        ->and(PermitSalesCount::heldLabel($permit, $fishery))->toContain('12:15')
        ->and($sale()->problem)->toBe(PermitSaleProblem::SalesLimitReached);

    $second = OrderFixtures::attempt(OrderFixtures::angler('inny@example.com'), $fishery, permits: [$permit]);

    expect($second->problem)->toBe(OrderProblem::PermitRefused)
        ->and($second->permitProblem)->toBe(PermitSaleProblem::SalesLimitReached)
        ->and($second->message())->toBe(PermitSaleProblem::SalesLimitReached->label());

    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:16', 'Europe/Warsaw'));

    expect(PermitSalesCount::held($permit))->toBe(0)
        ->and(PermitSalesCount::heldLabel($permit, $fishery))->toBeNull()
        ->and($sale()->succeeded)->toBeTrue();
});

test('the permit item follows the sale rules of the permit: scope, season, child name and guardian', function () {
    [$fishery] = OrderFixtures::shop();
    [$elsewhere] = OrderFixtures::shop();
    $angler = OrderFixtures::angler();

    $foreign = OrderFixtures::attempt($angler, $fishery, permits: [OrderFixtures::permit($elsewhere)]);
    $ended = OrderFixtures::attempt($angler, $fishery, permits: [OrderFixtures::permit($fishery, ['valid_from' => '2025-01-01', 'valid_to' => '2025-12-31'])]);
    $child = OrderFixtures::permit($fishery, ['is_for_child' => true, 'name' => 'Dziecko 2026']);
    $nameless = OrderFixtures::attempt($angler, $fishery, permits: [$child]);
    $unguarded = OrderFixtures::attempt($angler, $fishery, permits: [new OrderPermitRequest($child, 'Staś Wędkarz')]);

    expect($foreign->permitProblem)->toBe(PermitSaleProblem::PermitInactive)
        ->and($ended->permitProblem)->toBe(PermitSaleProblem::SeasonOver)
        ->and($nameless->permitProblem)->toBe(PermitSaleProblem::ChildNameRequired)
        ->and($unguarded->permitProblem)->toBe(PermitSaleProblem::GuardianWithoutPermit)
        ->and(Order::query()->count())->toBe(0);
});

test('the angler channel takes no operator exceptions — a blocked term is refused', function () {
    [$fishery, $position] = OrderFixtures::shop();
    StayFixtures::blockSale($fishery, $position, '2026-05-13', '2026-05-14');

    $outcome = OrderFixtures::attempt(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position));

    expect($outcome->problem)->toBe(OrderProblem::StayRefused)
        ->and($outcome->booking?->reason)->toBe(SaleUnavailabilityReason::SaleBlocked)
        ->and(Order::query()->count())->toBe(0)
        ->and(ReservationSlot::query()->count())->toBe(0);
});

test('online purchase needs working payments, a published fishery, public availability and a company', function (array $state, ?string $environment) {
    [$fishery, $position] = OrderFixtures::shop();

    // Produkcja bez konfiguracji płatności = płatności wyłączone (075 R65).
    if ($environment !== null) {
        app()->detectEnvironment(fn (): string => $environment);
    }

    $fishery->forceFill($state)->saveQuietly();

    $outcome = OrderFixtures::attempt(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position));

    expect($outcome->problem)->toBe(OrderProblem::OnlineSaleUnavailable)
        ->and(Order::query()->count())->toBe(0);
})->with([
    'payments off' => [[], 'production'],
    'not published' => [['published_at' => null], null],
    'no public availability' => [['public_availability_enabled' => false], null],
    'no company' => [['company_id' => null], null],
]);

test('an empty order and a position of another fishery are refused', function () {
    [$fishery] = OrderFixtures::shop();
    [, $foreign] = OrderFixtures::shop();
    $angler = OrderFixtures::angler();

    expect(OrderFixtures::attempt($angler, $fishery)->problem)->toBe(OrderProblem::Empty)
        ->and(OrderFixtures::attempt($angler, $fishery, OrderFixtures::stay($foreign))->problem)->toBe(OrderProblem::ForeignItem);
});

test('starting the payment extends the hold once, by the configured minutes from the original deadline', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $order = OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position));
    $lifecycle = app(OrderLifecycle::class);

    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:10', 'Europe/Warsaw'));
    $started = $lifecycle->beginPayment($order, ['regulations' => 7]);

    expect($started->succeeded)->toBeTrue()
        ->and($order->fresh()->hold_expires_at->toIso8601String())->toBe('2026-04-01T10:30:00+00:00')
        ->and($order->fresh()->hold_extended_at)->not->toBeNull()
        ->and($order->fresh()->documents)->toBe(['regulations' => 7])
        ->and(ReservationSlot::query()->get()->every(fn (ReservationSlot $slot): bool => $slot->hold_expires_at->toIso8601String() === '2026-04-01T10:30:00+00:00'))->toBeTrue();

    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:20', 'Europe/Warsaw'));
    $lifecycle->beginPayment($order);

    expect($order->fresh()->hold_expires_at->toIso8601String())->toBe('2026-04-01T10:30:00+00:00')
        ->and((new PositionAvailability($position->fresh()))->isOccupied('2026-05-13'))->toBeTrue();

    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:31', 'Europe/Warsaw'));

    expect($lifecycle->beginPayment($order)->problem)->toBe(OrderProblem::HoldExpired);
});

test('changing the choice abandons the order and frees the hold at once', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $permit = OrderFixtures::permit($fishery, ['sales_limit' => 1]);
    $order = OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position), [$permit]);
    $lifecycle = app(OrderLifecycle::class);

    expect($lifecycle->abandon($order)->succeeded)->toBeTrue()
        ->and($order->fresh()->status)->toBe(OrderStatus::Abandoned)
        ->and(ReservationSlot::query()->count())->toBe(0)
        ->and(PermitSalesCount::limitReached($permit))->toBeFalse()
        ->and($lifecycle->abandon($order)->problem)->toBe(OrderProblem::NotAwaitingPayment)
        ->and($lifecycle->beginPayment($order)->problem)->toBe(OrderProblem::NotAwaitingPayment);
});

test('the order number has no confusing characters and survives the trip through the address', function () {
    expect(strlen(OrderNumber::ALPHABET))->toBe(31)
        ->and(OrderNumber::ALPHABET)->not->toMatch('/[01OIL]/')
        ->and(OrderNumber::generate())->toMatch('/^2026\/['.OrderNumber::ALPHABET.']{6}$/')
        ->and(OrderNumber::toRoute('2027/K7Q2XM'))->toBe('2027-K7Q2XM')
        ->and(OrderNumber::fromRoute('2027-K7Q2XM'))->toBe('2027/K7Q2XM')
        ->and(OrderNumber::fromRoute('2027-K7Q2X0'))->toBeNull()
        ->and(OrderNumber::fromRoute('2027/K7Q2XM'))->toBeNull()
        ->and(OrderNumber::fromRoute("2027-K7Q2XM' or 1=1"))->toBeNull();

    [$fishery, $position] = OrderFixtures::shop();
    $order = OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position));

    expect(Order::findByRouteNumber($order->routeNumber())?->id)->toBe($order->id)
        ->and(Order::findByRouteNumber('2026-AAAAAA'))->toBeNull()
        ->and(Order::findByRouteNumber('nonsense'))->toBeNull();
});

test('the database refuses an occupancy row with no owner or with two owners', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $order = OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position));
    $reservation = ReservationFixtures::book($position, '2026-06-10', 1);
    $row = ['position_id' => $position->id, 'slot_type' => 'fishing_day', 'starts_at' => '2026-07-01 13:00:00', 'ends_at' => '2026-07-02 13:00:00'];

    expect(fn () => DB::table('reservation_slots')->insert($row))->toThrow(QueryException::class)
        ->and(fn () => DB::table('reservation_slots')->insert($row + ['reservation_id' => $reservation->id, 'order_item_id' => $order->items[0]->id]))->toThrow(QueryException::class)
        ->and(fn () => DB::table('reservation_service_items')->insert(['additional_service_id' => ReservationFixtures::service($fishery, $position)->id, 'quantity' => 1, 'starts_at' => $row['starts_at'], 'ends_at' => $row['ends_at']]))->toThrow(QueryException::class);
});

test('orders are logged in their own retained channel', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $order = OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position));
    app(OrderLifecycle::class)->abandon($order);

    $entries = Activity::query()->where('log_name', Order::LOG_NAME)->where('subject_type', Order::class)->where('subject_id', $order->id)->orderBy('id')->get();
    $last = $entries->last();

    expect(CleanActivityLogKeepingRetained::RETAINED_LOGS)->toContain(Order::LOG_NAME)
        ->and($entries->first()->event)->toBe('created')
        ->and($last->attribute_changes['attributes']['status'])->toBe(OrderStatus::Abandoned->value)
        ->and($last->attribute_changes['old']['status'])->toBe(OrderStatus::AwaitingPayment->value)
        ->and(Activity::query()->where('log_name', Order::LOG_NAME)->where('subject_type', OrderItem::class)->exists())->toBeTrue();
});

/*
 * Poprawka po przeglądzie bezpieczeństwa (R264): limit nowych zamówień — zamówienie blokuje zasoby bez opłaty.
 */

test('an account may start a limited number of orders an hour; refusals do not use the limit', function () {
    config(['orders.limits.per_account_per_hour' => 2]);
    [$fishery, $position] = OrderFixtures::shop();
    $angler = OrderFixtures::angler();
    ReservationFixtures::book($position, '2026-06-10', 2);

    // Odmowa z reguł sprzedaży nie zużywa limitu.
    expect(OrderFixtures::attempt($angler, $fishery, OrderFixtures::stay($position, '2026-06-10', 2))->succeeded)->toBeFalse();

    OrderFixtures::place($angler, $fishery, OrderFixtures::stay($position, '2026-05-13'));
    $last = OrderFixtures::place($angler, $fishery, OrderFixtures::stay($position, '2026-05-20'));

    $refused = OrderFixtures::attempt($angler, $fishery, OrderFixtures::stay($position, '2026-05-27'));

    expect($refused->succeeded)->toBeFalse()
        ->and($refused->problem)->toBe(OrderProblem::TooManyOrders)
        ->and($refused->message())->toBe(OrderProblem::TooManyOrders->label())
        // Odmowa niczego nie zapisuje i nie porzuca zamówienia oczekującego.
        ->and($last->fresh()->status)->toBe(OrderStatus::AwaitingPayment)
        ->and(Order::query()->count())->toBe(2);

    // Inne konto ma własny licznik; po godzinie limit konta wraca.
    expect(OrderFixtures::attempt(OrderFixtures::angler('drugi@example.com'), $fishery, OrderFixtures::stay($position, '2026-05-27'))->succeeded)->toBeTrue();

    $this->travel(61)->minutes();

    expect(OrderFixtures::attempt($angler, $fishery, OrderFixtures::stay($position, '2026-06-03'))->succeeded)->toBeTrue();
});

test('one address may start a limited number of orders an hour across accounts', function () {
    config(['orders.limits.per_ip_per_hour' => 2]);
    [$fishery, $position] = OrderFixtures::shop();
    $attempt = fn (string $email, string $date, string $ip) => app(OrderPlacement::class)->place(new OrderRequest(
        OrderFixtures::angler($email), $fishery->fresh(), OrderFixtures::stay($position, $date), [], $ip,
    ));

    expect($attempt('a@example.com', '2026-05-13', '203.0.113.5')->succeeded)->toBeTrue()
        ->and($attempt('b@example.com', '2026-05-20', '203.0.113.5')->succeeded)->toBeTrue()
        ->and($attempt('c@example.com', '2026-05-27', '203.0.113.5')->problem)->toBe(OrderProblem::TooManyOrders)
        ->and($attempt('d@example.com', '2026-05-27', '198.51.100.7')->succeeded)->toBeTrue();
});
