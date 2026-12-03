<?php

use App\Services\LongTermPermitScopeMigrator;

/**
 * Plan migracji pozwoleń na organizację i zakres łowisk (zadanie 057) — logika wyjęta z migracji,
 * żeby dało się ją sprawdzić bez bazy.
 */
test('a permit with a fishery gets its organization and one scope row', function () {
    $plan = LongTermPermitScopeMigrator::plan(
        [['id' => 1, 'fishery_id' => 10, 'description' => '<p>Pozwolenie Roczne</p>']],
        [10 => 100],
        [],
    );

    expect($plan['permits'][1])->toBe(['organization_id' => 100, 'fishery_id' => 10, 'name' => 'Pozwolenie Roczne'])
        ->and($plan['unresolved'])->toBe([]);
});

test('a soft-deleted fishery still sets the organization and stays in the scope', function () {
    // Mapa łowisk obejmuje także usunięte miękko — wiersz zakresu przeżywa, pozwolenie wróci po przywróceniu (R3).
    $plan = LongTermPermitScopeMigrator::plan(
        [['id' => 1, 'fishery_id' => 10, 'description' => 'x']],
        [10 => 100],
        [],
    );

    expect($plan['permits'][1]['fishery_id'])->toBe(10);
});

test('a permit without a fishery takes the last logged fishery', function () {
    $plan = LongTermPermitScopeMigrator::plan(
        [['id' => 1, 'fishery_id' => null, 'description' => 'x']],
        [10 => 100, 11 => 101],
        [1 => [10, 11, null]],
    );

    expect($plan['permits'][1])->toMatchArray(['organization_id' => 101, 'fishery_id' => 11])
        ->and($plan['unresolved'])->toBe([]);
});

test('a permit whose fishery can not be found is reported and gets no scope', function () {
    $plan = LongTermPermitScopeMigrator::plan(
        [
            ['id' => 1, 'fishery_id' => null, 'description' => 'x'],
            // Łowisko z dziennika usunięte twardo — nie ma go w mapie.
            ['id' => 2, 'fishery_id' => null, 'description' => 'y'],
        ],
        [10 => 100],
        [2 => [99]],
    );

    expect($plan['permits'][1])->toMatchArray(['organization_id' => null, 'fishery_id' => null])
        ->and($plan['permits'][2])->toMatchArray(['organization_id' => null, 'fishery_id' => null])
        ->and($plan['unresolved'])->toBe([1, 2]);
});

test('the name comes from the description without markup and falls back to the id', function () {
    $long = str_repeat('a', 300);

    $plan = LongTermPermitScopeMigrator::plan(
        [
            ['id' => 1, 'fishery_id' => 10, 'description' => '<p>Ca&lstrok;oroczne</p><p>nocne</p>'],
            ['id' => 2, 'fishery_id' => 10, 'description' => '<p> </p>'],
            ['id' => 3, 'fishery_id' => 10, 'description' => null],
            ['id' => 4, 'fishery_id' => 10, 'description' => $long],
        ],
        [10 => 100],
        [],
    );

    expect($plan['permits'][1]['name'])->toBe('Całoroczne nocne')
        ->and($plan['permits'][2]['name'])->toBe('#2')
        ->and($plan['permits'][3]['name'])->toBe('#3')
        ->and(mb_strlen($plan['permits'][4]['name']))->toBe(LongTermPermitScopeMigrator::NAME_LENGTH);
});
