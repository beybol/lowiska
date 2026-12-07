<?php

namespace App\Services;

/**
 * Współrzędne z linku Google Maps wklejonego przez operatora (zadanie 071) — link to wyłącznie sposób
 * wprowadzenia współrzędnych, nie jest przechowywany.
 *
 * ⚠️ **Żadnych żądań HTTP pod adres od użytkownika.** Krótkie linki (`maps.app.goo.gl`, `goo.gl/maps`) są
 * odrzucane z instrukcją, zamiast je rozwijać: rozwinięcie to żądanie serwera pod adres od klienta (SSRF)
 * i zależność od przekierowań Google.
 *
 * ⚠️ **Host sprawdzany DOKŁADNIE** (wzorem `FacebookUrl`) — „zawiera google" przepuściłoby `google.com.evil.pl`.
 *
 * Kolejność: najpierw para `!3d<lat>!4d<lng>` (położenie samego miejsca), a gdy jej brak — `@<lat>,<lng>`
 * (środek widoku mapy, który przy przesuniętej mapie nie jest miejscem).
 */
final class GoogleMapsLink
{
    /** google.com, google.pl, google.co.uk, google.com.au… z opcjonalnym `www.` albo `maps.`. */
    private const HOST = '/^(?:www\.|maps\.)?google\.(?:[a-z]{2,3}|com?\.[a-z]{2})$/';

    private const SHORT_HOSTS = ['maps.app.goo.gl', 'goo.gl', 'g.co'];

    private const PLACE = '/!3d([-+]?\d{1,3}(?:\.\d+)?)!4d([-+]?\d{1,3}(?:\.\d+)?)/';

    private const VIEWPORT = '/@([-+]?\d{1,3}(?:\.\d+)?),([-+]?\d{1,3}(?:\.\d+)?)/';

    /**
     * @return array{latitude: string, longitude: string}|null
     */
    public static function coordinates(?string $url): ?array
    {
        $result = self::parse($url);

        return is_array($result) ? $result : null;
    }

    /** Komunikat dla operatora, gdy link nie daje współrzędnych; `null` — link poprawny albo pusty. */
    public static function problem(?string $url): ?string
    {
        $result = self::parse($url);

        return is_string($result) ? $result : null;
    }

    /**
     * @return array{latitude: string, longitude: string}|string|null
     */
    private static function parse(?string $url): array|string|null
    {
        $url = trim((string) $url);

        if ($url === '') {
            return null;
        }

        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '');

        if (in_array($scheme, ['http', 'https'], true) && in_array($host, self::SHORT_HOSTS, true)) {
            return __('Short links are not supported. Open the link in your browser and paste the full address from the address bar.');
        }

        $isMaps = preg_match(self::HOST, $host) === 1
            && (str_starts_with($host, 'maps.') || str_starts_with($path, '/maps'));

        if (! in_array($scheme, ['http', 'https'], true) || ! $isMaps) {
            return __('Paste a link to Google Maps.');
        }

        $decoded = rawurldecode($path.'?'.($parts['query'] ?? ''));

        if (preg_match_all(self::PLACE, $decoded, $place, PREG_SET_ORDER) > 0) {
            // Ostatnia para to położenie wskazanego miejsca — wcześniejsze bywają punktami trasy.
            $match = end($place);
        } elseif (preg_match(self::VIEWPORT, $decoded, $viewport) === 1) {
            $match = $viewport;
        } else {
            return __('The link has no coordinates. Open the place in Google Maps and paste the full address from the address bar.');
        }

        $latitude = FisheryLocation::coordinate($match[1], FisheryLocation::LATITUDE_LIMIT);
        $longitude = FisheryLocation::coordinate($match[2], FisheryLocation::LONGITUDE_LIMIT);

        if ($latitude === null || $longitude === null) {
            return __('The link has no coordinates. Open the place in Google Maps and paste the full address from the address bar.');
        }

        return ['latitude' => $latitude, 'longitude' => $longitude];
    }
}
