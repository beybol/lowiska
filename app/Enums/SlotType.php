<?php

namespace App\Enums;

/**
 * Rodzaj slotu zajętości (ADR-025 pkt 1): doba wędkarska albo dzień dniówki (zadanie 084, ADR-039, 084-R2 —
 * przedrostek `day_ticket`, bo gołe `day_*` znaczy dobę).
 *
 * ⚠️ **Reguła kolizji nie zależy od typu** — przedziały kolidują, gdy się przecinają (ADR-025 pkt 3). Dlatego dniówka
 * w dniu D sama wyklucza dobę kończącą się w D i zaczynającą w D (luki akceptowane z obu stron). Nowa jednostka
 * sprzedaży (półdzień) dokłada wartość tutaj, bez zmiany schematu i bez zmiany reguły.
 */
enum SlotType: string
{
    case FishingDay = 'fishing_day';

    case DayTicket = 'day_ticket';
}
