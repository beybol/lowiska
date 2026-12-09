<?php

namespace App\Services\Permits;

use App\Enums\PaymentStatus;
use App\Enums\ReservationSource;
use App\Models\Fishery;
use App\Models\FisheryAngler;
use App\Models\LongTermPermit;
use App\Models\User;
use App\Services\AnglerDetails;

/**
 * Wpis pozwolenia sprzedanego poza systemem (zadanie 062) — wejście `PermitSale::sell()`.
 *
 * `number` puste = numer automatyczny „RRRR/kolejny" w organizacji; wpisany = numer z papierowego pozwolenia (R4).
 * `agreedPriceCents` wymaga powodu, jak cena uzgodniona rezerwacji.
 * `holderCardNumber` — numer karty wędkarskiej podany przez operatora (zadanie 072, R29): trafia do kopii przy pozwoleniu,
 * nie do konta wędkarza; brak nie blokuje wpisu.
 * `paymentStatus` — płatność przy wpisie (zadanie 087), domyślnie „nieopłacone” (R78); „do zwrotu” nie ma sensu przy wpisie.
 */
final readonly class PermitSaleRequest
{
    public function __construct(
        public Fishery $fishery,
        public LongTermPermit $permit,
        public AnglerDetails|FisheryAngler $angler,
        public ReservationSource $source,
        public ?User $actor = null,
        public ?string $childName = null,
        public ?int $agreedPriceCents = null,
        public ?string $agreedPriceReason = null,
        public ?string $number = null,
        public ?string $holderCardNumber = null,
        public PaymentStatus $paymentStatus = PaymentStatus::Unpaid,
    ) {
        if ($paymentStatus === PaymentStatus::Refund) {
            throw new \InvalidArgumentException('A new permit can not be marked for a refund.');
        }
    }
}
