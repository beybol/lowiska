<?php

namespace Tests\Feature;

use App\Enums\PositionStatus;
use App\Filament\Resources\FisheryResource\Pages\CreateFishery;
use App\Filament\Resources\FisheryResource\Pages\ManageSaleSettings;
use App\Models\Fishery;
use App\Models\Position;
use App\Models\User;
use App\Rules\DayCutoffIsNotAfterTheDayEnds;
use App\Rules\DayEndsAfterItStarts;
use App\Services\DayTicketPositions;
use App\Support\TimeOfDay;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Tests\Support\StayFixtures;

/**
 * Sekcja „Sprzedaż dzienna" na ekranie „Sprzedaż i sezony" (zadanie 082, etap 8).
 *
 * ⚠️ Ekran tylko ZAPISUJE ustawienia — sprzedawalność dnia, wyprzedzenie i godzinę graniczną w działaniu liczy
 * zadanie 084, więc testy sprawdzają formularz, walidację i zapis, nie ofertę.
 */
beforeEach(function () {
    Filament::setCurrentPanel('owner');
});

/**
 * Łowisko z dobą, jednym stanowiskiem w sprzedaży i zalogowanym właścicielem.
 *
 * @return array{0: Fishery, 1: Position, 2: User}
 */
function daySaleFishery(array $attributes = []): array
{
    [$fishery, $position, $owner] = StayFixtures::fisheryWithPosition($attributes);
    test()->actingAs($owner);

    return [$fishery, $position, $owner];
}

function dayPosition(Fishery $fishery, string $name, array $attributes = []): Position
{
    // Fabryka tworzy stanowiska WYCOFANE — dniówki sprzedają się tylko na stanowiskach w sprzedaży.
    return Position::factory()->create(array_merge([
        'fishery_id' => $fishery->id,
        'name' => $name,
        'status' => PositionStatus::Available->value,
    ], $attributes));
}

/**
 * @return array<string, mixed>
 */
function daySaleForm(array $overrides = []): array
{
    return array_merge([
        'day_ticket_sale_enabled' => true,
        'day_pass_sale_enabled' => true,
        'day_sale_start_time' => '05:00',
        'day_sale_end_time' => '22:00',
        'day_sale_horizon_hours' => 48,
        'day_sale_cutoff_time' => '10:00',
    ], $overrides);
}

function positionLogCount(Position $position): int
{
    return Activity::query()
        ->where('subject_type', $position->getMorphClass())
        ->where('subject_id', $position->id)
        ->where('event', 'updated')
        ->get()
        ->filter(fn (Activity $activity): bool => $activity->attribute_changes?->has('attributes')
            && array_key_exists('sells_day_tickets', $activity->attribute_changes['attributes']))
        ->count();
}

test('the day sale section is on the screen and a new fishery sells no days', function () {
    [$fishery] = daySaleFishery();

    Livewire::test(ManageSaleSettings::class, ['record' => $fishery->id])
        ->assertFormFieldExists('day_ticket_sale_enabled')
        ->assertFormFieldExists('day_pass_sale_enabled')
        ->assertFormFieldExists('day_sale_start_time')
        ->assertFormFieldExists('day_sale_end_time')
        ->assertFormFieldExists('day_sale_horizon_hours')
        ->assertFormFieldExists('day_sale_cutoff_time')
        ->assertFormFieldIsHidden('day_ticket_selected_positions_only')
        ->assertFormFieldIsHidden(DayTicketPositions::FIELD);

    $fresh = Fishery::query()->findOrFail($fishery->id);

    expect($fresh->day_ticket_sale_enabled)->toBeFalse()
        ->and($fresh->day_pass_sale_enabled)->toBeFalse()
        ->and($fresh->day_ticket_selected_positions_only)->toBeFalse()
        ->and($fresh->day_sale_start_time)->toBeNull()
        ->and($fresh->day_sale_end_time)->toBeNull()
        ->and($fresh->day_sale_horizon_hours)->toBeNull()
        ->and($fresh->day_sale_cutoff_time)->toBeNull()
        ->and($fresh->day_ticket_reservation_fee)->toBeNull();
});

