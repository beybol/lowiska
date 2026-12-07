<?php

namespace Tests\Feature;

use App\Enums\BookingProblem;
use App\Enums\ReservationSource;
use App\Enums\ServiceScope;
use App\Enums\ServiceUnavailabilityReason;
use App\Enums\TermsExceptionKind;
use App\Filament\Resources\AdditionalServiceResource;
use App\Filament\Resources\AdditionalServiceResource\Pages\CreateAdditionalService;
use App\Filament\Resources\AdditionalServiceResource\Pages\EditAdditionalService;
use App\Filament\Resources\FisheryResource\Pages\ManageAdditionalServices;
use App\Filament\Resources\FisheryResource\Pages\ManageCalendar;
use App\Filament\Resources\FisheryResource\Pages\ManagePositions;
use App\Filament\Resources\PositionResource\Pages\EditPosition;
use App\Models\AdditionalService;
use App\Models\Fishery;
use App\Models\LongTermPermit;
use App\Models\Position;
use App\Models\User;
use App\Rules\PermitsRequirableInFishery;
use App\Services\AdditionalServiceSync;
use App\Services\OrganizationProvisioner;
use App\Services\PositionServices;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\ReservationFixtures;

/**
 * Usługi wymagające pozwolenia (zadanie 059): wymóg jako powód niedostępności (R1), oba zasięgi (R2), wymóg
 * nieaktualny (R3), lista opcji wspólna z 058 (R4), zakaz usługi obowiązkowej z wymogiem (R5).
 *
 * ⚠️ „Dziś" = 01.04.2026 — fikstury cennika i rezerwacji są osadzone w tej dacie.
 */
beforeEach(function () {
    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:00', 'Europe/Warsaw'));
    Filament::setCurrentPanel('owner');
});

afterEach(function () {
    Date::setTestNow();
});

/**
 * @return array{0: Fishery, 1: Position, 2: User}
 */
function permitServiceFishery(): array
{
    [$fishery, $position, $owner] = ReservationFixtures::bookableFishery();
    test()->actingAs($owner);

    return [$fishery, $position, $owner];
}

function servicePermit(Fishery $fishery, string $name = 'Open RC', string $from = '2026-01-01', string $to = '2026-12-31', bool $active = true): LongTermPermit
{
    return LongTermPermit::factory()->forFishery($fishery)->create([
        'name' => $name, 'valid_from' => $from, 'valid_to' => $to, 'is_active' => $active,
    ]);
}

/**
 * @return array<string, mixed>
 */
function permitServiceForm(Fishery $fishery, array $permits, array $overrides = []): array
{
    return [
        'fishery_id' => $fishery->id,
        'name' => 'Łódka RC',
        'is_active' => true,
        'price' => '0,00',
        'billing_unit' => 'per_night',
        'scope' => ServiceScope::WholeFishery->value,
        AdditionalServiceResource::PERMITS_FIELD => $permits,
        ...$overrides,
    ];
}

test('an owner sets the permit requirement on a service, the options follow the season like on positions', function () {
    [$fishery] = permitServiceFishery();
    $openRc = servicePermit($fishery);
    $next = servicePermit($fishery, 'Open RC 2027', '2027-01-01', '2027-12-31', active: false);
    $past = servicePermit($fishery, 'Open RC 2025', '2025-01-01', '2025-12-31');

    $page = Livewire::withQueryParams(['fishery' => $fishery->id])->test(CreateAdditionalService::class);
    $options = $page->instance()->form->getComponent(AdditionalServiceResource::PERMITS_FIELD)->getOptions();

    expect($options)->toHaveKeys([$openRc->id, $next->id])->not->toHaveKey($past->id);

    $page->fillForm(permitServiceForm($fishery, [$openRc->id]))
        ->call('create')
        ->assertHasNoFormErrors();

    $service = AdditionalService::query()->where('name', 'Łódka RC')->sole();

    expect(AdditionalServiceSync::requiredPermitIds($service))->toBe([$openRc->id]);

    Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test(EditAdditionalService::class, ['record' => $service->getKey()])
        ->assertFormSet([AdditionalServiceResource::PERMITS_FIELD => [$openRc->id]])
        ->fillForm([AdditionalServiceResource::PERMITS_FIELD => [$openRc->id, $next->id]])
        ->call('save')
        ->assertHasNoFormErrors();

    $entry = Activity::query()->where('subject_type', $service->getMorphClass())->where('subject_id', $service->id)
        ->get()->last(fn (Activity $activity): bool => isset($activity->attribute_changes['attributes']['required_permit_ids']));

    expect(AdditionalServiceSync::requiredPermitIds($service))->toBe([$openRc->id, $next->id])
        ->and($entry->attribute_changes['old']['required_permit_ids'])->toBe([$openRc->id])
        ->and($entry->attribute_changes['attributes']['required_permit_ids'])->toBe([$openRc->id, $next->id]);
});

