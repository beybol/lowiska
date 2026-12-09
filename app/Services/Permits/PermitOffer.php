<?php

namespace App\Services\Permits;

use App\Models\Fishery;
use App\Models\LongTermPermit;
use App\Models\PermitPurchase;
use App\Models\User;
use App\Services\Orders\OnlineSale;
use App\Services\Orders\OrderPlacement;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * Oferta pozwoleń łowiska w portalu (zadanie 077, R136; makieta 073 §3) — JEDYNE miejsce odpowiadające, które rodzaje
 * pozwoleń wędkarz widzi i które może kupić online. Czytają je zakładka „Pozwolenia" strony łowiska, strona zakupu
 * pozwolenia i dobór pozwolenia do stanowiska (`PermitsForStay`).
 *
 * W ofercie: rodzaj aktywny, organizacji łowiska, obejmujący łowisko, Z CENĄ (rodzaj bez ceny sprzedaje wyłącznie
 * operator — 074 R195), z sezonem trwającym albo przyszłym (przedsprzedaż — 073 R47). Oferta istnieje tylko tam,
 * gdzie działa zakup online (`OnlineSale::availableIn()`).
 *
 * ⚠️ To podpowiedź dla ekranu. Gwarancję dają reguły sprzedaży sprawdzane pod blokadą wiersza rodzaju przy tworzeniu
 * zamówienia (`PermitSale::reserve()`) — stan karty może się zestarzeć między wyświetleniem a kliknięciem.
 */
final class PermitOffer
{
    /**
     * Karty oferty dla oglądającego: gość widzi wszystko jako „do kupienia" albo „wyprzedane"; zalogowany — także
     * „Masz to pozwolenie".
     *
     * @return list<PermitOfferCard>
     */
    public static function for(Fishery $fishery, ?User $user = null, ?CarbonInterface $now = null): array
    {
        $types = self::types($fishery, $now);

        if ($types->isEmpty()) {
            return [];
        }

        $remaining = PermitSalesCount::remainingOf($types, $now);
        $owned = self::ownedBy($user, $fishery, $types);
        $currency = $fishery->currency?->name;
        $cards = [];

        foreach ($types as $type) {
            $left = $remaining[(int) $type->getKey()] ?? null;

            $cards[] = new PermitOfferCard(
                permit: $type,
                state: match (true) {
                    isset($owned[(int) $type->getKey()]) => $owned[(int) $type->getKey()] ? PermitOfferCard::OWNED : PermitOfferCard::OWNED_UNPAID,
                    $left === 0 => PermitOfferCard::SOLD_OUT,
                    default => PermitOfferCard::AVAILABLE,
                },
                lastUnits: PermitSalesCount::isLastUnits($left),
                priceCents: (int) $type->priceInCents(),
                currency: $currency,
                fisheries: array_values($type->fisheries
                    ->filter(fn (Fishery $covered): bool => (int) $covered->organization_id === (int) $type->organization_id)
                    ->map(fn (Fishery $covered): string => (string) $covered->name)
                    ->all()),
            );
        }

        return $cards;
    }

    /** Karta jednego rodzaju z oferty łowiska — id z adresu to dana od klienta; spoza oferty: `null`. */
    public static function card(Fishery $fishery, int $permitId, ?User $user = null, ?CarbonInterface $now = null): ?PermitOfferCard
    {
        foreach (self::for($fishery, $user, $now) as $card) {
            if ((int) $card->permit->getKey() === $permitId) {
                return $card;
            }
        }

        return null;
    }

    /**
     * Własne żywe pozwolenie kupującego, które uzasadnia pozwolenie dla dziecka tego rodzaju (ta sama reguła co
     * sprzedaż — `PermitGuardians::justifying()`); `null` — opiekun musi dokupić własne w tym samym zamówieniu (R42).
     */
    public static function guardianPermit(?User $user, Fishery $fishery, LongTermPermit $childType): ?PermitPurchase
    {
        $person = $user === null ? null : OrderPlacement::relationOf($user, $fishery)?->organization_angler_id;

        return $person === null ? null : PermitGuardians::justifying(
            (int) $person,
            (int) $fishery->getKey(),
            $childType->valid_from,
            $childType->valid_to,
        )->first();
    }

    /**
     * Rodzaje, które opiekun może dokupić razem z pozwoleniem dla dziecka: własne, do kupienia, z sezonem nakładającym
     * się na sezon pozwolenia dziecka.
     *
     * @param  list<PermitOfferCard>  $cards
     * @return list<PermitOfferCard>
     */
    public static function guardianChoices(array $cards, LongTermPermit $childType): array
    {
        return array_values(array_filter($cards, fn (PermitOfferCard $card): bool => $card->canBuy()
            && ! $card->permit->is_for_child
            && $card->permit->valid_from->toDateString() <= $childType->valid_to->toDateString()
            && $card->permit->valid_to->toDateString() >= $childType->valid_from->toDateString()));
    }

    /**
     * @return Collection<int, LongTermPermit>
     */
    private static function types(Fishery $fishery, ?CarbonInterface $now): Collection
    {
        if (! OnlineSale::availableIn($fishery)) {
            return new Collection;
        }

        $today = CarbonImmutable::instance($now ?? now())->setTimezone($fishery->timezoneName())->toDateString();

        return LongTermPermit::query()
            ->isActive()
            ->forFishery((int) $fishery->getKey())
            ->where('organization_id', $fishery->organization_id)
            ->whereNotNull('price')
            ->whereNotNull('valid_from')
            ->whereDate('valid_to', '>=', $today)
            ->with(['fisheries' => fn ($fisheries) => $fisheries->orderBy('fisheries.name')])
            ->orderBy('is_for_child')
            ->orderBy('valid_from')
            ->orderBy('price')
            ->orderBy('name')
            ->get();
    }

    /**
     * Rodzaje, których WŁASNE żywe pozwolenie wędkarz już ma na nakładający się sezon (jedno na osobę, 062). Osobę
     * daje wyłącznie relacja połączona z kontem (`OrderPlacement::relationOf()`), nigdy sam adres e-mail. Pozwoleń dla
     * dzieci ta reguła nie dotyczy — opiekun kupuje je kilkorgu dzieciom.
     *
     * Wartość: czy któreś z tych pozwoleń jest WPŁACONE (087, R85) — `false` to karta „Masz to pozwolenie — nieopłacone".
     *
     * @param  Collection<int, LongTermPermit>  $types
     * @return array<int, bool>
     */
    private static function ownedBy(?User $user, Fishery $fishery, Collection $types): array
    {
        $person = $user === null ? null : OrderPlacement::relationOf($user, $fishery)?->organization_angler_id;

        if ($person === null) {
            return [];
        }

        $held = PermitPurchase::query()
            ->live()
            ->ofPerson((int) $person)
            ->whereNull('child_name_normalized')
            ->whereIn('long_term_permit_id', $types->modelKeys())
            ->get(['long_term_permit_id', 'valid_from', 'valid_to', 'payment_status']);
        $owned = [];

        foreach ($types as $type) {
            $overlapping = $held->filter(fn (PermitPurchase $purchase): bool => (int) $purchase->long_term_permit_id === (int) $type->getKey()
                && $purchase->valid_from->toDateString() <= $type->valid_to->toDateString()
                && $purchase->valid_to->toDateString() >= $type->valid_from->toDateString());

            if ($overlapping->isNotEmpty() && ! $type->is_for_child) {
                $owned[(int) $type->getKey()] = $overlapping->contains(fn (PermitPurchase $purchase): bool => $purchase->isSettled());
            }
        }

        return $owned;
    }
}
