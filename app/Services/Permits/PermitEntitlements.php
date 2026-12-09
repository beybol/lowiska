<?php

namespace App\Services\Permits;

use App\Enums\PaymentStatus;
use App\Enums\PermitPurchaseStatus;
use App\Enums\SaleUnavailabilityReason;
use App\Models\LongTermPermit;
use App\Models\PermitPurchase;
use App\Models\Position;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * JEDYNE miejsce ustalające, co pozwolenia długookresowe wędkarza dają w pobycie (zadanie 064, R6): status posiadacza,
 * wymóg pozwolenia stanowiska (058), dobór pozwolenia z limitami rodzaju i rodzaje dla wymogu usług (059).
 *
 * Wejściem jest OSOBA wędkarza w organizacji (`organization_angler_id`, ADR-034) — liczą się pozwolenia kupione
 * w każdym łowisku organizacji, których zamrożony zakres obejmuje łowisko stanowiska. Reguły:
 *
 * - **tylko pozwolenia `Active` i WPŁACONE** (R4; opłacone albo płatne na miejscu — zadanie 087, R77, R80) i nie „dla
 *   dziecka" — posiadaczem pozwolenia dziecka jest dziecko, nie opiekun, na którego zapisuje się rezerwacja. Aktywne
 *   nieopłacone niczego nie daje, ale wynik je wskazuje (`unpaid`, `unpaidPermitIds`), żeby odmowę „pozwolenie
 *   nieopłacone" odróżnić od braku pozwolenia (R82);
 * - **sezon a pobyt (R1):** doba należy do sezonu, gdy dzień jej rozpoczęcia leży w `valid_from`–`valid_to`.
 *   Stanowisko z wymogiem przyjmuje wyłącznie pozwolenie wymaganego rodzaju ważne w CAŁYM pobycie; stanowisku bez
 *   wymogu wystarczy jedna doba w sezonie, a cena posiadacza obejmuje cały pobyt;
 * - **dobór:** pierwsze z wolnym limitem, przy równych — z wcześniejszym końcem ważności (potem starsze);
 * - **limity rodzaju** (058) liczą się po rezerwacjach zapisanych na pozwoleniu, łącznie dla wszystkich łowisk
 *   zakresu: aktywne naraz — oczekujące i potwierdzone, których pobyt się nie skończył; doby w miesiącu — każda
 *   doba oczekującej albo potwierdzonej rezerwacji w miesiącu dnia, w którym się zaczyna. Zmieniana rezerwacja
 *   (`$excludingReservationId`) nie liczy się sama ze sobą;
 * - **pozwolenie kupowane w tym samym zamówieniu** (zadanie 076, R145) liczy się jak posiadane — wymóg stanowiska,
 *   limity rodzaju, cena posiadacza i wymóg usług — ale dopiero, gdy żadne posiadane pozwolenie nie zostało dobrane;
 *   wynik niesie wtedy RODZAJ (`PermitEntitlement::$future`), a zakup wskazuje realizacja zamówienia.
 *
 * ⚠️ Klasa tylko czyta. Ścieżka zapisu blokuje wiersze kandydatów (`candidateIds()`) PRZED `resolve()`, żeby dwie
 * równoległe rezerwacje nie przekroczyły limitu (`dostepnosc.md` §6). Warstwa oferty dostaje wyłącznie wynik —
 * `PermitHolding` i rodzaje (`cennik.md` §5).
 */
final class PermitEntitlements
{
    /**
     * Pozwolenia osoby, które mogą mieć znaczenie dla pobytu — do zablokowania przez ścieżkę zapisu.
     *
     * @return list<int>
     */
    public static function candidateIds(?int $personId, int $fisheryId, CarbonInterface|string $first, int $nights): array
    {
        return array_values(self::candidates($personId, $fisheryId, $first, $nights)
            ->map(fn (PermitPurchase $purchase): int => (int) $purchase->getKey())
            ->all());
    }

