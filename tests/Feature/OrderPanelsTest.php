<?php

namespace Tests\Feature;

use App\Enums\ConfigurationChangeKind;
use App\Enums\OrderStatus;
use App\Filament\Resources\FisheryResource\Pages\ManageCalendar;
use App\Filament\Resources\OrderResource;
use App\Filament\Resources\OrderResource\Pages\ListOrders;
use App\Filament\Resources\PermitPurchaseResource\Pages\CreatePermitPurchase;
use App\Models\Order;
use App\Models\Position;
use App\Services\ConfigurationChange;
use App\Services\ConfigurationCollisionService;
use App\Services\Orders\OrderLifecycle;
use App\Services\PortalCalendar;
use App\Services\PortalFisheryPage;
use App\Services\ReservationCalendar;
use App\Services\SaleCalendar;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\OrderFixtures;

/**
 * Zamówienie w panelach i w portalu (zadanie 074): pasek blokady w kalendarzu operatora (R52), „Zajęte" w portalu
 * (R54), limit pozwoleń w formularzu operatora (R125), lista admina tylko do odczytu (R56, R123).
 *
 * „Dziś" = 01.04.2026 12:00 (Warszawa); blokada 15 + 15 minut, czyli do 12:15 z możliwym przedłużeniem do 12:30.
 */
beforeEach(function () {
    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:00', 'Europe/Warsaw'));
    config(['orders.hold_minutes' => 15, 'orders.payment_extension_minutes' => 15]);
});

afterEach(function () {
    Date::setTestNow();
});

test('the operator calendar shows the hold as its own bar with the order number and the deadline, without the angler', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $order = OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position, '2026-05-13', 2));

    $row = (new ReservationCalendar($fishery->fresh()))->grid(CarbonImmutable::parse('2026-05-11', 'Europe/Warsaw'), 7)->rows[0];

    expect($row->holds)->toHaveCount(1)
        ->and($row->bars)->toBe([])
        ->and($row->holds[0]->column)->toBe(2)
        // Od połowy dnia przyjazdu do połowy dnia wyjazdu: 13, 14 i 15 maja.
        ->and($row->holds[0]->span)->toBe(3)
        ->and($row->holds[0]->startsBefore)->toBeFalse()
        ->and($row->holds[0]->endsAfter)->toBeFalse()
        ->and($row->holds[0]->number())->toBe($order->number)
        ->and($row->holds[0]->until()?->format('H:i'))->toBe('12:15')
        ->and($row->holds[0]->mayExtendTo()?->format('H:i'))->toBe('12:30')
        ->and($row->holdsStartingAt(2))->toHaveCount(1)
        ->and($row->holdsStartingAt(3))->toBe([])
        ->and($row->holdOn(CarbonImmutable::parse('2026-05-14', 'Europe/Warsaw')))->not->toBeNull()
        // Dzień wyjazdu nie jest dobą blokady.
        ->and($row->holdOn(CarbonImmutable::parse('2026-05-15', 'Europe/Warsaw')))->toBeNull()
        // Zajętość doby zgłasza `PositionAvailability` — jak dla rezerwacji.
        ->and($row->cells[2]->occupied)->toBeTrue()
        ->and($row->cells[4]->occupied)->toBeFalse();

    // Po rozpoczęciu płatności blokada już się nie przedłuży.
    app(OrderLifecycle::class)->beginPayment($order->fresh());
    $held = (new ReservationCalendar($fishery->fresh()))->grid(CarbonImmutable::parse('2026-05-11', 'Europe/Warsaw'), 7)->rows[0]->holds[0];

    expect($held->until()?->format('H:i'))->toBe('12:30')
        ->and($held->mayExtendTo())->toBeNull();
});

