<?php

namespace Tests\Feature;

use App\Enums\AnglerLinkStatus;
use App\Enums\BookingProblem;
use App\Enums\ConfirmationSource;
use App\Enums\HolderPriceMode;
use App\Enums\OrderItemKind;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PermitHolding;
use App\Enums\PositionStatus;
use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Enums\SaleUnavailabilityReason;
use App\Filament\Resources\FisheryResource\Pages\ManageReservations;
use App\Models\Fishery;
use App\Models\FisheryAngler;
use App\Models\Order;
use App\Models\PermitPurchase;
use App\Models\Position;
use App\Models\Reservation;
use App\Models\ReservationSlot;
use App\Models\User;
use App\Services\AdditionalServiceSync;
use App\Services\AmountFormatter;
use App\Services\AnglerLinking;
use App\Services\AnglerReservationView;
use App\Services\Orders\OrderPermitRequest;
use App\Services\Orders\OrderPlacement;
use App\Services\Orders\OrderRequest;
use App\Services\Orders\StayConfigurator;
use App\Services\Orders\StayPurchaseState;
use App\Services\Permits\PermitEntitlements;
use App\Services\PortalRoutes;
use App\Services\PositionPermitRequirement;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\Support\OrderFixtures;
use Tests\Support\ReservationFixtures;
use Tests\Support\StayFixtures;

/**
 * Rezerwacja przez wędkarza (zadanie 076): przycisk „Rezerwuj" w kalendarzu portalu, konfigurator (stan w adresie,
 * pozwolenia, usługi, cena), zamówienie z pobytem, realizacja pozycji rezerwacji po płatności atrapą, „pozwolenie
 * przyszłe" (R145), blokada rezygnacji z rezerwacji opłaconej online (R142) i kanał bez wyjątków operatora (R148).
 *
 * „Dziś" = 01.04.2026 12:00 (Warszawa); łowisko z fixtur: doba 15:00, stawka 70 zł; pobyt wzorcowy 13–15.05 (2 doby,
 * 140 zł); rodzaj pozwolenia z fixtur: sezon 01.05–31.12.2026, 450 zł.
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
 * @param  array<string, mixed>  $overrides
 */
function state076(Position $position, array $overrides = []): StayPurchaseState
{
    return new StayPurchaseState(...array_merge([
        'position' => (int) $position->getKey(),
        'from' => '2026-05-13',
        'nights' => 2,
    ], $overrides));
}

/**
 * @param  array<string, mixed>  $overrides
 */
function stayUrl076(Fishery $fishery, Position $position, array $overrides = [], string $locale = 'pl'): string
{
    return PortalRoutes::stayPurchaseUrl($fishery, state076($position, $overrides), $locale);
}

/**
 * „Dalej — podsumowanie" — POST zalogowanego konta z polami technicznymi formularza.
 *
 * @param  array<string, mixed>  $overrides
 * @param  array<string, mixed>  $extra
 */
function book076(User $angler, Fishery $fishery, Position $position, array $overrides = [], array $extra = []): TestResponse
{
    return test()->actingAs($angler)->post(
        route(PortalRoutes::stayPurchaseRouteName('pl').'.store', ['fishery' => $fishery->slug]),
        [...array_merge(['position' => $position->getKey(), 'from' => '2026-05-13', 'nights' => 2], $overrides), ...$extra],
    );
}

function orderPage076(string $page, Order $order): string
{
    return PortalRoutes::orderUrl($page, $order->routeNumber(), 'pl');
}

/** „Przejdź do płatności" i „Zapłać" na stronie atrapy. */
function payDemo076(User $angler, Order $order): void
{
    test()->actingAs($angler)->post(orderPage076('payment', $order), ['consents' => []])
        ->assertRedirect(orderPage076('demo-payment', $order));
    test()->actingAs($angler)->post(route(PortalRoutes::orderRouteName('demo-payment', 'pl').'.pay', ['order' => $order->routeNumber()]))
        ->assertRedirect(orderPage076('status', $order));
}

// ---------------------------------------------------------------------------------------------------------------
// Ścieżka od końca do końca
// ---------------------------------------------------------------------------------------------------------------