    /**
     * @param  list<LongTermPermit>  $purchasing  „pozwolenia przyszłe" (zadanie 076, R145): RODZAJE kupowane w tym samym
     *                                            zamówieniu co pobyt. Podaje je wyłącznie ścieżka zakupu online
     *                                            (`ReservationBooking::hold()`) i podgląd konfiguratora
     * @param  int|null  $excludingOrdersOfUserId  konto, którego zamówień w toku limity nie liczą — podaje je WYŁĄCZNIE
     *                                             podgląd konfiguratora (nowe zamówienie zamknie poprzednie tego konta);
     *                                             ścieżka zapisu liczy wszystkie trzymane pobyty (`PermitLimits`)
     */
    public static function resolve(
        ?int $personId,
        Position $position,
        CarbonInterface|string $first,
        int $nights,
        ?int $excludingReservationId = null,
        ?CarbonInterface $now = null,
        array $purchasing = [],
        ?int $excludingOrdersOfUserId = null,
    ): PermitEntitlement {
        [$from, $to] = self::stay($first, $nights);
        $candidates = self::candidates($personId, (int) $position->fishery_id, $from, $nights);
        $whole = $candidates->filter(fn (PermitPurchase $purchase): bool => $purchase->valid_from->toDateString() <= $from
            && $purchase->valid_to->toDateString() >= $to);
        $bought = self::purchased($purchasing, $from, $to);
        $boughtWhole = array_values(array_filter($bought, fn (LongTermPermit $kind): bool => self::coversWhole($kind, $from, $to)));
        $held = array_values(array_unique([
            ...$whole->map(fn (PermitPurchase $purchase): int => (int) $purchase->long_term_permit_id)->all(),
            ...array_map(fn (LongTermPermit $kind): int => (int) $kind->getKey(), $boughtWhole),
        ]));
        $required = $position->requiredPermits()->pluck('long_term_permits.id')->map(fn ($id): int => (int) $id)->all();
        $limits = new PermitLimits(PermitLimits::nightsPerMonth($from, $nights), $excludingReservationId, CarbonImmutable::instance($now ?? now()), $excludingOrdersOfUserId);
        // Aktywne, ale niewpłacone (087, R82): nie uprawniają — tylko odróżniają „nieopłacone" od braku pozwolenia.
        $unpaid = self::candidates($personId, (int) $position->fishery_id, $from, $nights, settled: false);
        $unpaidWhole = $unpaid->filter(fn (PermitPurchase $purchase): bool => $purchase->valid_from->toDateString() <= $from
            && $purchase->valid_to->toDateString() >= $to);
        $unpaidIds = array_values(array_unique(array_diff(
            $unpaidWhole->map(fn (PermitPurchase $purchase): int => (int) $purchase->long_term_permit_id)->all(),
            $held,
        )));

        // Stanowisko bez wymogu: pozwolenie z wolnym limitem daje cenę posiadacza, bez niego — cena bez zniżki.
        if ($required === []) {
            $chosen = $limits->firstFree($candidates);
            $future = $chosen === null ? $limits->firstFreeNew($bought) : null;

            return new PermitEntitlement(
                permit: $chosen,
                heldPermitIds: $held,
                remaining: $future === null ? $limits->remaining($chosen) : $limits->remainingOfNew($future),
                future: $future,
                unpaid: $chosen === null && $future === null && $candidates->isEmpty() ? $unpaid->first() : null,
                unpaidPermitIds: $unpaidIds,
            );
        }

        $matching = $whole->filter(fn (PermitPurchase $purchase): bool => in_array((int) $purchase->long_term_permit_id, $required, true));

        if ($matching->isEmpty()) {
            $partial = $candidates->contains(fn (PermitPurchase $purchase): bool => in_array((int) $purchase->long_term_permit_id, $required, true));
            $unpaidRequired = $unpaidWhole->first(fn (PermitPurchase $purchase): bool => in_array((int) $purchase->long_term_permit_id, $required, true));
            $refusal = match (true) {
                $unpaidRequired !== null => SaleUnavailabilityReason::PermitUnpaid,
                $partial => SaleUnavailabilityReason::PermitNotCoveringStay,
                default => SaleUnavailabilityReason::PermitHoldersOnly,
            };

            return self::fromPurchased(
                array_values(array_filter($boughtWhole, fn (LongTermPermit $kind): bool => in_array((int) $kind->getKey(), $required, true))),
                $limits,
                $held,
            ) ?? new PermitEntitlement(refusal: $refusal, heldPermitIds: $held, unpaid: $unpaidRequired, unpaidPermitIds: $unpaidIds);
        }

        // ⚠️ Posiadacz z wyczerpanym limitem dostaje odmowę także wtedy, gdy dokłada do zamówienia inny rodzaj —
        // „pozwolenie przyszłe" nie zastępuje posiadanego (073 R40).
        $chosen = $limits->firstFree($matching);

        return $chosen === null
            ? new PermitEntitlement(refusal: SaleUnavailabilityReason::PermitLimitReached, exhausted: $matching->first(), heldPermitIds: $held, unpaidPermitIds: $unpaidIds)
            : new PermitEntitlement(permit: $chosen, heldPermitIds: $held, remaining: $limits->remaining($chosen), unpaidPermitIds: $unpaidIds);
    }

