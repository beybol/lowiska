<?php

namespace Tests\Feature;

use App\Enums\AnglerDataField;
use App\Enums\AnglerLinkStatus;
use App\Enums\FisherySection;
use App\Enums\PermitSaleProblem;
use App\Enums\ReservationSource;
use App\Filament\Resources\FisheryResource\Pages\EditFishery;
use App\Filament\Resources\FisheryResource\Pages\ManageAnglers;
use App\Filament\Resources\FisheryResource\Pages\ManageFishery;
use App\Filament\Resources\FisheryResource\Pages\ManagePermitPurchases;
use App\Filament\Resources\PermitPurchaseResource\Pages\CreatePermitPurchase;
use App\Http\Controllers\AnglerPhotoController;
use App\Models\AnglerProfile;
use App\Models\Fishery;
use App\Models\FisheryAngler;
use App\Models\LongTermPermit;
use App\Models\PermitPurchase;
use App\Models\User;
use App\Services\AnglerDataSharing;
use App\Services\AnglerDetails;
use App\Services\AnglerLinking;
use App\Services\AnglerPhotos;
use App\Services\OrganizationProvisioner;
use App\Services\Permits\PermitSale;
use App\Services\Permits\PermitSaleRequest;
use App\Services\PortalRoutes;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use ReflectionMethod;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\ReservationFixtures;

/**
 * Dane dodatkowe wędkarza i wymagania łowiska (zadanie 072): konto, udostępnienie przy połączeniu, wgląd łowiska,
 * blokada usunięcia, zdjęcie przez trasę z autoryzacją, kopia przy pozwoleniu i jej poprawka.
 */
beforeEach(function () {
    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:00', 'Europe/Warsaw'));
    Filament::setCurrentPanel('owner');
    Mail::fake();
    Storage::fake(AnglerPhotos::disk());
    Storage::fake('public');
});

afterEach(function () {
    Date::setTestNow();
});

/**
 * Łowisko z wymaganiami i relacja wędkarza z rezerwacji na `jan@example.com` (bez konta).
 *
 * @param  array<string, mixed>  $fishery
 * @return array{0: Fishery, 1: FisheryAngler, 2: User}
 */
function shop072(array $fishery = ['requires_card_number' => true, 'requires_photo' => true], string $email = 'jan@example.com'): array
{
    [$shop, $position, $owner] = ReservationFixtures::bookableFishery($fishery);
    $reservation = ReservationFixtures::book($position, '2026-05-13', 1, [
        'angler' => new AnglerDetails('Jan Kowalski', $email, '+48500100200'),
    ]);

    return [$shop->fresh(), $reservation->angler->fresh(), $owner];
}

function account072(string $email = 'jan@example.com'): User
{
    return User::factory()->create(['name' => 'Jan', 'surname' => 'Kowalski', 'email' => $email, 'phone' => '+48500100200']);
}

/** Zdjęcie w koncie — przez ten sam zapis co formularz konta. */
function photo072(User $user): void
{
    AnglerDataSharing::savePhoto($user, UploadedFile::fake()->image('me.jpg', 900, 700));
}

function link072(FisheryAngler $angler, User $user): FisheryAngler
{
    $linked = (new AnglerLinking)->linkFromAccount($angler, $user, []);
    expect($linked)->not->toBeNull();

    return $linked->fresh();
}

function permitType072(Fishery $fishery, array $attributes = []): LongTermPermit
{
    return LongTermPermit::factory()->forFishery($fishery)->create(array_merge([
        'name' => 'Roczne 2026',
        'is_active' => true,
        'valid_from' => '2026-05-01',
        'valid_to' => '2026-12-31',
        'price' => 450,
        'sales_limit' => null,
        'is_for_child' => false,
    ], $attributes));
}

function previewHtml072($page, FisheryAngler $angler): string
{
    $page->mountTableAction('preview', $angler);
    $component = $page->instance();

    return (new ReflectionMethod($component, 'getMountedActionSchema'))->invoke($component)->toHtml();
}