test('the angler books a stay: configurator, order, summary, demo payment, reservation in the account and at the operator', function () {
    [$fishery, $position, $owner] = OrderFixtures::shop();
    $angler = OrderFixtures::angler();
    $url = stayUrl076($fishery, $position);

    // Gość widzi wybór i cenę bez logowania (073 R36); „Dalej" zastępuje wejście do logowania.
    $guest = $this->get($url)
        ->assertOk()
        ->assertSee('data-stay-purchase', false)
        ->assertSee('data-stay-sign-in', false)
        ->assertDontSee('data-stay-next', false)
        ->assertSee(AmountFormatter::forVisitor(14000, $fishery->currency?->name));

    // Trasa ma `no-store` (dane konta w podglądzie); strona z komponentem Livewire dokłada własne dyrektywy (080).
    expect($guest->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');

    expect(Order::query()->count())->toBe(0)->and(ReservationSlot::query()->count())->toBe(0);

    $this->actingAs($angler)->get($url)->assertOk()->assertSee('data-stay-next', false)->assertSee('data-stay-night', false);

    $response = book076($angler, $fishery, $position);
    $order = Order::query()->with('items')->sole();

    $response->assertRedirect(orderPage076('summary', $order));

    expect($order->status)->toBe(OrderStatus::AwaitingPayment)
        ->and($order->total_cents)->toBe(14000)
        ->and($order->items)->toHaveCount(1)
        ->and($order->items[0]->kind)->toBe(OrderItemKind::Reservation)
        // Do opłacenia: blokada stanowiska bez rezerwacji i bez relacji z łowiskiem (ADR-036).
        ->and(ReservationSlot::query()->whereNull('reservation_id')->count())->toBe(2)
        ->and(Reservation::query()->count())->toBe(0)
        ->and(FisheryAngler::query()->count())->toBe(0);

    $this->actingAs($angler)->get(orderPage076('summary', $order))->assertOk()->assertSee($position->name)->assertSee('data-summary-pay', false);

    payDemo076($angler, $order);

    $reservation = Reservation::query()->with(['angler', 'terms'])->sole();

    expect($order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and($reservation->status)->toBe(ReservationStatus::Confirmed)
        ->and($reservation->payment_status)->toBe(PaymentStatus::Paid)
        ->and($reservation->confirmation_source)->toBe(ConfirmationSource::Payment)
        ->and($reservation->confirmed_at)->not->toBeNull()
        ->and($reservation->source)->toBe(ReservationSource::Online)
        ->and($reservation->created_by)->toBe($angler->id)
        ->and($reservation->fishery_id)->toBe($fishery->id)
        ->and($reservation->position_id)->toBe($position->id)
        ->and($reservation->first_night_on->toDateString())->toBe('2026-05-13')
        ->and($reservation->nights)->toBe(2)
        ->and($reservation->permit_purchase_id)->toBeNull()
        ->and($reservation->terms->total_cents)->toBe(14000)
        ->and($reservation->terms->permit)->toBeNull()
        // Wiersze blokady przeszły na rezerwację — żadnego ponownego zapisu zajętości.
        ->and(ReservationSlot::query()->where('reservation_id', $reservation->id)->count())->toBe(2)
        ->and(ReservationSlot::query()->count())->toBe(2)
        // Pierwsza rezerwacja tworzy relację z łowiskiem, od razu połączoną z kontem.
        ->and($reservation->angler->status)->toBe(AnglerLinkStatus::Linked)
        ->and($reservation->angler->user_id)->toBe($angler->id)
        ->and($order->items()->sole()->reservation_id)->toBe($reservation->id);

    $this->actingAs($angler)->get(PortalRoutes::accountUrl('reservations', 'pl'))->assertOk()->assertSee($fishery->name);
    $this->actingAs($angler)->get(PortalRoutes::accountUrl('reservation', 'pl', $reservation->id))
        ->assertOk()
        ->assertSee('data-resign-blocked', false);

    Filament::setCurrentPanel('owner');
    $this->actingAs($owner);
    Livewire::test(ManageReservations::class, ['record' => $fishery->getKey()])->assertCanSeeTableRecords([$reservation]);
});

test('the term bought by one angler is taken for the next one, with a neutral message', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $angler = OrderFixtures::angler();
    $other = OrderFixtures::angler('inny@example.com');

    payDemo076($angler, OrderFixtures::place($angler, $fishery, OrderFixtures::stay($position)));

    $this->actingAs($other)->get(stayUrl076($fishery, $position))
        ->assertOk()
        ->assertSee('data-stay-refusal', false)
        ->assertDontSee('data-stay-next', false)
        ->assertDontSee('data-stay-price', false);

    book076($other, $fishery, $position)->assertRedirect(stayUrl076($fishery, $position))->assertSessionHas('order_notice');

    expect(Order::query()->where('user_id', $other->id)->count())->toBe(0);
});

/**
 * Zakup online działa także w łowisku, które nie pokazuje zajętości (`OnlineSale::availableIn()`). Wędkarz nie widział
 * tam terminu jako wolnego, więc odmowa nie może mówić o wyścigu („właśnie zajęty") — brzmienie ma jeden dom:
 * `StayConfiguration::occupiedNotice()`.
 */
test('a taken term is refused in the words that fit what the angler could see', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $angler = OrderFixtures::angler();
    $other = OrderFixtures::angler('inny@example.com');

    payDemo076($angler, OrderFixtures::place($angler, $fishery, OrderFixtures::stay($position)));

    // Zajętość pokazywana: kalendarz pokazywał termin jako wolny jeszcze przed chwilą.
    book076($other, $fishery, $position)
        ->assertSessionHas('order_notice', 'Ten termin został właśnie zajęty. Wróć do kalendarza i wybierz inny.');

    $fishery->update(['public_availability_enabled' => false]);

    // Zajętość ukryta: podgląd niczego nie zdradza („Dalej" jest), odmawia dopiero zapis zamówienia — neutralnie.
    $this->actingAs($other)->get(stayUrl076($fishery, $position))
        ->assertOk()
        ->assertSee('data-stay-next', false)
        ->assertDontSee('data-stay-refusal', false);

    book076($other, $fishery, $position)
        ->assertRedirect(stayUrl076($fishery, $position))
        ->assertSessionHas('order_notice', 'Ten termin nie jest dostępny. Wróć do kalendarza i wybierz inny.');

    expect(Order::query()->where('user_id', $other->id)->count())->toBe(0);
});

