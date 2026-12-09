<?php

namespace Tests\Unit;

use App\Services\StayRangeSelection;
use Carbon\CarbonImmutable;

/*
 * Reguła kliku w kalendarzu (zadanie 080, R280) — jeden dom dla kalendarza panelu i kalendarza portalu.
 * Model połówek: `first` i `last` to pierwsza i OSTATNIA doba, dzień wyjazdu to dzień po ostatniej dobie.
 *
 * Wiersz odniesienia: stanowisko 7, maj 2026; „wybieralne" są wszystkie doby poza podanymi.
 */
function rangeDay(string $day): CarbonImmutable
{
    return CarbonImmutable::parse('2026-05-'.$day, 'Europe/Warsaw')->startOfDay();
}

/** @param  array<int, string>  $unavailable  dni maja, których doba nie może należeć do pobytu */
function selectableExcept(array $unavailable = []): callable
{
    return fn (CarbonImmutable $night): bool => ! in_array($night->format('d'), $unavailable, true);
}

function rangeOf(?StayRangeSelection $selection): ?string
{
    return $selection === null
        ? null
        : $selection->positionId.':'.$selection->first->format('d').'-'.$selection->last->format('d');
}

test('the first click selects one night starting on the clicked day', function () {
    $selection = StayRangeSelection::click(null, 7, rangeDay('14'), selectableExcept());

    expect(rangeOf($selection))->toBe('7:14-14')
        ->and($selection->nights())->toBe(1)
        ->and($selection->departure()->toDateString())->toBe('2026-05-15');
});

test('the first click on a night that cannot be part of a stay selects nothing', function () {
    expect(StayRangeSelection::click(null, 7, rangeDay('14'), selectableExcept(['14'])))->toBeNull();
});

test('the caller may start with a longer stay, and its refusal keeps the current selection', function () {
    $package = fn (): StayRangeSelection => StayRangeSelection::of(7, rangeDay('12'), 3);
    $current = new StayRangeSelection(3, rangeDay('20'), rangeDay('21'));

    expect(rangeOf(StayRangeSelection::click(null, 7, rangeDay('13'), selectableExcept(), $package)))->toBe('7:12-14')
        ->and(rangeOf(StayRangeSelection::click(null, 7, rangeDay('13'), selectableExcept(), fn () => null)))->toBeNull()
        ->and(StayRangeSelection::click($current, 7, rangeDay('13'), selectableExcept(), fn () => null))->toBe($current);
});

test('a click on a later day of the same row marks the departure day', function () {
    $current = new StayRangeSelection(7, rangeDay('14'), rangeDay('14'));

    $selection = StayRangeSelection::click($current, 7, rangeDay('17'), selectableExcept());

    // Wyjazd 17.05 → doby 14, 15 i 16.
    expect(rangeOf($selection))->toBe('7:14-16')
        ->and($selection->nights())->toBe(3)
        ->and($selection->departure()->toDateString())->toBe('2026-05-17');
});

test('the range stops before the first night that cannot be part of the stay', function () {
    $current = new StayRangeSelection(7, rangeDay('14'), rangeDay('14'));

    $selection = StayRangeSelection::click($current, 7, rangeDay('20'), selectableExcept(['17']));

    // Zajęta doba 17.05: pobyt kończy się wyjazdem 17.05 (doby 14–16).
    expect(rangeOf($selection))->toBe('7:14-16');
});

test('a day whose own night is taken is still a valid departure day', function () {
    $current = new StayRangeSelection(7, rangeDay('14'), rangeDay('14'));

    // Doba od 16.05 jest zajęta, ale 16.05 to dzień WYJAZDU pobytu 14–15 — pierwsza połowa dnia jest wolna.
    expect(rangeOf(StayRangeSelection::click($current, 7, rangeDay('16'), selectableExcept(['16']))))->toBe('7:14-15');
});

test('a click on the current departure day extends the stay by one night', function () {
    $current = new StayRangeSelection(7, rangeDay('14'), rangeDay('15'));

    expect(rangeOf(StayRangeSelection::click($current, 7, rangeDay('16'), selectableExcept())))->toBe('7:14-16')
        // …chyba że doba od dnia wyjazdu nie jest wybieralna — wtedy klik niczego nie zmienia.
        ->and(rangeOf(StayRangeSelection::click($current, 7, rangeDay('16'), selectableExcept(['16']))))->toBe('7:14-15');
});

