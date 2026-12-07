<?php

namespace App\Services;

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
 * jednostki × liczba i sumę. Korzystają z niego dymek kalendarza portalu
 * (`PortalCalendar`) i oba formularze rezerwacji panelu.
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

            $label = match (true) {
                $item->kind === PriceRuleKind::Surcharge => (string) ($item->label ?: __('Surcharge')),
                $item->role === ParticipantRole::Companion => __('Companion'),
                default => __('Angler'),
            };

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

    public function totalInCents(): int
    {
        return $this->stayTotalInCents + $this->servicesTotalInCents;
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

        $label = $breakdown->holderMode === HolderPriceMode::Waived
            ? __('Permit holder — position fee waived')
            : __('Permit holder — position fee reduced');

        return [['label' => $label.(filled($permitName) ? ' ('.$permitName.')' : ''), 'cents' => -$cents]];
    }

    private static function nights(int $count): string
    {
        return trans_choice(':count night|:count nights', $count, ['count' => $count]);
    }
}