// ---------------------------------------------------------------------------------------------------------------
// Stanowisko z wymogiem pozwolenia — pozwolenie z tego samego zamówienia (R145)
// ---------------------------------------------------------------------------------------------------------------

test('a position requiring a permit is booked with a permit bought in the same order, at the holder price', function () {
    [$fishery, $position] = OrderFixtures::shop(['holder_price_mode' => HolderPriceMode::Percent->value, 'holder_discount' => 50.00]);
    $angler = OrderFixtures::angler();
    $annual = OrderFixtures::permit($fishery);
    $cheap = OrderFixtures::permit($fishery, ['name' => 'Tanie', 'price' => 200]);
    PositionPermitRequirement::sync($position, [$annual->id, $cheap->id]);

    // Dwa pasujące rodzaje: nic nie jest zaznaczone, ceny nie ma, „Dalej" czeka na wybór (073 R38).
    $this->actingAs($angler)->get(stayUrl076($fishery, $position))
        ->assertOk()
        ->assertSee('data-permit-choice', false)
        ->assertSee('data-permit-option="'.$annual->id.'"', false)
        ->assertSee('data-permit-option="'.$cheap->id.'"', false)
        ->assertSee('data-stay-needs-permit', false)
        ->assertDontSee('data-stay-next', false);

    book076($angler, $fishery, $position)->assertRedirect(stayUrl076($fishery, $position))->assertSessionHas('order_notice');
    expect(Order::query()->count())->toBe(0);

    // Bez pozwolenia zamówienie też odmawia — konfigurator niczego nie rozstrzyga.
    expect(OrderFixtures::attempt($angler, $fishery, OrderFixtures::stay($position))->succeeded)->toBeFalse();

    // Z wybranym pozwoleniem: cena posiadacza (−50%) i pozwolenie w sumie.
    $this->actingAs($angler)->get(stayUrl076($fishery, $position, ['permit' => $cheap->id]))
        ->assertOk()
        ->assertSee('data-stay-permit-line', false)
        ->assertSee('data-stay-next', false)
        ->assertSee(AmountFormatter::forVisitor(7000 + 20000, $fishery->currency?->name));

    $response = book076($angler, $fishery, $position, ['permit' => $cheap->id]);
    $order = Order::query()->with('items')->sole();

    $response->assertRedirect(orderPage076('summary', $order));

    expect($order->total_cents)->toBe(27000)
        ->and($order->items)->toHaveCount(2)
        ->and(PermitPurchase::query()->count())->toBe(0);

    payDemo076($angler, $order);

    $purchase = PermitPurchase::query()->sole();
    $reservation = Reservation::query()->with(['terms', 'angler'])->sole();

    expect($purchase->long_term_permit_id)->toBe($cheap->id)
        ->and($reservation->permit_purchase_id)->toBe($purchase->id)
        ->and($reservation->terms->permit['purchase_id'] ?? $reservation->terms->permit['id'] ?? null)->toBe($purchase->id)
        ->and($reservation->terms->total_cents)->toBe(7000)
        ->and($reservation->fishery_angler_id)->toBe($purchase->fishery_angler_id)
        ->and($reservation->angler->status)->toBe(AnglerLinkStatus::Linked)
        ->and(FisheryAngler::query()->count())->toBe(1);
});

