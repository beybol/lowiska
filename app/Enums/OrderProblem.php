<?php

namespace App\Enums;

/**
 * Powód odmowy operacji na zamówieniu (zadanie 074) — własny dla zamówienia. Odmowę z reguł sprzedaży pobytu niesie
 * `BookingOutcome`, a z reguł sprzedaży pozwolenia `PermitSaleProblem`; `OrderOutcome` przekazuje je bez tłumaczenia
 * na drugi słownik.
 */
enum OrderProblem: string
{
    /** Zakup online niedostępny w tym łowisku albo środowisku (073 R105, R55). */
    case OnlineSaleUnavailable = 'online_sale_unavailable';

    /** Za dużo nowych zamówień z konta albo adresu IP w ostatniej godzinie (`OrderPlacementLimit`, R264). */
    case TooManyOrders = 'too_many_orders';

    /** Zamówienie bez pozycji. */
    case Empty = 'empty';

    /** Stanowisko albo rodzaj pozwolenia spoza łowiska sprzedaży — jedno zamówienie to jedno łowisko. */
    case ForeignItem = 'foreign_item';

    /** Pobytu nie da się zarezerwować — szczegóły w `OrderOutcome::$booking`. */
    case StayRefused = 'stay_refused';

    /** Pozwolenia nie da się kupić — szczegóły w `OrderOutcome::$permitProblem`. */
    case PermitRefused = 'permit_refused';

    /** Zamówienie nie czeka już na płatność (wygasło, porzucone, opłacone). */
    case NotAwaitingPayment = 'not_awaiting_payment';

    /** Minął termin blokady — trzeba sprawdzić termin ponownie (073 R102). */
    case HoldExpired = 'hold_expired';

    /** Spóźniona płatność: zasoby zajął w międzyczasie ktoś inny (R117). */
    case ResourcesTaken = 'resources_taken';

    /** Pozycji nie udało się zrealizować — całość wycofana (R118). */
    case FulfilmentRefused = 'fulfilment_refused';

    public function label(): string
    {
        return match ($this) {
            self::OnlineSaleUnavailable => __('Online purchase is not available at this fishery'),
            self::TooManyOrders => __('You have started too many orders in a short time. Try again in an hour.'),
            self::Empty => __('The order has no items'),
            self::ForeignItem => __('An order covers one fishery only'),
            self::StayRefused => __('This stay can not be booked'),
            self::PermitRefused => __('This permit can not be bought'),
            self::NotAwaitingPayment => __('The order is no longer awaiting payment'),
            self::HoldExpired => __('The time to pay for the order has passed — check the term again'),
            self::ResourcesTaken => __('The payment came after the hold expired and the term was taken in the meantime'),
            self::FulfilmentRefused => __('The order could not be completed'),
        };
    }
}
