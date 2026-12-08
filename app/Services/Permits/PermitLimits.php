<?php

namespace App\Services\Permits;

use App\Models\LongTermPermit;
use App\Models\PermitPurchase;
use App\Models\Reservation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Limity rezerwacji rodzaju pozwolenia (zadanie 058, R5; liczenie — zadanie 064) dla JEDNEGO pobytu.
 *
 * - **aktywne naraz** — oczekujące i potwierdzone rezerwacje pozwolenia, których pobyt jeszcze się nie skończył
 *   (rezerwacja w toku liczy się do końca pobytu);
 * - **doby w miesiącu** — każda doba oczekującej albo potwierdzonej rezerwacji liczy się do miesiąca dnia, w którym
 *   się zaczyna (data lokalna łowiska — `first_night_on`); pobyt na przełomie miesięcy dzieli się między oba.
 *
 * Liczy się po rezerwacjach zapisanych na pozwoleniu (`reservations.permit_purchase_id`), więc pozwolenie na kilka
 * łowisk ma limit wspólny dla całego zakresu. Progi czyta z rodzaju (`PermitPurchase::permit`) — limity nie są
 * zamrażane w zakupie.
 */
final class PermitLimits
{
    /**
     * Limity już policzone w tym pobycie — dobór (`firstFree()`) i wynik (`remaining()`) pytają o to samo pozwolenie.
     *
     * @var array<int, array{active: ?int, months: array<string, int>}|null>
     */
    private array $counted = [];

    /**
     * @param  array<string, int>  $stayMonths  doby nowego pobytu w miesiącach (`nightsPerMonth()`)
     */
    public function __construct(
        private readonly array $stayMonths,
        private readonly ?int $excludingReservationId,
        private readonly CarbonImmutable $now,
    ) {}

    /**
     * Doby pobytu w miesiącach dnia rozpoczęcia doby: `'2027-07' => 3`.
     *
     * @return array<string, int>
     */
    public static function nightsPerMonth(CarbonImmutable|string $first, int $nights): array
    {
        $start = CarbonImmutable::parse($first instanceof CarbonImmutable ? $first->toDateString() : $first);
        $months = [];

        for ($offset = 0; $offset < $nights; $offset++) {
            $month = $start->addDays($offset)->format('Y-m');
            $months[$month] = ($months[$month] ?? 0) + 1;
        }

        return $months;
    }

    /**
     * Pierwsze pozwolenie z wolnym limitem — kolejność wejścia jest kolejnością doboru.
     *
     * @param  Collection<int, PermitPurchase>  $purchases
     */
    public function firstFree(Collection $purchases): ?PermitPurchase
    {
        return $purchases->first(fn (PermitPurchase $purchase): bool => self::fits($this->remaining($purchase)));
    }

    /**
     * Pierwszy RODZAJ, którego limity mieszczą pobyt na pozwoleniu dopiero kupowanym (zadanie 076, R145) — kolejność
     * wejścia jest kolejnością doboru.
     *
     * @param  list<LongTermPermit>  $kinds
     */
    public function firstFreeNew(array $kinds): ?LongTermPermit
    {
        foreach ($kinds as $kind) {
            if (self::fits($this->remainingOfNew($kind))) {
                return $kind;
            }
        }

        return null;
    }

    /**
     * Limit pozostały PO tej rezerwacji na pozwoleniu, którego jeszcze nie ma (kupowane w tym samym zamówieniu):
     * te same progi rodzaju co `remaining()`, bez żadnej wcześniejszej rezerwacji.
     *
     * @return array{active: ?int, months: array<string, int>}|null
     */
    public function remainingOfNew(LongTermPermit $kind): ?array
    {
        if ($kind->max_active_reservations === null && $kind->max_nights_per_month === null) {
            return null;
        }

        return [
            'active' => $kind->max_active_reservations === null ? null : (int) $kind->max_active_reservations - 1,
            'months' => $this->monthsLeft($kind->max_nights_per_month, new Collection),
        ];
    }

