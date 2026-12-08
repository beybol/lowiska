<?php

namespace Tests\Feature;

use App\Enums\AnglerDataField;
use App\Enums\AnglerLinkStatus;
use App\Enums\ConfirmationSource;
use App\Enums\ConsentContext;
use App\Enums\DocumentType;
use App\Enums\OrderItemKind;
use App\Enums\OrderStatus;
use App\Enums\PermitPurchaseStatus;
use App\Enums\PermitSaleProblem;
use App\Enums\ReservationSource;
use App\Filament\Resources\FisheryResource\Pages\ManagePermitPurchases;
use App\Mail\OrderPaidMail;
use App\Mail\PermitNoticeMail;
use App\Mail\PermitRequestMail;
use App\Models\AnglerProfile;
use App\Models\ConsentEvent;
use App\Models\Document;
use App\Models\Fishery;
use App\Models\FisheryAngler;
use App\Models\LongTermPermit;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PermitPurchase;
use App\Models\User;
use App\Services\AmountFormatter;
use App\Services\AnglerLinking;
use App\Services\Orders\OrderConfirmation;
use App\Services\Orders\OrderPermitRequest;
use App\Services\Permits\PermitOffer;
use App\Services\Permits\PermitOfferCard;
use App\Services\Permits\PermitsForStay;
use App\Services\PortalRoutes;
use App\Services\PositionPermitRequirement;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\Support\OrderFixtures;

/**
 * Zakup pozwolenia przez wędkarza (zadanie 077): oferta w zakładce „Pozwolenia", strona zakupu, wspólne podsumowanie
 * zamówienia (dane wymagane, dokumenty, telefon — sprawdzane przez serwer), realizacja po płatności atrapą (relacja
 * `linked`, pozwolenie aktywne, źródło online) i dobór pozwoleń do stanowiska.
 *
 * „Dziś" = 01.04.2026 12:00 (Warszawa); blokada 15 + 15 minut; rodzaj z fixtur: sezon 01.05–31.12.2026, 450 zł.
 */
beforeEach(function () {
    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:00', 'Europe/Warsaw'));
    config(['orders.hold_minutes' => 15, 'orders.payment_extension_minutes' => 15]);
    Mail::fake();
});

afterEach(function () {
    Date::setTestNow();
});

function buyUrl077(Fishery $fishery, LongTermPermit $permit, ?LongTermPermit $guardian = null, string $locale = 'pl'): string
{
    return PortalRoutes::permitPurchaseUrl($fishery, (int) $permit->getKey(), $guardian?->getKey(), $locale);
}

function orderPage077(string $page, Order $order): string
{
    return PortalRoutes::orderUrl($page, $order->routeNumber(), 'pl');
}

/**
 * „Dalej" na stronie zakupu — POST zalogowanego konta.
 *
 * @param  array<string, mixed>  $extra
 */
function buy077(User $angler, Fishery $fishery, LongTermPermit $permit, array $extra = []): TestResponse
{
    return test()->actingAs($angler)->post(
        route(PortalRoutes::permitPurchaseRouteName('pl').'.store', ['fishery' => $fishery->slug]),
        ['permit' => $permit->getKey(), ...$extra],
    );
}

/**
 * „Przejdź do płatności" i „Zapłać" na stronie atrapy.
 *
 * @param  array<int|string, mixed>  $consents
 */
function payDemo077(User $angler, Order $order, array $consents = []): void
{
    test()->actingAs($angler)->post(orderPage077('payment', $order), ['consents' => $consents])
        ->assertRedirect(orderPage077('demo-payment', $order));
    test()->actingAs($angler)->post(route(PortalRoutes::orderRouteName('demo-payment', 'pl').'.pay', ['order' => $order->routeNumber()]))
        ->assertRedirect(orderPage077('status', $order));
}

function fisheryTerms077(Fishery $fishery, string $effectiveFrom = '2026-01-01'): Document
{
    return Document::factory()->create([
        'fishery_id' => $fishery->id,
        'type' => DocumentType::Terms,
        'title' => 'Regulamin łowiska',
        'effective_from' => $effectiveFrom,
        'required_at_registration' => true,
    ]);
}

// ---------------------------------------------------------------------------------------------------------------
// Oferta — zakładka „Pozwolenia" i linia w „Cenniku"
// ---------------------------------------------------------------------------------------------------------------

test('the permits tab shows the offer with price, season and scope, and the price list mentions it', function () {
    [$fishery] = OrderFixtures::shop();
    $permit = OrderFixtures::permit($fishery);
    OrderFixtures::permit($fishery, ['name' => 'Bez ceny', 'price' => null]);
    OrderFixtures::permit($fishery, ['name' => 'Wyłączone', 'is_active' => false]);
    OrderFixtures::permit($fishery, ['name' => 'Po sezonie', 'valid_from' => '2025-05-01', 'valid_to' => '2025-12-31']);
    $child = OrderFixtures::permit($fishery, ['name' => 'Dziecięce 2026', 'price' => 100, 'is_for_child' => true]);

    $response = $this->get(PortalRoutes::fisheryUrl($fishery, 'pl'));

    $response->assertOk()
        ->assertSee('data-tab-link="pozwolenia"', false)
        ->assertSee('data-tab-panel="pozwolenia"', false)
        ->assertSee('data-pricing-permits', false)
        ->assertSee('Roczne 2026')
        ->assertSee('01.05.2026 – 31.12.2026')
        ->assertSee($fishery->name)
        ->assertSee('Dziecięce 2026')
        ->assertSee(buyUrl077($fishery, $permit), false)
        ->assertDontSee('Bez ceny')
        ->assertDontSee('Wyłączone')
        ->assertDontSee('Po sezonie')
        ->assertDontSee('data-permit-last-units', false);

    $cards = PermitOffer::for($fishery);

    expect(array_map(fn (PermitOfferCard $card): int => (int) $card->permit->getKey(), $cards))->toBe([$permit->id, $child->id])
        ->and($cards[0]->priceCents)->toBe(45000)
        ->and(PortalRoutes::fisheryTabAnchor('permits', 'en'))->toBe('permits');
});