test('one place answers which details are missing for a purchase in a fishery', function () {
    [$fishery] = shop072();
    $user = account072();
    $none = Fishery::factory()->create();

    expect(AnglerDataSharing::missingForPurchase(null, $fishery))->toBe([AnglerDataField::CardNumber, AnglerDataField::Photo])
        ->and(AnglerDataSharing::missingForPurchase($user, $fishery))->toBe([AnglerDataField::CardNumber, AnglerDataField::Photo]);

    AnglerDataSharing::saveCardNumber($user, 'PZW-WA 12/34567');

    expect(AnglerDataSharing::missingForPurchase($user->fresh(), $fishery))->toBe([AnglerDataField::Photo])
        ->and(AnglerDataSharing::missingForPurchase($user->fresh(), $none))->toBe([]);

    photo072($user);

    expect(AnglerDataSharing::missingForPurchase($user->fresh(), $fishery))->toBe([]);
});

test('linking shares only the required fields filled in the account, and the link goes through without the rest', function () {
    [$fishery, $angler] = shop072();
    $user = account072();
    AnglerDataSharing::saveCardNumber($user, 'PZW-WA 12/34567');

    $linked = link072($angler, $user);

    expect($linked->card_number_shared_at)->not->toBeNull()
        ->and($linked->photo_shared_at)->toBeNull()
        ->and(AnglerDataSharing::visibleFields($linked))->toBe([AnglerDataField::CardNumber])
        ->and(AnglerDataSharing::visibleValue($linked, AnglerDataField::CardNumber))->toBe('PZW-WA 12/34567');

    // Pole wymagane, a nieuzupełnione przy połączeniu — operator widzi „nie udostępniono" (R34).
    $rows = collect(AnglerDataSharing::operatorView($linked))->keyBy(fn (array $row): string => $row['field']->value);
    expect($rows['photo']['shared'])->toBeFalse()
        ->and($rows['photo']['value'])->toBeNull()
        ->and($rows['card_number']['value'])->toBe('PZW-WA 12/34567');

    // Zdjęcie dodane po połączeniu nie udostępnia się samo.
    photo072($user);
    expect(AnglerDataSharing::canSee($linked->fresh(), AnglerDataField::Photo))->toBeFalse();

    $log = Activity::query()->where('event', AnglerDataSharing::LOG_EVENT)->where('subject_id', $linked->getKey())->first();
    expect($log?->properties['fields'])->toBe(['card_number']);
});

test('linking with the token (049) shares the required details as well', function () {
    [$fishery, $angler] = shop072(['requires_card_number' => true]);
    $user = account072();
    AnglerDataSharing::saveCardNumber($user, 'K-1');
    $linking = new AnglerLinking;
    $token = $linking->issueLinkToken($angler, 'jan@example.com');

    $linked = $linking->link($angler->fresh(), $user, AnglerLinking::hash($token), []);

    expect($linked?->fresh()->card_number_shared_at)->not->toBeNull();
});

test('turning a requirement off keeps earlier shares visible, and a new link after it does not share the field', function () {
    [$fishery, $angler] = shop072(['requires_card_number' => true]);
    $user = account072();
    AnglerDataSharing::saveCardNumber($user, 'K-1');
    $linked = link072($angler, $user);

    $fishery->update(['requires_card_number' => false]);

    expect(AnglerDataSharing::canSee($linked->fresh(), AnglerDataField::CardNumber))->toBeTrue();

    // Nowe połączenie po wyłączeniu wymagania nie niesie pola.
    $position = $fishery->positions()->first();
    $other = ReservationFixtures::book($position, '2026-06-10', 1, ['angler' => new AnglerDetails('Anna Nowak', 'anna@example.com')])->angler;
    $anna = account072('anna@example.com');
    AnglerDataSharing::saveCardNumber($anna, 'K-2');

    $annaLinked = link072($other, $anna);

    expect($annaLinked->card_number_shared_at)->toBeNull()
        ->and(AnglerDataSharing::visibleFields($annaLinked))->toBe([]);
});

test('an unlinked relation sees nothing, even with the field filled in the account', function () {
    [, $angler] = shop072();
    $user = account072();
    AnglerDataSharing::saveCardNumber($user, 'K-1');
    $angler->forceFill(['card_number_shared_at' => CarbonImmutable::now(), 'user_id' => $user->getKey()])->save();

    expect(AnglerDataSharing::visibleFields($angler->fresh()))->toBe([])
        ->and(AnglerDataSharing::operatorView($angler->fresh()))->toBe([]);
});