test('a hold reaching outside the window is clipped like a reservation bar', function () {
    [$fishery, $position] = OrderFixtures::shop();
    OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position, '2026-05-16', 3));

    $first = (new ReservationCalendar($fishery->fresh()))->grid(CarbonImmutable::parse('2026-05-11', 'Europe/Warsaw'), 7)->rows[0]->holds[0];
    $second = (new ReservationCalendar($fishery->fresh()))->grid(CarbonImmutable::parse('2026-05-18', 'Europe/Warsaw'), 7)->rows[0]->holds[0];

    expect([$first->column, $first->span, $first->startsBefore, $first->endsAfter])->toBe([5, 2, false, true])
        ->and([$second->column, $second->span, $second->startsBefore, $second->endsAfter])->toBe([0, 2, true, false])
        ->and($first->coversNight(6))->toBeTrue()
        ->and($second->coversNight(0))->toBeTrue()
        ->and($second->coversNight(1))->toBeFalse();
});

test('an expired or abandoned hold is not a bar and frees the night in the calendar', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $order = OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position, '2026-05-13', 2));
    $grid = fn () => (new ReservationCalendar($fishery->fresh()))->grid(CarbonImmutable::parse('2026-05-11', 'Europe/Warsaw'), 7)->rows[0];

    // Czas decyduje (R114) — także zanim `reservations:expire` zamknie zamówienie.
    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:16', 'Europe/Warsaw'));

    expect($order->fresh()->status)->toBe(OrderStatus::AwaitingPayment)
        ->and($grid()->holds)->toBe([])
        ->and($grid()->cells[2]->occupied)->toBeFalse();

    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:00', 'Europe/Warsaw'));
    app(OrderLifecycle::class)->abandon($order->fresh());

    expect($grid()->holds)->toBe([]);
});

test('the holds cost one query for the whole grid, however many positions are held', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $others = Position::factory()->count(3)->create(['fishery_id' => $fishery->id, 'status' => 'available']);
    $queries = 0;
    DB::listen(function () use (&$queries): void {
        $queries++;
    });
    $count = function () use ($fishery, &$queries): int {
        app()->forgetScopedInstances();
        $model = $fishery->fresh();
        $queries = 0;
        (new ReservationCalendar($model))->grid(CarbonImmutable::parse('2026-05-11', 'Europe/Warsaw'), 14, offer: new SaleCalendar($model));

        return $queries;
    };

    OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position, '2026-05-13', 2));
    $one = $count();

    foreach ($others as $index => $other) {
        OrderFixtures::place(OrderFixtures::angler("w{$index}@example.com"), $fishery, OrderFixtures::stay($other, '2026-05-13', 2));
    }

    expect($count())->toBe($one);
});

test('the calendar page renders the hold bar, its legend entry and the explanation — and no legend without a hold', function () {
    [$fishery, $position, $owner] = OrderFixtures::shop();
    Filament::setCurrentPanel('owner');
    $this->actingAs($owner);
    // Okno kalendarza zaczyna się w bieżącym tygodniu — pobyt jutro.
    $angler = OrderFixtures::angler();

    Livewire::test(ManageCalendar::class, ['record' => $fishery->getKey()])
        ->assertDontSeeHtml('data-hold-legend')
        ->assertDontSeeHtml('data-hold-bar');

    $order = OrderFixtures::place($angler, $fishery, OrderFixtures::stay($position, '2026-04-02', 2));

    Livewire::test(ManageCalendar::class, ['record' => $fishery->getKey()])
        ->assertSeeHtml('data-hold-legend')
        ->assertSeeHtml('data-hold-bar="'.$order->items[0]->id.'"')
        ->assertSee(__('Online purchase in progress · until :time', ['time' => '12:15']))
        ->assertSee($order->number)
        ->assertSee(__('may extend to :time', ['time' => '12:30']))
        ->assertSee(__('The term is held for the time of payment. If the angler does not pay, it will be released automatically.'))
        // Do opłacenia łowisko nie wie, kto kupuje (R52, R57).
        ->assertDontSee($angler->name)
        ->assertDontSee($angler->email);
});

test('the portal shows a held night as booked, exactly like a reservation', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $rows = fn (): array => (new PortalCalendar(PortalFisheryPage::load($fishery->fresh()), ['tydzien' => '2026-05-11'], 'pl'))->rows();

    expect($rows()[0]['cells'][2]['state'])->not->toBe('occupied');

    $order = OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position, '2026-05-13', 2));
    app()->forgetScopedInstances();
    $cells = $rows()[0]['cells'];

    expect($cells[2]['state'])->toBe('occupied')
        ->and($cells[3]['state'])->toBe('occupied')
        ->and($cells[2]['text'])->toBe(__('Booked'))
        ->and(json_encode($rows()))->not->toContain($order->number);
});

