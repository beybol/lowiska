<?php

namespace App\Enums;

/**
 * Stan pozwolenia wędkarza (zadanie 062, R3).
 *
 * - `Pending` — czeka na potwierdzenie wędkarza; NIE wygasa (decyzja autora 06.12.2026) i zajmuje miejsce w limicie;
 * - `Active` — ważne w swoim sezonie;
 * - `Cancelled` — anulowane; czy była wpłata do oddania, mówi płatność pozwolenia („do zwrotu”, zadanie 087, R76).
 *
 * ⚠️ Stanu „zwrócone” nie ma (087, R76 wariant b): zwrot to wymiar PŁATNOŚCI, nie stanu pozwolenia.
 */
enum PermitPurchaseStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Awaiting confirmation'),
            self::Active => __('Active'),
            self::Cancelled => __('Cancelled'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Active => 'success',
            self::Cancelled => 'danger',
        };
    }

    /** Pozwolenie „żywe" — zajmuje miejsce w limicie sprzedaży i w regule „jedno na osobę". */
    public function isLive(): bool
    {
        return in_array($this, self::live(), true);
    }

    /**
     * @return list<self>
     */
    public static function live(): array
    {
        return [self::Pending, self::Active];
    }

    /**
     * Wartości stanów żywych — do zapytań (zakres `PermitPurchase::live()`, agregat „sprzedane").
     *
     * @return list<string>
     */
    public static function liveValues(): array
    {
        return array_map(fn (self $status): string => $status->value, self::live());
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $status): array => [$status->value => $status->label()])->all();
    }
}