test('the only matching permit is preselected and a holder gets the permit picked by the system', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $angler = OrderFixtures::angler();
    $annual = OrderFixtures::permit($fishery);
    PositionPermitRequirement::sync($position, [$annual->id]);

    // Jedyne pasujące jest zaznaczone (R38) — gość od razu widzi cenę z pozwoleniem.
    $this->get(stayUrl076($fishery, $position))
        ->assertOk()
        ->assertSee('data-permit-choice', false)
        ->assertSee('data-stay-permit-line', false)
        ->assertSee(AmountFormatter::forVisitor(14000 + 45000, $fishery->currency?->name));

    payDemo076($angler, OrderFixtures::place($angler, $fishery, null, [$annual]));
    $purchase = PermitPurchase::query()->sole();

    // Po zalogowaniu okazuje się posiadaczem: pozwolenie z adresu znika z komunikatem (R146), system dobiera posiadane (R39).
    $this->actingAs($angler)->get(stayUrl076($fishery, $position, ['permit' => $annual->id]))
        ->assertOk()
        ->assertSee('data-permit-dropped', false)
        ->assertSee('data-permit-used="'.$purchase->id.'"', false)
        ->assertDontSee('data-permit-choice', false)
        ->assertDontSee('data-stay-permit-line', false)
        ->assertSee('data-stay-next', false);

    // Podmieniony POST z pozwoleniem nie tworzy zamówienia — wędkarz najpierw widzi nowy wybór.
    book076($angler, $fishery, $position, ['permit' => $annual->id])
        ->assertRedirect(stayUrl076($fishery, $position))
        ->assertSessionHas('order_notice');
    expect(Order::query()->where('status', OrderStatus::AwaitingPayment->value)->count())->toBe(0);

    book076($angler, $fishery, $position);
    $order = Order::query()->where('status', OrderStatus::AwaitingPayment->value)->with('items')->sole();
    expect($order->items)->toHaveCount(1)->and($order->total_cents)->toBe(14000);

    payDemo076($angler, $order);

    expect(Reservation::query()->sole()->permit_purchase_id)->toBe($purchase->id);
});

test('a holder with an exhausted limit is refused and gets no permits to buy', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $angler = OrderFixtures::angler();
    $annual = OrderFixtures::permit($fishery, ['max_active_reservations' => 1]);
    $other = OrderFixtures::permit($fishery, ['name' => 'Inne', 'price' => 100]);
    PositionPermitRequirement::sync($position, [$annual->id, $other->id]);

    payDemo076($angler, OrderFixtures::place($angler, $fishery, OrderFixtures::stay($position), [$annual]));
    expect(Reservation::query()->count())->toBe(1);

    $next = ['from' => '2026-05-20'];

    $this->actingAs($angler)->get(stayUrl076($fishery, $position, $next))
        ->assertOk()
        ->assertSee('data-stay-refusal', false)
        ->assertSee('Roczne 2026')
        ->assertDontSee('data-permit-choice', false)
        ->assertDontSee('data-stay-next', false);

    // Dokładany inny rodzaj nie obchodzi limitu posiadanego pozwolenia (073 R40) — ani w podglądzie, ani w zamówieniu.
    book076($angler, $fishery, $position, [...$next, 'permit' => $other->id])->assertSessionHas('order_notice');

    $outcome = app(OrderPlacement::class)->place(new OrderRequest(
        $angler,
        $fishery->fresh(),
        OrderFixtures::stay($position, '2026-05-20'),
        [new OrderPermitRequest($other)],
    ));

    expect($outcome->succeeded)->toBeFalse()
        ->and($outcome->booking?->reason)->toBe(SaleUnavailabilityReason::PermitLimitReached)
        ->and(Order::query()->where('status', OrderStatus::AwaitingPayment->value)->count())->toBe(0);
});

test('a service requiring a permit is blocked until a permit is chosen', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $angler = OrderFixtures::angler();
    $annual = OrderFixtures::permit($fishery);
    $cheap = OrderFixtures::permit($fishery, ['name' => 'Tanie', 'price' => 200]);
    PositionPermitRequirement::sync($position, [$annual->id, $cheap->id]);
    $boat = ReservationFixtures::service($fishery, $position, ['name' => 'Łódka RC']);
    AdditionalServiceSync::syncRequiredPermits($boat, [$annual->id]);
    $wood = ReservationFixtures::service($fishery, $position, ['name' => 'Drewno']);

    $blocked = StayConfigurator::configure($fishery, state076($position, ['services' => [$boat->id => 1, $wood->id => 2]]), $angler);

    // Bez pozwolenia usługa z wymogiem wypada z wyboru; zwykła zostaje.
    expect($blocked->state->services)->toBe([$wood->id => 2])
        ->and($blocked->needsPermitChoice())->toBeTrue();

    $this->actingAs($angler)->get(stayUrl076($fishery, $position))->assertOk()->assertSee('data-service-blocked', false);

    // Pozwolenie innego rodzaju niż wymagany przez usługę jej nie odblokowuje; właściwe — tak (R41).
    $wrong = StayConfigurator::configure($fishery, state076($position, ['services' => [$boat->id => 1], 'permit' => $cheap->id]), $angler);
    $right = StayConfigurator::configure($fishery, state076($position, ['services' => [$boat->id => 1], 'permit' => $annual->id]), $angler);

    expect($wrong->state->services)->toBe([])
        ->and($right->state->services)->toBe([$boat->id => 1])
        ->and($right->canOrder())->toBeTrue()
        ->and($right->totalCents())->toBe(14000 + 4000 + 45000);

    $this->actingAs($angler)->get(stayUrl076($fishery, $position, ['permit' => $annual->id]))->assertOk()->assertDontSee('data-service-blocked', false);

    book076($angler, $fishery, $position, ['services' => [$boat->id => 1], 'permit' => $annual->id]);
    $order = Order::query()->sole();
    payDemo076($angler, $order);

    expect($order->total_cents)->toBe(63000)
        ->and(Reservation::query()->sole()->serviceItems()->count())->toBe(1);
});

