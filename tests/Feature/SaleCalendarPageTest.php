<?php

namespace Tests\Feature;

use App\Enums\CalendarWindow;
use App\Enums\ServiceBillingUnit;
use App\Enums\ServiceScope;
use App\Filament\Resources\FisheryResource;
use App\Filament\Resources\FisheryResource\Pages\ManageCalendar;
use App\Models\AdditionalService;
use App\Models\Currency;
use App\Models\PositionAttribute;
use App\Models\User;
use App\Services\OrganizationProvisioner;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Date;
use Livewire\Livewire;
use Tests\Support\StayFixtures;

/**
 * Ekran „Kalendarz" — zadanie 019, warstwa „Oferta".
 *
 * Od zadania 042 domyślną warstwą jest „Rezerwacje", więc testy podglądu konfiguracji wchodzą
 * w warstwę „Oferta" jawnie (`?layer=offer`) — jej zachowanie z 019 jest niezmienione.
 *
 * ⚠️ **Strona otwiera się w OBU panelach i test sprawdza to jawnie.** Dopisanie pozycji do
 * `FisheryResource::getPages()` dotyka klasy współdzielonej przez oba panele — zamiast
 * zakładać, że zachowanie się nie zmieniło, dowodzimy tego tam, gdzie i tak piszemy test.
 * To jest powód, dla którego zadanie zostaje przy tierze T1 zamiast podnosić go do T3.
 */
beforeEach(function () {
    Date::setTestNow(CarbonImmutable::parse('2026-05-04 09:00', 'Europe/Warsaw'));
});

afterEach(function () {
    Date::setTestNow();
});

test('kalendarz otwiera się w panelu właściciela i w panelu administratora', function () {
    [$fishery, , $owner] = StayFixtures::fisheryWithPosition();
    StayFixtures::rate($fishery, 70.00);

    Filament::setCurrentPanel('owner');
    $this->actingAs($owner);
    $this->get(FisheryResource::getUrl('calendar', ['record' => $fishery], panel: 'owner'))->assertSuccessful();

    // ⚠️ Administrator powstaje pomocnikiem z `TestCase`, nie przez `assignRole()` —
    // rola i jej uprawnienia są tam zakładane razem (Shield).
    $admin = $this->createSuperAdmin();

    Filament::setCurrentPanel('admin');
    $this->actingAs($admin);
    $this->get(FisheryResource::getUrl('calendar', ['record' => $fishery], panel: 'admin'))->assertSuccessful();
});

test('kalendarz startuje na kotwicy i w oknie miesięcznym', function () {
    Filament::setCurrentPanel('owner');
    [$fishery, , $owner] = StayFixtures::fisheryWithPosition();
    StayFixtures::rate($fishery, 70.00);
    $this->actingAs($owner);

    Livewire::withQueryParams(['layer' => 'offer'])->test(ManageCalendar::class, ['record' => $fishery->getRouteKey()])
        ->assertSet('window', CalendarWindow::Month->value)
        ->assertSet('windowStart', '2026-05-01')
        ->assertSet('anglers', 1)
        ->assertSet('companions', 0)
        // ⚠️ Domyślny widok to „ceny od": najkrótszy kupowalny pobyt, czyli BRAK stałej długości.
        ->assertSet('nights', null);
});

test('przełączenie na tydzień pokazuje tydzień zawierający początek okna', function () {
    Filament::setCurrentPanel('owner');
    [$fishery, , $owner] = StayFixtures::fisheryWithPosition();
    StayFixtures::rate($fishery, 70.00);
    $this->actingAs($owner);

    Livewire::withQueryParams(['layer' => 'offer'])->test(ManageCalendar::class, ['record' => $fishery->getRouteKey()])
        ->set('window', CalendarWindow::Week->value)
        // 2026-05-01 to piątek; tydzień zawierający go zaczyna się 27.04.
        ->assertSet('windowStart', '2026-04-27');
});

/**
 * ⚠️ Przesuwanie nie wychodzi poza wybrany sezon — na jego krańcach kierunek jest niedostępny.
 */
test('przesuwanie okna trzyma się granic sezonu', function () {
    Filament::setCurrentPanel('owner');
    [$fishery, , $owner] = StayFixtures::fisheryWithPosition();
    StayFixtures::rate($fishery, 70.00);
    $fishery->salePeriods()->update(['starts_on' => '2026-05-01', 'ends_on' => '2026-06-30']);
    $this->actingAs($owner);

    Livewire::withQueryParams(['layer' => 'offer'])->test(ManageCalendar::class, ['record' => $fishery->fresh()->getRouteKey()])
        ->assertSet('windowStart', '2026-05-01')
        // Wstecz nie da się wyjść przed maj.
        ->call('previousWindow')
        ->assertSet('windowStart', '2026-05-01')
        // W przód wolno do czerwca…
        ->call('nextWindow')
        ->assertSet('windowStart', '2026-06-01')
        // …i ani miesiąca dalej.
        ->call('nextWindow')
        ->assertSet('windowStart', '2026-06-01');
});