test('a fishery without an offer or without online purchase has no permits tab', function () {
    [$fishery] = OrderFixtures::shop();

    $this->get(PortalRoutes::fisheryUrl($fishery, 'pl'))
        ->assertOk()
        ->assertDontSee('data-tab-link="pozwolenia"', false)
        ->assertDontSee('data-pricing-permits', false);

    $permit = OrderFixtures::permit($fishery);
    // Bez firmy (odbiorcy płatności) zakupu online nie ma.
    $fishery->forceFill(['company_id' => null])->saveQuietly();

    $this->get(PortalRoutes::fisheryUrl($fishery, 'pl'))->assertOk()->assertDontSee('data-tab-link="pozwolenia"', false);
    $this->get(buyUrl077($fishery, $permit))->assertNotFound();
});

test('permits and stays are sold online without public availability — the switch only hides the booked nights', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $permit = OrderFixtures::permit($fishery);
    $angler = OrderFixtures::angler();
    $fishery->update(['public_availability_enabled' => false]);

    $this->get(PortalRoutes::fisheryUrl($fishery, 'pl'))->assertOk()->assertSee('data-tab-link="pozwolenia"', false);
    $this->actingAs($angler)->get(buyUrl077($fishery, $permit))->assertOk()->assertSee('data-permit-form', false);

    $order = OrderFixtures::place($angler, $fishery, null, [$permit]);
    payDemo077($angler, $order);

    $stay = OrderFixtures::attempt($angler, $fishery, OrderFixtures::stay($position));

    // Przełącznik nie jest warunkiem sprzedaży — rezerwacja online też przechodzi (decyzja autora, odwraca 074 R55).
    expect(PermitPurchase::query()->sole()->long_term_permit_id)->toBe($permit->id)
        ->and($stay->problem)->toBeNull()
        ->and($stay->succeeded)->toBeTrue();
});

test('an active permit for the next season is on sale, also to the holder of the current one', function () {
    [$fishery] = OrderFixtures::shop();
    $current = OrderFixtures::permit($fishery);
    $next = OrderFixtures::permit($fishery, ['name' => 'Roczne 2027', 'valid_from' => '2027-01-01', 'valid_to' => '2027-12-31']);
    $angler = OrderFixtures::angler();

    payDemo077($angler, OrderFixtures::place($angler, $fishery, null, [$current]));

    $states = collect(PermitOffer::for($fishery->fresh(), $angler))
        ->mapWithKeys(fn (PermitOfferCard $card): array => [$card->permit->name => $card->state])
        ->all();

    expect($states)->toBe(['Roczne 2026' => PermitOfferCard::OWNED, 'Roczne 2027' => PermitOfferCard::AVAILABLE]);

    payDemo077($angler, OrderFixtures::place($angler, $fishery, null, [$next]));

    expect(PermitPurchase::query()->pluck('long_term_permit_id')->sort()->values()->all())->toBe([$current->id, $next->id]);
});

test('the card says sold out with holds counted, last units at five or fewer, and owned for the holder', function () {
    [$fishery] = OrderFixtures::shop();
    $limited = OrderFixtures::permit($fishery, ['name' => 'Limit 1', 'sales_limit' => 1]);
    $few = OrderFixtures::permit($fishery, ['name' => 'Limit 5', 'sales_limit' => 5]);
    $many = OrderFixtures::permit($fishery, ['name' => 'Limit 6', 'sales_limit' => 6]);
    $angler = OrderFixtures::angler();
    $other = OrderFixtures::angler('inny@example.com');

    $states = fn (?User $user): array => collect(PermitOffer::for($fishery->fresh(), $user))
        ->mapWithKeys(fn (PermitOfferCard $card): array => [$card->permit->name => [$card->state, $card->lastUnits]])
        ->all();

    expect($states(null))->toBe([
        'Limit 1' => [PermitOfferCard::AVAILABLE, true],
        'Limit 5' => [PermitOfferCard::AVAILABLE, true],
        'Limit 6' => [PermitOfferCard::AVAILABLE, false],
    ]);

    // Zakup w toku innego wędkarza trzyma ostatnie miejsce (R134).
    $held = OrderFixtures::place($other, $fishery, null, [$limited]);

    expect($states($angler)['Limit 1'])->toBe([PermitOfferCard::SOLD_OUT, false]);

    $this->get(PortalRoutes::fisheryUrl($fishery, 'pl'))
        ->assertSee('data-permit-sold-out', false)
        ->assertSee('data-permit-last-units', false)
        ->assertDontSee(buyUrl077($fishery, $limited), false);

    payDemo077($other, $held);

    expect($states($other)['Limit 1'])->toBe([PermitOfferCard::OWNED, false])
        ->and($states($angler)['Limit 1'])->toBe([PermitOfferCard::SOLD_OUT, false]);

    $this->actingAs($other)->get(PortalRoutes::fisheryUrl($fishery, 'pl'))->assertSee('data-permit-owned', false);
    $this->actingAs($other)->get(buyUrl077($fishery, $limited))->assertOk()->assertSee('data-permit-unavailable', false)->assertDontSee('data-permit-form', false);

    expect($few->id)->not->toBe($many->id);
});

