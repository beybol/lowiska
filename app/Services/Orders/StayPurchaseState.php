<?php

namespace App\Services\Orders;

use App\Services\PortalRoutes;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Stan konfiguratora rezerwacji w ADRESIE (zadanie 076, ADR-038, 073 R36): stanowisko, pierwsza doba, liczba dób,
 * obsada, usługi dodatkowe i pozwolenie dokładane do zamówienia. Bez sesyjnego koszyka — powrót po logowaniu
 * i przełącznik języka odtwarzają wybór z adresu.
 *
 * ⚠️ Wszystko tutaj to dane od klienta. Klasa pilnuje wyłącznie KSZTAŁTU (liczby całkowite w rozsądnych granicach,
 * poprawna data); czy stanowisko należy do łowiska, czy termin jest w sprzedaży i czy pozwolenie wolno kupić,
 * rozstrzyga `StayConfigurator` (podgląd) i `OrderPlacement` (zapis). Stan nie ma pól wyjątków operatora ani ceny
 * uzgodnionej — nadmiarowe parametry żądania przepadają (R148).
 *
 * Nazwy parametrów w adresie zależą od języka — `PortalRoutes::STAY_PURCHASE_PARAMS`; formularz POST używa kluczy
 * technicznych (`fromInput()`).
 *
 * ⚠️ Pobyt to ZAWSZE pierwsza doba + liczba dób (zamówienie, migawka i blokada mówią tak samo). Dzień wyjazdu
 * (`to`) jest wyłącznie parametrem WEJŚCIOWYM — pole „Wyjazd" formularza bez skryptu (zadanie 080, R279): przelicza
 * się na liczbę dób, a `toQuery()` nigdy go nie emituje.
 */