test('a field shared with a linked fishery cannot be removed but can be changed', function () {
    [$fishery, $angler] = shop072();
    $user = account072();
    AnglerDataSharing::saveCardNumber($user, 'K-1');
    photo072($user);
    link072($angler, $user);
    $this->actingAs($user);

    $this->post(route(PortalRoutes::accountRouteName('details', 'pl').'.card'), ['card_number' => ''])
        ->assertRedirect(PortalRoutes::accountUrl('details', 'pl'))
        ->assertSessionHas('account_blocked', fn (string $message): bool => str_contains($message, $fishery->name));
    expect($user->anglerProfile()->first()->card_number)->toBe('K-1');

    $this->post(route(PortalRoutes::accountRouteName('details', 'pl').'.card'), ['card_number' => 'K-2'])
        ->assertSessionHas('account_notice');
    expect($user->anglerProfile()->first()->card_number)->toBe('K-2');

    $path = $user->anglerProfile()->first()->photo_path;
    $this->post(route(PortalRoutes::accountRouteName('details', 'pl').'.photo-remove'))
        ->assertSessionHas('account_blocked', fn (string $message): bool => str_contains($message, $fishery->name)
            && ! str_contains($message, 'odłącz'));
    expect($user->anglerProfile()->first()->photo_path)->toBe($path);

    $this->post(route(PortalRoutes::accountRouteName('details', 'pl').'.photo-save'), ['photo' => UploadedFile::fake()->image('new.png', 600, 600)])
        ->assertSessionHas('account_notice');
    $profile = $user->anglerProfile()->first();
    expect($profile->photo_path)->not->toBe($path)
        ->and($profile->photo_path)->toEndWith('.png')
        ->and(Storage::disk(AnglerPhotos::disk())->exists($path))->toBeFalse()
        ->and(Storage::disk(AnglerPhotos::disk())->exists($profile->photo_path))->toBeTrue();
});

test('a field not shared with any linked fishery can be removed', function () {
    $user = account072();
    AnglerDataSharing::saveCardNumber($user, 'K-1');
    photo072($user);
    $path = $user->anglerProfile()->first()->photo_path;

    expect(AnglerDataSharing::saveCardNumber($user, ''))->toBe([])
        ->and(AnglerDataSharing::remove($user, AnglerDataField::Photo))->toBe([]);

    $profile = $user->anglerProfile()->first();
    expect($profile->card_number)->toBeNull()
        ->and($profile->photo_path)->toBeNull()
        ->and(Storage::disk(AnglerPhotos::disk())->exists($path))->toBeFalse();
});

test('the account page lists the fields, the shares and validates the photo', function () {
    [$fishery, $angler] = shop072();
    $user = account072();
    AnglerDataSharing::saveCardNumber($user, 'PZW-WA 12/34567');
    link072($angler, $user);
    $this->actingAs($user);

    $response = $this->get(PortalRoutes::accountUrl('details', 'pl'))
        ->assertOk()
        ->assertSee('PZW-WA 12/34567')
        ->assertSee($fishery->name)
        ->assertSee(__('Additional details', [], 'pl'));
    expect($response->headers->get('Cache-Control'))->toContain('no-store');

    $this->post(route(PortalRoutes::accountRouteName('details', 'pl').'.photo-save'), ['photo' => UploadedFile::fake()->create('scan.pdf', 100, 'application/pdf')])
        ->assertSessionHasErrors('photo', null, 'photo');
    $this->post(route(PortalRoutes::accountRouteName('details', 'pl').'.photo-save'), ['photo' => UploadedFile::fake()->image('big.jpg')->size(6000)])
        ->assertSessionHasErrors('photo', null, 'photo');
    $this->post(route(PortalRoutes::accountRouteName('details', 'pl').'.card'), ['card_number' => str_repeat('1', 51)])
        ->assertSessionHasErrors('card_number', null, 'card');
});

test('a file that can not be read as a photo is a validation error of the photo field and leaves nothing behind', function () {
    $user = account072();
    photo072($user);
    $path = $user->anglerProfile()->first()->photo_path;
    $files = Storage::disk(AnglerPhotos::disk())->allFiles();
    // Rozszerzenie i typ zgłoszony przez przeglądarkę są poprawne, treść nie jest obrazem.
    $broken = UploadedFile::fake()->createWithContent('broken.jpg', "\xFF\xD8\xFF\xE0".str_repeat('to nie jest zdjęcie ', 20));

    $this->actingAs($user)
        ->post(route(PortalRoutes::accountRouteName('details', 'pl').'.photo-save'), ['photo' => $broken])
        ->assertSessionHasErrors('photo', null, 'photo');

    expect(fn () => AnglerDataSharing::savePhoto($user, $broken))->toThrow(ValidationException::class);

    expect($user->anglerProfile()->first()->photo_path)->toBe($path)
        ->and(Storage::disk(AnglerPhotos::disk())->allFiles())->toBe($files);
});

