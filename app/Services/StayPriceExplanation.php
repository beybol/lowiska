<?php

namespace App\Services;

use App\Enums\DayHolderEffect;
use App\Enums\HolderPriceMode;
use App\Enums\ParticipantRole;
use App\Enums\PriceRuleKind;
use App\Enums\ServiceBillingUnit;

/**
 * Rozbicie ceny pobytu do pokazania człowiekowi — JEDNO miejsce składania (zadanie 047, B2).
 *
 * Z rozbicia warstwy oferty (`StayPriceBreakdown`) i wyceny usług (`StayServicesQuote`) składa linie:
 * opłatę rezerwacyjną × doby, stawka × osoby × doby, osoba towarzysząca (tylko płatna), dopłaty pod nazwami
 * z cennika, zniżkę posiadacza pozwolenia (kwota ujemna, zadanie 060), obniżkę przedsprzedażową, usługi według
 * jednostki × liczba i sumę. Korzystają z niego panel zaznaczenia w kalendarzu portalu
 * (`PortalSelectionPanel`) i oba formularze rezerwacji panelu.
 *
 * ⚠️ **Nazwa składnika ceny ma tu jeden dom (zadanie 080, R290):** `componentLabel()`, `holderLabel()`
 * i `discountLabel()`. Rozbicie „doba po dobie" z zamrożonych warunków (`AnglerReservationView::priceLines()` —
 * konfigurator, podsumowanie, „Moje rezerwacje") bierze nazwy stąd, więc ten sam składnik nie nazywa się inaczej
 * na kolejnym ekranie zakupu. Etykieta stawki z cennika (`price_rules.label`) NIE jest nazwą składnika dla wędkarza.
 *
 * ⚠️ Kwoty w groszach — formatowanie należy do widoku (portal i panel formatują inaczej). Klasa niczego
 * nie liczy od nowa: sumy pochodzą z rozbicia i wyceny, tu się je tylko grupuje. Warstwa oferty nie
 * przejmuje prezentacji (granica ADR-015).
 */
