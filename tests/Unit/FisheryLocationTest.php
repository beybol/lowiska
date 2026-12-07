<?php

namespace Tests\Unit;

use App\Rules\Coordinate;
use App\Rules\GoogleMapsUrl;
use App\Services\FisheryLocation;
use App\Services\GoogleMapsLink;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/*
 * Lokalizacja łowiska (zadanie 071): parser linku Google Maps, normalizacja współrzędnych i adres wystarczający.
 * `TestCase` bez bazy — potrzebny tylko tłumacz komunikatów.
 */
uses(TestCase::class);

test('a full place link gives the place coordinates, not the centre of the view', function () {
    $link = 'https://www.google.com/maps/place/Jezioro+Le%C5%9Bne/@52.6100000,17.0000000,13z/data=!3m1!4b1!4m6!3m5!1s0x0:0x0!8m2!3d52.6312345!4d17.0425678!16s';

    expect(GoogleMapsLink::coordinates($link))->toBe(['latitude' => '52.6312345', 'longitude' => '17.0425678'])
        ->and(GoogleMapsLink::problem($link))->toBeNull();
});

test('a link with only the view centre gives that centre', function () {
    expect(GoogleMapsLink::coordinates('https://www.google.pl/maps/@52.4064,16.9252,15z'))
        ->toBe(['latitude' => '52.4064', 'longitude' => '16.9252']);
});

test('the last place pair wins when the link holds a route', function () {
    $link = 'https://www.google.com/maps/dir/A/B/data=!4m2!1m1!3d50.1!4d19.1!1m1!3d50.2!4d19.2';

    expect(GoogleMapsLink::coordinates($link))->toBe(['latitude' => '50.2', 'longitude' => '19.2']);
});

test('negative coordinates and maps.google hosts are accepted', function () {
    expect(GoogleMapsLink::coordinates('https://maps.google.co.uk/?ll=x&data=!3d-33.8688!4d-151.2093'))
        ->toBe(['latitude' => '-33.8688', 'longitude' => '-151.2093']);
});

test('a link that gives no coordinates is rejected with an instruction', function (string $link, string $message) {
    expect(GoogleMapsLink::coordinates($link))->toBeNull()
        ->and(GoogleMapsLink::problem($link))->toBe(__($message));
})->with([
    'short link' => ['https://maps.app.goo.gl/AbCdEf123', 'Short links are not supported. Open the link in your browser and paste the full address from the address bar.'],
    'old short link' => ['https://goo.gl/maps/AbCdEf123', 'Short links are not supported. Open the link in your browser and paste the full address from the address bar.'],
    'look-alike host' => ['https://google.com.evil.pl/maps/@52.1,17.1,15z', 'Paste a link to Google Maps.'],
    'host suffix trick' => ['https://evilgoogle.com/maps/@52.1,17.1,15z', 'Paste a link to Google Maps.'],
    'google search, not maps' => ['https://www.google.com/search?q=@52.1,17.1', 'Paste a link to Google Maps.'],
    'not a link' => ['52.1, 17.1', 'Paste a link to Google Maps.'],
    'ftp scheme' => ['ftp://www.google.com/maps/@52.1,17.1,15z', 'Paste a link to Google Maps.'],
    'no coordinates' => ['https://www.google.com/maps/search/jezioro', 'The link has no coordinates. Open the place in Google Maps and paste the full address from the address bar.'],
    'out of range' => ['https://www.google.com/maps/@95.1,17.1,15z', 'The link has no coordinates. Open the place in Google Maps and paste the full address from the address bar.'],
]);

test('an empty link is neither coordinates nor a problem', function () {
    expect(GoogleMapsLink::coordinates(''))->toBeNull()
        ->and(GoogleMapsLink::problem(null))->toBeNull()
        ->and(GoogleMapsLink::problem('  '))->toBeNull();
});