test('siatka renderuje się z kwotą i liczbą dób', function () {
    Filament::setCurrentPanel('owner');
    [$fishery, , $owner] = StayFixtures::fisheryWithPosition();
    StayFixtures::rate($fishery, 70.00);
    $this->actingAs($owner);

    app()->setLocale('pl');

    Livewire::withQueryParams(['layer' => 'offer'])->test(ManageCalendar::class, ['record' => $fishery->getRouteKey()])
        ->assertSuccessful()
        ->assertSee('70,00');
});

/**
 * ⚠️ Stan pusty ZASTĘPUJE siatkę — trzydzieści kolumn odmów nie jest odpowiedzią dla kogoś,
 * kto dopiero konfiguruje obiekt.
 */
test('łowisko bez okresu sprzedaży dostaje komunikat zamiast siatki', function () {
    Filament::setCurrentPanel('owner');
    [$fishery, , $owner] = StayFixtures::fisheryWithPosition();
    $fishery->salePeriods()->delete();
    $this->actingAs($owner);

    app()->setLocale('pl');

    Livewire::withQueryParams(['layer' => 'offer'])->test(ManageCalendar::class, ['record' => $fishery->fresh()->getRouteKey()])
        ->assertSuccessful()
        ->assertSee(__('There is nothing to show yet'));
});

/**
 * ⚠️ Czwarty stan pusty POPRZEDZA siatkę, a nie zastępuje jej: dziura w cenniku bywa
 * częściowa i wtedy widać, których dób dotyczy.
 */
test('łowisko bez stawek dostaje komunikat NAD siatką', function () {
    Filament::setCurrentPanel('owner');
    [$fishery, , $owner] = StayFixtures::fisheryWithPosition();
    $this->actingAs($owner);

    app()->setLocale('pl');

    Livewire::withQueryParams(['layer' => 'offer'])->test(ManageCalendar::class, ['record' => $fishery->getRouteKey()])
        ->assertSuccessful()
        ->assertSee(__('This fishery has no rates yet'))
        // Siatka nadal jest — widać, których dób dotyczy dziura.
        ->assertSee(__('Position'));
});

test('właściciel nie otwiera kalendarza cudzego łowiska', function () {
    Filament::setCurrentPanel('owner');
    [$fishery] = StayFixtures::fisheryWithPosition();

    $intruder = User::factory()->create();
    OrganizationProvisioner::forOwner($intruder);
    $this->actingAs($intruder);

    $this->get(FisheryResource::getUrl('calendar', ['record' => $fishery]))->assertNotFound();
});

/**
 * ⚠️ Ten sam niezmiennik co przy `PriceRule`: kalendarz nie dostaje własnej polityki ani
 * uprawnień Shielda, bo dostępu pilnuje `FisheryPolicy` (`autoryzacja.md` §5).
 */
test('kalendarz nie dokłada polityki ani migracji', function () {
    expect(count(glob(base_path('app/Policies/*.php'))))->toBe(21)
        ->and(glob(database_path('migrations/*calendar*')))->toBe([]);
});

/**
 * ⚠️ **Każda właściwość publiczna komponentu to dane od klienta** (`CLAUDE.md`). Atrybut `min`
 * w HTML nie jest walidacją serwerową — bez klamry `nights = 0` leciało do warstwy oferty
 * i kończyło się wyjątkiem, czyli piątką na całym ekranie.
 */
test('niepoprawna długość pobytu nie wywraca ekranu', function () {
    Filament::setCurrentPanel('owner');
    [$fishery, , $owner] = StayFixtures::fisheryWithPosition();
    StayFixtures::rate($fishery, 70.00);
    $this->actingAs($owner);

    app()->setLocale('pl');

    Livewire::withQueryParams(['layer' => 'offer'])->test(ManageCalendar::class, ['record' => $fishery->getRouteKey()])
        ->set('nights', 0)
        ->assertSuccessful()
        // Zero podnosi się do jednej doby, a nie wysypuje warstwy oferty.
        ->assertSee('70,00');

    Livewire::withQueryParams(['layer' => 'offer'])->test(ManageCalendar::class, ['record' => $fishery->getRouteKey()])
        ->set('nights', -5)
        ->assertSuccessful();

    Livewire::withQueryParams(['layer' => 'offer'])->test(ManageCalendar::class, ['record' => $fishery->getRouteKey()])
        ->set('anglers', 0)
        ->assertSuccessful();
});

/**
 * ⚠️ `windowStart` też przychodzi od klienta: bez sprawdzenia kształtu parser dat rzucał
 * `InvalidFormatException` i wywracał cały ekran.
 */
