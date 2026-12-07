<?php

namespace Tests\Feature;

use App\Filament\Resources\FisheryResource;
use App\Filament\Resources\FisheryResource\Pages\CreateFishery;
use App\Filament\Resources\FisheryResource\Pages\EditFishery;
use App\Models\Company;
use App\Models\Fishery;
use App\Models\State;
use App\Models\User;
use App\Services\OrganizationProvisioner;
use Filament\Facades\Filament;
use Livewire\Livewire;

/**
 * Regresja dla zadania 012: podgląd mapy przestał działać po upgradzie do Filamenta 5.
 *
 * Stary widok czytał wartości pól z DOM-u (selektory `.choices__item`,
 * `select#data\.state_id`) i wiązał obsługę kliknięcia przez `DOMContentLoaded` —
 * po nawigacji Livewire (`wire:navigate`) to zdarzenie już nie pada, więc przycisk
 * przestawał cokolwiek robić.
 *
 * ⚠️ Test celuje w to, co jest teraz źródłem prawdy: adres liczony SERWEROWO
 * w `ViewField::viewData()` z pól `live()`. Gdyby ktoś zdjął `live()` z pól adresu
 * albo wrócił do czytania DOM-u, `src` iframe'a przestanie nadążać za formularzem
 * i ten test zaczerwieni się — czego test samego kodu odpowiedzi HTTP nie zobaczy.
 *
 * ⚠️ Mapa nie ma już przełącznika „pokaż/ukryj". Druga wersja podglądu trzymała go
 * w Alpine (`x-data="{ shown: false }"`), ale każda aktualizacja pola `live()`
 * przerenderowuje ten fragment, więc stan wracał do `false` i mapa znikała tuż po
 * pokazaniu. Skoro adres i tak liczy się serwerowo, mapa pojawia się sama, gdy
 * adres jest kompletny — nie dokładaj tu lokalnego stanu.
 */
/**
 * ⚠️ Klucz Google Maps ustawiamy w teście, a nie liczymy na `.env`.
 * `GOOGLE_MAPS_API_KEY` nie występuje ani w `phpunit.xml`, ani w `.env.example`,
 * więc bez tego iframe w ogóle się nie renderuje (`$embedUrl` jest `null`)
 * i asercja `toContain('maps/embed')` przechodziła WYŁĄCZNIE na maszynie
 * deweloperskiej z kluczem w `.env`, a na czystym klonie i w CI czerwieniła się.
 */
beforeEach(function () {
    config()->set('services.google_maps.api_key', 'test-key');
    Filament::setCurrentPanel('owner');
});

test('map preview stays empty until the address is complete', function () {
    $owner = User::factory()->create();
    OrganizationProvisioner::forOwner($owner);
    $this->actingAs($owner);

    $html = Livewire::test(CreateFishery::class)->html();

    expect($html)->toContain(__('Enter the coordinates, or the street or building number, to see the map.'));
    expect($html)->not->toContain('maps/embed');
});

test('map preview embeds the address assembled from live form fields', function () {
    $owner = User::factory()->create();
    OrganizationProvisioner::forOwner($owner);
    $this->actingAs($owner);

    $state = State::factory()->create(['name' => 'Mazowieckie']);

    $html = Livewire::test(CreateFishery::class)
        ->fillForm([
            'street' => 'Kwiatowa',
            'building_number' => '12',
            'zip_code' => '00-001',
            'town' => 'Warszawa',
            'state_id' => $state->id,
        ])
        ->html();

    expect($html)->toContain('maps/embed');
    expect($html)->toContain(urlencode('Kwiatowa 12'));
    expect($html)->toContain(urlencode('00-001 Warszawa'));
    expect($html)->toContain(urlencode('Mazowieckie'));
});

test('map preview embeds the address when the building number is empty', function () {
    $owner = User::factory()->create();
    OrganizationProvisioner::forOwner($owner);
    $this->actingAs($owner);

    $state = State::factory()->create(['name' => 'Mazowieckie']);

    $html = Livewire::test(CreateFishery::class)
        ->fillForm([
            'street' => 'Kwiatowa',
            'building_number' => null,
            'zip_code' => '00-001',
            'town' => 'Warszawa',
            'state_id' => $state->id,
        ])
        ->html();

    expect($html)->toContain('maps/embed');
    expect($html)->toContain(urlencode('Kwiatowa,'));
});

/**
 * ⚠️ Numer jest opcjonalny, więc pusty stan pola to „wyczyszczone", a nie „jeszcze nie wczytane" —
 * podgląd nie może wtedy sięgać po numer z rekordu, bo pokazałby adres, którego po zapisie nie będzie.
 */