test('configuration collision detection ignores holds (R126)', function () {
    [$fishery, $position] = OrderFixtures::shop();
    OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position, '2026-05-13', 2));

    $change = new ConfigurationChange(ConfigurationChangeKind::SaleBlock, $fishery->id, [$position->id], '2026-05-12', '2026-05-16', []);

    expect((new ConfigurationCollisionService)->affected($change))->toHaveCount(0);
});

test('the operator permit form shows places held by online purchases next to the sold ones (R125)', function () {
    [$fishery, , $owner] = OrderFixtures::shop();
    $permit = OrderFixtures::permit($fishery, ['sales_limit' => 5]);
    OrderFixtures::place(OrderFixtures::angler(), $fishery, permits: [$permit]);
    Filament::setCurrentPanel('owner');
    $this->actingAs($owner);

    Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test(CreatePermitPurchase::class)
        ->fillForm(['long_term_permit_id' => $permit->id])
        ->assertSee('0 / 5')
        ->assertSee(trans_choice(':count in an online purchase in progress (until :time)|:count in online purchases in progress (until :time)', 1, ['count' => 1, 'time' => '12:15']));
});

test('the admin sees the read-only list of orders with the items and the state', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $angler = OrderFixtures::angler();
    $abandoned = OrderFixtures::place($angler, $fishery, OrderFixtures::stay($position, '2026-05-20', 1));
    $order = OrderFixtures::place($angler, $fishery, OrderFixtures::stay($position, '2026-05-13', 2), [OrderFixtures::permit($fishery)]);
    Filament::setCurrentPanel('admin');
    $this->actingAs($this->createSuperAdmin());

    Livewire::test(ListOrders::class)
        // Także porzucone — wędkarz i łowisko ich nie widzą, admin tak (R57).
        ->assertCanSeeTableRecords([$order, $abandoned])
        ->assertSee($order->number)
        ->assertSee('Roczne 2026')
        ->assertSee(OrderStatus::AwaitingPayment->label().' · '.__('until :time', ['time' => '12:15']))
        ->assertSee(OrderStatus::Abandoned->label());

    $this->get(OrderResource::getUrl('index'))->assertOk();

    expect(OrderResource::canCreate())->toBeFalse()
        ->and(OrderResource::canEdit($order))->toBeFalse()
        ->and(OrderResource::canDelete($order))->toBeFalse()
        // Szczegóły (płatności i dziennik zdarzeń, zadanie 075) też są tylko do odczytu.
        ->and(array_keys(OrderResource::getPages()))->toBe(['index', 'view']);
});

test('orders are an admin-only resource: not in the owner panel and no policy path for the owner', function () {
    [$fishery, $position, $owner] = OrderFixtures::shop();
    $order = OrderFixtures::place(OrderFixtures::angler(), $fishery, OrderFixtures::stay($position));
    $admin = $this->createSuperAdmin();

    expect(Filament::getPanel('owner')->getResources())->not->toContain(OrderResource::class)
        ->and(Filament::getPanel('admin')->getResources())->toContain(OrderResource::class)
        ->and($owner->can('viewAny', Order::class))->toBeFalse()
        ->and($owner->can('view', $order))->toBeFalse()
        ->and($admin->can('viewAny', Order::class))->toBeTrue()
        ->and($admin->can('view', $order))->toBeTrue();

    // Zapisu nie otwiera żadne uprawnienie — zamówienie żyje wyłącznie przez usługi.
    foreach (['update', 'delete', 'forceDelete', 'restore', 'replicate'] as $ability) {
        expect($admin->can($ability, $order))->toBeFalse();
    }

    expect($admin->can('create', Order::class))->toBeFalse();

    $this->actingAs($owner)->get('/admin/orders')->assertForbidden();
});