/**
 * Zużycie egzemplarzy usługi to cudze rezerwacje i blokady — też zajętość (046). Łowisko, które jej nie pokazuje,
 * nie zdradza w konfiguratorze, że ktoś wziął łódkę w tych dobach: usługa wygląda jak wolna, pole przyjmuje limit
 * łowiska, a brak egzemplarzy odrzuca dopiero zapis zamówienia.
 */
test('the units of a service taken by others stay hidden when the fishery hides its occupancy', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $other = Position::factory()->create(['fishery_id' => $fishery->id, 'status' => PositionStatus::Available]);
    $boat = ReservationFixtures::service($fishery, $position, ['name' => 'Łódka RC', 'available_count' => 2]);
    $other->additionalServices()->attach($boat->id, ['is_required' => false]);
    $next = OrderFixtures::angler();
    $withBoat = ['services' => [$boat->id => 1]];

    // Linia usługi na stronie konfiguratora drugiego stanowiska — tak, jak widzi ją gość.
    $line = function () use ($fishery, $other, $boat): string {
        preg_match('/data-service="'.$boat->id.'".*?<\/li>/s', (string) $this->get(stayUrl076($fishery, $other))->assertOk()->getContent(), $match);

        return $match[0] ?? '';
    };

    expect($line())->toContain('max="2"')->not->toContain('data-service-blocked');

    // Obie łódki zarezerwowane na te same doby na sąsiednim stanowisku.
    ReservationFixtures::book($position, '2026-05-13', 2, ['services' => [$boat->id => 2]]);

    // Zajętość pokazywana: usługa stoi z powodem i wypada z wyboru.
    expect($line())->toContain('data-service-blocked')->not->toContain('max="2"')
        ->and(StayConfigurator::configure($fishery->fresh(), state076($other, $withBoat), $next)->state->services)->toBe([]);

    $fishery->update(['public_availability_enabled' => false]);

    // Zajętość ukryta: usługa wygląda jak wolna, a pole przyjmuje limit łowiska, nie stan z tych dób.
    $hidden = StayConfigurator::configure($fishery->fresh(), state076($other, $withBoat), $next);

    expect($line())->toContain('max="2"')->not->toContain('data-service-blocked')
        ->and($hidden->state->services)->toBe([$boat->id => 1])
        ->and($hidden->canOrder())->toBeTrue();

    // Brak egzemplarzy odrzuca dopiero „Dalej", pod blokadą wiersza usługi — zamówienie nie powstaje.
    book076($next, $fishery, $other, $withBoat)
        ->assertRedirect(stayUrl076($fishery, $other, $withBoat))
        ->assertSessionHas('order_notice', 'W tych dobach nie zostało tyle egzemplarzy tej usługi');

    expect(Order::query()->count())->toBe(0);

    // Bez łódki ten sam termin przechodzi.
    book076($next, $fishery, $other)->assertSessionMissing('order_notice');

    expect(Order::query()->count())->toBe(1);
});

// ---------------------------------------------------------------------------------------------------------------
// Kanał wędkarza: bez wyjątków operatora i ceny uzgodnionej (R148)
// ---------------------------------------------------------------------------------------------------------------

test('operator exceptions and an agreed price are out of reach of the angler channel', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $angler = OrderFixtures::angler();
    StayFixtures::blockSale($fishery, $position, '2026-05-13', '2026-05-14');

    $forged = [
        'exception_reason' => 'Znajomy właściciela',
        'exceptionReason' => 'Znajomy właściciela',
        'service_exception_reason' => 'Znajomy właściciela',
        'agreed_total_cents' => 100,
        'agreedTotalCents' => 100,
        'agreed_price' => 1,
        'source' => 'operator',
        'payment_status' => 'paid',
    ];

    // Termin poza sprzedażą: podmienione pola wyjątku nie przepychają rezerwacji.
    book076($angler, $fishery, $position, [], $forged)->assertRedirect(stayUrl076($fishery, $position))->assertSessionHas('order_notice');

    expect(Order::query()->count())->toBe(0)->and(ReservationSlot::query()->count())->toBe(0);

    // Termin w sprzedaży: cena z cennika, nie „uzgodniona".
    book076($angler, $fishery, $position, ['from' => '2026-05-20'], $forged);
    $order = Order::query()->with('items')->sole();

    expect($order->total_cents)->toBe(14000)
        ->and($order->items[0]->snapshot['terms']['exception_reason'] ?? null)->toBeNull()
        ->and($order->items[0]->snapshot['terms']['agreed_total_cents'] ?? null)->toBeNull();

    payDemo076($angler, $order);

    expect(Reservation::query()->sole()->source)->toBe(ReservationSource::Online)
        ->and(Reservation::query()->sole()->terms->total_cents)->toBe(14000);
});

