<?php

namespace App\Services;

use App\Enums\AnglerLinkStatus;
use App\Enums\BookingProblem;
use App\Enums\CancellationReason;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Enums\TermsExceptionKind;
use App\Models\Document;
use App\Models\FisheryAngler;
use App\Models\PermitPurchase;
use App\Models\Reservation;
use App\Models\ReservationTerms;
use App\Models\User;
use App\Services\Booking\BookingRefund;
use App\Services\Booking\CancellationRequest;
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

    /** „Potwierdź" (M2) — rezerwacja czeka na potwierdzenie wędkarza. */
    public static function canConfirm(Reservation $reservation): bool
    {
        return $reservation->status === ReservationStatus::Pending;
    }

    /**
     * „Zrezygnuj" — aktywna rezerwacja przed rozpoczęciem pobytu (po rozpoczęciu przycisku nie ma). Rezerwacji
     * opłaconej online wędkarz w wersji demonstracyjnej nie anuluje sam (076 R142) — patrz `resignBlockedMessage()`.
     */
    public static function canResign(Reservation $reservation, ?CarbonImmutable $now = null): bool
    {
        return $reservation->isActive() && ! $reservation->hasStarted($now) && ! $reservation->isOnlinePurchase();
    }

    /**
     * Wyjaśnienie zamiast przycisku „Zrezygnuj" dla rezerwacji opłaconej online, z której inaczej dałoby się
     * zrezygnować (aktywna, przed pobytem): tekst odsyła do łowiska. `null` — nie ma czego wyjaśniać.
     */
    public static function resignBlockedMessage(Reservation $reservation, ?CarbonImmutable $now = null): ?string
    {
        return $reservation->isOnlinePurchase() && $reservation->isActive() && ! $reservation->hasStarted($now)
            ? BookingProblem::OnlineResignation->label()
            : null;
    }

    /** Status dla wędkarza — bez „Do kontaktu" i innych stanów pracy łowiska. */
    public static function statusLabel(Reservation $reservation, ?CarbonImmutable $now = null): string
    {
        $now ??= CarbonImmutable::now();

        return match (true) {
            $reservation->status === ReservationStatus::Pending => __('Awaiting your confirmation'),
            $reservation->isInProgress($now) => __('In progress'),
            $reservation->status === ReservationStatus::Confirmed && $reservation->ends_at <= $now => __('Completed'),
            default => $reservation->status->label(),
        };
    }

    public static function statusTone(Reservation $reservation): string
    {
        return match ($reservation->status) {
            ReservationStatus::Pending => 'warn',
            ReservationStatus::Confirmed => 'ok',
            ReservationStatus::Cancelled => 'err',
            ReservationStatus::Expired => 'muted',
        };
    }

    /** Płatność dla wędkarza (M3): „Do zapłaty" / „Opłacona"; anulowana bez wpłaty — bez etykiety. */
    public static function paymentLabel(Reservation $reservation): ?string
    {
        return match ($reservation->payment_status) {
            PaymentStatus::Paid => __('Paid'),
            PaymentStatus::Refund => __('Refund'),
            default => $reservation->isActive() ? __('To pay') : null,
        };
    }

    /**
     * Podgląd rezygnacji (M6, M7) — procent i kwota zwrotu wg zamrożonej polityki, ta sama decyzja co zapis
     * (`BookingRefund`). Kwota zwrotu liczy się od wpłaty: nieopłacona rezerwacja nie ma czego zwracać.
     *
     * @return array{percent: int, paid_cents: int, refund_cents: int, currency: string|null}
     */
    public static function refundPreview(Reservation $reservation, ?CarbonImmutable $now = null): array
    {
        $percent = BookingRefund::decide(
            $reservation,
            new CancellationRequest(reason: CancellationReason::Angler),
            $now ?? CarbonImmutable::now(),
        )->percent;
        $paid = $reservation->payment_status === PaymentStatus::Paid ? (int) ($reservation->terms->total_cents ?? 0) : 0;

        return [
            'percent' => $percent,
            'paid_cents' => $paid,
            'refund_cents' => intdiv($paid * $percent, 100),
            'currency' => $reservation->terms?->currency,
        ];
    }

    /**
     * Procent zwrotu anulowanej rezerwacji — wyjątek zapisany w warunkach, inaczej ta sama reguła co przy anulacji.
     */
    public static function refundPercentAfterCancellation(Reservation $reservation): ?int
    {
        if ($reservation->status !== ReservationStatus::Cancelled || $reservation->cancelled_at === null || $reservation->cancel_reason === null) {
            return null;
        }

        foreach (array_reverse($reservation->terms->exceptions ?? []) as $exception) {
            if (($exception['kind'] ?? null) === TermsExceptionKind::Refund->value && isset($exception['percent'])) {
                return (int) $exception['percent'];
            }
        }

        return BookingRefund::decide($reservation, new CancellationRequest(reason: $reservation->cancel_reason), $reservation->cancelled_at)->percent;
    }

    /**
     * Rozbicie ceny z zamrożonych warunków (ADR-026) — doby z pozycjami, usługi, suma. Kwoty w groszach.
     *
     * @return array{nights: list<array{label: string, total_cents: int, lines: list<array{label: string, amount_cents: int}>}>, services: list<array{label: string, amount_cents: int}>, total_cents: int, agreed: bool}
     */
    public static function priceLines(ReservationTerms $terms): array
    {
        $nights = [];

        foreach ($terms->price_breakdown['nights'] ?? [] as $night) {
            $lines = [];

            if ((int) ($night['reservation_fee_cents'] ?? 0) !== 0) {
                $lines[] = ['label' => __('Reservation fee'), 'amount_cents' => (int) $night['reservation_fee_cents']];
            }

            foreach ($night['items'] ?? [] as $item) {
                $people = (int) ($item['people'] ?? 1);
                $lines[] = [
                    'label' => (string) $item['label'].($people > 1 ? ' × '.$people : ''),
                    'amount_cents' => (int) $item['amount_cents'],
                ];
            }

            if ((int) ($night['holder_discount_cents'] ?? 0) !== 0) {
                $lines[] = ['label' => __('Permit holder'), 'amount_cents' => -abs((int) $night['holder_discount_cents'])];
            }

            if ((int) ($night['discount_cents'] ?? 0) !== 0) {
                $lines[] = ['label' => __('Discount'), 'amount_cents' => -abs((int) $night['discount_cents'])];
            }

            $nights[] = [
                'label' => CarbonImmutable::parse((string) $night['night'])->locale(app()->getLocale())->isoFormat('dd D.MM'),
                'total_cents' => (int) ($night['total_cents'] ?? 0),
                'lines' => $lines,
            ];
        }

        $services = [];

        foreach ($terms->services ?? [] as $service) {
            $services[] = [
                'label' => $service['name'].' × '.$service['quantity'],
                'amount_cents' => (int) $service['amount_cents'],
            ];
        }

        return [
            'nights' => $nights,
            'services' => $services,
            'total_cents' => (int) $terms->total_cents,
            'agreed' => $terms->agreed_total_cents !== null,
        ];
    }

    /**
     * Parametry stanowiska z chwili rezerwacji — „pomost · prąd · głębokość: 3 m".
     *
     * @return list<string>
     */
    public static function positionFeatures(ReservationTerms $terms): array
    {
        $features = [];

        foreach ($terms->position_snapshot['attributes'] ?? [] as $attribute) {
            $value = $attribute['value'] ?? null;

            if ($attribute['option'] ?? null) {
                $features[] = $attribute['name'].': '.$attribute['option'];
            } elseif (is_bool($value)) {
                if ($value) {
                    $features[] = (string) $attribute['name'];
                }
            } elseif ($value !== null && $value !== '') {
                $features[] = trim($attribute['name'].': '.(is_array($value) ? implode(', ', $value) : $value).' '.($attribute['unit'] ?? ''));
            }
        }

        return $features;
    }

    /**
     * Wersje dokumentów łowiska z warunków rezerwacji.
     *
     * @return Collection<int, Document>
     */
    public static function documents(ReservationTerms $terms): Collection
    {
        $ids = array_values(array_filter(array_map('intval', $terms->documents ?? [])));

        return $ids === [] ? new Collection : Document::query()->with('fishery.state')->whereKey($ids)->orderBy('type')->get();
    }

    /** Telefon podany łowisku, gdy różni się od telefonu w profilu — inaczej `null`. */
    public static function fisheryPhone(FisheryAngler $angler, User $user): ?string
    {
        $phone = $angler->effectiveContact()['phone'];

        return filled($phone) && self::digits((string) $phone) !== self::digits((string) $user->phone) ? $phone : null;
    }

    private static function digits(string $phone): string
    {
        return (string) preg_replace('/\D+/', '', $phone);
    }
}