test('the uploaded photo is re-encoded without metadata and lives only on the private disk', function () {
    $user = account072();
    $upload = UploadedFile::fake()->image('me.jpg', 3000, 2000);

    AnglerDataSharing::savePhoto($user, $upload);
    $path = $user->anglerProfile()->first()->photo_path;

    expect($path)->toStartWith('angler-photos/')
        ->and(Storage::disk(AnglerPhotos::disk())->exists($path))->toBeTrue()
        ->and(Storage::disk('public')->allFiles())->toBe([]);

    [$width] = getimagesizefromstring(Storage::disk(AnglerPhotos::disk())->get($path));
    expect($width)->toBeLessThanOrEqual(2560);
});

test('the photo is served only to its owner and to a linked fishery it was shared with — a direct address gives 404', function () {
    [$fishery, $angler, $owner] = shop072();
    $user = account072();
    photo072($user);
    $linked = link072($angler, $user);
    $path = $user->anglerProfile()->first()->photo_path;

    // Właściciel konta.
    $this->actingAs($user)->get(route(PortalRoutes::accountRouteName('details', 'pl').'.photo'))->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    // Wędkarz bez zdjęcia — 404, a cudzego zdjęcia konto nie dostanie przez trasę panelu.
    $stranger = account072('obcy@example.com');
    $this->actingAs($stranger)->get(route(PortalRoutes::accountRouteName('details', 'pl').'.photo'))->assertNotFound();
    $this->actingAs($stranger)->get(AnglerPhotoController::anglerUrl($linked))->assertNotFound();

    // Łowisko połączone z udostępnieniem.
    $this->actingAs($owner)->get(AnglerPhotoController::anglerUrl($linked))->assertOk();

    // Właściciel innego łowiska.
    $foreign = User::factory()->create();
    OrganizationProvisioner::forOwner($foreign);
    $this->actingAs($foreign->fresh())->get(AnglerPhotoController::anglerUrl($linked))->assertNotFound();

    // Bezpośredni adres pliku nie istnieje.
    $this->get('/storage/'.$path)->assertNotFound();
    $this->get('/storage/app/private/'.$path)->assertNotFound();

    // Gość — logowanie.
    auth()->logout();
    $this->get(AnglerPhotoController::anglerUrl($linked))->assertRedirect(route('login'));
});

test('the fishery does not get the photo when it was not shared with it or the relation is not linked', function () {
    [$fishery, $angler, $owner] = shop072(['requires_card_number' => true]);
    $user = account072();
    photo072($user);
    $linked = link072($angler, $user);

    // Zdjęcie nie było wymagane przy połączeniu — nie udostępnione.
    $this->actingAs($owner)->get(AnglerPhotoController::anglerUrl($linked))->assertNotFound();

    // Udostępnione, ale relacja już nie `linked`.
    $linked->forceFill(['photo_shared_at' => CarbonImmutable::now(), 'status' => AnglerLinkStatus::Revoked])->save();
    $this->actingAs($owner)->get(AnglerPhotoController::anglerUrl($linked->fresh()))->assertNotFound();
});

test('an operator entry copies the card number and a separate photo file, frozen against account changes', function () {
    [$fishery, $angler, $owner] = shop072();
    $user = account072();
    AnglerDataSharing::saveCardNumber($user, 'K-1');
    photo072($user);
    $linked = link072($angler, $user);
    $type = permitType072($fishery);

    $outcome = (new PermitSale)->sell(new PermitSaleRequest(
        fishery: $fishery,
        permit: $type,
        angler: $linked,
        source: ReservationSource::Operator,
        holderCardNumber: ' K-1 ',
    ));
    $purchase = $outcome->purchase->fresh();
    $accountPhoto = $user->anglerProfile()->first()->photo_path;

    expect($purchase->holder_card_number)->toBe('K-1')
        ->and($purchase->holder_photo_path)->toStartWith('permit-photos/')
        ->and($purchase->holder_photo_path)->not->toBe($accountPhoto)
        ->and(Storage::disk(AnglerPhotos::disk())->exists($purchase->holder_photo_path))->toBeTrue();

    // Zmiana w koncie nie zmienia kopii.
    AnglerDataSharing::saveCardNumber($user, 'K-9');
    photo072($user);

    expect($purchase->fresh()->holder_card_number)->toBe('K-1')
        ->and(Storage::disk(AnglerPhotos::disk())->exists($purchase->holder_photo_path))->toBeTrue();

    // Kopię widzi łowisko z zakresu; obce — 404.
    $this->actingAs($owner)->get(AnglerPhotoController::permitUrl($purchase))->assertOk();
    $foreign = User::factory()->create();
    OrganizationProvisioner::forOwner($foreign);
    $this->actingAs($foreign->fresh())->get(AnglerPhotoController::permitUrl($purchase))->assertNotFound();
});