// ---------------------------------------------------------------------------------------------------------------
// Strona zakupu — gość, logowanie w połowie, utworzenie zamówienia
// ---------------------------------------------------------------------------------------------------------------

test('a guest sees the choice and is sent to login with the purchase address as the way back', function () {
    [$fishery] = OrderFixtures::shop();
    $permit = OrderFixtures::permit($fishery);

    $this->get(buyUrl077($fishery, $permit))
        ->assertOk()
        ->assertSee('Roczne 2026')
        ->assertSee('data-permit-sign-in', false)
        ->assertDontSee('data-permit-form', false);

    expect(Order::query()->count())->toBe(0)
        ->and(buyUrl077($fishery, $permit))->toContain('/pl/zakup-pozwolenia/'.$fishery->slug.'?pozwolenie='.$permit->id)
        ->and(buyUrl077($fishery, $permit, null, 'en'))->toContain('/en/buy-permit/'.$fishery->slug.'?permit='.$permit->id);

    $signIn = route(PortalRoutes::permitPurchaseRouteName('pl').'.sign-in', ['fishery' => $fishery->slug, 'pozwolenie' => $permit->id]);

    $this->get($signIn)->assertRedirect(route('login'))->assertSessionHas('url.intended', buyUrl077($fishery, $permit));
    $this->get($signIn.'&register=1')->assertRedirect(route('register'));

    // Zapis zamówienia bez konta — do logowania; bez rodzaju w adresie — do oferty.
    $this->post(route(PortalRoutes::permitPurchaseRouteName('pl').'.store', ['fishery' => $fishery->slug]), ['permit' => $permit->id])
        ->assertRedirect(route('login'));
    $this->get(route(PortalRoutes::permitPurchaseRouteName('pl'), ['fishery' => $fishery->slug, 'pozwolenie' => 999999]))
        ->assertRedirect(PortalRoutes::fisheryUrl($fishery, 'pl').'#pozwolenia');
    $this->get(buyUrl077($fishery, $permit, null, 'en'))->assertOk()->assertSee('Buy the permit');
});

test('an account without a confirmed address is asked to confirm it and cannot create an order', function () {
    [$fishery] = OrderFixtures::shop();
    $permit = OrderFixtures::permit($fishery);
    $angler = User::factory()->unverified()->create(['phone' => '+48500600700']);

    $this->actingAs($angler)->get(buyUrl077($fishery, $permit))->assertOk()->assertSee('data-permit-verify', false)->assertDontSee('data-permit-form', false);
    buy077($angler, $fishery, $permit)->assertRedirect(route('verification.notice'));

    expect(Order::query()->count())->toBe(0);
});

test('the angler buys a permit: order, summary, demo payment, active permit in the account and at the operator', function () {
    [$fishery, , $owner] = OrderFixtures::shop();
    $permit = OrderFixtures::permit($fishery);
    $angler = OrderFixtures::angler();

    $this->actingAs($angler)->get(buyUrl077($fishery, $permit))->assertOk()->assertSee('data-permit-form', false);

    $response = buy077($angler, $fishery, $permit);
    $order = Order::query()->with('items')->sole();

    $response->assertRedirect(orderPage077('summary', $order));

    expect($order->status)->toBe(OrderStatus::AwaitingPayment)
        ->and($order->total_cents)->toBe(45000)
        ->and($order->items)->toHaveCount(1)
        ->and($order->items[0]->kind)->toBe(OrderItemKind::Permit)
        // Do opłacenia łowisko nie widzi wędkarza: bez relacji i bez pozwolenia (ADR-036).
        ->and(FisheryAngler::query()->count())->toBe(0)
        ->and(PermitPurchase::query()->count())->toBe(0);

    $this->actingAs($angler)->get(orderPage077('summary', $order))
        ->assertOk()
        ->assertSee('data-demo-mode', false)
        ->assertSee('Roczne 2026')
        ->assertSee(AmountFormatter::forVisitor(45000, $order->currency))
        ->assertSee('12:15')
        ->assertSee('data-summary-pay', false)
        ->assertSee('data-summary-abandon', false)
        ->assertSee($fishery->company->name)
        ->assertSee(__('The right to withdraw from the contract does not apply'))
        ->assertHeader('Cache-Control', 'no-store, private');

    payDemo077($angler, $order);

    $order->refresh();
    $purchase = PermitPurchase::query()->with('angler')->sole();

    expect($order->status)->toBe(OrderStatus::Paid)
        ->and($purchase->status)->toBe(PermitPurchaseStatus::Active)
        ->and($purchase->source)->toBe(ReservationSource::Online)
        ->and($purchase->confirmation_source)->toBe(ConfirmationSource::Payment)
        ->and($purchase->confirmed_at)->not->toBeNull()
        ->and($purchase->number)->not->toBeNull()
        ->and($purchase->price_cents)->toBe(45000)
        ->and($purchase->created_by)->toBe($angler->id)
        ->and($purchase->fishery_id)->toBe($fishery->id)
        ->and($purchase->coveredFisheries()->pluck('fisheries.id')->all())->toBe([$fishery->id])
        ->and($purchase->angler->status)->toBe(AnglerLinkStatus::Linked)
        ->and($purchase->angler->user_id)->toBe($angler->id)
        ->and($purchase->angler->organization_angler_id)->not->toBeNull()
        ->and($order->fishery_angler_id)->toBe($purchase->fishery_angler_id)
        ->and($order->items()->sole()->permit_purchase_id)->toBe($purchase->id);

    // Wędkarz działa sam — bez maila z prośbą o potwierdzenie; wychodzi wyłącznie potwierdzenie zakupu (078 R67).
    Mail::assertNotSent(PermitRequestMail::class);
    Mail::assertNotSent(PermitNoticeMail::class);
    Mail::assertSent(OrderPaidMail::class, 1);

    $this->actingAs($angler)->get(PortalRoutes::accountUrl('permits', 'pl'))->assertOk()->assertSee('Roczne 2026');

    Filament::setCurrentPanel('owner');
    $this->actingAs($owner);
    Livewire::test(ManagePermitPurchases::class, ['record' => $fishery->getKey()])->assertCanSeeTableRecords([$purchase]);
});

