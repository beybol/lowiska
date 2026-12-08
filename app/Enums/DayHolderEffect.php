<?php

namespace App\Enums;

/**
 * „Wpływ na dniówki" — jak rodzaj pozwolenia długookresowego zmienia cenę DNIA (zadanie 083, R14, 083-R5).
 *
 * ⚠️ Dotyczy dniówki i wejściówki; cena posiadacza łowiska (`HolderPriceMode`, 060) dnia nie obejmuje. Enum niczego
 * nie liczy — kwoty ustala warstwa oferty dnia (084). Wejściówka nie ma opłaty rezerwacyjnej, więc „tylko opłata
 * rezerwacyjna" daje przy niej 0 zł za łowiącego.
 */
enum DayHolderEffect: string
{
    /** Posiadacz płaci pełną cenę dnia — wartość domyślna, istniejące rodzaje nie zmieniają ceny. */
    case None = 'none';

    /** Znika cena łowiącego; zostaje opłata rezerwacyjna dniówki (i cena osoby towarzyszącej). */
    case ReservationFeeOnly = 'reservation_fee_only';

    /** Posiadacz nie płaci za dzień nic: znika jego stawka łowiącego i opłata rezerwacyjna (pozostałe osoby płacą). */
    case Waived = 'waived';

    public function label(): string
    {
        return match ($this) {
            self::None => __('None — the holder pays the full price'),
            self::ReservationFeeOnly => __('Only the reservation fee'),
            self::Waived => __('No charges'),
        };
    }

    /**
     * Jak duża jest ulga — wyższa liczba to tańszy dzień dla posiadacza, przy KAŻDYCH kwotach łowiska (zawsze
     * „bez opłat" ≤ „tylko opłata" ≤ „brak"). Porządek dla wyboru najkorzystniejszego pozwolenia (084-R6,
     * `MostFavourablePermit`), żeby wybór nie zależał od bieżących stawek.
     */
    public function benefit(): int
    {
        return match ($this) {
            self::None => 0,
            self::ReservationFeeOnly => 1,
            self::Waived => 2,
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
