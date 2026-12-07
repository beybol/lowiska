<?php

namespace App\Enums;

/**
 * Kto pyta o ofertę — w sensie pozwolenia długookresowego (zadanie 060, R8).
 *
 * ⚠️ Status ustala WOŁAJĄCY, nie wycena ani warstwa oferty: w kalendarzu podglądowym przełącznik operatora,
 * w zapisie i formularzu rezerwacji — `PermitEntitlements` (zadanie 064).
 *
 * - `Unverified` — cena jak dla osoby bez pozwolenia, wymóg pozwolenia stanowiska (058) NIE jest sprawdzany. Pytają tak
 *   kanały, które posiadacza nie znają (portal), oraz zapis rezerwacji bez pozwolenia — tam wymóg rozstrzygnął już krok
 *   pozwolenia (odmowa albo wyjątek operatora), więc oferta nie sprawdza go drugi raz;
 * - `None` — wymóg sprawdzany, cena bez zniżki (podgląd „bez pozwolenia");
 * - `Holder` — cena posiadacza, wymóg uznany za spełniony. W podglądzie to uproszczenie do „dowolne pozwolenie";
 *   w zapisie rodzaj porównał już `PermitEntitlements`.
 */
enum PermitHolding: string
{
    case Unverified = 'unverified';

    case None = 'none';

    case Holder = 'holder';

    /** Wartość z adresu strony — wszystko poza „holder" to widok „bez pozwolenia". */
    public static function fromView(?string $value): self
    {
        return $value === self::Holder->value ? self::Holder : self::None;
    }

    /** Status w zapisie i formularzu rezerwacji: z pozwoleniem — cena posiadacza, bez — cena bez zniżki (064). */
    public static function of(bool $holder): self
    {
        return $holder ? self::Holder : self::Unverified;
    }

    public function isHolder(): bool
    {
        return $this === self::Holder;
    }

    /** Czy wymóg pozwolenia stanowiska odmawia sprzedaży temu pytającemu. */
    public function failsPermitRequirement(): bool
    {
        return $this === self::None;
    }
}
