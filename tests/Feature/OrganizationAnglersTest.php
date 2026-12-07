<?php

namespace Tests\Feature;

use App\Enums\AnglerLinkStatus;
use App\Enums\BookingProblem;
use App\Enums\PermitSaleProblem;
use App\Enums\PositionStatus;
use App\Enums\ReservationSource;
use App\Filament\Resources\FisheryResource\Pages\ManageAnglers;
use App\Filament\Resources\ReservationResource\Pages\CreateReservation;
use App\Mail\ReservationRequestMail;
use App\Models\Company;
use App\Models\Fishery;
use App\Models\FisheryAngler;
use App\Models\LongTermPermit;
use App\Models\OrganizationAngler;
use App\Models\Position;
use App\Models\Reservation;
use App\Models\SalePeriod;
use App\Models\User;
use App\Services\OrganizationAnglers;
use App\Services\Permits\PermitSale;
use App\Services\Permits\PermitSaleRequest;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Mail;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use ReflectionMethod;
use Tests\Support\ReservationFixtures;
use Tests\Support\StayFixtures;

/**
 * Wędkarze wspólni w łowiskach jednej organizacji (zadanie 063, ADR-034 C): osoba w organizacji grupuje relacje,
 * relacja z łowiskiem (dane, notatki, zgody) zostaje per łowisko, widoczność kończy się na granicy organizacji.
 */
beforeEach(function () {
    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:00', 'Europe/Warsaw'));
    Filament::setCurrentPanel('owner');
    Mail::fake();
});

afterEach(function () {
    Date::setTestNow();
});

/**
 * Drugie łowisko TEJ SAMEJ organizacji ze stanowiskiem gotowym do rezerwacji.
 *
 * @return array{0: Fishery, 1: Position}
 */