test('the day sale settings are saved and come back in the form', function () {
    [$fishery] = daySaleFishery();

    Livewire::test(ManageSaleSettings::class, ['record' => $fishery->id])
        ->fillForm(daySaleForm())
        ->call('save')
        ->assertHasNoFormErrors();

    $fishery->refresh();

    expect($fishery->day_ticket_sale_enabled)->toBeTrue()
        ->and($fishery->day_pass_sale_enabled)->toBeTrue()
        ->and($fishery->day_sale_start_time)->toBe('05:00:00')
        ->and($fishery->day_sale_end_time)->toBe('22:00:00')
        ->and($fishery->day_sale_horizon_hours)->toBe(48)
        ->and($fishery->day_sale_cutoff_time)->toBe('10:00:00')
        // Godziny DOBY nie są godzinami dnia — ustawienia dnia ich nie ruszają.
        ->and($fishery->day_start_time)->toBe('15:00:00')
        ->and($fishery->day_end_time)->toBe('15:00:00');

    Livewire::test(ManageSaleSettings::class, ['record' => $fishery->id])
        ->assertFormSet([
            'day_ticket_sale_enabled' => true,
            'day_pass_sale_enabled' => true,
            'day_sale_horizon_hours' => 48,
        ]);
});

test('the optional fields stay empty and clear when emptied, and turning sales off keeps the rest', function () {
    [$fishery] = daySaleFishery();

    Livewire::test(ManageSaleSettings::class, ['record' => $fishery->id])
        ->fillForm(daySaleForm())
        ->call('save')
        ->assertHasNoFormErrors();

    Livewire::test(ManageSaleSettings::class, ['record' => $fishery->id])
        ->fillForm(['day_sale_horizon_hours' => null, 'day_sale_cutoff_time' => null])
        ->call('save')
        ->assertHasNoFormErrors();

    $fishery->refresh();
    expect($fishery->day_sale_horizon_hours)->toBeNull()
        ->and($fishery->day_sale_cutoff_time)->toBeNull();

    // Wyłączenie przełączników niczego nie czyści (R299) — godziny zostają.
    Livewire::test(ManageSaleSettings::class, ['record' => $fishery->id])
        ->fillForm(['day_ticket_sale_enabled' => false, 'day_pass_sale_enabled' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    $fishery->refresh();
    expect($fishery->day_ticket_sale_enabled)->toBeFalse()
        ->and($fishery->day_sale_start_time)->toBe('05:00:00')
        ->and($fishery->day_sale_end_time)->toBe('22:00:00');
});

test('the hours are required once day tickets or day passes are sold, and optional otherwise', function () {
    [$fishery] = daySaleFishery();
    $noHours = ['day_sale_start_time' => null, 'day_sale_end_time' => null];

    Livewire::test(ManageSaleSettings::class, ['record' => $fishery->id])
        ->fillForm(daySaleForm($noHours + ['day_pass_sale_enabled' => false]))
        ->call('save')
        ->assertHasFormErrors(['day_sale_start_time' => 'required', 'day_sale_end_time' => 'required']);

    Livewire::test(ManageSaleSettings::class, ['record' => $fishery->id])
        ->fillForm(daySaleForm($noHours + ['day_ticket_sale_enabled' => false]))
        ->call('save')
        ->assertHasFormErrors(['day_sale_start_time' => 'required', 'day_sale_end_time' => 'required']);

    Livewire::test(ManageSaleSettings::class, ['record' => $fishery->id])
        ->fillForm(daySaleForm($noHours + ['day_ticket_sale_enabled' => false, 'day_pass_sale_enabled' => false]))
        ->call('save')
        ->assertHasNoFormErrors();
});

test('the day ends after it starts and the cut-off hour is not after the end', function () {
    [$fishery] = daySaleFishery();
    $page = fn () => Livewire::test(ManageSaleSettings::class, ['record' => $fishery->id]);

    // Koniec równy początkowi i wcześniejszy od niego to błąd — dzień nie przechodzi przez północ (R10).
    $page()->fillForm(daySaleForm(['day_sale_start_time' => '22:00', 'day_sale_end_time' => '05:00', 'day_sale_cutoff_time' => null]))
        ->call('save')->assertHasFormErrors(['day_sale_end_time']);
    $page()->fillForm(daySaleForm(['day_sale_start_time' => '05:00', 'day_sale_end_time' => '05:00', 'day_sale_cutoff_time' => null]))
        ->call('save')->assertHasFormErrors(['day_sale_end_time']);

    // Godzina graniczna po końcu dnia to błąd; równa końcowi i wcześniejsza niż początek — poprawne (R299).
    $page()->fillForm(daySaleForm(['day_sale_cutoff_time' => '22:30']))
        ->call('save')->assertHasFormErrors(['day_sale_cutoff_time']);
    $page()->fillForm(daySaleForm(['day_sale_cutoff_time' => '22:00']))
        ->call('save')->assertHasNoFormErrors();
    $page()->fillForm(daySaleForm(['day_sale_cutoff_time' => '04:00']))
        ->call('save')->assertHasNoFormErrors();

    expect($fishery->refresh()->day_sale_cutoff_time)->toBe('04:00:00');
});

test('the horizon is a whole number of hours from 1 to a year', function () {
    [$fishery] = daySaleFishery();
    $page = fn () => Livewire::test(ManageSaleSettings::class, ['record' => $fishery->id]);

    $page()->fillForm(daySaleForm(['day_sale_horizon_hours' => 0]))->call('save')->assertHasFormErrors(['day_sale_horizon_hours']);
    $page()->fillForm(daySaleForm(['day_sale_horizon_hours' => 8761]))->call('save')->assertHasFormErrors(['day_sale_horizon_hours']);
    $page()->fillForm(daySaleForm(['day_sale_horizon_hours' => 1.5]))->call('save')->assertHasFormErrors(['day_sale_horizon_hours']);
    $page()->fillForm(daySaleForm(['day_sale_horizon_hours' => 8760]))->call('save')->assertHasNoFormErrors();

    expect($fishery->refresh()->day_sale_horizon_hours)->toBe(8760);
});

test('the rules compare minutes of the day, not text', function () {
    // „9:00" jest tekstowo PÓŹNIEJ niż „10:00" — porównanie tekstów odrzuciłoby poprawny dzień.
    $ends = fn (mixed $start, mixed $end): bool => Validator::make(['end' => $end], ['end' => [new DayEndsAfterItStarts($start)]])->passes();
    $cutoff = fn (mixed $end, mixed $at): bool => Validator::make(['at' => $at], ['at' => [new DayCutoffIsNotAfterTheDayEnds($end)]])->passes();

    expect($ends('9:00', '10:00'))->toBeTrue()
        ->and($ends('09:00:00', '9:30'))->toBeTrue()
        ->and($ends('2026-12-08 05:00:00', '2026-12-08 22:00:00'))->toBeTrue()
        ->and($ends('10:00', '9:00'))->toBeFalse()
        ->and($ends('10:00', '10:00:00'))->toBeFalse()
        // Pusta godzina — reguła milczy; obowiązek wypełnienia ma pole.
        ->and($ends(null, '10:00'))->toBeTrue()
        ->and($ends('10:00', null))->toBeTrue()
        ->and($cutoff('22:00', '9:00'))->toBeTrue()
        ->and($cutoff('9:00', '10:00'))->toBeFalse()
        ->and($cutoff('22:00', '22:00:00'))->toBeTrue()
        ->and($cutoff(null, '23:00'))->toBeTrue()
        ->and($cutoff('22:00', null))->toBeTrue();

    expect(TimeOfDay::minutes('00:00'))->toBe(0)
        ->and(TimeOfDay::minutes('23:59:59'))->toBe(1439)
        ->and(TimeOfDay::minutes(' 7:05 '))->toBe(425)
        ->and(TimeOfDay::minutes('24:00'))->toBeNull()
        ->and(TimeOfDay::minutes('12:60'))->toBeNull()
        ->and(TimeOfDay::minutes('noon'))->toBeNull()
        ->and(TimeOfDay::minutes(''))->toBeNull()
        ->and(TimeOfDay::minutes(null))->toBeNull()
        ->and(TimeOfDay::minutes(900))->toBeNull();
});

test('the chips designate positions, one log entry per changed position and none without a change', function () {
    [$fishery, $first] = daySaleFishery();
    $second = dayPosition($fishery, 'Stanowisko 2');
    $third = dayPosition($fishery, 'Stanowisko 3');

    Livewire::test(ManageSaleSettings::class, ['record' => $fishery->id])
        ->fillForm(daySaleForm(['day_ticket_selected_positions_only' => true, DayTicketPositions::FIELD => [$first->id, $third->id]]))
        ->call('save')
        ->assertHasNoFormErrors();

    expect(DayTicketPositions::designatedIds($fishery))->toBe([$first->id, $third->id])
        ->and($second->refresh()->sells_day_tickets)->toBeFalse()
        ->and($fishery->refresh()->day_ticket_selected_positions_only)->toBeTrue()
        ->and(positionLogCount($first))->toBe(1)
        ->and(positionLogCount($second))->toBe(0)
        ->and(positionLogCount($third))->toBe(1);

    $entry = Activity::query()->where('subject_type', $first->getMorphClass())->where('subject_id', $first->id)->latest('id')->first();
    expect($entry->attribute_changes['attributes']['sells_day_tickets'])->toBeTruthy()
        ->and($entry->attribute_changes['old']['sells_day_tickets'])->toBeFalsy();

    // Ten sam zapis jeszcze raz i zmiana wyboru — wpis dostaje tylko stanowisko, któremu flaga się zmieniła.
    Livewire::test(ManageSaleSettings::class, ['record' => $fishery->id])
        ->assertFormSet([DayTicketPositions::FIELD => [(string) $first->id, (string) $third->id]])
        ->fillForm([DayTicketPositions::FIELD => [$first->id, $second->id]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(DayTicketPositions::designatedIds($fishery))->toBe([$first->id, $second->id])
        ->and(positionLogCount($first))->toBe(1)
        ->and(positionLogCount($second))->toBe(1)
        ->and(positionLogCount($third))->toBe(2);
});

test('the chips offer the positions of the fishery in natural order and mark withdrawn ones', function () {
    [$fishery, $first] = daySaleFishery();
    // Stanowisko z fikstury ma losową nazwę — nadajemy mu własną, żeby porządek dało się sprawdzić.
    $first->update(['name' => 'Stanowisko 1']);
    $tenth = dayPosition($fishery, 'Stanowisko 10');
    $second = dayPosition($fishery, 'Stanowisko 2', ['status' => PositionStatus::Withdrawn->value]);
    $foreign = Position::factory()->create([
        'fishery_id' => Fishery::factory()->forUser(User::factory()->create())->create()->id,
        'name' => 'Cudze',
    ]);

    $options = DayTicketPositions::options($fishery);

    expect(array_values($options))->toBe(['Stanowisko 1', 'Stanowisko 2 ('.__('withdrawn').')', 'Stanowisko 10'])
        ->and(array_keys($options))->toContain($tenth->id, $second->id)
        ->and(array_keys($options))->not->toContain($foreign->id);
});

test('the selected-only toggle and the chips are hidden without day tickets, and hidden state never touches the flags', function () {
    [$fishery, $first] = daySaleFishery([
        'day_ticket_sale_enabled' => true,
        'day_ticket_selected_positions_only' => true,
        'day_sale_start_time' => '05:00:00',
        'day_sale_end_time' => '22:00:00',
    ]);
    $second = dayPosition($fishery, 'Stanowisko 2');
    $first->update(['sells_day_tickets' => true]);

    // Przełącznik „tylko na wyznaczonych" wyłączony: chipy znikają, a podmieniony stan ukrytego pola niczego nie zapisuje.
    Livewire::test(ManageSaleSettings::class, ['record' => $fishery->id])
        ->assertFormFieldIsVisible(DayTicketPositions::FIELD)
        ->fillForm(['day_ticket_selected_positions_only' => false, DayTicketPositions::FIELD => [$second->id]])
        ->assertFormFieldIsHidden(DayTicketPositions::FIELD)
        ->call('save')
        ->assertHasNoFormErrors();

    expect($fishery->refresh()->day_ticket_selected_positions_only)->toBeFalse()
        ->and($first->refresh()->sells_day_tickets)->toBeTrue()
        ->and($second->refresh()->sells_day_tickets)->toBeFalse();

    // Ponowne włączenie przywraca wybór (R297): flagi były „uśpione", nie skasowane.
    Livewire::test(ManageSaleSettings::class, ['record' => $fishery->id])
        ->fillForm(['day_ticket_selected_positions_only' => true])
        ->assertFormFieldIsVisible(DayTicketPositions::FIELD)
        ->assertFormSet([DayTicketPositions::FIELD => [(string) $first->id]]);

    // Wyłączona sprzedaż dniówek ukrywa i przełącznik, i chipy: ich stan nie zapisuje się, a flagi zostają.
    Livewire::test(ManageSaleSettings::class, ['record' => $fishery->id])
        ->fillForm([
            'day_ticket_sale_enabled' => false,
            'day_ticket_selected_positions_only' => true,
            DayTicketPositions::FIELD => [],
        ])
        ->assertFormFieldIsHidden('day_ticket_selected_positions_only')
        ->assertFormFieldIsHidden(DayTicketPositions::FIELD)
        ->call('save')
        ->assertHasNoFormErrors();

    expect($first->refresh()->sells_day_tickets)->toBeTrue()
        ->and($fishery->refresh()->day_ticket_sale_enabled)->toBeFalse()
        ->and($fishery->day_ticket_selected_positions_only)->toBeFalse();
});

test('a position of another fishery in the chips is rejected and nothing is flagged', function () {
    [$fishery, $first] = daySaleFishery();
    $foreignOwner = User::factory()->create();
    $foreign = Position::factory()->create([
        'fishery_id' => Fishery::factory()->forUser($foreignOwner)->create()->id,
    ]);

    Livewire::test(ManageSaleSettings::class, ['record' => $fishery->id])
        ->fillForm(daySaleForm(['day_ticket_selected_positions_only' => true, DayTicketPositions::FIELD => [$first->id, $foreign->id]]))
        ->call('save')
        ->assertHasFormErrors([DayTicketPositions::FIELD]);

    expect($first->refresh()->sells_day_tickets)->toBeFalse()
        ->and($foreign->refresh()->sells_day_tickets)->toBeFalse()
        ->and($fishery->refresh()->day_ticket_sale_enabled)->toBeFalse();
});

test('saving warns when day tickets are limited to selected positions and none in sale is selected', function () {
    [$fishery, $first] = daySaleFishery();
    $withdrawn = dayPosition($fishery, 'Stanowisko 2', ['status' => PositionStatus::Withdrawn->value, 'sells_day_tickets' => true]);
    $title = __('No position is selected for day tickets');

    // Zero wyznaczonych w sprzedaży — wycofane wyznaczone stanowisko nie sprzedaje.
    Livewire::test(ManageSaleSettings::class, ['record' => $fishery->id])
        ->fillForm(daySaleForm(['day_ticket_selected_positions_only' => true, DayTicketPositions::FIELD => [$withdrawn->id]]))
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified($title);

    // Zapis przeszedł mimo ostrzeżenia — to ostrzeżenie, nie błąd.
    expect($fishery->refresh()->day_ticket_selected_positions_only)->toBeTrue();

    Livewire::test(ManageSaleSettings::class, ['record' => $fishery->id])
        ->fillForm([DayTicketPositions::FIELD => [$first->id]])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotNotified($title);

    // Bez ograniczenia do wyznaczonych stanowisk nie ma czego ostrzegać.
    Livewire::test(ManageSaleSettings::class, ['record' => $fishery->id])
        ->fillForm(['day_ticket_selected_positions_only' => false])
        ->call('save')
        ->assertNotNotified($title);
});

test('the fishery wizard does not ask about the day sale', function () {
    daySaleFishery();

    Livewire::test(CreateFishery::class)
        ->assertStatus(200)
        ->assertFormFieldDoesNotExist('day_ticket_sale_enabled')
        ->assertFormFieldDoesNotExist('day_pass_sale_enabled')
        ->assertFormFieldDoesNotExist('day_sale_start_time')
        ->assertFormFieldDoesNotExist('day_sale_end_time')
        ->assertFormFieldDoesNotExist('day_sale_horizon_hours')
        ->assertFormFieldDoesNotExist('day_sale_cutoff_time')
        ->assertFormFieldDoesNotExist('day_ticket_selected_positions_only');
});

test('an admin saves the day sale settings of any fishery', function () {
    Filament::setCurrentPanel('admin');
    // Pomocnik `createSuperAdmin()` nie zna uprawnień stanowiska — dokładamy je przed utworzeniem roli.
    Permission::firstOrCreate(['name' => 'update:position']);
    $this->actingAs($this->createSuperAdmin());

    $fishery = Fishery::factory()->forUser(User::factory()->create())->create([
        'day_start_time' => '15:00:00',
        'day_end_time' => '15:00:00',
        'timezone' => 'Europe/Warsaw',
    ]);
    $position = dayPosition($fishery, 'Stanowisko 1');

    Livewire::test(ManageSaleSettings::class, ['record' => $fishery->id])
        ->fillForm(daySaleForm(['day_ticket_selected_positions_only' => true, DayTicketPositions::FIELD => [$position->id]]))
        ->call('save')
        ->assertHasNoFormErrors();

    expect($fishery->refresh()->day_sale_start_time)->toBe('05:00:00')
        ->and($position->refresh()->sells_day_tickets)->toBeTrue();
});

test('the fishery log records the day sale fields', function () {
    [$fishery] = daySaleFishery();

    Livewire::test(ManageSaleSettings::class, ['record' => $fishery->id])
        ->fillForm(daySaleForm())
        ->call('save')
        ->assertHasNoFormErrors();

    $entry = Activity::query()
        ->where('subject_type', $fishery->getMorphClass())
        ->where('subject_id', $fishery->id)
        ->where('event', 'updated')
        ->latest('id')
        ->first();

    expect($entry->attribute_changes['attributes'])->toHaveKeys([
        'day_ticket_sale_enabled',
        'day_pass_sale_enabled',
        'day_sale_start_time',
        'day_sale_end_time',
        'day_sale_horizon_hours',
        'day_sale_cutoff_time',
    ]);
});
