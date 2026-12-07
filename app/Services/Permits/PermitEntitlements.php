<?php

namespace App\Services\Permits;

use App\Enums\PermitPurchaseStatus;
use App\Enums\SaleUnavailabilityReason;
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
 * - **tylko pozwolenia `Active`** (R4) i nie „dla dziecka" — posiadaczem pozwolenia dziecka jest dziecko, nie opiekun,
 *   na którego zapisuje się rezerwacja;
 * - **sezon a pobyt (R1):** doba należy do sezonu, gdy dzień jej rozpoczęcia leży w `valid_from`–`valid_to`.
 *   Stanowisko z wymogiem przyjmuje wyłącznie pozwolenie wymaganego rodzaju ważne w CAŁYM pobycie; stanowisku bez
 *   wymogu wystarczy jedna doba w sezonie, a cena posiadacza obejmuje cały pobyt;
 * - **dobór:** pierwsze z wolnym limitem, przy równych — z wcześniejszym końcem ważności (potem starsze);
 * - **limity rodzaju** (058) liczą się po rezerwacjach zapisanych na pozwoleniu, łącznie dla wszystkich łowisk
 *   zakresu: aktywne naraz — oczekujące i potwierdzone, których pobyt się nie skończył; doby w miesiącu — każda
 *   doba oczekującej albo potwierdzonej rezerwacji w miesiącu dnia, w którym się zaczyna. Zmieniana rezerwacja
 *   (`$excludingReservationId`) nie liczy się sama ze sobą.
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

    public static function resolve(
        ?int $personId,
        Position $position,
        CarbonInterface|string $first,
        int $nights,
        ?int $excludingReservationId = null,
        ?CarbonInterface $now = null,
    ): PermitEntitlement {
        [$from, $to] = self::stay($first, $nights);
        $candidates = self::candidates($personId, (int) $position->fishery_id, $from, $nights);
        $whole = $candidates->filter(fn (PermitPurchase $purchase): bool => $purchase->valid_from->toDateString() <= $from
            && $purchase->valid_to->toDateString() >= $to);
        $held = array_values(array_unique($whole->map(fn (PermitPurchase $purchase): int => (int) $purchase->long_term_permit_id)->all()));
        $required = $position->requiredPermits()->pluck('long_term_permits.id')->map(fn ($id): int => (int) $id)->all();
        $limits = new PermitLimits(PermitLimits::nightsPerMonth($from, $nights), $excludingReservationId, CarbonImmutable::instance($now ?? now()));

        // Stanowisko bez wymogu: pozwolenie z wolnym limitem daje cenę posiadacza, bez niego — cena bez zniżki.
        if ($required === []) {
            $chosen = $limits->firstFree($candidates);

            return new PermitEntitlement(permit: $chosen, heldPermitIds: $held, remaining: $limits->remaining($chosen));
        }

        $matching = $whole->filter(fn (PermitPurchase $purchase): bool => in_array((int) $purchase->long_term_permit_id, $required, true));

        if ($matching->isEmpty()) {
            $partial = $candidates->contains(fn (PermitPurchase $purchase): bool => in_array((int) $purchase->long_term_permit_id, $required, true));

            return new PermitEntitlement(
                refusal: $partial ? SaleUnavailabilityReason::PermitNotCoveringStay : SaleUnavailabilityReason::PermitHoldersOnly,
                heldPermitIds: $held,
            );
        }

        $chosen = $limits->firstFree($matching);

        return $chosen === null
            ? new PermitEntitlement(refusal: SaleUnavailabilityReason::PermitLimitReached, exhausted: $matching->first(), heldPermitIds: $held)
            : new PermitEntitlement(permit: $chosen, heldPermitIds: $held, remaining: $limits->remaining($chosen));
    }

    /**
     * Aktywne pozwolenia osoby obejmujące łowisko, z sezonem nachodzącym na pobyt — od najwcześniejszego końca.
     *
     * @return Collection<int, PermitPurchase>
     */
    private static function candidates(?int $personId, int $fisheryId, CarbonInterface|string $first, int $nights): Collection
    {
        if ($personId === null || $nights < 1) {
            return collect();
        }

        [$from, $to] = self::stay($first, $nights);

        return PermitPurchase::query()
            ->with('permit')
            ->where('status', PermitPurchaseStatus::Active->value)
            ->where('is_for_child', false)
            ->whereDate('valid_from', '<=', $to)
            ->whereDate('valid_to', '>=', $from)
            ->whereHas('angler', fn (Builder $anglers) => $anglers->where('organization_angler_id', $personId))
            ->whereHas('coveredFisheries', fn (Builder $fisheries) => $fisheries->whereKey($fisheryId))
            ->orderBy('valid_to')
            ->orderBy('id')
            ->get()
            ->values();
    }

    /**
     * Dzień rozpoczęcia pierwszej i ostatniej doby pobytu.
     *
     * @return array{0: string, 1: string}
     */
    private static function stay(CarbonInterface|string $first, int $nights): array
    {
        $start = CarbonImmutable::parse($first instanceof CarbonInterface ? $first->format('Y-m-d') : substr($first, 0, 10));

        return [$start->toDateString(), $start->addDays(max(1, $nights) - 1)->toDateString()];
    }
}