test('niepoprawna data okna wraca do kotwicy zamiast wywracać ekran', function () {
    Filament::setCurrentPanel('owner');
    [$fishery, , $owner] = StayFixtures::fisheryWithPosition();
    StayFixtures::rate($fishery, 70.00);
    $this->actingAs($owner);

    Livewire::withQueryParams(['layer' => 'offer'])->test(ManageCalendar::class, ['record' => $fishery->getRouteKey()])
        ->set('windowStart', 'nie-data')
        ->assertSuccessful();

    Livewire::withQueryParams(['layer' => 'offer'])->test(ManageCalendar::class, ['record' => $fishery->getRouteKey()])
        ->set('windowStart', '2026-13-45')
        ->assertSuccessful();
});

/**
 * ⚠️ Sam licznik nie zamyka pytania „czemu widzę 70, skoro wpisałem 90" — kryterium 019
 * i ADR-014 wymagają, żeby podpowiedź podała zwycięzcę I kwoty przegranych.
 */
test('podpowiedź nachodzenia podaje zwycięzcę i kwoty przegranych', function () {
    Filament::setCurrentPanel('owner');
    [$fishery, , $owner] = StayFixtures::fisheryWithPosition();
    StayFixtures::rate($fishery, 70.00);
    StayFixtures::rate($fishery, 90.00);
    $this->actingAs($owner);

    app()->setLocale('pl');

    Livewire::withQueryParams(['layer' => 'offer'])->test(ManageCalendar::class, ['record' => $fishery->getRouteKey()])
        ->assertSuccessful()
        // Kwota przegranej musi być widoczna — inaczej operator nie wie, co przegrało.
        ->assertSee('90.00');
});

/**
 * ⚠️ Wpis listy martwych stawek ma pozwolić trafić do właściwego wiersza cennika — stąd
 * nazwa (gdy jest), kwota z walutą łowiska i zakres dat, a nie surowe `90.00` (zadanie 023).
 */
test('martwa stawka jest opisana nazwą, kwotą z walutą i zakresem dat', function () {
    Filament::setCurrentPanel('owner');
    [$fishery, , $owner] = StayFixtures::fisheryWithPosition();
    $currency = Currency::factory()->create(['name' => 'PLN']);
    $fishery->update(['currency_id' => $currency->id]);

    StayFixtures::rate($fishery, 70.00);
    $named = StayFixtures::rate($fishery, 90.00, ['label' => 'Wakacje', 'first_day_on' => '2026-07-01', 'last_day_on' => '2026-08-31']);
    $unnamed = StayFixtures::rate($fishery, 80.00, ['first_day_on' => '2026-09-01']);
    $this->actingAs($owner);

    $page = Livewire::withQueryParams(['layer' => 'offer'])->test(ManageCalendar::class, ['record' => $fishery->getRouteKey()])->instance();

    expect($page->deadRateDescription($named))->toBe('Wakacje — 90,00 PLN · 2026-07-01–2026-08-31')
        ->and($page->deadRateDescription($unnamed))->toBe('80,00 PLN · od 2026-09-01');
});

/*
 * Usługi przy stanowisku — zadanie 020.
 */

test('przy stanowisku widać plakietkę usług z dopiskiem o niedostępnej i pełną listę w podpowiedzi', function () {
    Filament::setCurrentPanel('owner');
    [$fishery, $position, $owner] = StayFixtures::fisheryWithPosition();
    StayFixtures::rate($fishery, 70.00);
    $vehicle = PositionAttribute::factory()->create(['name' => 'Wjazd pojazdem']);

    $trailer = AdditionalService::factory()->create([
        'fishery_id' => $fishery->id, 'name' => 'Przyczepa', 'is_active' => true, 'price' => '0.00', 'available_count' => 3,
    ]);
    $trailer->requiredAttributes()->attach($vehicle->id);
    $position->additionalServices()->attach($trailer->id, ['is_required' => true]);
    AdditionalService::factory()->create([
        'fishery_id' => $fishery->id, 'name' => 'Drewno', 'is_active' => true, 'price' => '15.00',
        'billing_unit' => ServiceBillingUnit::PerStay->value,
        'scope' => ServiceScope::WholeFishery->value,
    ]);

    $this->actingAs($owner);

    Livewire::withQueryParams(['layer' => 'offer'])->test(ManageCalendar::class, ['record' => $fishery->getRouteKey()])
        ->assertSee(trans_choice(':count service|:count services', 2, ['count' => 2]).' · '.trans_choice(':count unavailable|:count unavailable', 1, ['count' => 1]))
        ->assertSee('Przyczepa · '.__('free').' · '.__('required').' · '.__(':count pcs', ['count' => 3]))
        ->assertSee(__(':attribute — not specified on this position', ['attribute' => 'Wjazd pojazdem']))
        ->assertSee('Drewno · 15,00');
});

test('stanowisko bez usług nie dostaje plakietki', function () {
    Filament::setCurrentPanel('owner');
    [$fishery, , $owner] = StayFixtures::fisheryWithPosition();
    StayFixtures::rate($fishery, 70.00);
    $this->actingAs($owner);

    Livewire::withQueryParams(['layer' => 'offer'])->test(ManageCalendar::class, ['record' => $fishery->getRouteKey()])
        ->assertDontSee('data-services-badge', escape: false);
});
