<?php

namespace App\Services\Booking;

use App\Enums\BookingProblem;
use App\Enums\SaleUnavailabilityReason;
use App\Enums\SlotType;
use App\Models\Fishery;
use App\Models\LongTermPermit;
use App\Models\OrderItem;
use App\Models\Position;
use App\Models\Reservation;
use App\Models\ReservationSlot;
use App\Services\DayOffer;
use App\Services\DaySaleWindow;
use App\Services\FisheryAnglerResolver;
use App\Services\FisheryReadCache;
use App\Services\FishingDayCalendar;
use App\Services\Permits\DayPermitEntitlement;
use App\Services\Permits\PermitEntitlements;
use App\Services\PositionAvailability;
use App\Services\ReservationTermsSnapshot;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Zapis DNIA — dniówki i wejściówki (zadanie 084) — część JEDYNEJ ścieżki zapisu rezerwacji. Woła ją wyłącznie
 * `ReservationBooking` (`bookDay()`, `holdDay()`) wewnątrz swojej transakcji; poza nią ta klasa nie istnieje.
 * Wydzielona, bo `ReservationBooking` jest ponad progiem złożoności (`phpstan-complexity-baseline.neon`).
 *
 * Kroki w kolejności, która jest niezmiennikiem jak przy pobycie (`dostepnosc.md` §6):
 * 1. blokada wiersza stanowiska dniówki, świeży odczyt łowiska (sprzątnięcie blokad zamówień po terminie);
 * 2. dzień łowiska z `FishingDayCalendar` — bez godzin dnia odmowa;
 * 3. zajętość (dniówka) — WPROST, przed ofertą: zajętości nie przekracza nikt, a łańcuch powodów oferty zasłoniłby ją
 *    regułą sprzedaży; 4. pojemność stanowiska (dniówka, `BookingCapacity`);
 * 5. pozwolenie (`PermitEntitlements::forDay()` — najkorzystniejsze, bez limitów) z wyjątkiem operatora od wymogu;
 * 6. oferta dnia i cena z wyjątkami operatora (`DayBookingPricing`);
 * 7. zapis: rezerwacja typu dnia (`first_night_on` = dzień, `nights` = 1, godziny dnia w `starts_at`/`ends_at`),
 *    slot `SlotType::DayTicket` (dniówka; wejściówka nie zajmuje niczego) i zamrożone warunki (`buildDay()`).
 *
 * ⚠️ Odmowa to `BookingRefused` — wycofuje transakcję; wynik z odmową składa `ReservationBooking::attempt()`.
 */
final class DayBooking
{
    public function book(DayBookingRequest $request): Reservation
    {
        $prepared = $this->prepare($request);
        $fisheryId = (int) $prepared->fishery->getKey();

        $angler = FisheryAnglerResolver::resolve(
            $request->angler,
            $fisheryId,
            fn () => $this->refuse(BookingOutcome::problem(BookingProblem::EmailTaken)),
        );

        $reservation = Reservation::query()->create([
            'fishery_id' => $fisheryId,
            'position_id' => $prepared->position?->getKey(),
            'fishery_angler_id' => $angler->getKey(),
            'kind' => $prepared->kind,
            'permit_purchase_id' => $prepared->permit->permit?->getKey(),
            'starts_at' => $prepared->window->startsAt,
            'ends_at' => $prepared->window->endsAt,
            'first_night_on' => $prepared->window->date->toDateString(),
            'nights' => 1,
            'internal_note' => $request->internalNote,
            ...BookingStatus::initial($request->confirmBy, $request->source, $request->actor),
        ]);

        if ($prepared->position !== null) {
            ReservationSlot::query()->create([
                'reservation_id' => $reservation->getKey(),
                'position_id' => $prepared->position->getKey(),
                'slot_type' => SlotType::DayTicket,
                'starts_at' => $prepared->window->startsAt,
                'ends_at' => $prepared->window->endsAt,
            ]);
        }

        $reservation->terms()->create(ReservationTermsSnapshot::buildDay(
            $prepared->fishery,
            $prepared->position,
            $prepared->kind,
            $prepared->window,
            $request->anglers,
            $request->companions,
            $prepared->breakdown,
            $request->agreedTotalCents,
            $prepared->exceptions,
            $angler->effectiveContact(),
            $prepared->permit->permit,
        ));

        return $reservation->refresh();
    }

    /**
     * Blokada zasobów dnia dla pozycji zamówienia (zakup online, ADR-036): kroki 1–6 jak przy zapisie kanałem wędkarza,
     * potem `$item` buduje pozycję, a dniówka dostaje slot należący do pozycji, wygasający o `$until`. Wejściówka niczego
     * nie blokuje. Pozycję zamówienia dnia i jej migawkę definiuje zadanie 086.
     *
     * @param  callable(PreparedDayBooking): OrderItem  $item
     * @param  list<LongTermPermit>  $purchasedPermits  rodzaje pozwoleń kupowane w tym samym zamówieniu
     */
    public function hold(DayBookingRequest $request, callable $item, CarbonInterface $until, array $purchasedPermits = []): OrderItem
    {
        if ($request->source->allowsExceptions()) {
            throw new InvalidArgumentException('Resources are held for the angler channel only.');
        }

        $prepared = $this->prepare($request, $purchasedPermits);
        $held = $item($prepared);

        if ($prepared->position !== null) {
            StayHold::placeDay($held, $prepared->position, $prepared->window, $until);
        }

        return $held;
    }

