<?php

namespace App\Services\Orders;

use App\Enums\SaleUnavailabilityReason;
use App\Models\Fishery;
use App\Models\PermitPurchase;
use App\Models\Position;
use App\Models\ReservationTerms;
use App\Services\AnglerReservationView;
use App\Services\Permits\PermitEntitlement;
use App\Services\Permits\PermitOfferCard;
use App\Services\ReservationTermsSnapshot;
use App\Services\StayOfferVerdict;
use App\Services\StayServicesQuote;
use Carbon\CarbonImmutable;

/**
 * Wynik `StayConfigurator::configure()` — wszystko, co pokazuje konfigurator rezerwacji w portalu (zadanie 076,
 * makieta 073 §2), i żądanie zamówienia, które z niego powstaje. Tylko dane i ich prezentacja: reguły i kwoty
 * pochodzą z warstwy oferty (`StayOffer`), `PermitEntitlements` i `PermitsForStay`.
 *
 * - `state` — stan ZNORMALIZOWANY: obsada przycięta do pojemności stanowiska, usługi wyłącznie wybieralne,
 *   pozwolenie wyłącznie to, które wejdzie do zamówienia. Z niego powstają adresy i pola formularza „Dalej";
 * - `entitlement` — co pozwolenia dają w tym pobycie, z pozwoleniem wybranym do kupienia liczonym jak posiadane (R145);
 * - `cards` / `selected` — pozwolenia do kupienia spełniające wymóg stanowiska (puste dla posiadacza i dla stanowiska
 *   bez wymogu) i wybrane z nich;
 * - `dropped` — dlaczego pozwolenie z adresu nie weszło do zamówienia (R146) albo `null`.
 */