// ---------------------------------------------------------------------------------------------------------------
// Odmowy reguł sprzedaży (062) w kanale wędkarza
// ---------------------------------------------------------------------------------------------------------------

test('the sales limit refuses the purchase, counting places held by purchases in progress', function () {
    [$fishery] = OrderFixtures::shop();
    $permit = OrderFixtures::permit($fishery, ['sales_limit' => 1]);
    $angler = OrderFixtures::angler();
    $other = OrderFixtures::angler('inny@example.com');

    OrderFixtures::place($other, $fishery, null, [$permit]);

    // Karta mówi „wyprzedane", więc strona nie tworzy zamówienia; reguła pod blokadą odmawia tak samo.
    buy077($angler, $fishery, $permit)->assertRedirect(buyUrl077($fishery, $permit))->assertSessionHas('order_notice', PermitSaleProblem::SalesLimitReached->label());

    expect(Order::query()->where('user_id', $angler->id)->count())->toBe(0)
        ->and(OrderFixtures::attempt($angler, $fishery, null, [$permit])->permitProblem)->toBe(PermitSaleProblem::SalesLimitReached);
});

test('one permit of a type per person: owned, and twice in one order', function () {
    [$fishery] = OrderFixtures::shop();
    $permit = OrderFixtures::permit($fishery);
    $angler = OrderFixtures::angler();

    // Dwa razy ten sam rodzaj w jednym zamówieniu (R194) — odmowa już przy tworzeniu zamówienia.
    expect(OrderFixtures::attempt($angler, $fishery, null, [$permit, $permit])->permitProblem)->toBe(PermitSaleProblem::AlreadyHolds)
        ->and(Order::query()->count())->toBe(0);

    payDemo077($angler, OrderFixtures::place($angler, $fishery, null, [$permit]));

    buy077($angler, $fishery, $permit)->assertRedirect(buyUrl077($fishery, $permit))->assertSessionHas('order_notice', PermitSaleProblem::AlreadyHolds->label());

    expect(PermitPurchase::query()->count())->toBe(1)
        ->and(Order::query()->count())->toBe(1);
});

test('a permit whose season has ended is not offered and cannot be ordered', function () {
    [$fishery] = OrderFixtures::shop();
    $past = OrderFixtures::permit($fishery, ['valid_from' => '2025-05-01', 'valid_to' => '2025-12-31']);
    $angler = OrderFixtures::angler();

    buy077($angler, $fishery, $past)->assertRedirect(PortalRoutes::fisheryUrl($fishery, 'pl').'#pozwolenia');

    expect(OrderFixtures::attempt($angler, $fishery, null, [$past])->permitProblem)->toBe(PermitSaleProblem::SeasonOver)
        ->and(Order::query()->count())->toBe(0);
});

test('a permit for a child needs the name of the child and a guardian with their own permit', function () {
    [$fishery] = OrderFixtures::shop();
    $own = OrderFixtures::permit($fishery);
    $child = OrderFixtures::permit($fishery, ['name' => 'Dziecięce 2026', 'price' => 100, 'is_for_child' => true]);
    $angler = OrderFixtures::angler();

    $this->actingAs($angler)->get(buyUrl077($fishery, $child))
        ->assertOk()
        ->assertSee('data-guardian-choice="'.$own->id.'"', false)
        ->assertSee('data-guardian-required', false);

    buy077($angler, $fishery, $child, ['child_name' => 'Jaś Wędkarz'])
        ->assertRedirect(buyUrl077($fishery, $child))
        ->assertSessionHas('order_notice', PermitSaleProblem::GuardianWithoutPermit->label());
    buy077($angler, $fishery, $child, ['guardian' => $own->id])
        ->assertRedirect(buyUrl077($fishery, $child, $own))
        ->assertSessionHas('order_notice', PermitSaleProblem::ChildNameRequired->label());

    expect(Order::query()->count())->toBe(0);
});