test('a child permit and a fishery without the requirement get no copy; a missing number does not block the entry', function () {
    [$fishery, $angler] = shop072();
    $user = account072();
    photo072($user);
    $linked = link072($angler, $user);
    $adult = permitType072($fishery);
    $child = permitType072($fishery, ['name' => 'Dziecięce', 'is_for_child' => true, 'price' => 50]);

    $own = (new PermitSale)->sell(new PermitSaleRequest(fishery: $fishery, permit: $adult, angler: $linked, source: ReservationSource::Operator));
    $kid = (new PermitSale)->sell(new PermitSaleRequest(fishery: $fishery, permit: $child, angler: $linked, source: ReservationSource::Operator, childName: 'Ola Kowalska', holderCardNumber: 'K-1'));

    expect($own->succeeded)->toBeTrue()
        ->and($own->purchase->holder_card_number)->toBeNull()
        ->and($kid->succeeded)->toBeTrue($kid->message() ?? '')
        ->and($kid->purchase->holder_card_number)->toBeNull()
        ->and($kid->purchase->holder_photo_path)->toBeNull()
        ->and((new PermitSale)->correctHolderCardNumber($kid->purchase, 'X')->problem)->toBe(PermitSaleProblem::ChildWithoutHolderData);

    [$plain, $plainAngler] = shop072([], 'ewa@example.com');
    $sold = (new PermitSale)->sell(new PermitSaleRequest(fishery: $plain, permit: permitType072($plain), angler: $plainAngler, source: ReservationSource::Operator, holderCardNumber: 'K-5'));
    expect($sold->purchase->holder_card_number)->toBeNull();
});

test('the operator corrects the number in the copy, with an entry in the permit history', function () {
    [$fishery, $angler, $owner] = shop072(['requires_card_number' => true]);
    $type = permitType072($fishery);
    $purchase = (new PermitSale)->sell(new PermitSaleRequest(fishery: $fishery, permit: $type, angler: $angler, source: ReservationSource::Operator, holderCardNumber: 'K-1'))->purchase;
    $this->actingAs($owner);

    Livewire::test(ManagePermitPurchases::class, ['record' => $fishery->getKey()])
        ->assertActionVisible(TestAction::make('holderData')->table($purchase))
        ->callAction(TestAction::make('correctHolderCardNumber')->table($purchase), ['holder_card_number' => 'K-2'])
        ->assertHasNoActionErrors();

    expect($purchase->fresh()->holder_card_number)->toBe('K-2');

    $log = Activity::query()->where('subject_type', $purchase->getMorphClass())->where('subject_id', $purchase->getKey())->where('event', 'updated')->latest('id')->first();
    expect($log->log_name)->toBe(PermitPurchase::LOG_NAME)
        ->and($log->attribute_changes['old']['holder_card_number'])->toBe('K-1')
        ->and($log->attribute_changes['attributes']['holder_card_number'])->toBe('K-2');
});

