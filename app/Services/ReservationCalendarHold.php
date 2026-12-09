<?php

namespace App\Services;

use App\Models\OrderItem;
use Carbon\CarbonImmutable;

/**
 * Pasek blokady zakupu online w warstwie „Rezerwacje" kalendarza (zadanie 074, R52) — ten sam model połówek i kształt
 * co pasek rezerwacji: od połowy dnia przyjazdu do połowy dnia wyjazdu, przycięty do okna.
 *
 * ⚠️ Niesie wyłącznie numer zamówienia, pobyt i termin blokady — **bez danych wędkarza**: do opłacenia łowisko nie
 * wie, kto kupuje (R52, R57). Operator blokady nie zwalnia ani nie nadpisuje (R53), więc pasek nie ma akcji.
 */
final readonly class ReservationCalendarHold
{
    public function __construct(
        public OrderItem $item,
        public int $column,
        public int $span,
        public bool $startsBefore,
        public bool $endsAfter,
        public string $timezone,
        // Dniówka w trakcie zakupu (zadanie 086) — prostokąt jednej komórki, jak pasek dniówki.
        public bool $day = false,
    ) {}

    public function number(): string
    {
        return (string) $this->item->order?->number;
    }

    /** Termin blokady w strefie łowiska. */
    public function until(): ?CarbonImmutable
    {
        return $this->item->order?->hold_expires_at?->setTimezone($this->timezone);
    }

    /** Najpóźniejszy możliwy termin: rozpoczęcie płatności przesuwa blokadę jeden raz (R116); potem — `null`. */
    public function mayExtendTo(): ?CarbonImmutable
    {
        return $this->item->order?->hold_extended_at === null
            ? $this->until()?->addMinutes((int) config('orders.payment_extension_minutes'))
            : null;
    }

    /** „Zakup online w toku · do 21:34". */
    public function label(): string
    {
        return __('Online purchase in progress · until :time', ['time' => (string) $this->until()?->format('H:i')]);
    }

    /** „18.06 – 20.06 · 2 doby". */
    public function stayLabel(): string
    {
        $first = $this->item->first_night_on;
        $nights = (int) $this->item->nights;

        // Dniówka (zadanie 086): „18.06 · Dniówka".
        if ($this->day) {
            return (string) $first?->format('d.m').' · '.$this->item->dayKind()?->label();
        }

        return sprintf(
            '%s – %s · %s',
            (string) $first?->format('d.m'),
            (string) $first?->addDays($nights)->format('d.m'),
            trans_choice(':count night|:count nights', $nights, ['count' => $nights]),
        );
    }

    public function coversNight(int $index): bool
    {
        if ($this->day) {
            return false;
        }

        return $index >= $this->column && $index < $this->column + $this->span - ($this->endsAfter ? 0 : 1);
    }
}