test('the value rule rejects a permit of another fishery and a hidden one, also with tampered state', function () {
    [$fishery] = permitServiceFishery();
    $service = AdditionalService::factory()->create(['fishery_id' => $fishery->id, 'is_active' => true]);
    $foreignOwner = User::factory()->create();
    OrganizationProvisioner::forOwner($foreignOwner);
    $foreign = servicePermit(Fishery::factory()->forUser($foreignOwner)->create(), 'Cudze');
    $past = servicePermit($fishery, 'Open RC 2025', '2025-01-01', '2025-12-31');

    foreach ([$foreign, $past] as $permit) {
        Livewire::withQueryParams(['fishery' => $fishery->id])
            ->test(EditAdditionalService::class, ['record' => $service->getKey()])
            ->set('data.'.AdditionalServiceResource::PERMITS_FIELD, [$permit->id])
            ->call('save')
            ->assertHasFormErrors([AdditionalServiceResource::PERMITS_FIELD]);
    }

    // Bramka zapisu pomija je także z pominięciem formularza.
    AdditionalServiceSync::syncRequiredPermits($service, [$foreign->id, $past->id]);

    expect(DB::table('additional_service_long_term_permit')->count())->toBe(0)
        ->and(Validator::make(['p' => [$past->id]], ['p' => [new PermitsRequirableInFishery($fishery->id, [$past->id])]])->fails())->toBeFalse();
});

test('a service with a requirement is unavailable with its reason, on both scopes, unless the permit is held', function () {
    [$fishery, $position] = permitServiceFishery();
    $openRc = servicePermit($fishery);
    $pinned = ReservationFixtures::service($fishery, $position, ['name' => 'Łódka RC']);
    $whole = AdditionalService::factory()->create([
        'fishery_id' => $fishery->id, 'name' => 'Wywózka RC', 'is_active' => true, 'scope' => ServiceScope::WholeFishery->value,
    ]);
    AdditionalServiceSync::syncRequiredPermits($pinned, [$openRc->id]);
    AdditionalServiceSync::syncRequiredPermits($whole, [$openRc->id]);

    $statuses = collect((new PositionServices($fishery->fresh()))->forNight($position, '2026-05-13'))
        ->keyBy(fn ($status) => $status->service->name);

    foreach (['Łódka RC', 'Wywózka RC'] as $name) {
        expect($statuses[$name]->isAvailable())->toBeFalse()
            ->and($statuses[$name]->problems[0]->reason)->toBe(ServiceUnavailabilityReason::PermitRequired)
            ->and($statuses[$name]->problems[0]->description())->toBe(__('requires a permit: :permits', ['permits' => 'Open RC']));
    }

    // Kontekst posiadacza (dokłada go 4.2) — posiadacz ma usługę dostępną.
    $held = (new PositionServices($fishery->fresh(), [$openRc->id]))->forNight($position, '2026-05-13');

    expect(collect($held)->every(fn ($status): bool => $status->isAvailable()))->toBeTrue();
});

test('the booking path treats the requirement like any unavailable service: refused online, an exception with a reason for the operator', function () {
    [$fishery, $position] = permitServiceFishery();
    $openRc = servicePermit($fishery);
    $boat = ReservationFixtures::service($fishery, $position, ['name' => 'Łódka RC']);
    AdditionalServiceSync::syncRequiredPermits($boat, [$openRc->id]);

    $online = ReservationFixtures::attempt($position, '2026-05-20', 1, [
        'services' => [$boat->id => 1], 'serviceExceptionReason' => 'Prośba', 'source' => ReservationSource::Online,
    ]);
    $without = ReservationFixtures::attempt($position, '2026-05-20', 1, ['services' => [$boat->id => 1]]);
    $with = ReservationFixtures::attempt($position, '2026-05-20', 1, ['services' => [$boat->id => 1], 'serviceExceptionReason' => 'Ma Open RC na papierze']);

    $exception = $with->reservation?->terms->exceptionsOf(TermsExceptionKind::Service)[0] ?? [];

    expect($online->problem)->toBe(BookingProblem::ServiceUnavailable)
        ->and($without->problem)->toBe(BookingProblem::ServiceExceptionReasonRequired)
        ->and($with->succeeded)->toBeTrue()
        ->and($exception['causes'])->toContain(__('requires a permit: :permits', ['permits' => 'Open RC']));
});