final readonly class StayConfiguration
{
    /** Wędkarz okazał się posiadaczem — pozwolenie z adresu znika z zamówienia (R146). */
    public const DROPPED_HOLDER = 'holder';

    /** Pozwolenia z adresu nie da się już kupić do tego pobytu (wyprzedane, poza ofertą, sezon nie obejmuje pobytu). */
    public const DROPPED_UNAVAILABLE = 'unavailable';

    /**
     * @param  list<PermitOfferCard>  $cards
     */
    public function __construct(
        public Fishery $fishery,
        public Position $position,
        public CarbonImmutable $first,
        public StayPurchaseState $state,
        public PermitEntitlement $entitlement,
        public array $cards,
        public ?PermitOfferCard $selected,
        public StayOfferVerdict $verdict,
        public StayServicesQuote $quote,
        public ?string $dropped = null,
    ) {}

    /** Pozwolenie posiadacza, którego użyje rezerwacja — dobrane przez system regułą 058 (073 R39). */
    public function usedPermit(): ?PermitPurchase
    {
        return $this->entitlement->permit;
    }

    /**
     * Stanowisko wymaga pozwolenia, wędkarz go nie ma, a jest z czego wybrać — „Dalej" czeka na wybór (R38).
     *
     * ⚠️ Tylko odmowa, którą wybór USUNIE: nic nie jest wybrane albo wymóg stanowiska nadal niespełniony. Odmowa
     * z limitu WYBRANEGO pozwolenia (pobyt dłuższy niż limit dób rodzaju) nie jest „wybierz pozwolenie" — to odmowa
     * z nazwą rodzaju (`refusal()`); inaczej ekran prosiłby o wybór, który już został dokonany.
     */
    public function needsPermitChoice(): bool
    {
        return $this->cards !== []
            && $this->entitlement->refusal !== null
            && ($this->selected === null || in_array($this->entitlement->refusal, [
                SaleUnavailabilityReason::PermitHoldersOnly,
                SaleUnavailabilityReason::PermitNotCoveringStay,
            ], true));
    }

    /**
     * Odmowa, której wędkarz nie usunie wyborem w konfiguratorze — komunikat z tego samego słownika co panel (G11).
     * Termin zajęty przez rezerwację i przez zakup innego wędkarza brzmi tak samo (074 R54).
     */
    public function refusal(): ?string
    {
        if ($this->needsPermitChoice()) {
            return null;
        }

        $reason = $this->entitlement->refusal ?? ($this->verdict->available ? null : $this->verdict->reason);

        return match (true) {
            $reason === null => null,
            $reason->isOccupancy() => self::occupiedNotice($this->fishery),
            $reason === SaleUnavailabilityReason::PermitLimitReached => $this->limitRefusal(),
            default => $reason->label(),
        };
    }

    /**
     * Odmowa zajętego terminu słowami dla wędkarza — jedno brzmienie dla podglądu i dla zapisu zamówienia; rezerwacja
     * i zakup innej osoby brzmią tak samo (074 R54, 076 R230).
     *
     * ⚠️ Łowisko, które nie pokazuje zajętości w portalu, nie mówi „właśnie zajęty": wędkarz nie widział tego terminu
     * jako wolnego, więc komunikat o wyścigu byłby nieprawdą (zakup online działa także bez pokazywanej zajętości —
     * `OnlineSale::availableIn()`).
     */
    public static function occupiedNotice(Fishery $fishery): string
    {
        return $fishery->showsOccupancyInPortal()
            ? __('This term has just been taken. Go back to the calendar and pick another one.')
            : __('This term is not available. Go back to the calendar and pick another one.');
    }

    /**
     * Wyjazd dalszy niż najdłuższy pobyt konfiguratora został przesunięty — jedno brzmienie dla pola dat komponentu
     * i dla adresu z dniem wyjazdu (formularz bez skryptu).
     *
     * ⚠️ `MAX_NIGHTS` to granica STRONY, nie reguła sprzedaży: brzmienie nie może obiecywać, że tyle dób da się kupić.
     * O najdłuższym pobycie łowiska mówi odmowa `StayOffer`, która potrafi stać tuż obok tego komunikatu.
     */
    public static function longestStayNotice(): string
    {
        return trans_choice(
            'You can pick :count night at most on this page — we moved the departure day.|You can pick :count nights at most on this page — we moved the departure day.',
            StayPurchaseState::MAX_NIGHTS,
            ['count' => StayPurchaseState::MAX_NIGHTS],
        );
    }

    public function canOrder(): bool
    {
        return $this->entitlement->refusal === null && $this->verdict->available && $this->verdict->breakdown !== null;
    }

    public function stayTotalCents(): int
    {
        return (int) $this->verdict->breakdown?->totalInCents();
    }

    public function totalCents(): int
    {
        return $this->stayTotalCents() + $this->quote->totalInCents() + (int) $this->selected?->priceCents;
    }

    /**
     * Rozbicie na doby i usługi — ta sama funkcja i ten sam kształt co „Moje rezerwacje" i podsumowanie zamówienia.
     *
     * @return array{nights: list<array{label: string, total_cents: int, lines: list<array{label: string, amount_cents: int}>}>, services: list<array{label: string, amount_cents: int}>, total_cents: int, agreed: bool}|null
     */
    public function price(): ?array
    {
        $breakdown = $this->verdict->breakdown;

        if (! $this->canOrder() || $breakdown === null) {
            return null;
        }

        return AnglerReservationView::priceLines((new ReservationTerms)->forceFill([
            'price_breakdown' => ReservationTermsSnapshot::breakdown($breakdown),
            'services' => ReservationTermsSnapshot::services($this->quote),
            'total_cents' => $this->stayTotalCents() + $this->quote->totalInCents(),
        ]));
    }

    /** Dzień, w którym kończy się ostatnia doba pobytu (data lokalna łowiska). */
    public function lastDay(): CarbonImmutable
    {
        return $this->first->addDays($this->state->nights);
    }

    public function stayRequest(): OrderStayRequest
    {
        return new OrderStayRequest(
            $this->position,
            $this->first->toDateString(),
            $this->state->nights,
            $this->state->anglers,
            $this->state->companions,
            $this->state->services,
        );
    }

    /**
     * @return list<OrderPermitRequest>
     */
    public function permitRequests(): array
    {
        return $this->selected === null ? [] : [new OrderPermitRequest($this->selected->permit)];
    }

    /** Posiadacz z wyczerpanym limitem (073 R40): nazwa pozwolenia i odmowa, bez propozycji kupna innego. */
    private function limitRefusal(): string
    {
        $name = $this->entitlement->exhausted->permit_name ?? $this->selected?->permit->name;

        return $name === null
            ? SaleUnavailabilityReason::PermitLimitReached->label()
            : __('The reservation limit of the permit ":name" does not allow this stay. You can not book this position until the limit allows it.', ['name' => $name]);
    }
}
