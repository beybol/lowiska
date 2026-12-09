<?php

namespace App\Services\Orders;

use App\Enums\SaleUnavailabilityReason;
use App\Models\Fishery;
use App\Models\Position;
use App\Models\User;
use App\Services\Permits\PermitEntitlement;
use App\Services\Permits\PermitEntitlements;
use App\Services\Permits\PermitOfferCard;
use App\Services\Permits\PermitsForStay;
use App\Services\StayOffer;
use App\Services\StayServiceLine;
use App\Services\StayServicesQuote;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Konfigurator rezerwacji w portalu (zadanie 076, makieta 073 §2) — PODGLĄD tego, co zamówienie sprawdzi i wyceni:
 * doby, obsada, usługi, pozwolenie i cena. Tylko czyta i niczego nie rozstrzyga sam (R145, „portal niczego nie liczy"):
 *
 * - sprzedawalność, horyzont, przedsprzedaż i cena — warstwa oferty (`StayOffer`), te same reguły co kalendarz portalu (R51);
 * - status posiadacza, wymóg stanowiska, limity i wymóg usług — `PermitEntitlements`; pozwolenie wybrane do kupienia
 *   idzie tam jako „pozwolenie przyszłe", więc cena posiadacza i odblokowane usługi (R41) wynikają z jednej reguły;
 * - pozwolenia do kupienia — `PermitsForStay` (R38); posiadaczowi pozwolenie dobiera system (R39), a posiadacz
 *   z wyczerpanym limitem nie dostaje listy (R40).
 *
 * ⚠️ To podpowiedź dla ekranu. Zamówienie tworzy `OrderPlacement::place()` i ono sprawdza wszystko od nowa pod
 * blokadami — wynik konfiguratora nie jest dowodem niczego.
 *
 * Uprawnienia z pozwoleń daje wyłącznie relacja POŁĄCZONA z kontem (`OrderPlacement::relationOf()`); gość i konto bez
 * relacji są osobą nieznaną — widzą listę pozwoleń, a po zalogowaniu posiadacza wybór znika (R146).
 */
final class StayConfigurator
{
    /**
     * @return StayConfiguration|null `null` — adres nie wskazuje stanowiska tego łowiska albo poprawnej daty
     */
    public static function configure(Fishery $fishery, StayPurchaseState $state, ?User $user = null, ?CarbonInterface $now = null): ?StayConfiguration
    {
        $position = self::position($fishery, $state->position);

        if ($position === null || $state->from === null) {
            return null;
        }

        $first = CarbonImmutable::parse($state->from, $fishery->timezoneName())->startOfDay();
        $maxPeople = $position->max_people === null ? null : (int) $position->max_people;
        $anglers = self::within($state->anglers, 1, $position->max_anglers === null ? $maxPeople : (int) $position->max_anglers);
        $companions = self::within($state->companions, 0, $maxPeople === null ? null : $maxPeople - $anglers);
        $person = $user === null ? null : OrderPlacement::relationOf($user, $fishery)?->organization_angler_id;

        // Własne zamówienie w toku nie zjada limitu pozwolenia w podglądzie — „Dalej" i tak je zamknie (074 R113).
        $own = $user === null ? null : (int) $user->getKey();

        $owned = PermitEntitlements::resolve($person, $position, $first, $state->nights, now: $now, excludingOrdersOfUserId: $own);
        $cards = self::lacksPermit($owned) ? PermitsForStay::for($position, $first, $state->nights, $user, $now) : [];
        $selected = self::selected($cards, $state->permit);
        $entitlement = $selected === null
            ? $owned
            : PermitEntitlements::resolve($person, $position, $first, $state->nights, now: $now, purchasing: [$selected->permit], excludingOrdersOfUserId: $own);

        // ⚠️ Prywatność (046): przy wyłączonej publicznej dostępności podgląd nie zna zajętości — zajęta doba nie może
        // wrócić jako odmowa. Zajęty termin odrzuca dopiero zapis zamówienia, neutralnym komunikatem (R230).
        $offer = new StayOffer(
            $position,
            includeOccupancy: $fishery->showsOccupancyInPortal(),
            holding: $entitlement->offerHolding(),
            heldPermitIds: $entitlement->heldPermitIds,
            unpaidPermitIds: $entitlement->unpaidPermitIds,
        );
        $services = self::selectable($offer->services($first, $state->nights), $state->services);

        return new StayConfiguration(
            fishery: $fishery,
            position: $position,
            first: $first,
            state: new StayPurchaseState((int) $position->getKey(), $first->toDateString(), $state->nights, $anglers, $companions, $services, $selected?->permit->getKey()),
            entitlement: $entitlement,
            cards: $cards,
            selected: $selected,
            verdict: $offer->offer($first, $state->nights, $anglers, $companions),
            quote: $offer->services($first, $state->nights, $services),
            dropped: self::dropped($state->permit, $selected, $owned),
        );
    }

    /**
     * Czy usługę da się dziś wybrać w konfiguratorze: jest na stanowisku, ma wymagane cechy i pozwolenie, a w dobach
     * pobytu został choć jeden egzemplarz. Usługi obowiązkowej się nie wybiera — dochodzi sama.
     */
    public static function canChoose(StayServiceLine $line): bool
    {
        return $line->offered && $line->isAvailable() && $line->remaining !== 0;
    }

    /** Najwięcej egzemplarzy usługi do wybrania: tyle, ile zostało, a bez limitu łowiska — granica pola formularza. */
    public static function maxUnits(StayServiceLine $line): int
    {
        return min(StayPurchaseState::MAX_UNITS, $line->remaining ?? StayPurchaseState::MAX_UNITS);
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

    private static function within(int $value, int $min, ?int $max): int
    {
        return max($min, $max === null ? $value : min($value, max($min, $max)));
    }

    /** Wymóg stanowiska niespełniony przez żadne posiadane pozwolenie — wtedy (i tylko wtedy) jest co dokupić. */
    private static function lacksPermit(PermitEntitlement $owned): bool
    {
        return in_array($owned->refusal, [SaleUnavailabilityReason::PermitHoldersOnly, SaleUnavailabilityReason::PermitNotCoveringStay], true);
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

    /**
     * Liczby egzemplarzy z adresu ograniczone do usług wybieralnych i do tego, co zostało.
     *
     * @param  array<int, int>  $requested
     * @return array<int, int>
     */
    private static function selectable(StayServicesQuote $quote, array $requested): array
    {
        $quantities = [];

        foreach ($quote->lines as $line) {
            $id = (int) $line->service->getKey();
            $units = min((int) ($requested[$id] ?? 0), self::maxUnits($line));

            if ($units > 0 && ! $line->isRequired && self::canChoose($line)) {
                $quantities[$id] = $units;
            }
        }

        return $quantities;
    }

    private static function dropped(?int $requested, ?PermitOfferCard $selected, PermitEntitlement $owned): ?string
    {
        if ($requested === null || ($selected !== null && (int) $selected->permit->getKey() === $requested)) {
            return null;
        }

        return $owned->usedPermit() !== null ? StayConfiguration::DROPPED_HOLDER : StayConfiguration::DROPPED_UNAVAILABLE;
    }
}