test('map preview drops a building number cleared while editing', function () {
    $owner = User::factory()->create();
    OrganizationProvisioner::forOwner($owner);
    $this->actingAs($owner);

    $state = State::factory()->create(['name' => 'Mazowieckie']);
    $company = Company::factory()->forUser($owner)->create();
    $fishery = Fishery::factory()->forUser($owner)->create([
        'company_id' => $company->id,
        'street' => 'Kwiatowa',
        'building_number' => '12',
        'zip_code' => '00-001',
        'town' => 'Warszawa',
        'state_id' => $state->id,
    ]);

    $html = Livewire::test(EditFishery::class, ['record' => $fishery->getRouteKey()])
        ->fillForm(['building_number' => ''])
        ->html();

    expect($html)->toContain('maps/embed');
    expect($html)->toContain(urlencode('Kwiatowa,'));
    expect($html)->not->toContain(urlencode('Kwiatowa 12'));
});

/*
 * Zadanie 071: współrzędne mają pierwszeństwo przed adresem, a sama miejscowość nie daje mapy.
 */
function mapPreviewOwner(): User
{
    $owner = User::factory()->create();
    OrganizationProvisioner::forOwner($owner);
    test()->actingAs($owner);

    return $owner;
}

test('map preview shows the place from the coordinates, not from the town', function () {
    mapPreviewOwner();

    $html = Livewire::test(CreateFishery::class)
        ->fillForm(['town' => 'Murowana Goślina', 'latitude' => '52,6312', 'longitude' => '17.0425'])
        ->html();

    expect($html)->toContain('maps/embed')
        ->and($html)->toContain('q='.urlencode('52.6312,17.0425'))
        ->and($html)->toContain('query='.urlencode('52.6312,17.0425'))
        ->and($html)->not->toContain('q='.urlencode('Murowana'));
});

test('map preview with only the town asks for coordinates', function () {
    mapPreviewOwner();

    $html = Livewire::test(CreateFishery::class)
        ->fillForm(['town' => 'Murowana Goślina'])
        ->html();

    expect($html)->toContain(__('Enter the coordinates, or the street or building number, to see the map.'))
        ->and($html)->not->toContain('maps/embed');
});

test('map preview shows a village address without a street', function () {
    mapPreviewOwner();
    $state = State::factory()->create(['name' => 'Wielkopolskie']);

    $html = Livewire::test(CreateFishery::class)
        ->fillForm(['town' => 'Łopuchówko', 'building_number' => '1', 'state_id' => $state->id])
        ->html();

    expect($html)->toContain('maps/embed')
        ->and($html)->toContain(urlencode('Łopuchówko 1, Wielkopolskie'));
});

test('a pasted Google Maps link fills both coordinates', function () {
    mapPreviewOwner();

    Livewire::test(CreateFishery::class)
        ->fillForm(['google_maps_link' => 'https://www.google.com/maps/place/X/@52.6,17.0,13z/data=!3d52.6312345!4d17.0425678'])
        ->assertSchemaStateSet(['latitude' => '52.6312345', 'longitude' => '17.0425678'])
        ->assertHasNoFormErrors(['google_maps_link']);
});

test('a short Google Maps link is refused with an instruction and fills nothing', function () {
    mapPreviewOwner();

    Livewire::test(CreateFishery::class)
        ->fillForm(['google_maps_link' => 'https://maps.app.goo.gl/AbCdEf123'])
        ->assertHasFormErrors(['google_maps_link'])
        ->assertSee(__('Short links are not supported. Open the link in your browser and paste the full address from the address bar.'))
        ->assertSchemaStateSet(['latitude' => null, 'longitude' => null]);
});

test('the map preview of fishery details uses the stored coordinates', function () {
    $owner = mapPreviewOwner();
    $fishery = Fishery::factory()->forUser($owner)->withoutAddress()->withCoordinates()->create(['town' => 'Murowana Goślina']);

    $this->get(FisheryResource::getUrl('manage', ['record' => $fishery], panel: 'owner'))
        ->assertOk()
        ->assertSee('q='.urlencode('52.6312,17.0425'), false)
        ->assertSee('52.6312,17.0425');
});

/** Rozstrzygnięcie 8 zadania 071: ulica jest opcjonalna, więc wyczyszczona nie wraca z rekordu na mapę. */
test('map preview drops a street cleared while editing', function () {
    $owner = mapPreviewOwner();
    $fishery = Fishery::factory()->forUser($owner)->create([
        'street' => 'Kwiatowa', 'building_number' => null, 'zip_code' => '00-001', 'town' => 'Warszawa',
    ]);

    $html = Livewire::test(EditFishery::class, ['record' => $fishery->getRouteKey()])
        ->fillForm(['street' => ''])
        ->html();

    expect($html)->not->toContain(urlencode('Kwiatowa'))
        ->and($html)->toContain(__('Enter the coordinates, or the street or building number, to see the map.'));
});

test('fishery details show a village address as the town with the number', function () {
    $owner = mapPreviewOwner();
    $fishery = Fishery::factory()->forUser($owner)->withoutAddress()->create(['town' => 'Łopuchówko', 'building_number' => '1']);

    $this->get(FisheryResource::getUrl('manage', ['record' => $fishery], panel: 'owner'))
        ->assertOk()
        ->assertSee(__('Street and number'))
        ->assertSee('Łopuchówko 1')
        ->assertSee('q='.urlencode('Łopuchówko 1'), false);
});
