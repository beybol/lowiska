<?php

namespace App\Enums;

/**
 * Dane dodatkowe wędkarza (zadanie 072, R22) — lista ZAMKNIĘTA: numer karty wędkarskiej i zdjęcie.
 *
 * Każde pole ma trzy kolumny w trzech tabelach: wartość w koncie (`angler_profiles`), wymaganie łowiska (`fisheries`)
 * i moment udostępnienia łowisku (`fishery_anglers`). Jedyne miejsce tego odwzorowania — reguły czyta
 * `App\Services\AnglerDataSharing`.
 */
enum AnglerDataField: string
{
    case CardNumber = 'card_number';

    case Photo = 'photo';

    public function label(): string
    {
        return match ($this) {
            self::CardNumber => __('Fishing card number'),
            self::Photo => __('Angler photo'),
        };
    }

    /** Kolumna wartości w `angler_profiles`. */
    public function profileColumn(): string
    {
        return match ($this) {
            self::CardNumber => 'card_number',
            self::Photo => 'photo_path',
        };
    }

    /** Kolumna wymagania w `fisheries`. */
    public function requirementColumn(): string
    {
        return match ($this) {
            self::CardNumber => 'requires_card_number',
            self::Photo => 'requires_photo',
        };
    }

    /** Kolumna momentu udostępnienia w `fishery_anglers`. */
    public function sharedColumn(): string
    {
        return match ($this) {
            self::CardNumber => 'card_number_shared_at',
            self::Photo => 'photo_shared_at',
        };
    }
}
