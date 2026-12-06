<?php

namespace App\Enums;

/**
 * Opłata stanowiskowa dla posiadacza pozwolenia — ustawienie łowiska (zadanie 060, ADR-032).
 *
 * ⚠️ Dotyczy WYŁĄCZNIE opłaty stanowiskowej (stawki i dopłaty całej obsady); opłatę rezerwacyjną posiadacz płaci
 * zawsze. Kwotę zniżki liczy `StayPricing::holderDiscountInCents()` — enum niczego nie liczy.
 */
enum HolderPriceMode: string
{
    /** Posiadacz płaci jak każdy — wartość domyślna, wycena bez zmian. */
    case Full = 'full';

    /** Opłata stanowiskowa zniesiona — posiadacz płaci tylko opłatę rezerwacyjną. */
    case Waived = 'waived';

    /** Opłata stanowiskowa obniżona o procent (`holder_discount`, 1–100). */
    case Percent = 'percent';

    /** Opłata stanowiskowa obniżona o kwotę za dobę (`holder_discount`), nie poniżej 0. */
    case Amount = 'amount';

    public function label(): string
    {
        return match ($this) {
            self::Full => __('Full — holders pay like everyone'),
            self::Waived => __('Waived — holders pay only the reservation fee'),
            self::Percent => __('Reduced by a percentage'),
            self::Amount => __('Reduced by an amount per night'),
        };
    }

    /** Wariant liczący zniżkę z wartości `holder_discount`. */
    public function needsValue(): bool
    {
        return $this === self::Percent || $this === self::Amount;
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
