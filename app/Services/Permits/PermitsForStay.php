<?php

namespace App\Services\Permits;

use App\Models\Fishery;
use App\Models\Position;
use App\Models\User;
use App\Services\PositionPermitRequirement;
use Carbon\CarbonInterface;

/**
 * Dobór pozwoleń DO KUPIENIA dla stanowiska z wymogiem pozwolenia (zadanie 077; makieta 073 §2, R38) — lista, z której
 * wędkarz bez pozwolenia wybiera pozwolenie dodawane do zamówienia razem z rezerwacją. Ekran doboru buduje konfigurator
 * rezerwacji (zadanie 076).
 *
 * Na liście wyłącznie rodzaje, które:
 * - spełniają wymóg stanowiska (`PositionPermitRequirement::requiredIds()`),
 * - są w ofercie łowiska stanowiska i wędkarz może je kupić (`PermitOffer`: aktywne, z ceną, sezon trwa albo przed
 *   nami, limit sprzedaży niewyczerpany, wędkarz jeszcze takiego nie ma),
 * - nie są „dla dziecka" (takie pozwolenie nie uprawnia do rezerwacji),
 * - mają sezon obejmujący CAŁY pobyt — ta sama reguła doby co przy posiadaczu (`PermitEntitlements::stay()`).
 *
 * Kolejność: po cenie rosnąco, potem po nazwie. Bez domyślnego wyboru; jedyne pasujące pozwolenie jest zaznaczone
 * (`preselected()`).
 *
 * ⚠️ Podpowiedź dla ekranu — reguły sprzedaży sprawdza ponownie `PermitSale::reserve()` przy tworzeniu zamówienia.
 */
final class PermitsForStay
{
    /**
     * @return list<PermitOfferCard>
     */
    public static function for(Position $position, CarbonInterface|string $first, int $nights, ?User $user = null, ?CarbonInterface $now = null): array
    {
        $fishery = $position->fishery;
        $required = PositionPermitRequirement::requiredIds($position);

        if (! $fishery instanceof Fishery || $required === [] || $nights < 1) {
            return [];
        }

        [$from, $to] = PermitEntitlements::stay($first, $nights);

        $cards = array_values(array_filter(
            PermitOffer::for($fishery, $user, $now),
            fn (PermitOfferCard $card): bool => $card->canBuy()
                && ! $card->permit->is_for_child
                && in_array((int) $card->permit->getKey(), $required, true)
                && $card->permit->valid_from->toDateString() <= $from
                && $card->permit->valid_to->toDateString() >= $to,
        ));

        usort($cards, fn (PermitOfferCard $a, PermitOfferCard $b): int => [$a->priceCents, $a->permit->name] <=> [$b->priceCents, $b->permit->name]);

        return $cards;
    }

    /**
     * Pozwolenie zaznaczone z góry — wyłącznie, gdy pasuje dokładnie jedno (R38).
     *
     * @param  list<PermitOfferCard>  $cards
     */
    public static function preselected(array $cards): ?PermitOfferCard
    {
        return count($cards) === 1 ? $cards[0] : null;
    }
}
