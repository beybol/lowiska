<?php

namespace App\Services\Permits;

use App\Enums\PaymentStatus;
use App\Enums\PermitPurchaseStatus;
use App\Enums\PermitSaleProblem;
use App\Models\Fishery;
use App\Models\FisheryAngler;
use App\Models\PermitPurchase;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * „Moje pozwolenia" w koncie wędkarza (zadanie 068) — podział na grupy, statusy dla wędkarza, stan limitów i łowiska
 * zakresu do połączenia. Niczego nie liczy po swojemu: limit — `PermitLimits::standing()` (to samo liczenie co zapis
 * rezerwacji), rezygnacja — `PermitPurchase::anglerResignProblem()` (to samo co link z maila).
 *
 * Zakres odczytu (które pozwolenia w ogóle) ma jeden dom — `AnglerAccount::permits()`.
 */
final class AnglerPermitView
{
    /**
     * Grupy listy (makieta 068, ekran 1): aktywne (sezon trwa albo przed nami), czekające na potwierdzenie, pozwolenia
     * dla dzieci (żywe, sezon się nie skończył) i historia (anulowane, po sezonie).
     *
     * @param  Collection<int, PermitPurchase>  $permits
     * @return array{active: Collection<int, PermitPurchase>, pending: Collection<int, PermitPurchase>, children: Collection<int, PermitPurchase>, history: Collection<int, PermitPurchase>}
     */
    public static function groups(Collection $permits, ?CarbonImmutable $now = null): array
    {
        $groups = ['active' => [], 'pending' => [], 'children' => [], 'history' => []];

        foreach ($permits as $permit) {
            $groups[self::group($permit, $now)][] = $permit;
        }

        return [
            'active' => collect($groups['active'])->sortBy(fn (PermitPurchase $permit): string => $permit->valid_to->toDateString().sprintf('%010d', $permit->getKey()))->values(),
            'pending' => collect($groups['pending'])->sortBy('valid_from')->values(),
            'children' => collect($groups['children'])->sortBy('valid_to')->values(),
            'history' => collect($groups['history'])->sortByDesc(fn (PermitPurchase $permit): string => $permit->valid_from->toDateString().sprintf('%010d', $permit->getKey()))->values(),
        ];
    }

    private static function group(PermitPurchase $permit, ?CarbonImmutable $now): string
    {
        return match (true) {
            ! $permit->isLive() => 'history',
            $permit->is_for_child => self::seasonOver($permit, $now) ? 'history' : 'children',
            $permit->status === PermitPurchaseStatus::Pending => 'pending',
            self::seasonOver($permit, $now) => 'history',
            default => 'active',
        };
    }

    /** Sezon pozwolenia skończył się (dzień w strefie łowiska sprzedaży). */
    public static function seasonOver(PermitPurchase $permit, ?CarbonImmutable $now = null): bool
    {
        return self::today($permit, $now) > $permit->valid_to->toDateString();
    }

    /** Status dla wędkarza — bez „Do kontaktu"; aktywne po sezonie to „Wygasło". */
    public static function statusLabel(PermitPurchase $permit, ?CarbonImmutable $now = null): string
    {
        return match ($permit->status) {
            PermitPurchaseStatus::Pending => __('Awaiting your confirmation'),
            PermitPurchaseStatus::Active => self::seasonOver($permit, $now) ? __('Season over') : __('Valid'),
            PermitPurchaseStatus::Cancelled => __('Permit cancelled'),
        };
    }

    /** Ton etykiety płatności (087): wpłacone — ok, nieopłacone — ostrzeżenie, „do zwrotu" — wyciszone. */
    public static function paymentTone(PermitPurchase $permit): string
    {
        return match (true) {
            $permit->isSettled() => 'ok',
            $permit->payment_status === PaymentStatus::Unpaid => 'warn',
            default => 'muted',
        };
    }

    /**
     * Pozwolenie żywe, ale niewpłacone — nie daje uprawnień do czasu opłacenia w łowisku (087, R77). `null` — wpłacone
     * albo nieżywe (anulowane nie obiecuje niczego).
     */
    public static function unpaidNotice(PermitPurchase $permit): ?string
    {
        return $permit->isLive() && ! $permit->isSettled()
            ? __('It gives no rights until it is paid at the fishery.')
            : null;
    }

