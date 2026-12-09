<?php

namespace App\Filament\Resources\ReservationResource;

use App\Enums\ReservationKind;
use App\Enums\SaleUnavailabilityReason;
use App\Models\Fishery;
use App\Models\Position;
use App\Services\AmountFormatter;
use App\Services\AnglerDetails;
use App\Services\DayOffer;
use App\Services\DayOfferVerdict;
use App\Services\FisheryAnglerResolver;
use App\Services\FishingDayCalendar;
use App\Services\Permits\DayPermitEntitlement;
use App\Services\Permits\PermitEntitlements;
use App\Services\StayDescription;
use App\Services\StayPriceExplanation;
use Carbon\CarbonImmutable;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * Podgląd oferty DNIA w formularzach rezerwacji panelu (zadanie 085) — dniówka i wejściówka; odpowiednik
 * `ReservationFormQuote` dla doby, z tymi samymi pytaniami formularza (`refused()`, `needsExceptionReason()`,
 * `occupied()`, `totalLabel()`, `html()`), więc pola powodu wyjątku i ceny uzgodnionej działają bez zmian.
 *
 * Składa odpowiedzi warstwy oferty dnia (`DayOffer`, pozwolenie z `PermitEntitlements::forDay()`) i rozbicie
 * (`StayPriceExplanation::ofDay()`); niczego nie liczy sam. Odmowa reguły sprzedaży dnia albo wymogu pozwolenia to
 * wyjątek z powodem (jak przy dobie), zajętość — twarda odmowa, brak stawki — cena uzgodniona. Przy odmowie cena
 * pochodzi wprost z cennika dnia (`DayOffer::priced()`), jak w ścieżce zapisu operatora (`DayBookingPricing`).
 *
 * Wyprzedzenie sprzedaży dnia (`day_sale_horizon_hours`) nie dotyczy panelu — operator wpisuje dzień dowolnie daleko,
 * bez odmowy i bez pola powodu (decyzja autora, 09.12.2026), tak jak ścieżka zapisu w kanale operatora.
 *
 * Rezerwacji dnia nie da się jeszcze zmienić (`BookingChange` odrzuca dni) — podgląd obsługuje wyłącznie nowy wpis.
 */
