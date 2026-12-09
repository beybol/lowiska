<?php

namespace App\Services;

use App\Enums\BookingProblem;
use App\Enums\CancellationReason;
use App\Enums\HolderPriceMode;
use App\Enums\ParticipantRole;
use App\Enums\PaymentStatus;
use App\Enums\PriceRuleKind;
use App\Enums\ReservationKind;
use App\Enums\ReservationStatus;
use App\Enums\TermsExceptionKind;
use App\Models\Document;
use App\Models\FisheryAngler;
use App\Models\Reservation;
use App\Models\ReservationTerms;
use App\Models\User;
use App\Services\Booking\BookingRefund;
use App\Services\Booking\CancellationRequest;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * To, co wędkarz widzi przy rezerwacji — „Moje rezerwacje" (zadanie 066), konfigurator i podsumowanie zakupu
 * (076, 077): statusy i płatność słowami dla wędkarza, „Potwierdź" i „Zrezygnuj", podgląd zwrotu, rozbicie ceny
 * i cechy stanowiska z ZAMROŻONYCH warunków (ADR-026), dokumenty i numer podany łowisku.
 *
 * Tylko prezentacja: niczego nie zapisuje i niczego nie wycenia. Zwrot liczy `BookingRefund` (ta sama decyzja co
 * zapis anulacji), kwoty pochodzą z warunków rezerwacji. Zakres odczytu (KTÓRE rezerwacje wędkarz widzi) ma jeden
 * dom — `AnglerAccount`; odpowiednik tej klasy dla pozwoleń to `Permits\AnglerPermitView`.
 *
 * ⚠️ Wędkarz nie widzi stanów pracy łowiska („Do kontaktu"), notatek, źródła, autora ani wyjątków operatora —
 * nie dokładaj ich tutaj.
 */
final class AnglerReservationView
{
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
     * Rozbicie ceny z zamrożonych warunków (ADR-026) — doby z pozycjami, usługi, suma. Kwoty w groszach. Ten sam
     * kształt dla „Moich rezerwacji", konfiguratora rezerwacji i podsumowania zamówienia (`zakup-online.md` §7, §8).
     *
     * @return array{nights: list<array{label: string, total_cents: int, lines: list<array{label: string, amount_cents: int}>}>, services: list<array{label: string, amount_cents: int}>, total_cents: int, agreed: bool}
     */
    public static function priceLines(ReservationTerms $terms): array
    {
        if (is_array($terms->day ?? null)) {
            return self::dayPriceLines($terms);
        }

        $nights = [];

        $holderMode = HolderPriceMode::tryFrom((string) ($terms->price_breakdown['holder_price_mode'] ?? ''));

        foreach ($terms->price_breakdown['nights'] ?? [] as $night) {
            $nights[] = [
                'label' => CarbonImmutable::parse((string) $night['night'])->locale(app()->getLocale())->isoFormat('dd D.MM'),
                'total_cents' => (int) ($night['total_cents'] ?? 0),
                'lines' => self::nightLines($night, $holderMode),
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
     * Cena DNIA w tym samym kształcie (zadanie 086): jedna pozycja z nazwą typu i składnikami z
     * `StayPriceExplanation::ofDay()` — tymi samymi co w panelu zaznaczenia i w formularzu operatora.
     *
     * @return array{nights: list<array{label: string, total_cents: int, lines: list<array{label: string, amount_cents: int}>}>, services: list<array{label: string, amount_cents: int}>, total_cents: int, agreed: bool}
     */
    private static function dayPriceLines(ReservationTerms $terms): array
    {
        $breakdown = DayPriceBreakdown::fromSnapshot($terms->price_breakdown);
        $lines = [];

        if ($breakdown !== null) {
            foreach (StayPriceExplanation::ofDay($breakdown, $terms->permit['name'] ?? null)->stayLines as $line) {
                $lines[] = ['label' => $line['label'], 'amount_cents' => $line['cents']];
            }
        }

        return [
            'nights' => [[
                'label' => (string) ReservationKind::tryFrom((string) ($terms->day['kind'] ?? ''))?->label(),
                'total_cents' => (int) ($terms->stay_total_cents ?? $terms->total_cents),
                'lines' => $lines,
            ]],
            'services' => [],
            'total_cents' => (int) $terms->total_cents,
            'agreed' => $terms->agreed_total_cents !== null,
        ];
    }

    /**
     * Pozycje jednej doby w kolejności, w jakiej powstaje cena: opłata rezerwacyjna, stawki (z liczbą osób, gdy
     * więcej niż jedna), zniżka posiadacza pozwolenia, obniżka przedsprzedażowa. Zniżki zawsze ze znakiem minus;
     * pozycje zerowe znikają. Nazwy składników — z `StayPriceExplanation` (zadanie 080, R290), te same co w panelu
     * zaznaczenia kalendarza: zmienia się brzmienie, nie układ „doba po dobie".
     *
     * @param  array<string, mixed>  $night
     * @return list<array{label: string, amount_cents: int}>
     */
    private static function nightLines(array $night, ?HolderPriceMode $holderMode): array
    {
        $lines = self::amountLine(__('Reservation fee'), (int) ($night['reservation_fee_cents'] ?? 0));

        foreach ($night['items'] ?? [] as $item) {
            $people = (int) ($item['people'] ?? 1);
            $lines[] = [
                'label' => self::itemLabel($item).($people > 1 ? ' × '.$people : ''),
                'amount_cents' => (int) ($item['amount_cents'] ?? 0),
            ];
        }

        return [
            ...$lines,
            ...self::amountLine(StayPriceExplanation::holderLabel($holderMode), -abs((int) ($night['holder_discount_cents'] ?? 0))),
            ...self::amountLine(StayPriceExplanation::discountLabel(), -abs((int) ($night['discount_cents'] ?? 0))),
        ];
    }

    /**
     * Nazwa pozycji doby z roli i rodzaju zapisanych w migawce — nie z etykiety stawki w cenniku. Pozycja bez
     * rozpoznawalnej roli albo rodzaju zostaje przy własnej etykiecie.
     *
     * @param  array<string, mixed>  $item
     */
    private static function itemLabel(array $item): string
    {
        $role = ParticipantRole::tryFrom((string) ($item['role'] ?? ''));
        $kind = PriceRuleKind::tryFrom((string) ($item['kind'] ?? ''));
        $label = isset($item['label']) ? (string) $item['label'] : null;

        return $role === null || $kind === null ? (string) $label : StayPriceExplanation::componentLabel($role, $kind, $label);
    }

    /**
     * @return list<array{label: string, amount_cents: int}> jedna pozycja albo nic, gdy kwota jest zerowa
     */
    private static function amountLine(string $label, int $amountCents): array
    {
        return $amountCents === 0 ? [] : [['label' => $label, 'amount_cents' => $amountCents]];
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
            $feature = self::feature($attribute);

            if ($feature !== null) {
                $features[] = $feature;
            }
        }

        return $features;
    }

    /**
     * Jedna cecha słowami: opcja z listy („dno: muliste"), cecha tak/nie (sama nazwa, tylko gdy „tak"), wartość
     * z jednostką („głębokość: 3 m", lista wartości po przecinku). Cecha bez wartości nie jest pokazywana.
     *
     * @param  array<string, mixed>  $attribute
     */
    private static function feature(array $attribute): ?string
    {
        $value = $attribute['value'] ?? null;

        return match (true) {
            (bool) ($attribute['option'] ?? null) => $attribute['name'].': '.$attribute['option'],
            is_bool($value) => $value ? (string) $attribute['name'] : null,
            $value === null, $value === '' => null,
            default => trim($attribute['name'].': '.(is_array($value) ? implode(', ', $value) : $value).' '.($attribute['unit'] ?? '')),
        };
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

        return filled($phone) && ! FisheryAngler::samePhone($phone, $user->phone) ? $phone : null;
    }
}