test('a click on a day inside the range shortens the stay to that departure day', function () {
    $current = new StayRangeSelection(7, rangeDay('14'), rangeDay('18'));

    expect(rangeOf(StayRangeSelection::click($current, 7, rangeDay('16'), selectableExcept())))->toBe('7:14-15');
});

test('a click on an earlier day moves the arrival as far as the nights in between allow', function () {
    $current = new StayRangeSelection(7, rangeDay('14'), rangeDay('15'));

    expect(rangeOf(StayRangeSelection::click($current, 7, rangeDay('11'), selectableExcept())))->toBe('7:11-15')
        // Doba 12.05 jest niewybieralna: przyjazd przesuwa się tylko do 13.05.
        ->and(rangeOf(StayRangeSelection::click($current, 7, rangeDay('11'), selectableExcept(['12']))))->toBe('7:13-15')
        // Kliknięta doba sama jest niewybieralna — klik niczego nie zmienia.
        ->and(StayRangeSelection::click($current, 7, rangeDay('11'), selectableExcept(['11'])))->toBe($current);
});

test('a click on the arrival day clears the selection', function () {
    $current = new StayRangeSelection(7, rangeDay('14'), rangeDay('16'));

    expect(StayRangeSelection::click($current, 7, rangeDay('14'), selectableExcept()))->toBeNull()
        // Także wtedy, gdy doba przyjazdu przestała być wybieralna — zaznaczenie musi dać się zdjąć.
        ->and(StayRangeSelection::click($current, 7, rangeDay('14'), selectableExcept(['14'])))->toBeNull();
});

test('a click in another row starts a new selection there, or changes nothing when the night is not selectable', function () {
    $current = new StayRangeSelection(7, rangeDay('14'), rangeDay('16'));

    expect(rangeOf(StayRangeSelection::click($current, 9, rangeDay('14'), selectableExcept())))->toBe('9:14-14')
        ->and(rangeOf(StayRangeSelection::click($current, 9, rangeDay('18'), selectableExcept())))->toBe('9:18-18')
        ->and(StayRangeSelection::click($current, 9, rangeDay('15'), selectableExcept(['15'])))->toBe($current);
});

test('a selection built from a night count never has fewer than one night', function () {
    expect(rangeOf(StayRangeSelection::of(7, rangeDay('14'), 0)))->toBe('7:14-14')
        ->and(rangeOf(StayRangeSelection::of(7, rangeDay('14'), 3)))->toBe('7:14-16');
});

test('two selections are equal when the position and both nights match', function () {
    $selection = new StayRangeSelection(7, rangeDay('14'), rangeDay('16'));

    expect($selection->equals(new StayRangeSelection(7, rangeDay('14'), rangeDay('16'))))->toBeTrue()
        ->and($selection->equals(new StayRangeSelection(8, rangeDay('14'), rangeDay('16'))))->toBeFalse()
        ->and($selection->equals(new StayRangeSelection(7, rangeDay('13'), rangeDay('16'))))->toBeFalse()
        ->and($selection->equals(new StayRangeSelection(7, rangeDay('14'), rangeDay('17'))))->toBeFalse()
        ->and($selection->equals(null))->toBeFalse();
});

test('in day mode a day with a taken night is selected for a day ticket only and does not grow into halves (085)', function () {
    $dayFree = fn (CarbonImmutable $day): bool => true;
    // Doba 14 zajęta (np. dniówka 15) — wolny jest tylko dzień 14.
    $selectable = selectableExcept(['14']);

    $day = StayRangeSelection::click(null, 7, rangeDay('14'), $selectable, dayMode: true, dayFree: $dayFree);
    $next = StayRangeSelection::click($day, 7, rangeDay('16'), $selectable, dayMode: true, dayFree: $dayFree);

    expect(rangeOf($day))->toBe('7:14-14')
        ->and($day->day)->toBeTrue()
        // Klik obok zaczyna od nowa — zaznaczenie dnia, nie pobyt od zajętej doby.
        ->and(rangeOf($next))->toBe('7:16-16')
        ->and($next->day)->toBeTrue()
        // Bez trybu dnia i bez wolnego dnia — klik w zajętą dobę nie zaznacza niczego.
        ->and(StayRangeSelection::click(null, 7, rangeDay('14'), $selectable, dayMode: true, dayFree: fn (CarbonImmutable $day): bool => false))->toBeNull()
        ->and(StayRangeSelection::click(null, 7, rangeDay('14'), $selectable, dayFree: $dayFree))->toBeNull();
});