    public static function statusTone(PermitPurchase $permit, ?CarbonImmutable $now = null): string
    {
        return match ($permit->status) {
            PermitPurchaseStatus::Pending => 'warn',
            PermitPurchaseStatus::Active => self::seasonOver($permit, $now) ? 'muted' : 'ok',
            PermitPurchaseStatus::Cancelled => 'err',
        };
    }

    /**
     * Stan limitów dziś (R18) — tylko dla aktywnego i WPŁACONEGO pozwolenia wędkarza w trwającym albo przyszłym sezonie
     * (pozwolenie dla dziecka nie uprawnia do rezerwacji, `pozwolenia-wedkarzy.md` §6; nieopłacone — też nie, 087).
     * `null` = limity nie dotyczą albo rodzaj ich nie ma — karta mówi wtedy „bez limitu rezerwacji", chyba że pozwolenie
     * czeka na opłatę (`unpaidNotice()`), wtedy karta pokazuje tylko tę informację.
     *
     * @return array{active: array{used: int, max: int, left: int}|null, nights: array{month: string, used: int, max: int, left: int}|null}|null
     */
    public static function limits(PermitPurchase $permit, ?CarbonImmutable $now = null): ?array
    {
        if ($permit->is_for_child || $permit->status !== PermitPurchaseStatus::Active || ! $permit->isSettled() || self::seasonOver($permit, $now)) {
            return null;
        }

        $month = substr(self::today($permit, $now), 0, 7);

        return PermitLimits::standing($permit, $month, $now);
    }

    /** „grudzień 2027" — miesiąc limitu dób w języku strony. */
    public static function monthLabel(string $month): string
    {
        return CarbonImmutable::parse($month.'-01')->locale(app()->getLocale())->isoFormat('MMMM YYYY');
    }

    /**
     * Łowiska zakresu niepołączone z kontem, w których czeka propozycja połączenia (R17) — tylko tam jest co łączyć:
     * niepołączony rekord na zweryfikowany adres konta (`AnglerLinkProposals::forUser()`, zadanie 067).
     *
     * @param  Collection<int, FisheryAngler>  $proposals
     * @return list<array{fishery: Fishery, proposal: FisheryAngler}>
     */
    public static function unlinkedScope(PermitPurchase $permit, Collection $proposals): array
    {
        $byFishery = $proposals->keyBy('fishery_id');
        $unlinked = [];

        foreach ($permit->coveredFisheries as $fishery) {
            $proposal = $byFishery->get($fishery->getKey());

            if ($proposal instanceof FisheryAngler) {
                $unlinked[] = ['fishery' => $fishery, 'proposal' => $proposal];
            }
        }

        return $unlinked;
    }

    /**
     * Wyjaśnienie dla wędkarza, dlaczego rezygnacja nie jest możliwa — konto i strona z linku w mailu.
     * `null` = powód nie wymaga wyjaśnienia na stronie (przycisk po prostu znika).
     */
    public static function resignBlockedMessage(?PermitSaleProblem $problem): ?string
    {
        return match ($problem) {
            PermitSaleProblem::HasReservations => __('There are reservations on this permit. To cancel it, first cancel the reservations made with it — or contact the fishery.'),
            PermitSaleProblem::PaidOnline => __('The permit was paid online. To cancel it, contact the fishery.'),
            PermitSaleProblem::ValidityStarted => __('The permit is already valid. If you need to change it, contact the fishery.'),
            PermitSaleProblem::NotLive => __('The permit is no longer active. If you have questions, contact the fishery.'),
            default => null,
        };
    }

    /** Ostatni dzień, w którym można zrezygnować — dzień przed rozpoczęciem ważności. */
    public static function resignDeadline(PermitPurchase $permit): string
    {
        return $permit->valid_from->copy()->subDay()->format('d.m.Y');
    }

    private static function today(PermitPurchase $permit, ?CarbonImmutable $now): string
    {
        return CarbonImmutable::instance($now ?? now())
            ->setTimezone($permit->fishery?->timezoneName() ?? Fishery::DEFAULT_TIMEZONE)
            ->toDateString();
    }
}
