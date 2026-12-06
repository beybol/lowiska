<?php

namespace App\Enums;

/**
 * Kto pyta o ofertę — w sensie pozwolenia długookresowego (zadanie 060, R8).
 *
 * ⚠️ Status ustala WOŁAJĄCY, nie wycena ani warstwa oferty: w kalendarzu podglądowym przełącznik operatora,
 * w zapisie rezerwacji — etap 4.2.
 *
 * ⚠️ `Unverified` to dzisiejsze zachowanie kanałów, które jeszcze nie znają posiadacza (portal, zapis
 * rezerwacji): cena jak dla osoby bez pozwolenia, wymóg pozwolenia stanowiska (058) NIE jest sprawdzany —
 * jego egzekwowanie przy rezerwacji należy do 4.2. `None` sprawdza wymóg, `Holder` uznaje go za spełniony
 * (uproszczenie do „dowolne pozwolenie") i wycenia ceną posiadacza.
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