// ---------------------------------------------------------------------------------------------------------------
// Rezygnacja z rezerwacji opłaconej online (R142)
// ---------------------------------------------------------------------------------------------------------------

test('a reservation paid online can not be cancelled by the angler', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $angler = OrderFixtures::angler();

    payDemo076($angler, OrderFixtures::place($angler, $fishery, OrderFixtures::stay($position)));
    $reservation = Reservation::query()->sole();

    expect(AnglerReservationView::canResign($reservation))->toBeFalse()
        ->and(AnglerReservationView::resignBlockedMessage($reservation))->toBe(BookingProblem::OnlineResignation->label())
        ->and((new AnglerLinking)->resign($reservation)->problem)->toBe(BookingProblem::OnlineResignation);

    $page = PortalRoutes::accountUrl('reservation', 'pl', $reservation->id);

    $this->actingAs($angler)->get($page)->assertOk()->assertSee('data-resign-blocked', false)->assertSee(BookingProblem::OnlineResignation->label());
    $this->actingAs($angler)->get(PortalRoutes::accountUrl('resign', 'pl', $reservation->id))->assertRedirect($page);
    $this->actingAs($angler)->post(PortalRoutes::accountUrl('resign', 'pl', $reservation->id), ['reason' => 'Nie jadę'])
        ->assertRedirect($page)
        ->assertSessionHas('account_notice', BookingProblem::OnlineResignation->label());

    expect($reservation->fresh()->status)->toBe(ReservationStatus::Confirmed);
});

// ---------------------------------------------------------------------------------------------------------------
// Wejście: przycisk w kalendarzu, logowanie, adresy
// ---------------------------------------------------------------------------------------------------------------

test('the calendar offers "Book" only in a fishery with online sale — in the panel of the selected stay', function () {
    [$fishery, $position] = OrderFixtures::shop();
    // „Rezerwuj" jest w panelu zaznaczenia (080, R284): adres niesie zaznaczony pobyt, a przycisk — dokładnie ten zakres.
    $selected = PortalRoutes::fisheryUrl($fishery, 'pl').'?tydzien=2026-05-11&st='.$position->id.'&od=2026-05-13&doby=2';

    $this->get(PortalRoutes::fisheryUrl($fishery, 'pl').'?tydzien=2026-05-11')->assertOk()->assertDontSee('data-calendar-book', false);

    $this->get($selected)
        ->assertOk()
        ->assertSee('data-calendar-book', false)
        ->assertSee('/pl/rezerwuj/'.$fishery->slug.'?st='.$position->id.'&amp;od=2026-05-13&amp;doby=2', false);

    // Bez firmy (odbiorcy płatności) zakup online nie działa — kalendarz i zaznaczenie zostają, przycisku nie ma.
    $fishery->update(['company_id' => null]);

    $this->get($selected)->assertOk()->assertSee('data-selection-panel', false)->assertDontSee('data-calendar-book', false);
    $this->get(stayUrl076($fishery, $position))->assertNotFound();
});

test('a guest goes to log in and comes back to the configurator; the order needs a verified account', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $url = stayUrl076($fishery, $position, ['anglers' => 2]);
    $signIn = fn (array $extra = []): string => route(PortalRoutes::stayPurchaseRouteName('pl').'.sign-in', [
        'fishery' => $fishery->slug, ...state076($position, ['anglers' => 2])->toQuery('pl'), ...$extra,
    ]);

    $this->get($signIn())->assertRedirect(route('login'))->assertSessionHas('url.intended', $url);
    $this->get($signIn(['register' => 1]))->assertRedirect(route('register'));

    // Gość nie tworzy zamówienia.
    $this->post(route(PortalRoutes::stayPurchaseRouteName('pl').'.store', ['fishery' => $fishery->slug]), ['position' => $position->id, 'from' => '2026-05-13'])
        ->assertRedirect(route('login'));

    $unverified = User::factory()->unverified()->create();

    $this->actingAs($unverified)->get($url)->assertOk()->assertSee('data-stay-verify', false)->assertDontSee('data-stay-next', false);
    book076($unverified, $fishery, $position)->assertRedirect(route('verification.notice'));

    expect(Order::query()->count())->toBe(0);
});