function sisterFishery(Fishery $fishery, string $name = 'Leśne'): array
{
    $sister = Fishery::factory()->create([
        'company_id' => $fishery->company_id,
        'name' => $name,
        'day_start_time' => '15:00:00',
        'day_end_time' => '15:00:00',
        'timezone' => 'Europe/Warsaw',
    ]);
    SalePeriod::factory()->create(['fishery_id' => $sister->id, 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31']);
    $position = Position::factory()->create(['fishery_id' => $sister->id, 'status' => PositionStatus::Available]);
    StayFixtures::rate($sister);

    return [$sister->fresh(), $position->fresh()];
}

/**
 * @param  array<string, mixed>  $attributes
 */
function relationIn(Fishery $fishery, string $name, ?string $email = null, ?string $phone = null, array $attributes = []): FisheryAngler
{
    return FisheryAngler::query()->create(array_merge([
        'fishery_id' => $fishery->id,
        'given_name' => $name,
        'given_email' => $email,
        'given_phone' => $phone,
    ], $attributes))->fresh();
}

function sharedPreviewHtml(Testable $page, FisheryAngler $angler): string
{
    $page->mountTableAction('preview', $angler);
    $component = $page->instance();

    return (new ReflectionMethod($component, 'getMountedActionSchema'))->invoke($component)->toHtml();
}

test('every relation belongs to a person of its fishery organization; a relation typed from scratch is a new person', function () {
    [$gackie] = ReservationFixtures::bookableFishery();
    [$lesne] = sisterFishery($gackie);

    $jan = relationIn($gackie, 'Jan Kowalski', 'jan@example.com');
    // Ten sam adres wpisany od zera w drugim łowisku to NIE ta sama osoba — e-mail od operatora nie jest tożsamością.
    $typed = relationIn($lesne, 'Jan Kowalski', 'jan@example.com');

    expect($jan->person->organization_id)->toBe($gackie->organization_id)
        ->and($typed->organization_angler_id)->not->toBe($jan->organization_angler_id);
});

test('the operator of a sister fishery finds the angler, sees only shared data, and booking creates a new relation that goes the confirmation path', function () {
    [$gackie, , $owner] = ReservationFixtures::bookableFishery(['name' => 'Gackie']);
    [$lesne, $position] = sisterFishery($gackie);
    $account = User::factory()->create(['name' => 'Jan', 'surname' => 'Kowalski', 'email' => 'jan@example.com', 'phone' => '+48600000001']);
    $jan = relationIn($gackie, 'Jan K.', 'jan@example.com', '+48500100200', [
        'user_id' => $account->id,
        'status' => AnglerLinkStatus::Linked->value,
        'phone_override' => '+48999999999',
        'notes' => 'Tajna notatka Gackiego',
    ]);
    $this->actingAs($owner);

    $candidates = FisheryAngler::similarTo($lesne, 'kowalski', null);
    expect($candidates->modelKeys())->toBe([$jan->id])
        // Telefon nadpisany w Gackim nie wychodzi poza Gackie (R1).
        ->and($candidates->first()->sharedContact()['phone'])->toBe('+48600000001')
        // Wyszukiwanie po nadpisanym numerze nie znajduje osoby w innym łowisku.
        ->and(FisheryAngler::similarTo($lesne, null, '999999999'))->toBeEmpty();

    Livewire::withQueryParams(['fishery' => $lesne->id])
        ->test(CreateReservation::class)
        ->fillForm(['angler_name' => 'kowalski', 'position_id' => $position->id, 'starts_on' => '2026-05-20', 'nights' => 1, 'anglers' => 1, 'companions' => 0])
        ->assertSee(__('From :fishery', ['fishery' => 'Gackie']))
        ->assertDontSee('+48999999999')
        ->assertDontSee('Tajna notatka Gackiego')
        ->callAction(TestAction::make('useSimilarAngler0')->schemaComponent('similarAngler0'))
        ->assertSchemaStateSet(['fishery_angler_id' => (string) $jan->id, 'angler_phone' => '+48600000001'])
        ->call('create')
        ->assertHasNoFormErrors();

    $reservation = Reservation::query()->sole();
    $inLesne = $reservation->angler;

    expect($inLesne->fishery_id)->toBe($lesne->id)
        ->and($inLesne->id)->not->toBe($jan->id)
        ->and($inLesne->organization_angler_id)->toBe($jan->organization_angler_id)
        // Nowa relacja jak dla nowego wędkarza: bez konta, bez notatek i nadpisania innego łowiska (R1, R2).
        ->and($inLesne->user_id)->toBeNull()
        ->and($inLesne->notes)->toBeNull()
        ->and($inLesne->phone_override)->toBeNull()
        ->and($inLesne->given_name)->toBe('Jan Kowalski')
        ->and($inLesne->given_email)->toBe('jan@example.com')
        ->and($inLesne->given_phone)->toBe('+48600000001')
        // Pierwsza rezerwacja w Leśnym — prośba o potwierdzenie na relację z Leśnym (dokumenty tego łowiska).
        ->and($inLesne->status)->toBe(AnglerLinkStatus::Pending)
        ->and($inLesne->link_token_hash)->not->toBeNull();
    Mail::assertSent(ReservationRequestMail::class, fn (ReservationRequestMail $mail): bool => $mail->hasTo('jan@example.com'));

    // Kolejny wybór tej samej osoby w Leśnym trafia w tę samą relację (R4) — osoba znika z „innych łowisk".
    expect(FisheryAngler::query()->sharedWith($lesne)->exists())->toBeFalse();
    $again = ReservationFixtures::attempt($position, '2026-06-10', 1, ['angler' => $jan->fresh()]);
    expect($again->succeeded)->toBeTrue()
        ->and($again->reservation->fishery_angler_id)->toBe($inLesne->id)
        ->and(FisheryAngler::query()->where('fishery_id', $lesne->id)->count())->toBe(1);
});

test('anglers of another organization are invisible and a tampered angler id books nothing', function () {
    [$gackie, , $owner] = ReservationFixtures::bookableFishery();
    [$lesne, $position] = sisterFishery($gackie);
    [$foreignFishery] = ReservationFixtures::bookableFishery();
    $stranger = relationIn($foreignFishery, 'Jan Kowalski', 'obcy@example.com', '+48500100200');
    $this->actingAs($owner);

    expect(FisheryAngler::similarTo($lesne, 'Kowalski', '500100200'))->toBeEmpty()
        ->and(FisheryAngler::query()->sharedWith($lesne)->pluck('id')->all())->toBe([])
        ->and(OrganizationAnglers::selectable($lesne, $stranger->id))->toBeNull();

    Livewire::withQueryParams(['fishery' => $lesne->id])
        ->test(CreateReservation::class)
        ->fillForm(['fishery_angler_id' => (string) $stranger->id, 'angler_name' => 'X', 'position_id' => $position->id, 'starts_on' => '2026-05-20', 'nights' => 1, 'anglers' => 1, 'companions' => 0])
        ->call('create');

    expect(Reservation::query()->count())->toBe(0)
        ->and(FisheryAngler::query()->where('fishery_id', $lesne->id)->count())->toBe(0);

    // Usługa zapisu też nie przyjmie relacji obcej organizacji.
    expect(fn () => ReservationFixtures::attempt($position, '2026-05-20', 1, ['angler' => $stranger]))
        ->toThrow(\InvalidArgumentException::class);

    // Lista „Z innych łowisk" nie pokazuje obcych, a akcja na podmienionym rekordzie nic nie zapisuje.
    Livewire::test(ManageAnglers::class, ['record' => $lesne->getKey()])
        ->set('activeTab', ManageAnglers::TAB_ORGANIZATION)
        ->assertCanNotSeeTableRecords([$stranger]);
    expect(FisheryAngler::query()->where('fishery_id', $lesne->id)->count())->toBe(0);
});

test('an angler whose email another person already uses in this fishery is refused, not merged', function () {
    [$gackie] = ReservationFixtures::bookableFishery();
    [$lesne, $position] = sisterFishery($gackie);
    $permit = LongTermPermit::factory()->forFishery($lesne)->create(['is_active' => true, 'valid_from' => '2026-05-01', 'valid_to' => '2026-12-31', 'price' => 100, 'sales_limit' => null, 'is_for_child' => false]);
    $jan = relationIn($gackie, 'Jan Kowalski', 'jan@example.com');
    relationIn($lesne, 'Ktoś Inny', 'JAN@example.com');

    $booking = ReservationFixtures::attempt($position, '2026-05-20', 1, ['angler' => $jan]);
    $sale = (new PermitSale)->sell(new PermitSaleRequest(fishery: $lesne, permit: $permit->fresh(), angler: $jan, source: ReservationSource::Operator));

    expect($booking->succeeded)->toBeFalse()
        ->and($booking->problem)->toBe(BookingProblem::EmailTaken)
        ->and($sale->succeeded)->toBeFalse()
        ->and($sale->problem)->toBe(PermitSaleProblem::EmailTaken)
        ->and(FisheryAngler::query()->where('fishery_id', $lesne->id)->count())->toBe(1);
});

test('a permit bought in one fishery for both lakes is shown with the angler in the other, without notes or overridden phone', function () {
    [$gackie, , $owner] = ReservationFixtures::bookableFishery(['name' => 'Gackie']);
    [$lesne, $position] = sisterFishery($gackie);
    $both = LongTermPermit::factory()->forFishery($gackie)->create(['name' => 'Dwa jeziora', 'is_active' => true, 'valid_from' => '2026-05-01', 'valid_to' => '2026-12-31', 'price' => 450, 'sales_limit' => null, 'is_for_child' => false]);
    $both->fisheries()->attach($lesne);
    $onlyGackie = LongTermPermit::factory()->forFishery($gackie)->create(['name' => 'Tylko Gackie', 'is_active' => true, 'valid_from' => '2026-05-01', 'valid_to' => '2026-12-31', 'price' => 200, 'sales_limit' => null, 'is_for_child' => false]);
    $jan = relationIn($gackie, 'Jan Kowalski', 'jan@example.com', '+48500100200', ['notes' => 'Notatka Gackiego']);

    $sold = (new PermitSale)->sell(new PermitSaleRequest(fishery: $gackie, permit: $both->fresh(), angler: $jan, source: ReservationSource::Operator));
    (new PermitSale)->sell(new PermitSaleRequest(fishery: $gackie, permit: $onlyGackie->fresh(), angler: $jan, source: ReservationSource::Operator));
    $inLesne = ReservationFixtures::attempt($position, '2026-05-20', 1, ['angler' => $jan])->reservation->angler;
    $this->actingAs($owner);

    expect($inLesne->permitsCoveringFishery()->pluck('id')->all())->toBe([$sold->purchase->id]);

    $html = sharedPreviewHtml(Livewire::test(ManageAnglers::class, ['record' => $lesne->getKey()]), $inLesne);

    expect($html)->toContain('Dwa jeziora')
        ->toContain('Gackie')
        ->not->toContain('Tylko Gackie')
        ->not->toContain('Notatka Gackiego');
});

test('one permit of a kind per person counts across the fisheries of the organization, and a guardian permit bought elsewhere counts', function () {
    [$gackie] = ReservationFixtures::bookableFishery();
    [$lesne] = sisterFishery($gackie);
    $adult = LongTermPermit::factory()->forFishery($gackie)->create(['is_active' => true, 'valid_from' => '2026-05-01', 'valid_to' => '2026-12-31', 'price' => 450, 'sales_limit' => null, 'is_for_child' => false]);
    $adult->fisheries()->attach($lesne);
    $child = LongTermPermit::factory()->forFishery($lesne)->create(['is_active' => true, 'valid_from' => '2026-05-01', 'valid_to' => '2026-12-31', 'price' => 100, 'sales_limit' => null, 'is_for_child' => true]);
    $jan = relationIn($gackie, 'Jan Kowalski', 'jan@example.com');
    $sale = new PermitSale;

    expect($sale->sell(new PermitSaleRequest(fishery: $gackie, permit: $adult->fresh(), angler: $jan, source: ReservationSource::Operator))->succeeded)->toBeTrue();

    $again = $sale->sell(new PermitSaleRequest(fishery: $lesne, permit: $adult->fresh(), angler: $jan->fresh(), source: ReservationSource::Operator));
    $forChild = $sale->sell(new PermitSaleRequest(fishery: $lesne, permit: $child->fresh(), angler: $jan->fresh(), source: ReservationSource::Operator, childName: 'Ola Kowalska'));

    expect($again->problem)->toBe(PermitSaleProblem::AlreadyHolds)
        ->and($forChild->succeeded)->toBeTrue($forChild->message() ?? '')
        ->and($forChild->purchase->angler->fishery_id)->toBe($lesne->id);
});

test('the anglers page lists anglers of other fisheries once per person and adds one to this fishery', function () {
    [$gackie, , $owner] = ReservationFixtures::bookableFishery(['name' => 'Gackie']);
    [$lesne] = sisterFishery($gackie);
    [$trzecie] = sisterFishery($gackie, 'Trzecie');
    $jan = relationIn($gackie, 'Jan Kowalski', 'jan@example.com', null, ['notes' => 'Notatka']);
    // Ta sama osoba w Trzecim, zaktualizowana później — to jej dane widzi Leśne (R5).
    Date::setTestNow(CarbonImmutable::parse('2026-04-02 12:00', 'Europe/Warsaw'));
    $janLater = relationIn($trzecie, 'Jan Kowalski', 'jan.k@example.com', null, ['organization_angler_id' => $jan->organization_angler_id]);
    $revoked = relationIn($gackie, 'Cofnięty', null, null, ['status' => AnglerLinkStatus::Revoked->value]);
    $own = relationIn($lesne, 'Anna Nowak', 'anna@example.com');
    $this->actingAs($owner);

    $page = Livewire::test(ManageAnglers::class, ['record' => $lesne->getKey()]);
    $page->assertCanSeeTableRecords([$own])->assertCanNotSeeTableRecords([$jan, $janLater]);

    $page->set('activeTab', ManageAnglers::TAB_ORGANIZATION)
        ->assertCanSeeTableRecords([$janLater])
        ->assertCanNotSeeTableRecords([$jan, $revoked, $own])
        ->assertSee('Trzecie')
        ->callTableAction('addToFishery', $janLater)
        ->assertNotified(__('The angler was added to this fishery'));

    $added = FisheryAngler::query()->where('fishery_id', $lesne->id)->where('organization_angler_id', $jan->organization_angler_id)->sole();
    expect($added->given_email)->toBe('jan.k@example.com')
        ->and($added->notes)->toBeNull()
        ->and($added->status)->toBe(AnglerLinkStatus::Unlinked);

    $page->set('activeTab', ManageAnglers::TAB_ORGANIZATION)->assertCanNotSeeTableRecords([$janLater]);
});

test('linking a relation to an account that is already a person in the organization merges the two persons', function () {
    [$gackie] = ReservationFixtures::bookableFishery();
    [$lesne] = sisterFishery($gackie);
    [$trzecie] = sisterFishery($gackie, 'Trzecie');
    $account = User::factory()->create(['email' => 'jan@example.com']);
    $inGackie = relationIn($gackie, 'Jan', 'jan@example.com', null, ['user_id' => $account->id, 'status' => AnglerLinkStatus::Linked->value]);
    $typedInLesne = relationIn($lesne, 'Jan', 'jan@example.com');
    $copiedToTrzecie = relationIn($trzecie, 'Jan', 'jan@example.com', null, ['organization_angler_id' => $typedInLesne->organization_angler_id]);
    $orphan = $typedInLesne->organization_angler_id;

    $typedInLesne->forceFill(['user_id' => $account->id, 'status' => AnglerLinkStatus::Linked])->save();
    OrganizationAnglers::joinAccount($typedInLesne);

    expect($typedInLesne->fresh()->organization_angler_id)->toBe($inGackie->organization_angler_id)
        ->and($copiedToTrzecie->fresh()->organization_angler_id)->toBe($inGackie->organization_angler_id)
        ->and(OrganizationAngler::query()->whereKey($orphan)->exists())->toBeFalse();
});

test('a fishery moved to another organization takes its anglers to persons of the new organization', function () {
    [$gackie] = ReservationFixtures::bookableFishery();
    [$lesne] = sisterFishery($gackie);
    [$other] = ReservationFixtures::bookableFishery();
    $account = User::factory()->create();
    $shared = relationIn($gackie, 'Jan', 'jan@example.com');
    $inLesne = relationIn($lesne, 'Jan', 'jan@example.com', null, ['organization_angler_id' => $shared->organization_angler_id]);
    $alreadyThere = relationIn($other, 'Ewa', 'ewa@example.com', null, ['user_id' => $account->id, 'status' => AnglerLinkStatus::Linked->value]);
    $ewaInLesne = relationIn($lesne, 'Ewa', 'ewa@example.com', null, ['user_id' => $account->id, 'status' => AnglerLinkStatus::Linked->value]);

    $lesne->update(['company_id' => Company::query()->whereKey($other->company_id)->value('id')]);

    $moved = $inLesne->fresh();
    expect($lesne->fresh()->organization_id)->toBe($other->organization_id)
        ->and($moved->organization_angler_id)->not->toBe($shared->organization_angler_id)
        ->and($moved->person->organization_id)->toBe($other->organization_id)
        // Konto już będące osobą w nowej organizacji trafia do tej osoby.
        ->and($ewaInLesne->fresh()->organization_angler_id)->toBe($alreadyThere->organization_angler_id)
        // Gackie zostaje przy swojej osobie i nie widzi już relacji z Leśnego.
        ->and($shared->fresh()->organization_angler_id)->toBe($shared->organization_angler_id)
        ->and(FisheryAngler::query()->sharedWith($gackie->fresh())->pluck('id')->all())->toBe([]);
});

test('the organization tab does not show the connection status of a relation in another fishery (R1)', function () {
    [$gackie, , $owner] = ReservationFixtures::bookableFishery(['name' => 'Gackie']);
    [$lesne] = sisterFishery($gackie);
    $linked = relationIn($gackie, 'Jan Kowalski', 'jan@example.com', null, [
        'status' => AnglerLinkStatus::Linked->value,
        'user_id' => User::factory()->create(['email' => 'jan@example.com'])->id,
    ]);
    $this->actingAs($owner);

    Livewire::test(ManageAnglers::class, ['record' => $lesne->getKey()])
        ->set('activeTab', ManageAnglers::TAB_ORGANIZATION)
        ->assertCanSeeTableRecords([$linked])
        ->assertDontSee(AnglerLinkStatus::Linked->accountLabel());
});
