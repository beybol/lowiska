<?php

namespace App\Services;

use App\Models\Fishery;

/**
 * Położenie łowiska (zadanie 071): współrzędne są lokalizacją, adres — opisem.
 *
 * Jedyny dom reguł „czy łowisko da się odnaleźć": normalizacja współrzędnych, definicja adresu wystarczającego
 * do dojazdu i zapytanie dla mapy. Korzystają z niego formularz (podgląd mapy), podgląd „Dane łowiska"
 * i gotowość do publikacji — drugi literał tej samej definicji rozjechałby mapę z blokadą publikacji.
 */
final class FisheryLocation
{
    /** Precyzja kolumn `decimal(10,7)` — ok. 1 cm. */
    public const PRECISION = 7;

    public const LATITUDE_LIMIT = 90;

    public const LONGITUDE_LIMIT = 180;

    /**
     * Współrzędna z pola formularza albo z linku: przecinek lub kropka dziesiętna, nadmiar miejsc zaokrąglony.
     * `null` dla pustej wartości, wartości nieliczbowej i spoza zakresu ±`$limit`.
     */
    public static function coordinate(mixed $value, int $limit): ?string
    {
        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            return null;
        }

        $value = str_replace(',', '.', trim((string) $value));

        if (preg_match('/^[-+]?\d{1,3}(\.\d+)?$/', $value) !== 1) {
            return null;
        }

        $number = round((float) $value, self::PRECISION);

        if (abs($number) > $limit) {
            return null;
        }

        return rtrim(rtrim(number_format($number, self::PRECISION, '.', ''), '0'), '.');
    }

    /**
     * Adres wystarczający do dojazdu: miejscowość oraz ulica lub numer budynku („Łopuchówko 1").
     * Kod pocztowy nie jest warunkiem (rozstrzygnięcie 2 zadania 071).
     */
    public static function isSufficientAddress(?string $town, ?string $street, ?string $buildingNumber): bool
    {
        return filled(trim((string) $town))
            && (filled(trim((string) $street)) || filled(trim((string) $buildingNumber)));
    }

    public static function hasCoordinates(mixed $latitude, mixed $longitude): bool
    {
        return self::coordinatesLine($latitude, $longitude) !== null;
    }

    /** „52.6312,17.0425" — do wyświetlenia i jako zapytanie mapy; `null` bez kompletnej pary. */
    public static function coordinatesLine(mixed $latitude, mixed $longitude): ?string
    {
        $lat = self::coordinate($latitude, self::LATITUDE_LIMIT);
        $lng = self::coordinate($longitude, self::LONGITUDE_LIMIT);

        return $lat !== null && $lng !== null ? $lat.','.$lng : null;
    }

    /** Łowisko da się odnaleźć: ma współrzędne albo adres wystarczający do dojazdu. */
    public static function isLocated(Fishery $fishery): bool
    {
        return self::hasCoordinates($fishery->latitude, $fishery->longitude)
            || self::isSufficientAddress($fishery->town, $fishery->street, $fishery->building_number);
    }

    /**
     * Linia „ulica i numer"; we wsi bez ulic — miejscowość z numerem („Łopuchówko 1").
     */
    public static function streetLine(?string $street, ?string $buildingNumber, ?string $town): string
    {
        $street = trim((string) $street);
        $buildingNumber = trim((string) $buildingNumber);

        if ($street !== '') {
            return trim($street.' '.$buildingNumber);
        }

        return $buildingNumber === '' ? '' : trim(trim((string) $town).' '.$buildingNumber);
    }

    /** Adres jednym wierszem — do wyświetlenia i do mapy z adresu. */
    public static function addressLine(?string $street, ?string $buildingNumber, ?string $zipCode, ?string $town, ?string $stateName): string
    {
        $streetLine = self::streetLine($street, $buildingNumber, $town);
        // Miejscowość już siedzi w linii „Łopuchówko 1" — nie powtarzamy jej przy kodzie.
        $townLine = filled(trim((string) $street)) || $streetLine === ''
            ? trim(trim((string) $zipCode).' '.trim((string) $town))
            : trim((string) $zipCode);

        return implode(', ', array_filter([$streetLine, $townLine, trim((string) $stateName)], fn (string $part): bool => $part !== ''));
    }
}