    /**
     * Co pozwolenia dają w JEDNYM DNIU — dniówka albo wejściówka (zadanie 084, 084-R6, R7).
     *
     * - kandydaci: te same co dla doby (`candidates()` — aktywne i wpłacone, nie „dla dziecka", obejmujące łowisko), ważne
     *   w tym dniu (dzień rozpoczęcia doby = data dnia, ta sama reguła sezonu);
     * - dniówka na stanowisku z wymogiem (058, ustalenie 24): wyłącznie wymagane rodzaje; brak — odmowa `PermitHoldersOnly`,
     *   a gdy wymagany rodzaj jest, tylko nieopłacony — `PermitUnpaid` (087, R82);
     * - wejściówka (`$position === null`) — bez wymogu stanowiska (R7);
     * - spośród pasujących — NAJKORZYSTNIEJSZE dla wędkarza (`MostFavourablePermit`, R6), nie „pierwsze z wolnym limitem":
     *   dni nie zużywają limitów rodzaju (R9), więc wybór niczego wędkarzowi nie zabiera;
     * - rodzaj kupowany w tym samym zamówieniu (076) — dopiero, gdy żadne posiadane nie pasuje.
     *
     * ⚠️ Bez blokady wierszy pozwoleń: bez limitów nie ma czego liczyć pod blokadą (inaczej niż `resolve()`).
     *
     * @param  list<LongTermPermit>  $purchasing  rodzaje kupowane w tym samym zamówieniu (zakup online dnia, 086)
     */
    public static function forDay(?int $personId, int $fisheryId, CarbonInterface|string $date, ?Position $position = null, array $purchasing = []): DayPermitEntitlement
    {
        [$day] = self::stay($date, 1);
        $candidates = self::candidates($personId, $fisheryId, $day, 1);
        $bought = self::purchased($purchasing, $day, $day);
        $required = $position === null ? [] : $position->requiredPermits()->pluck('long_term_permits.id')->map(fn ($id): int => (int) $id)->all();

        $unpaid = self::candidates($personId, $fisheryId, $day, 1, settled: false);

        if ($required !== []) {
            $candidates = $candidates->filter(fn (PermitPurchase $purchase): bool => in_array((int) $purchase->long_term_permit_id, $required, true));
            $bought = array_filter($bought, fn (LongTermPermit $kind): bool => in_array((int) $kind->getKey(), $required, true));
            $unpaid = $unpaid->filter(fn (PermitPurchase $purchase): bool => in_array((int) $purchase->long_term_permit_id, $required, true));
        }

        $permit = MostFavourablePermit::forDay($candidates);
        $future = $permit === null ? MostFavourablePermit::kindForDay($bought) : null;
        $missing = $permit === null && $future === null;

        return new DayPermitEntitlement(
            permit: $permit,
            future: $future,
            refusal: match (true) {
                $required === [] || ! $missing => null,
                $unpaid->isNotEmpty() => SaleUnavailabilityReason::PermitUnpaid,
                default => SaleUnavailabilityReason::PermitHoldersOnly,
            },
            unpaid: $missing && $candidates->isEmpty() ? $unpaid->first() : null,
        );
    }