final readonly class StayPriceExplanation
{
    /**
     * @param  list<array{label: string, cents: int}>  $stayLines
     * @param  list<array{label: string, cents: int}>  $serviceLines
     */
    private function __construct(
        public array $stayLines,
        public int $discountInCents,
        public int $stayTotalInCents,
        public array $serviceLines,
        public int $servicesTotalInCents,
    ) {}

    /**
     * @param  string|null  $permitName  nazwa pozwolenia, z którego idzie zniżka posiadacza (zadanie 064) — dopisek linii
     */
    public static function of(StayPriceBreakdown $breakdown, ?StayServicesQuote $services = null, ?string $permitName = null): self
    {
        $groups = [];

        foreach ($breakdown->items() as $item) {
            // Osoba towarzysząca bezpłatna nie jest pozycją rachunku.
            if ($item->role === ParticipantRole::Companion && $item->amountInCents() === 0) {
                continue;
            }

            $label = self::componentLabel($item->role, $item->kind, $item->label);

            $key = $label.'|'.$item->amountPerPersonInCents;
            $groups[$key]['label'] = $label;
            $groups[$key]['people'] = max($groups[$key]['people'] ?? 0, $item->people);
            $groups[$key]['nights'] = ($groups[$key]['nights'] ?? 0) + 1;
            $groups[$key]['total'] = ($groups[$key]['total'] ?? 0) + $item->amountInCents();
        }

        $stayLines = array_map(fn (array $group): array => [
            'label' => $group['label'].($group['people'] > 1 ? ' × '.$group['people'] : '').' × '.self::nights($group['nights']),
            'cents' => (int) $group['total'],
        ], array_values($groups));

        // Opłata rezerwacyjna przed opłatą stanowiskową, zniżka posiadacza po niej (zadanie 060, R4 — wariant A).
        $stayLines = array_merge(self::reservationFeeLines($breakdown), $stayLines, self::holderLines($breakdown, $permitName));

        $serviceLines = [];

        foreach ($services?->chosen() ?? [] as $line) {
            $label = $line->service->name.($line->quantity > 1 ? ' × '.$line->quantity : '');

            if ($line->unit === ServiceBillingUnit::PerNight) {
                $label .= ' × '.self::nights($line->nights);
            }

            $serviceLines[] = ['label' => $label, 'cents' => $line->amountInCents()];
        }

        return new self(
            $stayLines,
            $breakdown->discountInCents(),
            $breakdown->totalInCents(),
            $serviceLines,
            $services?->totalInCents() ?? 0,
        );
    }

    /**
     * Rozbicie ceny DNIA — dniówki albo wejściówki (zadanie 084): opłata rezerwacyjna, łowiący × osoby, osoba
     * towarzysząca (tylko płatna) i ulga posiadacza pozwolenia (kwota ujemna). Bez dób i bez obniżki przedsprzedażowej.
     * Te same nazwy składników co pobyt (`componentLabel()`), więc ekran obsługuje oba jednym kodem.
     *
     * @param  string|null  $permitName  nazwa pozwolenia, z którego idzie ulga — dopisek linii
     */
    public static function ofDay(DayPriceBreakdown $breakdown, ?string $permitName = null): self
    {
        $lines = [];

        if ($breakdown->reservationFeeInCents > 0) {
            $lines[] = ['label' => __('Reservation fee'), 'cents' => $breakdown->reservationFeeInCents];
        }

        $lines[] = ['label' => self::people(self::componentLabel(ParticipantRole::Angler, PriceRuleKind::Rate), $breakdown->anglers), 'cents' => $breakdown->anglersInCents()];

        if ($breakdown->companionsInCents() > 0) {
            $lines[] = ['label' => self::people(self::componentLabel(ParticipantRole::Companion, PriceRuleKind::Rate), $breakdown->companions), 'cents' => $breakdown->companionsInCents()];
        }

        if ($breakdown->holderDiscountInCents > 0) {
            $lines[] = ['label' => self::dayHolderLabel($breakdown->holderEffect, $permitName), 'cents' => -$breakdown->holderDiscountInCents];
        }

        return new self($lines, 0, $breakdown->totalInCents(), [], 0);
    }

    public function totalInCents(): int
    {
        return $this->stayTotalInCents + $this->servicesTotalInCents;
    }

    /** „Posiadacz pozwolenia — bez opłat" albo „… cena łowiącego zniesiona" (dzień, zadanie 084), z nazwą pozwolenia. */
    public static function dayHolderLabel(?DayHolderEffect $effect, ?string $permitName = null): string
    {
        $label = $effect === DayHolderEffect::Waived
            ? __('Permit holder — no charges')
            : __('Permit holder — angler price waived');

        return $label.(filled($permitName) ? ' ('.$permitName.')' : '');
    }

    /** Nazwa pozycji pobytu: dopłata pod nazwą z cennika, stawka pod rolą uczestnika („Łowiący", „Osoba towarzysząca"). */
    public static function componentLabel(ParticipantRole $role, PriceRuleKind $kind, ?string $label = null): string
    {
        return match (true) {
            $kind === PriceRuleKind::Surcharge => (string) ($label ?: __('Surcharge')),
            $role === ParticipantRole::Companion => __('Companion'),
            default => __('Angler'),
        };
    }

    /** „Posiadacz pozwolenia — opłata stanowiskowa zniesiona" albo „… obniżona", z nazwą pozwolenia, gdy jest znana. */
    public static function holderLabel(?HolderPriceMode $mode, ?string $permitName = null): string
    {
        $label = $mode === HolderPriceMode::Waived
            ? __('Permit holder — position fee waived')
            : __('Permit holder — position fee reduced');

        return $label.(filled($permitName) ? ' ('.$permitName.')' : '');
    }

    public static function discountLabel(): string
    {
        return __('Presale discount');
    }

    /**
     * „Opłata rezerwacyjna × 3 doby" — jedna linia na pobyt, bo kwota jest ta sama w każdej dobie.
     *
     * @return list<array{label: string, cents: int}>
     */
    private static function reservationFeeLines(StayPriceBreakdown $breakdown): array
    {
        $cents = $breakdown->reservationFeeInCents();

        return $cents > 0
            ? [['label' => __('Reservation fee').' × '.self::nights(count($breakdown->nights)), 'cents' => $cents]]
            : [];
    }

    /**
     * „Posiadacz pozwolenia — opłata stanowiskowa zniesiona" z kwotą ujemną (R4). Brak linii, gdy zniżki nie było.
     *
     * @return list<array{label: string, cents: int}>
     */
    private static function holderLines(StayPriceBreakdown $breakdown, ?string $permitName): array
    {
        $cents = $breakdown->holderDiscountInCents();

        if ($cents <= 0) {
            return [];
        }

        return [['label' => self::holderLabel($breakdown->holderMode, $permitName), 'cents' => -$cents]];
    }

    private static function people(string $label, int $people): string
    {
        return $label.($people > 1 ? ' × '.$people : '');
    }

    private static function nights(int $count): string
    {
        return trans_choice(':count night|:count nights', $count, ['count' => $count]);
    }
}
