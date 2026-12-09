<?php

namespace App\Enums;

/**
 * Status płatności rezerwacji (zadanie 039) i pozwolenia wędkarza (zadanie 087) — jeden słownik etykiet i kolorów.
 *
 * ⚠️ W etapie 3 nie ma płatności online — wędkarz płaci na łowisku. `Refund` jest więc STATUSEM,
 * nie zleceniem zwrotu: anulacja opłaconej rezerwacji przez łowisko go ustawia, bez rejestru
 * „do zwrotu" (ADR-027 pkt 5).
 */
enum PaymentStatus: string
{
    case Unpaid = 'unpaid';

    case Paid = 'paid';

    case OnSite = 'on_site';

    case Refund = 'refund';

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => __('Unpaid'),
            self::Paid => __('Paid'),
            self::OnSite => __('Pay on site'),
            self::Refund => __('Refund'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Unpaid => 'warning',
            self::Paid => 'success',
            self::OnSite => 'info',
            self::Refund => 'danger',
        };
    }

    /**
     * „Wpłacone” (zadanie 087, R80, R84): opłacone albo płatne na miejscu — „płatne na miejscu” mogło już zostać
     * opłacone, a nikt do tego nie wraca. JEDYNY dom tej reguły: uprawnienia z pozwolenia (`PermitEntitlements`),
     * potwierdzenie pozwolenia wpłatą i anulacja pozwolenia („do zwrotu”). Rezerwacje z niej nie korzystają.
     */
    public function isSettled(): bool
    {
        return in_array($this, self::settled(), true);
    }

    /**
     * @return list<self>
     */
    public static function settled(): array
    {
        return [self::Paid, self::OnSite];
    }

    /**
     * Wartości „wpłaconych” — do zapytań (zakres `PermitPurchase::settled()`).
     *
     * @return list<string>
     */
    public static function settledValues(): array
    {
        return array_map(fn (self $status): string => $status->value, self::settled());
    }

    /**
     * Statusy, które operator ustawia ręcznie — „do zwrotu” ustawia wyłącznie anulacja.
     *
     * @return array<string, string>
     */
    public static function manualOptions(): array
    {
        return collect([self::Unpaid, self::OnSite, self::Paid])->mapWithKeys(fn (self $status): array => [$status->value => $status->label()])->all();
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $status): array => [$status->value => $status->label()])->all();
    }
}