final readonly class StayPurchaseState
{
    public const MAX_NIGHTS = 60;

    public const MAX_PEOPLE = 50;

    /** Najwięcej egzemplarzy jednej usługi bez limitu łowiska — granica pola formularza, nie reguła sprzedaży. */
    public const MAX_UNITS = 20;

    private const MAX_SERVICES = 50;

    /**
     * @param  array<int, int>  $services  id usługi → liczba egzemplarzy (tylko dodatnie)
     */
    public function __construct(
        public ?int $position = null,
        public ?string $from = null,
        public int $nights = 1,
        public int $anglers = 1,
        public int $companions = 0,
        public array $services = [],
        public ?int $permit = null,
    ) {}

    /**
     * @param  array<array-key, mixed>  $query  zapytanie żądania pod nazwami parametrów danego języka
     */
    public static function fromQuery(array $query, string $locale): self
    {
        $input = [];

        foreach (PortalRoutes::STAY_PURCHASE_PARAMS as $key => $names) {
            $input[$key] = $query[$names[$locale]] ?? null;
        }

        return self::fromInput($input);
    }

    /**
     * @param  array<array-key, mixed>  $input  dane pod kluczami technicznymi (`position`, `from`, `nights`, …)
     */
    public static function fromInput(array $input): self
    {
        $from = self::date($input['from'] ?? null);

        return new self(
            position: self::id($input['position'] ?? null),
            from: $from,
            // Poprawny dzień wyjazdu ma pierwszeństwo przed liczbą dób — wysyła go formularz, w którym wędkarz
            // właśnie zmienił datę; liczba dób jest wtedy tylko wartością zapasową (wyjazd nie po przyjeździe).
            nights: self::nightsUntil($from, $input['to'] ?? null) ?? self::number($input['nights'] ?? null, 1, self::MAX_NIGHTS, 1),
            anglers: self::number($input['anglers'] ?? null, 1, self::MAX_PEOPLE, 1),
            companions: self::number($input['companions'] ?? null, 0, self::MAX_PEOPLE, 0),
            services: self::services($input['services'] ?? null),
            permit: self::id($input['permit'] ?? null),
        );
    }

    /**
     * Zapytanie adresu w danym języku — wartości domyślne (1 łowiący, bez osób towarzyszących, bez usług i pozwolenia)
     * nie trafiają do adresu.
     *
     * @return array<string, mixed>
     */
    public function toQuery(string $locale): array
    {
        $names = PortalRoutes::STAY_PURCHASE_PARAMS;

        return array_filter([
            $names['position'][$locale] => $this->position,
            $names['from'][$locale] => $this->from,
            $names['nights'][$locale] => $this->nights,
            $names['anglers'][$locale] => $this->anglers === 1 ? null : $this->anglers,
            $names['companions'][$locale] => $this->companions === 0 ? null : $this->companions,
            $names['services'][$locale] => $this->services === [] ? null : $this->services,
            $names['permit'][$locale] => $this->permit,
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * Liczba dób od pierwszej doby do dnia wyjazdu — `null`, gdy któraś data jest nieczytelna albo wyjazd nie wypada
     * po przyjeździe. Ponad granicę kształtu (`MAX_NIGHTS`) zwraca granicę, jak przy liczbie dób z adresu: czy tak
     * długi pobyt jest w sprzedaży, rozstrzyga warstwa oferty (R291).
     */
    public static function nightsUntil(mixed $from, mixed $to): ?int
    {
        $days = self::daysBetween($from, $to);

        return $days === null ? null : min(self::MAX_NIGHTS, $days);
    }

    /**
     * Czy dzień wyjazdu wypada dalej niż najdłuższy pobyt, jaki przyjmuje konfigurator. `nightsUntil()` zwraca wtedy
     * granicę, a konfigurator mówi wędkarzowi, że wyjazd został przesunięty — zamiast cichego przeskoku pola.
     */
    public static function exceedsLongestStay(mixed $from, mixed $to): bool
    {
        return (self::daysBetween($from, $to) ?? 0) > self::MAX_NIGHTS;
    }

    /**
     * Dni kalendarzowe od pierwszej doby do dnia wyjazdu — `null`, gdy któraś data jest nieczytelna albo wyjazd nie
     * wypada po przyjeździe.
     */
    private static function daysBetween(mixed $from, mixed $to): ?int
    {
        $first = self::date($from);
        $departure = self::date($to);

        if ($first === null || $departure === null || $departure <= $first) {
            return null;
        }

        // Dni kalendarzowe liczone w UTC — zmiana czasu nie może skrócić ani wydłużyć pobytu o dobę.
        $utc = new DateTimeZone('UTC');

        return (int) (new DateTimeImmutable($first, $utc))->diff(new DateTimeImmutable($departure, $utc))->days;
    }

    /** Stan z innym terminem (pierwsza doba i liczba dób); obsada, usługi i pozwolenie bez zmian. */
    public function withStay(string $from, int $nights): self
    {
        return new self($this->position, $from, $nights, $this->anglers, $this->companions, $this->services, $this->permit);
    }

    /** Stan z wybranym (albo zdjętym — `null`) pozwoleniem; reszta bez zmian. */
    public function withPermit(?int $permit): self
    {
        return new self($this->position, $this->from, $this->nights, $this->anglers, $this->companions, $this->services, $permit);
    }

    /** Kształt wartości z adresu — wspólny z `DayPurchaseState` (zadanie 086). */
    public static function id(mixed $value): ?int
    {
        return is_scalar($value) && preg_match('/^[1-9][0-9]{0,9}$/', (string) $value) === 1 ? (int) $value : null;
    }

    /** Kształt wartości z adresu — wspólny z `DayPurchaseState` (zadanie 086). */
    public static function number(mixed $value, int $min, int $max, int $default): int
    {
        return is_scalar($value) && preg_match('/^[0-9]{1,4}$/', (string) $value) === 1
            ? max($min, min($max, (int) $value))
            : $default;
    }

    /** Kształt wartości z adresu — wspólny z `DayPurchaseState` (zadanie 086). */
    public static function date(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $value, $parts) !== 1) {
            return null;
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $value : null;
    }

    /**
     * @return array<int, int>
     */
    private static function services(mixed $value): array
    {
        $services = [];

        foreach (is_array($value) ? array_slice($value, 0, self::MAX_SERVICES, true) : [] as $id => $quantity) {
            $service = self::id($id);
            $units = self::number($quantity, 0, self::MAX_UNITS, 0);

            if ($service !== null && $units > 0) {
                $services[$service] = $units;
            }
        }

        ksort($services);

        return $services;
    }
}