test('the operator form suggests the number shared with this fishery and saves it into the copy', function () {
    [$fishery, $angler, $owner] = shop072(['requires_card_number' => true]);
    $user = account072();
    AnglerDataSharing::saveCardNumber($user, 'PZW 77');
    $linked = link072($angler, $user);
    $type = permitType072($fishery);
    $this->actingAs($owner);

    Livewire::withQueryParams(['fishery' => $fishery->getKey()])
        ->test(CreatePermitPurchase::class)
        ->fillForm(['fishery_angler_id' => $linked->getKey()])
        ->assertSchemaStateSet(['holder_card_number' => 'PZW 77'])
        ->fillForm(['long_term_permit_id' => $type->getKey(), 'holder_card_number' => 'PZW 78'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(PermitPurchase::query()->latest('id')->first()->holder_card_number)->toBe('PZW 78')
        ->and($user->anglerProfile()->first()->card_number)->toBe('PZW 77');
});

test('the angler preview shows shared details only for a linked angler who shared them', function () {
    [$fishery, $angler, $owner] = shop072();
    $user = account072();
    AnglerDataSharing::saveCardNumber($user, 'PZW-WA 12/34567');
    $linked = link072($angler, $user);
    $position = $fishery->positions()->first();
    $plain = ReservationFixtures::book($position, '2026-06-10', 1, ['angler' => new AnglerDetails('Anna Nowak', 'anna@example.com')])->angler;
    $this->actingAs($owner);

    $page = Livewire::test(ManageAnglers::class, ['record' => $fishery->getKey()]);
    $html = previewHtml072($page, $linked);

    expect($html)->toContain('PZW-WA 12/34567')
        ->and($html)->toContain(__('Not shared'));

    $plainHtml = previewHtml072(Livewire::test(ManageAnglers::class, ['record' => $fishery->getKey()]), $plain);
    expect($plainHtml)->not->toContain(__('Additional details'));
});

test('the requirement of the card number forces "fishing licence required" in the form and in the model', function () {
    [$fishery, , $owner] = shop072([]);
    $fishery->update(['fishing_license_required' => false]);
    $this->actingAs($owner);

    Livewire::test(EditFishery::class, ['record' => $fishery->getKey()])
        ->fillForm(['requires_card_number' => true])
        ->assertSchemaStateSet(['fishing_license_required' => 1])
        ->assertFormFieldDisabled('fishing_license_required')
        ->call('save')
        ->assertHasNoFormErrors();

    expect($fishery->fresh()->requires_card_number)->toBeTrue()
        ->and($fishery->fresh()->fishing_license_required)->toBeTrue();

    // Wyłączenie niczego nie cofa (R96).
    $fishery->fresh()->update(['requires_card_number' => false]);
    expect($fishery->fresh()->fishing_license_required)->toBeTrue();

    $fishery->fresh()->update(['fishing_license_required' => false, 'requires_card_number' => true]);
    expect($fishery->fresh()->fishing_license_required)->toBeTrue();
});

test('the fishery preview and the portal show the requirements for anglers', function () {
    [$fishery, , $owner] = shop072(['requires_photo' => true]);
    $fishery->update(['published_at' => CarbonImmutable::now()]);
    $this->actingAs($owner);

    Livewire::test(ManageFishery::class, ['record' => $fishery->getKey()])
        ->assertSee(FisherySection::AnglerRequirements->label())
        ->assertSee(__('Angler photo'));

    auth()->logout();
    app()->setLocale('pl');
    $url = PortalRoutes::fisheryUrl($fishery->fresh(), 'pl');
    $this->get($url)->assertOk()->assertSee('data-angler-requirements', false)->assertSee(__('Angler photo', [], 'pl'));

    $fishery->update(['requires_photo' => false]);
    $this->get($url)->assertOk()->assertDontSee('data-angler-requirements', false);
});

test('the link screen lists the required details the fishery will see', function () {
    [$fishery, $angler] = shop072();
    $user = account072();
    AnglerDataSharing::saveCardNumber($user, 'PZW-WA 12/34567');
    $this->actingAs($user);

    $this->get(PortalRoutes::accountUrl('link', 'pl', $angler->getKey()))
        ->assertOk()
        ->assertSee('data-link-required-data', false)
        ->assertSee('PZW-WA 12/34567')
        ->assertSee(__('not provided — you will add it in your account or with your next online purchase', [], 'pl'));
});

test('the profile of the account keeps a history without the photo content', function () {
    $user = account072();
    AnglerDataSharing::saveCardNumber($user, 'K-1');
    photo072($user);

    $profile = AnglerProfile::query()->where('user_id', $user->getKey())->first();
    $logs = Activity::query()->where('subject_type', $profile->getMorphClass())->where('subject_id', $profile->getKey())->get();

    expect($logs)->not->toBeEmpty()
        ->and($logs->pluck('attribute_changes')->flatten()->filter(fn ($value): bool => is_string($value) && strlen($value) > 200)->all())->toBe([]);
});
