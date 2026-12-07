<?php

namespace App\Enums;

/**
 * Adresat dokumentu Fisherya (zadanie 065, ADR-035) — kolumna `documents.audience`, wyłącznie dla wierszy bez łowiska.
 *
 * ⚠️ Adresat to cecha dokumentu, nie jego rodzaj: każdy adresat ma pełny komplet rodzajów (`DocumentType`), a wersja
 * obowiązująca liczy się osobno dla pary (rodzaj, adresat). Dokument łowiska ma `audience = null`.
 */
enum PlatformAudience: string
{
    /** Wędkarz — rejestracja w portalu, Google, konto z linku łowiska. */
    case Angler = 'angler';

    /** Łowisko — rejestracja „Załóż konto łowiska" (umowa z przedsiębiorcą). */
    case Fishery = 'fishery';

    public function label(): string
    {
        return match ($this) {
            self::Angler => __('For anglers'),
            self::Fishery => __('For fisheries'),
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