test('the guardian permit can be bought in the same order as the permit for a child', function () {
    [$fishery] = OrderFixtures::shop();
    // Rodzaj dla dziecka założony PRZED rodzajem opiekuna — reguły idą w kolejności realizacji, nie po id.
    $child = OrderFixtures::permit($fishery, ['name' => 'Dziecięce 2026', 'price' => 100, 'is_for_child' => true]);
    $own = OrderFixtures::permit($fishery);
    $angler = OrderFixtures::angler();

    $this->actingAs($angler)->get(buyUrl077($fishery, $child, $own))->assertOk()
        ->assertSee(AmountFormatter::forVisitor(55000, $fishery->currency?->name))
        ->assertDontSee('data-guardian-required', false);

    buy077($angler, $fishery, $child, ['guardian' => $own->id, 'child_name' => 'Jaś Wędkarz']);
    $order = Order::query()->with('items')->sole();

    expect($order->total_cents)->toBe(55000)
        ->and($order->items)->toHaveCount(2);

    $this->actingAs($angler)->get(orderPage077('summary', $order))->assertOk()->assertSee('Jaś Wędkarz')->assertSee(AmountFormatter::forVisitor(55000, $order->currency));

    payDemo077($angler, $order);

    $purchases = PermitPurchase::query()->orderBy('is_for_child')->get();

    expect($purchases)->toHaveCount(2)
        ->and($purchases[0]->long_term_permit_id)->toBe($own->id)
        ->and($purchases[1]->child_name)->toBe('Jaś Wędkarz')
        ->and($purchases[1]->status)->toBe(PermitPurchaseStatus::Active)
        ->and($purchases[1]->fishery_angler_id)->toBe($purchases[0]->fishery_angler_id)
        ->and(FisheryAngler::query()->count())->toBe(1);

    // Opiekun z własnym pozwoleniem kupuje kolejnemu dziecku już bez dokładania; to samo dziecko drugi raz — odmowa.
    $this->actingAs($angler)->get(buyUrl077($fishery, $child))->assertOk()->assertSee('data-guardian-owned', false);

    expect(OrderFixtures::attempt($angler, $fishery, null, [new OrderPermitRequest($child, 'jaś  wędkarz')])->permitProblem)->toBe(PermitSaleProblem::AlreadyHolds)
        ->and(OrderFixtures::attempt($angler, $fishery, null, [new OrderPermitRequest($child, 'Ola Wędkarz'), new OrderPermitRequest($child, 'Ola Wędkarz')])->permitProblem)->toBe(PermitSaleProblem::AlreadyHolds)
        ->and(OrderFixtures::attempt($angler, $fishery, null, [new OrderPermitRequest($child, 'Ola Wędkarz'), new OrderPermitRequest($child, 'Staś Wędkarz')])->succeeded)->toBeTrue();
});

// ---------------------------------------------------------------------------------------------------------------
// Podsumowanie — warunki płatności sprawdza serwer
// ---------------------------------------------------------------------------------------------------------------

test('missing data required by the fishery block the payment until completed, and are frozen on the permit', function () {
    [$fishery] = OrderFixtures::shop(['requires_card_number' => true]);
    $permit = OrderFixtures::permit($fishery);
    $angler = OrderFixtures::angler();
    $order = OrderFixtures::place($angler, $fishery, null, [$permit]);

    $this->actingAs($angler)->get(orderPage077('summary', $order))
        ->assertOk()
        ->assertSee('data-summary-details-form', false)
        ->assertSee('name="card_number"', false)
        ->assertSee('data-summary-incomplete', false);

    // Bezpośredni POST płatności z pominięciem formularza — odmowa, płatność się nie zaczyna.
    $this->actingAs($angler)->post(orderPage077('payment', $order))
        ->assertRedirect(orderPage077('summary', $order))
        ->assertSessionHasErrors('details');

    expect(Payment::query()->count())->toBe(0)
        ->and($order->fresh()->hold_extended_at)->toBeNull();

    $this->actingAs($angler)->post(orderPage077('details', $order), ['card_number' => ''])->assertSessionHasErrors('card_number');
    $this->actingAs($angler)->post(orderPage077('details', $order), ['card_number' => 'PZW-WA 12/34567'])
        ->assertRedirect(orderPage077('summary', $order))
        ->assertSessionHas('order_saved');

    expect(AnglerProfile::query()->where('user_id', $angler->id)->value('card_number'))->toBe('PZW-WA 12/34567');

    $this->actingAs($angler->fresh())->get(orderPage077('summary', $order))->assertOk()->assertDontSee('data-summary-details-form', false)->assertSee('PZW-WA 12/34567');

    payDemo077($angler->fresh(), $order);

    $purchase = PermitPurchase::query()->with('angler')->sole();

    expect($purchase->holder_card_number)->toBe('PZW-WA 12/34567')
        ->and($purchase->angler->getAttribute(AnglerDataField::CardNumber->sharedColumn()))->not->toBeNull();
});

test('an account without a phone number must add it on the summary before paying', function () {
    [$fishery] = OrderFixtures::shop();
    $permit = OrderFixtures::permit($fishery);
    $angler = User::factory()->create(['phone' => null]);
    $order = OrderFixtures::place($angler, $fishery, null, [$permit]);

    $this->actingAs($angler)->get(orderPage077('summary', $order))->assertOk()->assertSee('name="phone"', false);
    $this->actingAs($angler)->post(orderPage077('payment', $order))
        ->assertRedirect(orderPage077('summary', $order))
        ->assertSessionHasErrors('phone');

    expect(Payment::query()->count())->toBe(0);

    $this->actingAs($angler)->post(orderPage077('details', $order), ['phone' => '+48 600 700 800'])->assertRedirect(orderPage077('summary', $order));

    expect($angler->fresh()->phone)->toBe('+48 600 700 800');

    payDemo077($angler->fresh(), $order);

    expect(PermitPurchase::query()->sole()->angler->given_phone)->toBe('+48 600 700 800');
});