test('a coordinate accepts a comma or a dot and rounds to seven places', function () {
    expect(FisheryLocation::coordinate('52,6312', 90))->toBe('52.6312')
        ->and(FisheryLocation::coordinate(' 52.6312 ', 90))->toBe('52.6312')
        ->and(FisheryLocation::coordinate('52.631234567', 90))->toBe('52.6312346')
        ->and(FisheryLocation::coordinate('-151.2093', 180))->toBe('-151.2093')
        ->and(FisheryLocation::coordinate('90', 90))->toBe('90')
        ->and(FisheryLocation::coordinate('52.6312000', 90))->toBe('52.6312')
        ->and(FisheryLocation::coordinate(17, 180))->toBe('17');
});

test('a coordinate out of range or not a number is rejected', function (mixed $value, int $limit) {
    expect(FisheryLocation::coordinate($value, $limit))->toBeNull();
})->with([
    'latitude over 90' => ['90.0001', 90],
    'longitude under -180' => ['-180.5', 180],
    'text' => ['abc', 90],
    'two separators' => ['52,63.1', 90],
    'empty' => ['', 90],
    'null' => [null, 90],
    'array' => [[52], 90],
]);

test('the coordinate rule reports a range with an example', function () {
    $validator = Validator::make(['lat' => '91', 'lng' => '17,04'], ['lat' => [Coordinate::latitude()], 'lng' => [Coordinate::longitude()]]);

    expect($validator->errors()->keys())->toBe(['lat'])
        ->and($validator->errors()->first('lat'))->toBe(__('Enter a number between -:limit and :limit, e.g. 52.6312 or 52,6312.', ['limit' => 90]));
});

test('the link rule reports the parser problem', function () {
    $validator = Validator::make(['link' => 'https://maps.app.goo.gl/x'], ['link' => [new GoogleMapsUrl]]);

    expect($validator->errors()->first('link'))
        ->toBe(__('Short links are not supported. Open the link in your browser and paste the full address from the address bar.'));
});

test('a sufficient address is a town with a street or a building number', function () {
    expect(FisheryLocation::isSufficientAddress('Warszawa', 'Kwiatowa', null))->toBeTrue()
        ->and(FisheryLocation::isSufficientAddress('Łopuchówko', null, '1'))->toBeTrue()
        ->and(FisheryLocation::isSufficientAddress('Murowana Goślina', null, null))->toBeFalse()
        ->and(FisheryLocation::isSufficientAddress('Murowana Goślina', ' ', ' '))->toBeFalse()
        ->and(FisheryLocation::isSufficientAddress(null, 'Kwiatowa', '1'))->toBeFalse();
});

test('a village without streets shows the town with the number', function () {
    expect(FisheryLocation::streetLine(null, '1', 'Łopuchówko'))->toBe('Łopuchówko 1')
        ->and(FisheryLocation::streetLine('Kwiatowa', '12', 'Warszawa'))->toBe('Kwiatowa 12')
        ->and(FisheryLocation::streetLine('Kwiatowa', null, 'Warszawa'))->toBe('Kwiatowa')
        ->and(FisheryLocation::streetLine(null, null, 'Murowana Goślina'))->toBe('')
        ->and(FisheryLocation::addressLine(null, '1', '62-095', 'Łopuchówko', 'Wielkopolskie'))->toBe('Łopuchówko 1, 62-095, Wielkopolskie')
        ->and(FisheryLocation::addressLine('Kwiatowa', '12', '00-001', 'Warszawa', 'Mazowieckie'))->toBe('Kwiatowa 12, 00-001 Warszawa, Mazowieckie')
        ->and(FisheryLocation::addressLine(null, null, null, 'Murowana Goślina', ''))->toBe('Murowana Goślina');
});

test('coordinates need both halves', function () {
    expect(FisheryLocation::coordinatesLine('52.6312000', '17.0425000'))->toBe('52.6312,17.0425')
        ->and(FisheryLocation::coordinatesLine('52.6312', null))->toBeNull()
        ->and(FisheryLocation::hasCoordinates(null, '17.04'))->toBeFalse();
});