    /**
     * Limit pozostały PO tej rezerwacji — `active` (rezerwacje naraz) i `months` (doby w miesiącach pobytu).
     * Wartość ujemna = pobyt nie mieści się w limicie; `null` = rodzaj nie ma tego limitu.
     *
     * @return array{active: ?int, months: array<string, int>}|null
     */
    public function remaining(?PermitPurchase $purchase): ?array
    {
        if ($purchase === null) {
            return null;
        }

        $id = (int) $purchase->getKey();

        if (! array_key_exists($id, $this->counted)) {
            $this->counted[$id] = $this->count($purchase);
        }

        return $this->counted[$id];
    }

    /**
     * Stan limitów pozwolenia DZIŚ — „Moje pozwolenia" w koncie wędkarza (zadanie 068). To samo liczenie co przy zapisie
     * rezerwacji (`remaining()` dla pobytu o zerze dób w `$month`): wykorzystane = próg − pozostałe po pobycie
     * (dla „naraz" pobyt zajmuje jedno miejsce, stąd +1). `null` = rodzaj bez limitów rezerwacji.
     *
     * @param  string  $month  miesiąc `Y-m` (dziś w strefie łowiska sprzedaży)
     * @return array{active: array{used: int, max: int, left: int}|null, nights: array{month: string, used: int, max: int, left: int}|null}|null
     */
    public static function standing(PermitPurchase $purchase, string $month, ?CarbonImmutable $now = null): ?array
    {
        $remaining = (new self([$month => 0], null, $now ?? CarbonImmutable::now()))->remaining($purchase);
        $kind = $purchase->permit;

        if ($remaining === null || $kind === null) {
            return null;
        }

        $usage = fn (int $max, int $left): array => ['used' => $max - $left, 'max' => $max, 'left' => max(0, $left)];

        return [
            'active' => $remaining['active'] === null ? null : $usage((int) $kind->max_active_reservations, $remaining['active'] + 1),
            'nights' => $remaining['months'] === [] ? null : ['month' => $month] + $usage((int) $kind->max_nights_per_month, $remaining['months'][$month]),
        ];
    }

    /**
     * @return array{active: ?int, months: array<string, int>}|null
     */
    private function count(PermitPurchase $purchase): ?array
    {
        $kind = $purchase->permit;

        if ($kind === null || ($kind->max_active_reservations === null && $kind->max_nights_per_month === null)) {
            return null;
        }

        $reservations = Reservation::query()
            ->active()
            ->where('permit_purchase_id', $purchase->getKey())
            ->when($this->excludingReservationId !== null, fn ($query) => $query->whereKeyNot($this->excludingReservationId))
            ->get(['id', 'ends_at', 'first_night_on', 'nights']);

        $active = $kind->max_active_reservations === null
            ? null
            : (int) $kind->max_active_reservations - $reservations->filter(fn (Reservation $reservation): bool => $reservation->ends_at > $this->now)->count() - 1;

        return ['active' => $active, 'months' => $this->monthsLeft($kind->max_nights_per_month, $reservations)];
    }

    /**
     * @param  array{active: ?int, months: array<string, int>}|null  $remaining
     */
    public static function fits(?array $remaining): bool
    {
        return $remaining === null
            || (($remaining['active'] ?? 0) >= 0 && ($remaining['months'] === [] || min($remaining['months']) >= 0));
    }

    /**
     * @param  Collection<int, Reservation>  $reservations
     * @return array<string, int>
     */
    private function monthsLeft(?int $limit, Collection $reservations): array
    {
        if ($limit === null) {
            return [];
        }

        $used = [];

        foreach ($reservations as $reservation) {
            foreach (self::nightsPerMonth($reservation->first_night_on, (int) $reservation->nights) as $month => $count) {
                $used[$month] = ($used[$month] ?? 0) + $count;
            }
        }

        $left = [];

        foreach ($this->stayMonths as $month => $count) {
            $left[$month] = $limit - ($used[$month] ?? 0) - $count;
        }

        return $left;
    }
}