test('the state lives in the address under language-dependent names and survives the language switch', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $wood = ReservationFixtures::service($fishery, $position, ['name' => 'Drewno']);
    $overrides = ['anglers' => 2, 'companions' => 1, 'services' => [$wood->id => 2]];
    $position->update(['max_anglers' => 2, 'max_people' => 4]);

    $pl = stayUrl076($fishery, $position, $overrides);
    $en = stayUrl076($fishery, $position, $overrides, 'en');

    expect($pl)->toContain('/pl/rezerwuj/'.$fishery->slug)->toContain('od=2026-05-13')->toContain('doby=2')->toContain('lowiacych=2')
        ->and($en)->toContain('/en/book/'.$fishery->slug)->toContain('from=2026-05-13')->toContain('nights=2')->toContain('anglers=2');

    $this->get($pl)->assertOk()->assertSee(e($en), false);
    $this->get($en)->assertOk()->assertSee(e($pl), false)->assertSee('Update the price')->assertDontSee('Przelicz cenę');

    // Kształt pilnuje stan: śmieci spadają do wartości domyślnych, a obsada do pojemności stanowiska.
    $state = StayPurchaseState::fromQuery(['st' => $position->id.'x', 'od' => '2026-02-31', 'doby' => '999', 'lowiacych' => '-1', 'uslugi' => ['x' => 1, $wood->id => 0]], 'pl');

    expect($state->position)->toBeNull()
        ->and($state->from)->toBeNull()
        ->and($state->nights)->toBe(StayPurchaseState::MAX_NIGHTS)
        ->and($state->anglers)->toBe(1)
        ->and($state->services)->toBe([])
        ->and(StayConfigurator::configure($fishery, state076($position, ['anglers' => 9, 'companions' => 9]))->state->anglers)->toBe(2)
        ->and(StayConfigurator::configure($fishery, state076($position, ['anglers' => 9, 'companions' => 9]))->state->companions)->toBe(2);

    // Bez stanowiska albo daty — powrót do kalendarza; cudze stanowisko nie istnieje dla tego łowiska.
    [, $foreign] = OrderFixtures::shop();
    $calendar = PortalRoutes::fisheryUrl($fishery, 'pl').'#'.PortalRoutes::CALENDAR_ANCHOR['pl'];

    $this->get(route(PortalRoutes::stayPurchaseRouteName('pl'), ['fishery' => $fishery->slug]))->assertRedirect($calendar);
    $this->get(stayUrl076($fishery, $foreign))->assertRedirect($calendar);
});

test('"change the choice" abandons the order and goes back to the configurator with the choice kept', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $angler = OrderFixtures::angler();
    $annual = OrderFixtures::permit($fishery);
    PositionPermitRequirement::sync($position, [$annual->id]);
    $wood = ReservationFixtures::service($fishery, $position, ['name' => 'Drewno']);
    $overrides = ['services' => [$wood->id => 2], 'permit' => $annual->id];

    book076($angler, $fishery, $position, $overrides);
    $order = Order::query()->sole();

    $this->actingAs($angler)->post(orderPage076('abandon', $order))->assertRedirect(stayUrl076($fishery, $position, $overrides));

    expect($order->fresh()->status)->toBe(OrderStatus::Abandoned)
        ->and(ReservationSlot::query()->count())->toBe(0);
});

// ---------------------------------------------------------------------------------------------------------------
// „Pozwolenie przyszłe" w regułach pozwoleń (R145)
// ---------------------------------------------------------------------------------------------------------------

test('a permit bought in the same order counts as held: requirement, holder price and limits', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $annual = OrderFixtures::permit($fishery, ['max_nights_per_month' => 2]);
    $summer = OrderFixtures::permit($fishery, ['name' => 'Letnie', 'valid_from' => '2026-06-01', 'valid_to' => '2026-08-31']);
    $child = OrderFixtures::permit($fishery, ['name' => 'Dziecięce', 'is_for_child' => true]);
    $resolve = fn (int $nights, array $purchasing, string $first = '2026-05-13') => PermitEntitlements::resolve(null, $position->fresh(), $first, $nights, purchasing: $purchasing);

    // Stanowisko bez wymogu: pozwolenie przyszłe daje cenę posiadacza; dziecięce i spoza sezonu pobytu — nie.
    expect($resolve(2, [])->offerHolding())->toBe(PermitHolding::of(false))
        ->and($resolve(2, [$annual])->future?->is($annual))->toBeTrue()
        ->and($resolve(2, [$annual])->offerHolding())->toBe(PermitHolding::of(true))
        ->and($resolve(2, [$annual])->permit)->toBeNull()
        ->and($resolve(2, [$child])->future)->toBeNull()
        ->and($resolve(2, [$summer])->future)->toBeNull()
        // Limit nowego pozwolenia liczy się od zera: 3 doby w miesiącu przekraczają limit 2.
        ->and($resolve(3, [$annual])->future)->toBeNull();

    PositionPermitRequirement::sync($position, [$annual->id]);

    expect($resolve(2, [])->refusal)->toBe(SaleUnavailabilityReason::PermitHoldersOnly)
        ->and($resolve(2, [$annual])->refusal)->toBeNull()
        ->and($resolve(2, [$annual])->heldPermitIds)->toBe([$annual->id])
        // Rodzaj niewymagany przez stanowisko wymogu nie spełnia.
        ->and($resolve(2, [$summer], '2026-06-10')->refusal)->toBe(SaleUnavailabilityReason::PermitHoldersOnly)
        ->and($resolve(3, [$annual])->refusal)->toBe(SaleUnavailabilityReason::PermitLimitReached);
});

