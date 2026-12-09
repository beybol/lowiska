<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/**
 * Dzień kalendarzowy stanowiska w warstwie „Rezerwacje" — dwie połowy (model połówek):
 * `morningOccupied` — pierwsza połowa należy do doby zaczętej dzień wcześniej (ktoś wyjeżdża),
 * `occupied` — druga połowa, czyli doba zaczynająca się tego dnia (ktoś przyjeżdża albo trwa pobyt).
 *
 * Przyjazd można wskazać tylko w dniu z wolną drugą połową; dzień z zajętą drugą połową może być
 * dniem wyjazdu zaznaczenia. Przeszłość jest nieklikalna.
 *
 * `offer` — komórka warstwy „Oferta" dla doby od tego dnia (`SaleCalendar`, zadanie 047 A3): cena albo
 * „zacznij …" drobnym drukiem. Kalendarz rezerwacji nie liczy oferty sam.
 *
 * `dayFree` — dzień łowiska (godziny dniówki) nie przecina żadnej rezerwacji ani blokady zamówienia (085). Doba i dzień
 * to różne przedziały: dniówka jutro zajmuje dobę od dziś, ale nie dzisiejszy dzień — wtedy komórka jest klikalna
 * wyłącznie po dniówkę. W łowisku bez dniówek zawsze `false`.
 */
final readonly class ReservationCalendarCell
{
    public function __construct(
        public CarbonImmutable $day,
        public bool $past,
        public bool $occupied,
        public bool $blocked,
        public ?SaleCalendarCell $offer = null,
        public bool $morningOccupied = false,
        public bool $dayFree = false,
    ) {}

    /** Dzień może być dniem przyjazdu — doba od tego dnia jest wolna. */
    public function isSelectable(): bool
    {
        return ! $this->past && ! $this->occupied;
    }

    /** Dzień może być zaznaczony po dniówkę — dzień łowiska jest wolny (085). */
    public function isDaySelectable(): bool
    {
        return ! $this->past && $this->dayFree;
    }

    /** Którakolwiek połowa albo dzień wolny — komórka reaguje na klik (przyjazd, wyjazd zaznaczenia albo dniówka). */
    public function isClickable(): bool
    {
        return ! $this->past && (! ($this->occupied && $this->morningOccupied) || $this->dayFree);
    }
}
