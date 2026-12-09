<?php

namespace App\Services\Orders;

use App\Enums\ReservationKind;
use App\Services\PortalRoutes;
use InvalidArgumentException;

/**
 * Stan konfiguratora DNIA w portalu (zadanie 086, 086-R5) — dniówka albo wejściówka: typ (z trasy, nie z adresu),
 * stanowisko (tylko dniówka), dzień łowiska, skład i pozwolenie kupowane razem z dniówką. Odpowiednik
 * `StayPurchaseState`: wyłącznie KSZTAŁT wartości z adresu i formularza — czy dzień da się kupić, rozstrzyga
 * `DayConfigurator` na warstwie oferty dnia. Nazwy parametrów w każdym języku: `PortalRoutes::DAY_PURCHASE_PARAMS`.
 */
final readonly class DayPurchaseState
{
    public function __construct(
        public ReservationKind $kind,
        public ?int $position = null,
        public ?string $date = null,
        public int $anglers = 1,
        public int $companions = 0,
        public ?int $permit = null,
    ) {
        if (! $kind->isDay()) {
            throw new InvalidArgumentException('A stay is configured through StayPurchaseState.');
        }
    }

    /**
     * @param  array<array-key, mixed>  $query  zapytanie żądania pod nazwami parametrów danego języka
     */
    public static function fromQuery(ReservationKind $kind, array $query, string $locale): self
    {
        $input = [];

        foreach (PortalRoutes::DAY_PURCHASE_PARAMS as $key => $names) {
            $input[$key] = $query[$names[$locale]] ?? null;
        }

        return self::fromInput($kind, $input);
    }

    /**
     * @param  array<array-key, mixed>  $input  dane pod kluczami technicznymi (`position`, `date`, `anglers`, …)
     */
    public static function fromInput(ReservationKind $kind, array $input): self
    {
        return new self(
            kind: $kind,
            // Wejściówka nie ma stanowiska — id z adresu przepada.
            position: $kind->hasPosition() ? StayPurchaseState::id($input['position'] ?? null) : null,
            date: StayPurchaseState::date($input['date'] ?? null),
            anglers: StayPurchaseState::number($input['anglers'] ?? null, 1, StayPurchaseState::MAX_PEOPLE, 1),
            companions: StayPurchaseState::number($input['companions'] ?? null, 0, StayPurchaseState::MAX_PEOPLE, 0),
            permit: $kind->hasPosition() ? StayPurchaseState::id($input['permit'] ?? null) : null,
        );
    }

    /**
     * Zapytanie adresu w danym języku — wartości domyślne nie trafiają do adresu.
     *
     * @return array<string, mixed>
     */
    public function toQuery(string $locale): array
    {
        $names = PortalRoutes::DAY_PURCHASE_PARAMS;

        return array_filter([
            $names['position'][$locale] => $this->position,
            $names['date'][$locale] => $this->date,
            $names['anglers'][$locale] => $this->anglers === 1 ? null : $this->anglers,
            $names['companions'][$locale] => $this->companions === 0 ? null : $this->companions,
            $names['permit'][$locale] => $this->permit,
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * Pola formularza „Dalej" pod kluczami technicznymi — ROZPOZNANY stan, który POST policzy od nowa (R229).
     *
     * @return array<string, int|string>
     */
    public function toInput(): array
    {
        return array_filter([
            'position' => $this->position,
            'date' => $this->date,
            'anglers' => $this->anglers,
            'companions' => $this->companions,
            'permit' => $this->permit,
        ], fn (mixed $value): bool => $value !== null);
    }

    public function withDate(string $date): self
    {
        return new self($this->kind, $this->position, $date, $this->anglers, $this->companions, $this->permit);
    }
}