// ---------------------------------------------------------------------------------------------------------------
// Poprawki po przeglądzie: odmowa z limitu wybranego pozwolenia, limit liczony z blokadami zamówień
// ---------------------------------------------------------------------------------------------------------------

test('a stay longer than the limit of the only permit to buy is refused with the permit name, not with "choose a permit"', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $angler = OrderFixtures::angler();
    $annual = OrderFixtures::permit($fishery, ['max_nights_per_month' => 1]);
    PositionPermitRequirement::sync($position, [$annual->id]);

    $refusal = 'Limit rezerwacji pozwolenia „Roczne 2026” nie pozwala na ten pobyt.';

    // Jedyne pasujące pozwolenie jest zaznaczone, a jego limit (1 doba w miesiącu) nie mieści 2 dób: wybór niczego
    // nie zmieni, więc ekran mówi, DLACZEGO nie da się zarezerwować, zamiast prosić o wybór już dokonany.
    $this->actingAs($angler)->get(stayUrl076($fishery, $position))
        ->assertOk()
        ->assertSee('data-stay-refusal', false)
        ->assertSee($refusal)
        ->assertDontSee('data-stay-needs-permit', false)
        ->assertDontSee('data-stay-next', false);

    $response = book076($angler, $fishery, $position, ['permit' => $annual->id]);

    $response->assertRedirect(stayUrl076($fishery, $position, ['permit' => $annual->id]));
    expect(session('order_notice'))->toContain($refusal)
        ->and(Order::query()->count())->toBe(0);

    // Pobyt mieszczący się w limicie przechodzi z tym samym pozwoleniem.
    $this->actingAs($angler)->get(stayUrl076($fishery, $position, ['nights' => 1]))
        ->assertOk()
        ->assertSee('data-stay-next', false)
        ->assertDontSee('data-stay-refusal', false);
});

test('a stay held by an online order counts in the limits of the permit until the hold ends', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $angler = OrderFixtures::angler();
    $annual = OrderFixtures::permit($fishery, ['max_active_reservations' => 1]);
    PositionPermitRequirement::sync($position, [$annual->id]);

    payDemo076($angler, OrderFixtures::place($angler, $fishery, null, [$annual]));
    $purchase = PermitPurchase::query()->with('angler')->sole();
    $person = (int) $purchase->angler->organization_angler_id;

    // Zamówienie w toku: pobyt 13–15.05 na posiadanym pozwoleniu, jeszcze nieopłacony.
    $order = OrderFixtures::place($angler, $fishery, OrderFixtures::stay($position));
    $resolve = fn (?int $excluding = null) => PermitEntitlements::resolve($person, $position->fresh(), '2026-05-20', 2, excludingOrdersOfUserId: $excluding);

    expect($order->items[0]->snapshot['permit_purchase_id'])->toBe($purchase->id)
        ->and(Reservation::query()->count())->toBe(0)
        // Wpis operatora (i każdy inny zapis) widzi limit „1 naraz" jako zajęty przez blokadę.
        ->and($resolve()->refusal)->toBe(SaleUnavailabilityReason::PermitLimitReached)
        ->and(ReservationFixtures::attempt($position, '2026-05-20', 2, ['angler' => $purchase->angler])->succeeded)->toBeFalse()
        // Podgląd konfiguratora pomija zamówienia własnego konta — nowe zamówienie i tak zamknie poprzednie.
        ->and($resolve((int) $angler->id)->refusal)->toBeNull()
        ->and($resolve((int) $angler->id)->permit?->id)->toBe($purchase->id);

    $this->actingAs($angler)->get(stayUrl076($fishery, $position, ['from' => '2026-05-20']))
        ->assertOk()
        ->assertSee('data-stay-next', false);

    // Po terminie blokady zamówienie niczego nie zajmuje — także w limicie.
    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:16', 'Europe/Warsaw'));

    expect($resolve()->refusal)->toBeNull();
});
