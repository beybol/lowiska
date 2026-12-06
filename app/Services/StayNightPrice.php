<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/**
 * Wycena JEDNEJ doby pobytu: pozycje wszystkich ról plus obniżka przedsprzedażowa.
 *
 * ⚠️ **Obniżka liczy się PER DOBA i jest widoczna przy każdej dobie** — to był warunek wyboru
 * tego wariantu. Podstawą jest **suma pozycji tej doby** (wszystkie role razem), a zaokrąglenie
 * następuje **raz**, do pełnego grosza, połówki w górę. Liczenie osobno na każdą pozycję
 * doba × osoba mnożyłoby zdarzenia zaokrąglenia bez żadnego zysku.
 *
 * ⚠️ Znane i świadomie przyjęte ograniczenie: suma obniżek dób może różnić się o grosze od
 * procentu policzonego od całości pobytu. **Nie „naprawiaj" tego przeliczaniem na całość** —
 * obniżka ma być widoczna przy każdej dobie (zadanie 018, rozstrzygnięcie 3).
 *
 * ⚠️ **Pozycje (`items`) to opłata stanowiskowa** — stawki i dopłaty. Obok niej stoją (zadanie 060, ADR-032):
 * **opłata rezerwacyjna** doby (niezależna od liczby osób, bez obniżki przedsprzedażowej) i **zniżka posiadacza
 * pozwolenia** liczona od całej opłaty stanowiskowej doby. Obniżka przedsprzedażowa liczy się od opłaty
 * stanowiskowej PO zniżce posiadacza. Łowisko bez obu ustawień ma tu zera, więc suma doby jest ta sama co dotąd.
 */
final readonly class StayNightPrice
{
    /**
     * @param  array<int, StayPriceItem>  $items  opłata stanowiskowa doby: stawki i dopłaty całej obsady
     */
    public function __construct(
        public CarbonImmutable $night,
        public array $items,
        public int $discountInCents = 0,
        public ?string $discountPercent = null,
        public int $reservationFeeInCents = 0,
        public int $holderDiscountInCents = 0,
    ) {}

    /** Opłata stanowiskowa doby przed zniżkami — podstawa zniżki posiadacza. */
    public function subtotalInCents(): int
    {
        $total = 0;

        foreach ($this->items as $item) {
            $total += $item->amountInCents();
        }

        return $total;
    }

    /** Kwota doby: opłata stanowiskowa po zniżce posiadacza i obniżce przedsprzedażowej plus opłata rezerwacyjna. */
    public function totalInCents(): int
    {
        return $this->subtotalInCents() - $this->holderDiscountInCents - $this->discountInCents + $this->reservationFeeInCents;
    }
}