test('a direct payment POST without accepting the fishery documents is refused; acceptance is recorded once', function () {
    [$fishery] = OrderFixtures::shop();
    $permit = OrderFixtures::permit($fishery);
    $second = OrderFixtures::permit($fishery, ['name' => 'Nocne 2026', 'price' => 200]);
    $terms = fisheryTerms077($fishery);
    $angler = OrderFixtures::angler();
    $order = OrderFixtures::place($angler, $fishery, null, [$permit]);

    $this->actingAs($angler)->get(orderPage077('summary', $order))->assertOk()->assertSee('name="consents['.$terms->id.']"', false);

    $this->actingAs($angler)->post(orderPage077('payment', $order))
        ->assertRedirect(orderPage077('summary', $order))
        ->assertSessionHasErrors('consents.'.$terms->id);
    $this->actingAs($angler)->post(orderPage077('payment', $order), ['consents' => [$terms->id => '0']])
        ->assertSessionHasErrors('consents.'.$terms->id);

    expect(Payment::query()->count())->toBe(0)
        ->and(ConsentEvent::query()->count())->toBe(0)
        ->and($order->fresh()->documents)->toBeNull();

    payDemo077($angler, $order, [$terms->id => '1']);

    $event = ConsentEvent::query()->sole();

    expect($event->context)->toBe(ConsentContext::Purchase)
        ->and($event->document_id)->toBe($terms->id)
        ->and($event->user_id)->toBe($angler->id)
        ->and($event->fishery_id)->toBe($fishery->id)
        ->and($order->fresh()->documents)->toMatchArray([DocumentType::Terms->value => $terms->id])
        ->and($order->fresh()->status)->toBe(OrderStatus::Paid);

    // Ta sama wersja nie wraca przy kolejnym zakupie; nowa wersja — wraca.
    $next = OrderFixtures::place($angler, $fishery, null, [$second]);

    $this->actingAs($angler)->get(orderPage077('summary', $next))->assertOk()->assertDontSee('data-summary-documents', false);

    $newer = fisheryTerms077($fishery, '2026-03-01');

    $this->actingAs($angler)->get(orderPage077('summary', $next))->assertOk()->assertSee('name="consents['.$newer->id.']"', false);
    $this->actingAs($angler)->post(orderPage077('payment', $next))->assertSessionHasErrors('consents.'.$newer->id);
});

test('the order keeps the versions of the required documents only — the ones the account accepted', function () {
    [$fishery] = OrderFixtures::shop();
    $permit = OrderFixtures::permit($fishery);
    $terms = fisheryTerms077($fishery);
    // Dokument obowiązujący, ale niewymagany do zakupu: nikt go nie akceptuje, więc nie trafia do zamówienia.
    $privacy = Document::factory()->create([
        'fishery_id' => $fishery->id,
        'type' => DocumentType::PrivacyPolicy,
        'title' => 'Polityka prywatności łowiska',
        'effective_from' => '2026-01-01',
        'required_at_registration' => false,
    ]);
    $angler = OrderFixtures::angler();
    $order = OrderFixtures::place($angler, $fishery, null, [$permit]);

    $this->actingAs($angler)->get(orderPage077('summary', $order))->assertOk()
        ->assertSee('name="consents['.$terms->id.']"', false)
        ->assertDontSee('name="consents['.$privacy->id.']"', false);

    payDemo077($angler, $order, [$terms->id => '1']);

    $documents = $order->fresh()->documents;

    expect($documents)->toHaveKey(DocumentType::Terms->value, $terms->id)
        ->and($documents)->not->toHaveKey(DocumentType::PrivacyPolicy->value)
        ->and(in_array($privacy->id, $documents, true))->toBeFalse()
        ->and(ConsentEvent::query()->pluck('document_id')->all())->toBe([$terms->id]);

    // Potwierdzenie zakupu (mail) wymienia wyłącznie dokument zaakceptowany.
    expect(array_column(OrderConfirmation::documents($order->fresh(), 'pl'), 'title'))->toBe(['Regulamin łowiska']);
});

test('the phone number added on the summary must look like a phone number', function () {
    [$fishery] = OrderFixtures::shop();
    $permit = OrderFixtures::permit($fishery);
    $angler = User::factory()->create(['phone' => null]);
    $order = OrderFixtures::place($angler, $fishery, null, [$permit]);

    foreach (['abc', '12', '+48 600 <script>'] as $phone) {
        $this->actingAs($angler)->from(orderPage077('summary', $order))
            ->post(orderPage077('details', $order), ['phone' => $phone])
            ->assertSessionHasErrors('phone');
    }

    expect($angler->fresh()->phone)->toBeNull();
});

test('change the choice abandons the order and releases the held place at once', function () {
    [$fishery] = OrderFixtures::shop();
    $permit = OrderFixtures::permit($fishery, ['sales_limit' => 1]);
    $angler = OrderFixtures::angler();
    $other = OrderFixtures::angler('inny@example.com');
    $order = OrderFixtures::place($angler, $fishery, null, [$permit]);

    $this->actingAs($angler)->post(orderPage077('abandon', $order))->assertRedirect(PortalRoutes::fisheryUrl($fishery, 'pl').'#pozwolenia');

    expect($order->fresh()->status)->toBe(OrderStatus::Abandoned)
        ->and(OrderFixtures::attempt($other, $fishery, null, [$permit])->succeeded)->toBeTrue();

    // Porzucone zamówienie nie ma już podsumowania ani płatności.
    $this->actingAs($angler)->get(orderPage077('summary', $order))->assertRedirect(orderPage077('status', $order));
    $this->actingAs($angler)->post(orderPage077('payment', $order))->assertRedirect(orderPage077('status', $order));

    expect(Payment::query()->count())->toBe(0);
});

