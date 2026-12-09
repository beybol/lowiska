<?php

namespace App\Services\Permits;

use App\Models\LongTermPermit;
use App\Services\AmountFormatter;

/**
 * Jedna karta oferty pozwoleń w portalu (zadanie 077, makieta 073 §3) — rodzaj pozwolenia ze stanem dla
 * oglądającego: do kupienia, „Masz to pozwolenie" albo „Wyprzedane". Układa je `PermitOffer`; widok niczego nie liczy.
 */
final readonly class PermitOfferCard
{
    public const AVAILABLE = 'available';

    /** Zalogowany wędkarz ma już żywe pozwolenie tego rodzaju — jedno na osobę (062). */
    public const OWNED = 'owned';

    /**
     * Wędkarz ma żywe pozwolenie tego rodzaju, ale żadne nie jest opłacone (zadanie 087, R85) — drugiego kupić nie może
     * („jedno na osobę"), a uprawnienia da dopiero opłacenie w łowisku. Bez opłacania istniejącego w zamówieniu online.
     */
    public const OWNED_UNPAID = 'owned_unpaid';

    /** Limit sprzedaży wyczerpany — razem z miejscami trzymanymi przez zakupy w toku (R134). */
    public const SOLD_OUT = 'sold_out';

    /**
     * @param  list<string>  $fisheries  nazwy łowisk zakresu (jednojęzyczne, D8)
     */
    public function __construct(
        public LongTermPermit $permit,
        public string $state,
        public bool $lastUnits,
        public int $priceCents,
        public ?string $currency,
        public array $fisheries,
    ) {}

    public function canBuy(): bool
    {
        return $this->state === self::AVAILABLE;
    }

    /** „Masz to pozwolenie" — opłacone albo nie (087). */
    public function isOwned(): bool
    {
        return in_array($this->state, [self::OWNED, self::OWNED_UNPAID], true);
    }

    public function priceLabel(): string
    {
        return AmountFormatter::forVisitor($this->priceCents, $this->currency);
    }

    public function seasonLabel(): string
    {
        return $this->permit->valid_from->format('d.m.Y').' – '.$this->permit->valid_to->format('d.m.Y');
    }
}