    /**
     * Kroki 1–6 — decyzje bez zapisu.
     *
     * @param  list<LongTermPermit>  $purchasedPermits
     */
    public function prepare(DayBookingRequest $request, array $purchasedPermits = []): PreparedDayBooking
    {
        // 1. Blokada wiersza stanowiska i świeże łowisko.
        $fishery = $this->freshFishery($request->fishery);
        $position = $request->position === null ? null : $this->lockedPosition($request->position, $fishery);

        // 2. Dzień łowiska — liczy go wyłącznie `FishingDayCalendar` (`dostepnosc.md` §1).
        $window = (new FishingDayCalendar($fishery))->daySaleWindowOn($request->date)
            ?? $this->refuse(BookingOutcome::refused(SaleUnavailabilityReason::DaySaleHoursNotConfigured));

        // 3. Zajętość i 4. pojemność — tylko dniówka; nieomijalne w każdym kanale.
        if ($position !== null) {
            $this->assertFree($position, $window);
            $this->unlessNull(BookingCapacity::refusal($position, $request->anglers, $request->companions));
        }

        // 5. Pozwolenie — najkorzystniejsze ważne w tym dniu; odmowa z wymogu stanowiska albo wyjątek operatora.
        $exceptions = new BookingExceptions;
        [$permit, $permitExceptions] = $this->permit($request, $fishery, $position, $exceptions, $purchasedPermits);

        // 6. Oferta dnia: sprzedawalność, potem cena — z wyjątkami operatora i ceną uzgodnioną.
        // Kanał operatora i admina nie podlega wyprzedzeniu sprzedaży dnia (decyzja autora, 09.12.2026).
        $offer = new DayOffer($fishery, $position, holding: $permit->offerHolding(), holderEffect: $permit->holderEffect(),
            withHorizon: ! $request->source->allowsExceptions());
        $pricing = (new DayBookingPricing($exceptions))->resolve($request, $offer, $offer->offer($request->kind, $request->date, $request->anglers, $request->companions));

        if ($pricing instanceof BookingOutcome) {
            $this->refuse($pricing);
        }

        return new PreparedDayBooking($request->kind, $fishery, $position, $window, $permit, $pricing->breakdown, [...$permitExceptions, ...$pricing->exceptions]);
    }

    /**
     * @param  list<LongTermPermit>  $purchasedPermits
     * @return array{0: DayPermitEntitlement, 1: list<array<string, mixed>>}
     */
    private function permit(DayBookingRequest $request, Fishery $fishery, ?Position $position, BookingExceptions $exceptions, array $purchasedPermits): array
    {
        $fisheryId = (int) $fishery->getKey();
        $person = FisheryAnglerResolver::known($request->angler, $fisheryId)?->organization_angler_id;
        $entitlement = PermitEntitlements::forDay($person, $fisheryId, $request->date, $position, $purchasedPermits);

        if ($entitlement->refusal === null) {
            return [$entitlement, []];
        }

        // Wymóg przekroczony wyjątkiem operatora → rezerwacja bez pozwolenia, cena bez ulgi (jak przy pobycie, 064 R2).
        $waived = $request->source->allowsExceptions()
            ? $exceptions->forPermit($entitlement->refusal, $request->exceptionReason, $request->actor)
            : null;

        if ($waived === null) {
            $this->refuse($request->source->allowsExceptions()
                ? BookingOutcome::problem(BookingProblem::ExceptionReasonRequired, $entitlement->refusal)
                : BookingOutcome::refused($entitlement->refusal));
        }

        return [new DayPermitEntitlement, $waived];
    }

    private function freshFishery(Fishery $fishery): Fishery
    {
        $fresh = Fishery::query()->whereKey($fishery->getKey())->firstOrFail();
        FisheryReadCache::instance()->forget($fresh);

        return $fresh;
    }

    /**
     * Blokada wiersza stanowiska — ten sam porządek co w zapisie pobytu; odczyty sprzed blokady nie trafiają do pytania
     * o dostępność (ADR-029, reguła 5). Blokady zamówień po terminie znikają tu, zanim zapis zapyta o zajętość (074).
     */
    private function lockedPosition(Position $requested, Fishery $fishery): Position
    {
        $position = Position::query()->whereKey($requested->getKey())->lockForUpdate()->first();

        if ($position === null || (int) $position->fishery_id !== (int) $fishery->getKey()) {
            throw new InvalidArgumentException('The position does not belong to the fishery.');
        }

        $position->setRelation('fishery', $fishery);
        StayHold::purgeExpired([(int) $position->getKey()]);

        return $position;
    }

    /** Krok 3: zajętość dnia — nowa instancja dostępności, czyta stan po blokadzie wiersza (`dostepnosc.md` §6). */
    private function assertFree(Position $position, DaySaleWindow $window): void
    {
        $availability = new PositionAvailability($position);
        $reason = $availability->occupancyReason($window);

        if ($reason !== null) {
            $this->refuse(BookingOutcome::refused($reason, $window->date, $availability->heldUntil($window)?->setTimezone($window->date->timezone)));
        }
    }

    private function unlessNull(?BookingOutcome $refusal): void
    {
        if ($refusal !== null) {
            $this->refuse($refusal);
        }
    }

    private function refuse(BookingOutcome $outcome): never
    {
        throw new BookingRefused($outcome);
    }
}
