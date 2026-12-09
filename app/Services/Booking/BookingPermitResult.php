<?php

namespace App\Services\Booking;

use App\Enums\PermitHolding;
use App\Models\PermitPurchase;
use App\Models\Reservation;
use App\Services\Permits\PermitEntitlement;

/**
 * Pozytywny wynik kroku pozwolenia (`BookingPermit`): pozwolenie zapisywane w rezerwacji (`null` = bez pozwolenia)
 * i wyjątki operatora dopisane przez ten krok.
 */
final readonly class BookingPermitResult
{
    /**
     * @param  list<array<string, mixed>>  $exceptions
     * @param  bool|null  $holder  status posiadacza zamrożony z ceną (`kept()`); `null` — wynika z `$permit`
     */
    public function __construct(
        public PermitEntitlement $entitlement,
        public ?PermitPurchase $permit,
        public array $exceptions,
        private ?bool $holder = null,
    ) {}

    /**
     * Zmiana warunków, która zostawia cenę zamrożoną (`BookingChange::keepsPrice()`): pozwolenie idzie razem
     * z ceną, którą wyznaczyło — bez ponownego doboru i bez sprawdzania wymogu stanowiska. Wyjątki od wymogu
     * przechodzą bez zmian (zadanie 064). Zakup usunięty od tamtej pory zostaje wyłącznie w zamrożonych warunkach.
     *
     * @param  list<array<string, mixed>>  $exceptions
     */
    public static function kept(PermitEntitlement $entitlement, Reservation $reservation, array $exceptions): self
    {
        $frozen = $reservation->terms?->permit;
        $permit = isset($frozen['purchase_id']) ? PermitPurchase::query()->find($frozen['purchase_id']) : null;

        return new self($entitlement, $permit, $exceptions, $frozen !== null);
    }

    /**
     * Kto pyta warstwę oferty — cena posiadacza wyłącznie z pozwoleniem zapisanym w rezerwacji albo z pozwoleniem
     * kupowanym w tym samym zamówieniu (`PermitEntitlement::$future`, zadanie 076), które rezerwacja wskaże przy realizacji.
     */
    public function holding(): PermitHolding
    {
        return PermitHolding::of($this->holder ?? ($this->permit !== null || $this->entitlement->future !== null));
    }

    /**
     * Rodzaje pozwoleń ważnych w całym pobycie — dla wymogu pozwolenia usług (059).
     *
     * @return array<int, int>
     */
    public function heldPermitIds(): array
    {
        return $this->entitlement->heldPermitIds;
    }

    /**
     * Rodzaje aktywnych, nieopłaconych pozwoleń — tylko powód odmowy usługi „nieopłacone" (zadanie 087, R82).
     *
     * @return array<int, int>
     */
    public function unpaidPermitIds(): array
    {
        return $this->entitlement->unpaidPermitIds;
    }
}
