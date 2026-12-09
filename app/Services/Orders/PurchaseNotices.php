<?php

namespace App\Services\Orders;

use App\Models\Fishery;

/**
 * Komunikaty stron zakupu wspólne dla konfiguratora pobytu i konfiguratora dnia (zadanie 086 — wydzielone z
 * `StayPurchaseController`, żeby dniówka i wejściówka mówiły tymi samymi słowami, a nie ich kopią).
 */
final class PurchaseNotices
{
    /** Komunikat o pozwoleniu, które nie weszło do zamówienia (R146) — `null`, gdy wybór się nie zmienił. */
    public static function dropped(?string $dropped): ?string
    {
        return match ($dropped) {
            StayConfiguration::DROPPED_HOLDER => __('You already have a permit for this fishery, so we removed the permit from your order. Check the price before you go on.'),
            StayConfiguration::DROPPED_UNAVAILABLE => __('The selected permit can not be bought with this stay any more. Check your choice before you go on.'),
            default => null,
        };
    }

    /**
     * Odmowa zamówienia słowami dla wędkarza: termin zajęty przez rezerwację i przez zakup innej osoby brzmi tak samo
     * (074 R54), brzmienie z `StayConfiguration::occupiedNotice()`; reszta ze słownika odmów (G11).
     */
    public static function refusal(OrderOutcome $outcome, Fishery $fishery): ?string
    {
        return $outcome->booking?->reason?->isOccupancy() === true
            ? StayConfiguration::occupiedNotice($fishery)
            : $outcome->message();
    }

    /** Wybór zmieniony przez serwer albo czekający na decyzję — wędkarz najpierw widzi nowy stan (R146, R229). */
    public static function changed(?string $dropped, ?string $refusal, bool $needsPermitChoice): string
    {
        return self::dropped($dropped)
            ?? $refusal
            ?? ($needsPermitChoice ? __('This position requires a permit — choose one to go on.') : null)
            ?? __('Your choice has changed — check it and the price before you go on.');
    }
}
