<?php

namespace App\Services;

use App\Enums\AnglerLinkStatus;
use App\Enums\ReservationStatus;
use App\Models\FisheryAngler;
use App\Models\PermitPurchase;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Konto wędkarza w portalu — „Moje rezerwacje", „Moje pozwolenia" (068) i połączone łowiska (zadanie 066).
 *
 * ⚠️ **JEDYNY zakres odczytu rezerwacji wędkarza:** rezerwacje relacji `linked` z `user_id` zalogowanego konta
 * (`reservations()`). Id rezerwacji z adresu to dane od klienta — `find()` szuka wyłącznie w tym zakresie, więc
 * cudza rezerwacja daje 404, nie 403 (nie zdradza istnienia). Wędkarz nigdy nie widzi notatek łowiska, źródła,
 * autora ani wyjątków operatora — widoki konta czytają wyłącznie to, co zwraca ta klasa i zamrożone warunki.
 *
 * Klasa jest ZAKRESEM ODCZYTU i wyszukiwaniem (`find*()`). To, co wędkarz widzi przy rezerwacji — statusy, płatność,
 * rozbicie ceny, cechy stanowiska, podgląd zwrotu, „Potwierdź" i „Zrezygnuj" — składa `AnglerReservationView`
 * (odpowiednik `Permits\AnglerPermitView` dla pozwoleń).
 */
final class AnglerAccount
{
    public const HISTORY_PER_PAGE = 20;

    /**
     * @return Builder<Reservation>
     */
    public function reservations(User $user): Builder
    {
        return Reservation::query()
            ->with(['fishery.state', 'terms', 'position'])
            ->whereHas('angler', self::linkedTo($user));
    }

    /**
     * Pozwolenia konta (zadanie 068, R86) — relacji `linked` z `user_id` zalogowanego: własne i kupione dla dzieci
     * (posiadaczem w bazie jest opiekun, ADR-033). Ten sam zakres co rezerwacje.
     *
     * @return Builder<PermitPurchase>
     */
    public function permits(User $user): Builder
    {
        return PermitPurchase::query()
            ->with(['fishery.state', 'coveredFisheries', 'permit', 'angler'])
            // Liczba rezerwacji na pozwoleniu — tylko z „Moich rezerwacji" (relacje połączone z kontem).
            ->withCount(['reservations' => fn (Builder $reservations) => $reservations->whereHas('angler', self::linkedTo($user))])
            ->whereHas('angler', self::linkedTo($user));
    }

    /** Pozwolenie konta po id z adresu — spoza zakresu: 404. */
    public function findPermit(User $user, int|string $id): PermitPurchase
    {
        return $this->permits($user)->whereKey((int) $id)->firstOrFail();
    }

    /**
     * Rezerwacje zapisane na pozwoleniu (064) — wyłącznie z „Moich rezerwacji" (relacje połączone z kontem).
     *
     * @return Collection<int, Reservation>
     */
    public function permitReservations(User $user, PermitPurchase $purchase): Collection
    {
        return $this->reservations($user)
            ->where('permit_purchase_id', $purchase->getKey())
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Warunek „relacja połączona z tym kontem" — jeden zapis dla rezerwacji i pozwoleń.
     *
     * @return \Closure(Builder<FisheryAngler>): Builder<FisheryAngler>
     */
    private static function linkedTo(User $user): \Closure
    {
        return fn (Builder $angler): Builder => $angler
            ->where('user_id', $user->getKey())
            ->where('status', AnglerLinkStatus::Linked->value);
    }

    /** Rezerwacja konta po id z adresu — spoza zakresu: 404. */
    public function find(User $user, int|string $id): Reservation
    {
        return $this->reservations($user)->whereKey((int) $id)->firstOrFail();
    }

    /**
     * Nadchodzące i trwające — aktywne, pobyt się nie zakończył; od najbliższej.
     *
     * @return Collection<int, Reservation>
     */
    public function upcoming(User $user, ?CarbonImmutable $now = null): Collection
    {
        return $this->reservations($user)
            ->whereIn('status', [ReservationStatus::Pending->value, ReservationStatus::Confirmed->value])
            ->where('ends_at', '>', ($now ?? CarbonImmutable::now())->utc()->format('Y-m-d H:i:s'))
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Historia — wszystko poza nadchodzącymi, od najnowszej.
     *
     * @return LengthAwarePaginator<int, Reservation>
     */
    public function history(User $user, ?CarbonImmutable $now = null): LengthAwarePaginator
    {
        $moment = ($now ?? CarbonImmutable::now())->utc()->format('Y-m-d H:i:s');

        return $this->reservations($user)
            ->where(fn (Builder $query) => $query
                ->whereNotIn('status', [ReservationStatus::Pending->value, ReservationStatus::Confirmed->value])
                ->orWhere('ends_at', '<=', $moment))
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->paginate(self::HISTORY_PER_PAGE);
    }

    /**
     * Relacje połączone z kontem — „Połączone łowiska" w profilu.
     *
     * @return Collection<int, FisheryAngler>
     */
    public function linkedAnglers(User $user): Collection
    {
        return FisheryAngler::query()
            ->with('fishery')
            ->where('user_id', $user->getKey())
            ->where('status', AnglerLinkStatus::Linked->value)
            ->orderBy('linked_at')
            ->get();
    }
}
