<?php

namespace Tests\Feature;

use App\Enums\DayHolderEffect;
use App\Filament\Resources\LongTermPermitResource\Pages\CreateLongTermPermit;
use App\Filament\Resources\LongTermPermitResource\Pages\EditLongTermPermit;
use App\Models\Fishery;
use App\Models\LongTermPermit;
use App\Models\User;
use App\Services\OrganizationProvisioner;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/**
 * „Wpływ na dniówki" w rodzaju pozwolenia długookresowego (zadanie 083, R14, 083-R5): brak / tylko opłata
 * rezerwacyjna / bez opłat. Rodzaj tylko ZAPISUJE wybór — cenę dnia z ulgą posiadacza liczy dopiero zadanie 084,
 * a dniówki nie liczą się do limitów pozwolenia (084-R9).
 *
 * ⚠️ Pomocnicze funkcje mają przedrostek `permitDayEffect…` — globalne funkcje Pesta są wspólne dla plików.
 */

/**
 * Operator z jednym łowiskiem, zalogowany w panelu właściciela — łowisko-kontekst formularza pozwolenia.
 */
function permitDayEffectFishery(): Fishery
{
    $owner = User::factory()->create();
    OrganizationProvisioner::forOwner($owner);
    $fishery = Fishery::factory()->forUser($owner)->create(['name' => 'Jezioro Gackie']);

    test()->actingAs($owner);
    Filament::setCurrentPanel('owner');

    return $fishery;
}

/**
 * @return array<string, mixed>
 */
function permitDayEffectForm(array $overrides = []): array
{
    return [
        'name' => 'Roczne 2027',
        'valid_from' => '2027-01-01',
        'valid_to' => '2027-12-31',
        'price' => '490,00',
        'sales_limit' => '',
        ...$overrides,
    ];
}

function permitDayEffectColumn(LongTermPermit $permit): mixed
{
    return DB::table('long_term_permits')->where('id', $permit->id)->value('day_sale_holder_effect');
}

test('the permit form offers the three effects and starts with none', function () {
    $fishery = permitDayEffectFishery();

    // Łowisko nie sprzedaje dniówek, a pole jest — pozwolenie działa w każdym łowisku swojego zakresu (083-R5).
    expect($fishery->day_ticket_sale_enabled)->toBeFalse();

    Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test(CreateLongTermPermit::class)
        ->assertFormFieldExists('day_sale_holder_effect')
        ->assertFormSet(['day_sale_holder_effect' => 'none']);

    expect(DayHolderEffect::options())->toBe([
        'none' => __('None — the holder pays the full price'),
        'reservation_fee_only' => __('Only the reservation fee'),
        'waived' => __('No charges'),
    ]);
});

test('a new permit without a choice is saved with no effect on days', function () {
    $fishery = permitDayEffectFishery();

    Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test(CreateLongTermPermit::class)
        ->fillForm(permitDayEffectForm())
        ->call('create')
        ->assertHasNoFormErrors();

    $permit = LongTermPermit::query()->sole();

    expect(permitDayEffectColumn($permit))->toBe('none')
        ->and($permit->dayHolderEffect())->toBe(DayHolderEffect::None);
});

test('the chosen effect is saved on creation and changed on edit, with a log entry', function () {
    $fishery = permitDayEffectFishery();

    Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test(CreateLongTermPermit::class)
        ->fillForm(permitDayEffectForm(['day_sale_holder_effect' => 'reservation_fee_only']))
        ->call('create')
        ->assertHasNoFormErrors();

    $permit = LongTermPermit::query()->sole();

    expect(permitDayEffectColumn($permit))->toBe('reservation_fee_only')
        ->and($permit->dayHolderEffect())->toBe(DayHolderEffect::ReservationFeeOnly);

    Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test(EditLongTermPermit::class, ['record' => $permit->getKey()])
        ->assertFormSet(['day_sale_holder_effect' => 'reservation_fee_only'])
        ->fillForm(['day_sale_holder_effect' => 'waived'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(permitDayEffectColumn($permit))->toBe('waived')
        ->and($permit->refresh()->dayHolderEffect())->toBe(DayHolderEffect::Waived);

    $entry = Activity::query()
        ->where('subject_type', $permit->getMorphClass())
        ->where('subject_id', $permit->id)
        ->where('event', 'updated')
        ->latest('id')
        ->first();

    expect($entry->attribute_changes['old']['day_sale_holder_effect'])->toBe('reservation_fee_only')
        ->and($entry->attribute_changes['attributes']['day_sale_holder_effect'])->toBe('waived');
});

test('an unknown effect is rejected and the field is required', function (mixed $value) {
    $fishery = permitDayEffectFishery();

    Livewire::withQueryParams(['fishery' => $fishery->id])
        ->test(CreateLongTermPermit::class)
        ->fillForm(permitDayEffectForm(['day_sale_holder_effect' => $value]))
        ->call('create')
        ->assertHasFormErrors(['day_sale_holder_effect']);

    expect(LongTermPermit::query()->count())->toBe(0);
})->with([
    'value from nowhere' => ['free'],
    'empty' => [null],
]);

/**
 * ⚠️ Istniejące rodzaje po migracji nie zmieniają ceny: kolumna ma domyślne `none`, a rekord bez wartości
 * czyta się jak „brak" (`dayHolderEffect()`), tak samo jak `holderPriceMode()` łowiska.
 */
test('a permit that was never given an effect reads as none', function () {
    $permit = LongTermPermit::factory()->create();

    expect(permitDayEffectColumn($permit))->toBe('none')
        ->and($permit->refresh()->dayHolderEffect())->toBe(DayHolderEffect::None)
        ->and((new LongTermPermit)->dayHolderEffect())->toBe(DayHolderEffect::None);
});

test('every effect has a label and a distinct stored value', function () {
    $values = array_map(fn (DayHolderEffect $case): string => $case->value, DayHolderEffect::cases());
    $labels = array_map(fn (DayHolderEffect $case): string => $case->label(), DayHolderEffect::cases());

    expect($values)->toBe(['none', 'reservation_fee_only', 'waived'])
        ->and(array_unique($labels))->toHaveCount(3);

    app()->setLocale('pl');

    expect(DayHolderEffect::None->label())->toBe('Brak — posiadacz płaci pełną cenę')
        ->and(DayHolderEffect::ReservationFeeOnly->label())->toBe('Tylko opłata rezerwacyjna')
        ->and(DayHolderEffect::Waived->label())->toBe('Bez opłat');
});