test('the summary belongs to the account of the order and to an order still awaiting payment', function () {
    [$fishery] = OrderFixtures::shop();
    $permit = OrderFixtures::permit($fishery);
    $angler = OrderFixtures::angler();
    $stranger = OrderFixtures::angler('obcy@example.com');
    $order = OrderFixtures::place($angler, $fishery, null, [$permit]);

    $this->get(orderPage077('summary', $order))->assertRedirect(route('login'));
    $this->actingAs($stranger)->get(orderPage077('summary', $order))->assertNotFound();
    $this->actingAs($stranger)->post(orderPage077('details', $order), ['phone' => '1'])->assertNotFound();
    $this->actingAs($stranger)->post(orderPage077('abandon', $order))->assertNotFound();

    expect($order->fresh()->status)->toBe(OrderStatus::AwaitingPayment);

    $this->actingAs($angler)->get(orderPage077('status', $order))->assertOk()->assertSee('data-order-summary-link', false);

    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:16', 'Europe/Warsaw'));

    $this->actingAs($angler)->get(orderPage077('summary', $order))->assertRedirect(orderPage077('status', $order));
});

test('the summary shows a stay and a permit of one order, each with its own refund rules', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $permit = OrderFixtures::permit($fishery);
    $angler = OrderFixtures::angler();
    $order = OrderFixtures::place($angler, $fishery, OrderFixtures::stay($position, '2026-05-13', 2), [$permit]);

    $response = $this->actingAs($angler)->get(orderPage077('summary', $order));

    $response->assertOk()
        ->assertSee('data-summary-line="reservation"', false)
        ->assertSee('data-summary-line="permit"', false)
        ->assertSee($position->name)
        // Pobyt z godzinami doby, z zapisanego przedziału pozycji (zadanie 080, R281).
        ->assertSee('śr 13.05.2026 od 15:00 → pt 15.05.2026 do 15:00 · 2 doby')
        ->assertSee('Roczne 2026')
        ->assertSee(__('Price breakdown'))
        ->assertSee(__('A permit paid online can be cancelled only by the fishery, before its validity starts.'));

    expect(substr_count($response->getContent(), 'data-refund-rule'))->toBe(2);
});

// ---------------------------------------------------------------------------------------------------------------
// Realizacja — relacja wędkarza z łowiskiem (R137, R138)
// ---------------------------------------------------------------------------------------------------------------

test('a record the fishery already keeps on the address of the account is linked instead of duplicated', function () {
    [$fishery] = OrderFixtures::shop();
    $permit = OrderFixtures::permit($fishery);
    $angler = OrderFixtures::angler();
    $existing = FisheryAngler::query()->create([
        'fishery_id' => $fishery->id,
        'given_name' => 'W. Wędkarz (zeszyt)',
        'given_email' => 'Wedkarz@Example.com',
    ]);
    // Odrzucona propozycja połączenia („To nie moje", 067) nie tworzy drugiej relacji (R138).
    $existing->forceFill(['link_rejected_at' => now()])->save();

    payDemo077($angler, OrderFixtures::place($angler, $fishery, null, [$permit]));

    $relation = FisheryAngler::query()->sole();

    expect($relation->id)->toBe($existing->id)
        ->and($relation->status)->toBe(AnglerLinkStatus::Linked)
        ->and($relation->user_id)->toBe($angler->id)
        ->and(PermitPurchase::query()->sole()->fishery_angler_id)->toBe($existing->id);
});

// Poprawka po przeglądzie bezpieczeństwa (R264): limit nowych zamówień liczy też adres IP klienta z żądania portalu.
test('the purchase page refuses a new order over the limit per address with a readable message', function () {
    config(['orders.limits.per_ip_per_hour' => 1]);
    [$fishery] = OrderFixtures::shop();
    $permit = OrderFixtures::permit($fishery);

    buy077(OrderFixtures::angler(), $fishery, $permit)->assertRedirect(orderPage077('summary', Order::query()->sole()));

    buy077(OrderFixtures::angler('drugi@example.com'), $fishery, $permit)
        ->assertRedirect(buyUrl077($fishery, $permit))
        ->assertSessionHas('order_notice', __('You have started too many orders in a short time. Try again in an hour.'));

    expect(Order::query()->count())->toBe(1);
});

// Poprawka po przeglądzie bezpieczeństwa (R267): połączenie przy realizacji zakupu nie przenosi numeru wpisanego przez
// łowisko do profilu konta bez numeru — zakup tego numeru wędkarzowi nie pokazuje (jak wejście z konta, R167/R249).
test('linking at fulfilment never copies the phone the fishery keeps into an account without one', function () {
    [$fishery] = OrderFixtures::shop();
    $angler = OrderFixtures::angler();
    $angler->forceFill(['phone' => null])->save();
    $existing = FisheryAngler::query()->create([
        'fishery_id' => $fishery->id,
        'given_name' => 'W. Wędkarz (zeszyt)',
        'given_email' => $angler->email,
        'given_phone' => '+48 111 222 333',
    ]);

    $linked = app(AnglerLinking::class)->linkFromPurchase($existing, $angler);

    expect($linked?->status)->toBe(AnglerLinkStatus::Linked)
        ->and($linked?->user_id)->toBe($angler->id)
        ->and($angler->fresh()->phone)->toBeNull();
});

