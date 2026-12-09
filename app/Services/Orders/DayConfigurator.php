<?php

namespace App\Services\Orders;

use App\Models\Fishery;
use App\Models\Position;
use App\Models\User;
use App\Services\DayOffer;
use App\Services\Permits\DayPermitEntitlement;
use App\Services\Permits\PermitEntitlements;
use App\Services\Permits\PermitOfferCard;
use App\Services\Permits\PermitsForStay;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Konfigurator DNIA w portalu (zadanie 086, 086-R5) — dniówka albo wejściówka. Odpowiednik `StayConfigurator`,
 * zbudowany na werdykcie dnia z 084 (`DayOffer`, 084-R3): PODGLĄD tego, co zamówienie sprawdzi i wyceni — dzień,
 * skład, pozwolenie i cena. Niczego nie rozstrzyga sam:
 *
 * - sprzedawalność (włączenie sprzedaży, godziny dnia, horyzont, godzina graniczna, zajętość) i cena — `DayOffer`;
 * - pozwolenie użyte w dniu i wymóg stanowiska dniówki — `PermitEntitlements::forDay()` (wejściówka wymogu nie ma, R7);
 * - pozwolenia do kupienia razem z dniówką — `PermitsForStay` dla jednego dnia (ta sama reguła sezonu co `forDay()`).
 *
 * ⚠️ To podpowiedź dla ekranu. Zamówienie tworzy `OrderPlacement::place()` i ono sprawdza wszystko od nowa pod
 * blokadami (R229). Uprawnienia z pozwoleń daje wyłącznie relacja połączona z kontem (`OrderPlacement::relationOf()`).
 */
final class DayConfigurator
{
    /**
     * @return DayConfiguration|null `null` — adres nie wskazuje poprawnego dnia albo (dniówka) stanowiska tego łowiska
     */
    public static function configure(Fishery $fishery, DayPurchaseState $state, ?User $user = null, ?CarbonInterface $now = null): ?DayConfiguration
    {
        $kind = $state->kind;
        $position = $kind->hasPosition() ? self::position($fishery, $state->position) : null;

        if ($state->date === null || ($kind->hasPosition() && $position === null)) {
            return null;
        }

        $date = CarbonImmutable::parse($state->date, $fishery->timezoneName())->startOfDay();
        [$anglers, $companions] = self::party($position, $state);
        $person = $user === null ? null : OrderPlacement::relationOf($user, $fishery)?->organization_angler_id;
        $fisheryId = (int) $fishery->getKey();

        $owned = PermitEntitlements::forDay($person, $fisheryId, $date, $position);
        $cards = $position !== null && DayConfiguration::lacksPermit($owned) ? PermitsForStay::for($position, $date, 1, $user, $now) : [];
        $selected = self::selected($cards, $state->permit);
        $entitlement = $selected === null ? $owned : PermitEntitlements::forDay($person, $fisheryId, $date, $position, [$selected->permit]);

        // ⚠️ Prywatność (046): bez publicznej dostępności podgląd nie zna zajętości — zajęty dzień odrzuca dopiero zapis
        // zamówienia, neutralnym komunikatem (R230).
        $offer = new DayOffer(
            $fishery,
            $position,
            includeOccupancy: $fishery->showsOccupancyInPortal(),
            holding: $entitlement->offerHolding(),
            holderEffect: $entitlement->holderEffect(),
        );

        return new DayConfiguration(
            fishery: $fishery,
            kind: $kind,
            position: $position,
            date: $date,
            state: new DayPurchaseState($kind, $position?->getKey(), $date->toDateString(), $anglers, $companions, $selected?->permit->getKey()),
            entitlement: $entitlement,
            cards: $cards,
            selected: $selected,
            verdict: $offer->offer($kind, $date, $anglers, $companions),
            dropped: self::dropped($state->permit, $selected, $owned),
        );
    }

    /** Stanowisko W SPRZEDAŻY tego łowiska — id z adresu to dane od klienta. */
    private static function position(Fishery $fishery, ?int $positionId): ?Position
    {
        if ($positionId === null) {
            return null;
        }

        $position = $fishery->positions()->available()->whereKey($positionId)->first();
        $position?->setRelation('fishery', $fishery);

        return $position;
    }

    /**
     * Skład przycięty do pojemności stanowiska dniówki; wejściówka — do granicy pola formularza.
     *
     * @return array{int, int}
     */
    private static function party(?Position $position, DayPurchaseState $state): array
    {
        $maxPeople = $position?->max_people === null ? null : (int) $position->max_people;
        $maxAnglers = $position?->max_anglers === null ? $maxPeople : (int) $position->max_anglers;
        $anglers = max(1, $maxAnglers === null ? $state->anglers : min($state->anglers, max(1, $maxAnglers)));
        $companions = max(0, $maxPeople === null ? $state->companions : min($state->companions, max(0, $maxPeople - $anglers)));

        return [$anglers, $companions];
    }

    /**
     * Pozwolenie z adresu, jeśli jest na liście; bez wyboru — jedyne pasujące (R38).
     *
     * @param  list<PermitOfferCard>  $cards
     */
    private static function selected(array $cards, ?int $permitId): ?PermitOfferCard
    {
        foreach ($cards as $card) {
            if ($permitId !== null && (int) $card->permit->getKey() === $permitId) {
                return $card;
            }
        }

        return PermitsForStay::preselected($cards);
    }

    private static function dropped(?int $requested, ?PermitOfferCard $selected, DayPermitEntitlement $owned): ?string
    {
        if ($requested === null || ($selected !== null && (int) $selected->permit->getKey() === $requested)) {
            return null;
        }

        return $owned->permit !== null ? StayConfiguration::DROPPED_HOLDER : StayConfiguration::DROPPED_UNAVAILABLE;
    }
}