final readonly class DayFormQuote
{
    /**
     * @param  list<string>  $refusalLines
     */
    private function __construct(
        public ReservationKind $kind,
        public DayOfferVerdict $verdict,
        public ?StayPriceExplanation $explanation,
        public array $refusalLines,
        public DayPermitEntitlement $permit,
        public ?StayDescription $day,
        private ?string $currency,
    ) {}

    /**
     * @param  array<string, mixed>  $state  `kind`, `position_id` (dniówka), `starts_on` (dzień), `anglers`, `companions`,
     *                                       `fishery_angler_id`, `angler_email`
     * @param  Position|null  $loaded  stanowisko wczytane przez wołającego (siatka kalendarza) — tylko gdy to TO stanowisko
     */
    public static function for(Fishery $fishery, array $state, ?Position $loaded = null): ?self
    {
        $kind = ReservationKind::tryFrom((string) ($state['kind'] ?? ''));
        $date = self::date($state['starts_on'] ?? null);
        $anglers = (int) ($state['anglers'] ?? 0);
        $companions = max(0, (int) ($state['companions'] ?? 0));
        $position = $kind?->hasPosition() ? self::position($fishery, $state['position_id'] ?? null, $loaded) : null;

        if ($kind === null || ! $kind->isDay() || $date === null || $anglers < 1 || $anglers > 50 || $companions > 50
            || ($kind->hasPosition() && $position === null)) {
            return null;
        }

        $position?->setRelation('fishery', $fishery);

        try {
            $permit = PermitEntitlements::forDay(self::person($fishery, $state), (int) $fishery->getKey(), $date, $position);
            // Panel = kanał operatora i admina: wyprzedzenie sprzedaży dnia go nie wiąże — bez komunikatu (09.12.2026).
            $offer = new DayOffer($fishery, $position, holding: $permit->offerHolding(), holderEffect: $permit->holderEffect(), withHorizon: false);
            $verdict = $offer->offer($kind, $date, $anglers, $companions);
            $window = (new FishingDayCalendar($fishery))->daySaleWindowOn($date);
            $priced = $verdict->available || $window === null ? $verdict : $offer->priced($kind, $window, $anglers, $companions);
        } catch (Throwable) {
            return null;
        }

        return new self(
            $kind,
            $verdict,
            $priced->priceExplanation($permit->permit?->permit_name),
            self::refusalLines($permit, $verdict),
            $permit,
            StayDescription::forDay($fishery, $date, $kind),
            $fishery->currency?->name,
        );
    }

    /**
     * Odmowa, którą operator może przekroczyć wyjątkiem z powodem — reguła sprzedaży dnia albo wymóg pozwolenia
     * stanowiska. Zajętość (twarda) i brak stawki (cena uzgodniona) tu nie należą.
     */
    public function refused(): bool
    {
        return ($this->permit->refusal !== null || (! $this->verdict->available && $this->verdict->fromSaleRules))
            && ! $this->occupied();
    }

    /** Nowy wpis nie ma zapisanych wyjątków — każda odmowa do przekroczenia potrzebuje powodu. */
    public function needsExceptionReason(mixed $record = null): bool
    {
        return $this->refused();
    }

    /** Dzień nie ma usług dodatkowych (zadanie 084) — wyjątku usługi nie ma. */
    public function needsServiceException(): bool
    {
        return false;
    }

    public function occupied(): bool
    {
        return $this->verdict->reason?->isOccupancy() ?? false;
    }

    public function totalLabel(): ?string
    {
        return $this->explanation === null ? null : AmountFormatter::cents($this->explanation->totalInCents(), $this->currency);
    }

    /**
     * Termin dnia, cena z rozbiciem, pozwolenie i naruszone reguły — HTML dla komponentu `Text`.
     */
    public function html(): HtmlString
    {
        $parts = [];

        if ($this->explanation !== null) {
            $rows = '';

            // Ulga posiadacza to linia z kwotą ujemną (`StayPriceExplanation::ofDay()`).
            foreach ($this->explanation->stayLines as $line) {
                $rows .= self::row(e($line['label']), e(AmountFormatter::cents($line['cents'], $this->currency)));
            }

            $rows .= '<div class="flex justify-between gap-3 border-t border-gray-500/30 pt-1 font-semibold"><span>'.e(__('Total')).'</span><span data-quote-total>'
                .e((string) $this->totalLabel()).'</span></div>';

            $parts[] = '<div class="flex flex-col gap-0.5 text-sm" data-quote-breakdown>'.$rows.'</div>';
        } else {
            $parts[] = '<div class="text-sm">'.e(__('The fishery has no price for this day — set an agreed price.')).'</div>';
        }

        $used = $this->permit->permit;

        if ($used !== null) {
            $parts[] = '<div class="text-sm" data-quote-permit><strong>'.e(__('Permit')).':</strong> '
                .e($used->permit_name.' · '.__('No. :number', ['number' => $used->number])).'</div>';
        }

        if ($this->occupied()) {
            $parts[] = '<div class="rounded-lg border border-red-500/50 bg-red-500/10 p-2 text-sm" data-quote-occupied><strong>'
                .e((string) $this->verdict->reason?->label()).'</strong> '.e(__('Pick another day or another position.')).'</div>';
        } elseif ($this->refused()) {
            $parts[] = '<div class="rounded-lg border border-amber-500/50 bg-amber-500/10 p-2 text-sm" data-quote-refusal><strong>'
                .e(__('Outside the sale rules')).'</strong><ul class="list-disc ps-5">'
                .implode('', array_map(fn (string $line): string => '<li>'.e($line).'</li>', $this->refusalLines))
                .'</ul>'.e(__('You can still book it — give a reason; it is recorded as an exception.')).'</div>';
        }

        return new HtmlString(implode('', $parts));
    }

    /**
     * Naruszone reguły: odmowa z pozwolenia, potem odmowa oferty dnia (bez zajętości — ta ma własny komunikat).
     *
     * @return list<string>
     */
    private static function refusalLines(DayPermitEntitlement $permit, DayOfferVerdict $verdict): array
    {
        $lines = $permit->refusal === null ? [] : [(string) $permit->refusal->label()];
        $reason = $verdict->reason;

        if (! $verdict->available && $reason !== null && $reason !== SaleUnavailabilityReason::PermitHoldersOnly && ! $reason->isOccupancy()) {
            $lines[] = (string) $reason->label();
        }

        return $lines;
    }

    private static function position(Fishery $fishery, mixed $positionId, ?Position $loaded): ?Position
    {
        if (! is_numeric($positionId)) {
            return null;
        }

        if ($loaded !== null && (int) $loaded->getKey() === (int) $positionId && (int) $loaded->fishery_id === (int) $fishery->getKey()) {
            return $loaded;
        }

        // ⚠️ Stanowisko przychodzi od klienta — wyłącznie z TEGO łowiska.
        return Position::query()->where('fishery_id', $fishery->getKey())->whereKey((int) $positionId)->first();
    }

    /**
     * Osoba wędkarza (ADR-034), dla której liczą się pozwolenia — `null`, gdy łowisko jeszcze jej nie zna.
     *
     * @param  array<string, mixed>  $state
     */
    private static function person(Fishery $fishery, array $state): ?int
    {
        $angler = filled($state['fishery_angler_id'] ?? null)
            ? ReservationFormSubmission::findAngler($fishery, $state['fishery_angler_id'])
            : FisheryAnglerResolver::known(new AnglerDetails('', is_string($state['angler_email'] ?? null) ? $state['angler_email'] : null), (int) $fishery->getKey());

        return $angler?->organization_angler_id;
    }

    private static function row(string $label, string $amount): string
    {
        return '<div class="flex justify-between gap-3"><span>'.$label.'</span><span>'.$amount.'</span></div>';
    }

    private static function date(mixed $value): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}/', $value) !== 1) {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat('Y-m-d', substr($value, 0, 10))?->toDateString();
        } catch (Throwable) {
            return null;
        }
    }
}