test('a permit that no longer covers the fishery stops the requirement, keeps its row and is flagged as out of date', function () {
    [$fishery, $position] = permitServiceFishery();
    $other = Fishery::factory()->create(['organization_id' => $fishery->organization_id]);
    $openRc = LongTermPermit::factory()->forFisheries([$fishery, $other])->create([
        'name' => 'Open RC', 'valid_from' => '2026-01-01', 'valid_to' => '2026-12-31', 'is_active' => true,
    ]);
    $boat = ReservationFixtures::service($fishery, $position, ['name' => 'Łódka RC']);
    AdditionalServiceSync::syncRequiredPermits($boat, [$openRc->id]);

    $openRc->fisheries()->detach($fishery->id);
    $boat->refresh();

    expect($boat->requiredPermits)->toBeEmpty()
        ->and($boat->hasStalePermitRequirement())->toBeTrue()
        ->and($openRc->requiringServices()->count())->toBe(0)
        ->and((new PositionServices($fishery->fresh()))->forNight($position, '2026-05-13')[0]->isAvailable())->toBeTrue();

    Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test(EditAdditionalService::class, ['record' => $boat->getKey()])
        ->assertSee(__('The permit requirement is out of date'))
        ->call('save')
        ->assertHasNoFormErrors();

    Livewire::test(ManageAdditionalServices::class, ['record' => $fishery->getKey()])
        ->call('loadTable')
        ->assertSee(__('Requirement out of date'));

    expect(DB::table('additional_service_long_term_permit')->where('additional_service_id', $boat->id)->count())->toBe(1);
});

test('a service with a requirement can not be made required on a position', function () {
    [$fishery, $position] = permitServiceFishery();
    $openRc = servicePermit($fishery);
    $boat = ReservationFixtures::service($fishery, $position, ['name' => 'Łódka RC']);
    AdditionalServiceSync::syncRequiredPermits($boat, [$openRc->id]);
    $other = Position::factory()->create(['fishery_id' => $fishery->id, 'status' => 'available']);

    // Akcja zbiorcza „Przypnij usługę" z „obowiązkowa" — odrzucona regułą przy polu.
    Livewire::test(ManagePositions::class, ['record' => $fishery->getKey()])
        ->callTableBulkAction('pinAdditionalService', collect([$other]), data: [
            'additional_service_id' => $boat->id, 'is_required' => true,
        ])
        ->assertHasTableBulkActionErrors(['is_required']);

    // Bramka zapisu niezależnie od formularza: przypięcie obowiązkowe odmówione, repeater zdejmuje `is_required`.
    expect(AdditionalServiceSync::pin($boat->id, [$other], true))->toBe([]);

    AdditionalServiceSync::syncAdditionalServices($other, [['additional_service_id' => $boat->id, 'is_required' => true]]);

    expect((bool) $other->additionalServices()->whereKey($boat->id)->first()?->pivot->is_required)->toBeFalse();

    Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test(EditPosition::class, ['record' => $position->getKey()])
        ->set('data.additionalServices', [['additional_service_id' => $boat->id, 'is_required' => true]])
        ->call('save')
        ->assertHasFormErrors();
});

test('the requirement can not be set on a service that is required somewhere', function () {
    [$fishery, $position] = permitServiceFishery();
    $openRc = servicePermit($fishery);
    $fee = ReservationFixtures::service($fishery, $position, ['name' => 'Opłata'], required: true);

    Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test(EditAdditionalService::class, ['record' => $fee->getKey()])
        ->fillForm([AdditionalServiceResource::PERMITS_FIELD => [$openRc->id]])
        ->call('save')
        ->assertHasFormErrors([AdditionalServiceResource::PERMITS_FIELD])
        ->assertSee($position->name);

    AdditionalServiceSync::syncRequiredPermits($fee, [$openRc->id]);

    expect(AdditionalServiceSync::requiredPermitIds($fee))->toBe([]);
});

test('the list of services shows the requirement without N+1', function () {
    [$fishery] = permitServiceFishery();
    $openRc = servicePermit($fishery);

    $make = function (int $count) use ($fishery, $openRc): void {
        foreach (range(1, $count) as $i) {
            $service = AdditionalService::factory()->create(['fishery_id' => $fishery->id, 'is_active' => true]);
            AdditionalServiceSync::syncRequiredPermits($service, [$openRc->id]);
        }
    };
    $queries = function () use ($fishery): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test(ManageAdditionalServices::class, ['record' => $fishery->getKey()])->call('loadTable')->assertSee('Open RC');
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $make(1);
    $queries();
    $withOne = $queries();
    $make(4);

    expect($queries())->toBe($withOne);
});

test('the offer calendar lists the service as unavailable with the permit reason', function () {
    [$fishery, $position] = permitServiceFishery();
    $openRc = servicePermit($fishery);
    $boat = ReservationFixtures::service($fishery, $position, ['name' => 'Łódka RC']);
    AdditionalServiceSync::syncRequiredPermits($boat, [$openRc->id]);

    Livewire::withQueryParams(['layer' => 'offer'])->test(ManageCalendar::class, ['record' => $fishery->getRouteKey()])
        ->assertSee(__('requires a permit: :permits', ['permits' => 'Open RC']));
});