    /**
     * Wynik dla stanowiska z wymogiem spełnianym przez pozwolenie kupowane w tym samym zamówieniu: pierwsze, którego
     * limity rodzaju mieszczą pobyt (nowe pozwolenie nie ma jeszcze żadnej rezerwacji); żadne się nie mieści — odmowa
     * z limitu. `null` — zamówienie nie niesie pozwolenia spełniającego wymóg.
     *
     * @param  list<LongTermPermit>  $kinds  rodzaje wymagane przez stanowisko, ważne w całym pobycie
     * @param  array<int, int>  $held
     */
    private static function fromPurchased(array $kinds, PermitLimits $limits, array $held): ?PermitEntitlement
    {
        if ($kinds === []) {
            return null;
        }

        $future = $limits->firstFreeNew($kinds);

        return $future === null
            ? new PermitEntitlement(refusal: SaleUnavailabilityReason::PermitLimitReached, heldPermitIds: $held)
            : new PermitEntitlement(heldPermitIds: $held, remaining: $limits->remainingOfNew($future), future: $future);
    }

    /**
     * Rodzaje kupowane w zamówieniu, które mogą mieć znaczenie dla pobytu: nie „dla dziecka", z sezonem nachodzącym
     * na pobyt — w kolejności doboru (wcześniejszy koniec ważności, potem id), jak pozwolenia posiadane. Czy rodzaj
     * jest w sprzedaży i obejmuje łowisko, sprawdza `PermitSale::reserve()` w tej samej transakcji zamówienia.
     *
     * @param  list<LongTermPermit>  $purchasing
     * @return list<LongTermPermit>
     */
    private static function purchased(array $purchasing, string $from, string $to): array
    {
        $kinds = array_values(array_filter($purchasing, fn (LongTermPermit $kind): bool => ! $kind->is_for_child
            && $kind->valid_from->toDateString() <= $to
            && $kind->valid_to->toDateString() >= $from));

        usort($kinds, fn (LongTermPermit $a, LongTermPermit $b): int => [$a->valid_to->toDateString(), $a->getKey()] <=> [$b->valid_to->toDateString(), $b->getKey()]);

        return $kinds;
    }

    private static function coversWhole(LongTermPermit $kind, string $from, string $to): bool
    {
        return $kind->valid_from->toDateString() <= $from && $kind->valid_to->toDateString() >= $to;
    }

    /**
     * Aktywne pozwolenia osoby obejmujące łowisko, z sezonem nachodzącym na pobyt — od najwcześniejszego końca.
     * `$settled` — wpłacone (uprawniają, 087 R77) albo, przy `false`, aktywne niewpłacone (powód „nieopłacone", R82).
     *
     * @return Collection<int, PermitPurchase>
     */
    private static function candidates(?int $personId, int $fisheryId, CarbonInterface|string $first, int $nights, bool $settled = true): Collection
    {
        if ($personId === null || $nights < 1) {
            return collect();
        }

        [$from, $to] = self::stay($first, $nights);

        return PermitPurchase::query()
            ->with('permit')
            ->where('status', PermitPurchaseStatus::Active->value)
            ->when(
                $settled,
                fn (Builder $query) => $query->settled(),
                fn (Builder $query) => $query->whereNotIn('payment_status', PaymentStatus::settledValues()),
            )
            ->where('is_for_child', false)
            ->overlapping($from, $to)
            ->ofPerson($personId)
            ->coveringFishery($fisheryId)
            ->orderBy('valid_to')
            ->orderBy('id')
            ->get()
            ->values();
    }

    /**
     * Dzień rozpoczęcia pierwszej i ostatniej doby pobytu — jedyny zapis reguły „doba należy do sezonu, gdy dzień jej
     * rozpoczęcia leży w sezonie"; czyta go też dobór pozwoleń do kupienia (`PermitsForStay`, zadanie 077).
     *
     * @return array{0: string, 1: string}
     */
    public static function stay(CarbonInterface|string $first, int $nights): array
    {
        $start = CarbonImmutable::parse($first instanceof CarbonInterface ? $first->format('Y-m-d') : substr($first, 0, 10));

        return [$start->toDateString(), $start->addDays(max(1, $nights) - 1)->toDateString()];
    }
}