test('an account already linked with the fishery keeps its relation; an unconfirmed address cannot pay', function () {
    [$fishery] = OrderFixtures::shop();
    $permit = OrderFixtures::permit($fishery);
    $second = OrderFixtures::permit($fishery, ['name' => 'Nocne 2026', 'price' => 200]);
    $angler = OrderFixtures::angler();

    payDemo077($angler, OrderFixtures::place($angler, $fishery, null, [$permit]));
    payDemo077($angler, OrderFixtures::place($angler, $fishery, null, [$second]));

    expect(FisheryAngler::query()->count())->toBe(1)
        ->and(PermitPurchase::query()->pluck('fishery_angler_id')->unique()->count())->toBe(1)
        ->and(PermitPurchase::query()->pluck('number')->unique()->count())->toBe(2);

    // Konto bez potwierdzonego adresu (zamówienie złożone usługą) nie zapłaci, więc nie przejmie rekordu łowiska
    // po samym adresie; po potwierdzeniu — płaci, a rekord łączy się z nim.
    $record = FisheryAngler::query()->create(['fishery_id' => $fishery->id, 'given_name' => 'Zeszyt', 'given_email' => 'niepewny@example.com']);
    $unverified = User::factory()->unverified()->create(['email' => 'niepewny@example.com', 'phone' => '+48111222333']);
    $third = OrderFixtures::permit($fishery, ['name' => 'Letnie 2026', 'price' => 100]);
    $order = OrderFixtures::place($unverified, $fishery, null, [$third]);

    $this->actingAs($unverified)->post(orderPage077('payment', $order))->assertRedirect(route('verification.notice'));

    expect(Payment::query()->where('order_id', $order->id)->count())->toBe(0)
        ->and($record->fresh()->user_id)->toBeNull();

    $unverified->forceFill(['email_verified_at' => now()])->save();
    payDemo077($unverified->fresh(), $order);

    expect($record->fresh()->user_id)->toBe($unverified->id);
});

// ---------------------------------------------------------------------------------------------------------------
// Dobór pozwoleń do stanowiska (dla konfiguratora rezerwacji — zadanie 076)
// ---------------------------------------------------------------------------------------------------------------

test('permits for a stay are only the required types the angler can buy, cheapest first', function () {
    [$fishery, $position] = OrderFixtures::shop();
    $angler = OrderFixtures::angler();
    $other = OrderFixtures::angler('inny@example.com');

    $annual = OrderFixtures::permit($fishery, ['name' => 'Roczne', 'price' => 450]);
    $cheap = OrderFixtures::permit($fishery, ['name' => 'Tanie', 'price' => 200]);
    $child = OrderFixtures::permit($fishery, ['name' => 'Dziecięce', 'price' => 50, 'is_for_child' => true]);
    $summer = OrderFixtures::permit($fishery, ['name' => 'Letnie', 'price' => 100, 'valid_from' => '2026-06-01', 'valid_to' => '2026-08-31']);
    $soldOut = OrderFixtures::permit($fishery, ['name' => 'Wyprzedane', 'price' => 10, 'sales_limit' => 1]);
    $noPrice = OrderFixtures::permit($fishery, ['name' => 'Bez ceny', 'price' => null]);
    $notRequired = OrderFixtures::permit($fishery, ['name' => 'Inne', 'price' => 5]);

    $names = fn (array $cards): array => array_map(fn (PermitOfferCard $card): string => $card->permit->name, $cards);
    $pick = fn (string $first, int $nights, ?User $user = null): array => PermitsForStay::for($position->fresh(), $first, $nights, $user);

    // Stanowisko bez wymogu — nic do dobrania.
    expect($pick('2026-05-13', 2, $angler))->toBe([]);

    PositionPermitRequirement::sync($position, [$annual->id, $cheap->id, $child->id, $summer->id, $soldOut->id, $noPrice->id]);
    OrderFixtures::place($other, $fishery, null, [$soldOut]);

    expect($names($pick('2026-05-13', 2, $angler)))->toBe(['Tanie', 'Roczne'])
        // Sezon musi obejmować CAŁY pobyt: doba zaczynająca się 01.09 wychodzi poza „Letnie" (do 31.08).
        ->and($names($pick('2026-06-10', 2, $angler)))->toBe(['Letnie', 'Tanie', 'Roczne'])
        ->and($names($pick('2026-08-30', 2, $angler)))->toBe(['Letnie', 'Tanie', 'Roczne'])
        ->and($names($pick('2026-08-31', 2, $angler)))->toBe(['Tanie', 'Roczne'])
        ->and($names($pick('2026-05-13', 2)))->toBe(['Tanie', 'Roczne'])
        ->and(PermitsForStay::preselected($pick('2026-05-13', 2, $angler)))->toBeNull()
        ->and($notRequired->id)->not->toBeNull();

    // Wędkarz, który rodzaj już ma, nie dostaje go do kupienia; jedyne pasujące jest zaznaczone.
    payDemo077($angler, OrderFixtures::place($angler, $fishery, null, [$annual]));

    $left = $pick('2026-05-13', 2, $angler);

    expect($names($left))->toBe(['Tanie'])
        ->and(PermitsForStay::preselected($left)?->permit->id)->toBe($cheap->id);
});
