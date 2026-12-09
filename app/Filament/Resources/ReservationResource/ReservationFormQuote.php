<?php

namespace App\Filament\Resources\ReservationResource;

use App\Enums\PermitHolding;
use App\Enums\SaleUnavailabilityReason;
use App\Models\Fishery;
use App\Models\Position;
use App\Models\Reservation;
use App\Services\AmountFormatter;
use App\Services\AnglerDetails;
use App\Services\Booking\BookingChange;
use App\Services\Booking\BookingExceptions;
use App\Services\FisheryAnglerResolver;
use App\Services\Permits\PermitEntitlement;
use App\Services\Permits\PermitEntitlements;
use App\Services\StayOffer;
use App\Services\StayOfferVerdict;
use App\Services\StayPriceExplanation;
use App\Services\StayPricing;
use App\Services\StayServicesQuote;
use Carbon\CarbonImmutable;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * Podgląd oferty w formularzach rezerwacji panelu (zadanie 047, B1/B2/B6) — krótkim w kalendarzu,
 * pełnym C, szybkiej i pełnej edycji. Składa odpowiedzi warstwy oferty (`StayOffer`) i rozbicie
 * (`StayPriceExplanation`); niczego nie liczy sam.
 *
 * - **Odmowa oferty** (`refused()`) — formularz pokazuje wtedy listę naruszonych reguł i dopiero wtedy
 *   pole powodu wyjątku (B1). Przy odmowie cena pochodzi wprost z cennika, jak w ścieżce zapisu operatora.
 * - **Usługa niedostępna** (`needsServiceException()`) — nieoferowana albo bez cechy: wyjątek z powodem.
 *   Brak egzemplarzy (`stockProblem()`) wyjątku nie ma — tylko ostrzeżenie przed odmową zapisu.
 *
 * - **Pozwolenie** (zadanie 064) — z którego pozwolenia skorzysta wędkarz i ile limitu zostanie (`permitHtml()`); odmowa
 *   z wymogu pozwolenia stanowiska albo z limitu dołącza do listy naruszonych reguł i też jest wyjątkiem z powodem (R2).
 *   Wędkarz: rezerwacji przy edycji, wybrany z listy albo znany łowisku po adresie e-mail (`FisheryAnglerResolver::known()`).
 *
 * ⚠️ Przy edycji własne sloty rezerwacji nie są zajętością: podgląd pomija je tak samo, jak ścieżka zapisu
 * zwalnia je przed sprawdzeniem (`ReservationBooking::write()`).
 */
final readonly class ReservationFormQuote
{
    /**
     * @param  list<string>  $refusalLines
     * @param  list<string>  $serviceWarnings
     * @param  array<string, mixed>|null  $keptPermit  pozwolenie z warunków (`ReservationTermsSnapshot::permit()`), gdy zmiana je zostawia
     */
    private function __construct(
        public StayOfferVerdict $verdict,
        public ?StayPriceExplanation $explanation,
        public StayServicesQuote $services,
        public array $refusalLines,
        public array $serviceWarnings,
        private bool $serviceException,
        private bool $stock,
        private ?string $currency,
        public ?PermitEntitlement $permit = null,
        private ?array $keptPermit = null,
        private bool $keepsPermit = false,
    ) {}

    /**
     * @param  array<string, mixed>  $state  `position_id`, `starts_on`, `nights`, `anglers`, `companions`, `services`,
     *                                       `fishery_angler_id`, `angler_email`
     * @param  Position|null  $loaded  stanowisko już wczytane przez wołającego (siatka kalendarza, ze slotami od początku okna) —
     *                                 użyte tylko, gdy to TO stanowisko i TO łowisko; inaczej odczyt z bazy jak zawsze
     *
     * Zmiana `$existing`, która zostawia cenę (`BookingChange::keepsPriceOf()` — ta sama reguła co zapis, z usługami po
     * wycenie): pozwolenie z warunków zostaje, a jego wymogu i limitu nie sprawdza się drugi raz.
     */
    public static function for(Fishery $fishery, array $state, ?Reservation $existing = null, ?Position $loaded = null): ?self
    {
        $position = self::position($fishery, $state['position_id'] ?? null, $loaded);
        $startsOn = self::date($state['starts_on'] ?? null);
        $nights = (int) ($state['nights'] ?? 0);
        $anglers = (int) ($state['anglers'] ?? 0);
        $companions = max(0, (int) ($state['companions'] ?? 0));

        if ($position === null || $startsOn === null || $nights < 1 || $nights > 365 || $anglers < 1 || $anglers > 50 || $companions > 50) {
            return null;
        }

        $position->setRelation('fishery', $fishery);

        if ($existing !== null) {
            // `exceptReservation()`, nie `!=`: blokady zakupu online nie mają rezerwacji i muszą zostać (zadanie 074, R112).
            $position->setRelation('reservationSlots', $position->reservationSlots()->exceptReservation((int) $existing->getKey())->get());
        }

        try {
            // Pozwolenie — ta sama reguła co ścieżka zapisu (`PermitEntitlements`), bez blokad (podgląd).
            $permit = PermitEntitlements::resolve(self::person($fishery, $state, $existing), $position, $startsOn, $nights, $existing?->getKey());
            // Wycena usług przed decyzją o pozwoleniu, jak w zapisie — zależy tylko od rodzajów pozwoleń.
            $services = (new StayOffer($position, heldPermitIds: $permit->heldPermitIds, unpaidPermitIds: $permit->unpaidPermitIds))
                ->services($startsOn, $nights, ReservationFormSubmission::services((array) ($state['services'] ?? [])), $existing?->getKey());
            $keepsPermit = $existing !== null
                && BookingChange::keepsPriceOf($existing, (int) $position->getKey(), $startsOn, $nights, $anglers, $companions, $services);
            $kept = $keepsPermit ? $existing->terms?->permit : null;
            $holding = $keepsPermit ? PermitHolding::of($kept !== null) : $permit->offerHolding();
            $verdict = (new StayOffer($position, holding: $holding, heldPermitIds: $permit->heldPermitIds, unpaidPermitIds: $permit->unpaidPermitIds))->offer($startsOn, $nights, $anglers, $companions);
            $breakdown = $verdict->available
                ? $verdict->breakdown
                : (new StayPricing($position, null, $holding->isHolder()))->breakdown($startsOn, $nights, $anglers, $companions);
        } catch (Throwable) {
            return null;
        }

        [$warnings, $serviceException, $stock] = self::serviceWarnings($services);
        $permitName = $keepsPermit ? ($kept['name'] ?? null) : $permit->usedPermit()?->permit_name;

        return new self(
            $verdict,
            $breakdown !== null && $breakdown->isPriced() ? StayPriceExplanation::of($breakdown, $services, $permitName) : null,
            $services,
            self::refusalLines($fishery, $keepsPermit ? null : $permit, $verdict),
            $warnings,
            $serviceException,
            $stock,
            $fishery->currency?->name,
            $permit,
            $kept,
            $keepsPermit,
        );
    }

    /**
     * Stanowisko łowiska z formularza — wczytane przez wołającego, gdy to TO stanowisko i TO łowisko.
     */
    private static function position(Fishery $fishery, mixed $positionId, ?Position $loaded): ?Position
    {
        if (! is_numeric($positionId)) {
            return null;
        }

        if ($loaded !== null && (int) $loaded->getKey() === (int) $positionId && (int) $loaded->fishery_id === (int) $fishery->getKey()) {
            return $loaded;
        }

        return Position::query()->where('fishery_id', $fishery->getKey())->whereKey((int) $positionId)->first();
    }

    /**
     * Ostrzeżenia o wybranych usługach, czy któraś wymaga wyjątku i czy brakuje egzemplarzy.
     *
     * @return array{0: list<string>, 1: bool, 2: bool}
     */
    private static function serviceWarnings(StayServicesQuote $services): array
    {
        $warnings = [];
        $serviceException = false;
        $stock = false;

        foreach ($services->chosen() as $line) {
            if ($line->warnings() !== []) {
                $warnings[] = $line->service->name.': '.implode('; ', $line->warnings());
            }

            $serviceException = $serviceException || ! $line->isAvailable();
            $stock = $stock || $line->exceedsStock();
        }

        foreach ($services->unknownServiceIds as $id) {
            $warnings[] = __('Service #:id is not available in this fishery.', ['id' => $id]);
        }

        return [$warnings, $serviceException, $stock];
    }

    /**
     * Naruszone reguły do pokazania operatorowi: odmowa z pozwolenia (zadanie 064), potem odmowa oferty.
     *
     * @return list<string>
     */
    private static function refusalLines(Fishery $fishery, ?PermitEntitlement $permit, StayOfferVerdict $verdict): array
    {
        $refusal = $permit?->refusal === null ? [] : [(string) $permit->refusal->label()];

        if ($verdict->available) {
            return $refusal;
        }

        $reason = $verdict->reason ?? SaleUnavailabilityReason::NoPriceDefined;
        // Operator dostaje wskazanie progu z ustawień — sama etykieta odmowy nie mówi, ile wolno.
        $refusal[] = $reason === SaleUnavailabilityReason::StayTooLong && $fishery->max_nights !== null
            ? trans_choice('The reservation is longer than :count day set as the maximum reservation length.|The reservation is longer than :count days set as the maximum reservation length.', (int) $fishery->max_nights, ['count' => (int) $fishery->max_nights])
            : (string) $reason->label();

        if ($verdict->sellability?->bundleFirstDay !== null && $verdict->sellability->bundleLastDay !== null) {
            $refusal[] = __('The whole bundle runs :from–:to.', [
                'from' => $verdict->sellability->bundleFirstDay->format('d.m'),
                'to' => $verdict->sellability->bundleLastDay->format('d.m'),
            ]);
        }

        return $refusal;
    }

    /**
     * Osoba wędkarza (ADR-034), dla której liczą się pozwolenia — `null`, gdy łowisko jeszcze jej nie zna.
     *
     * @param  array<string, mixed>  $state
     */
    private static function person(Fishery $fishery, array $state, ?Reservation $existing): ?int
    {
        $angler = $existing !== null
            ? $existing->angler
            : (filled($state['fishery_angler_id'] ?? null)
                ? ReservationFormSubmission::findAngler($fishery, $state['fishery_angler_id'])
                : FisheryAnglerResolver::known(new AnglerDetails('', is_string($state['angler_email'] ?? null) ? $state['angler_email'] : null), (int) $fishery->getKey()));

        return $angler?->organization_angler_id;
    }

    /**
     * Oferta odmówiła z powodu, który operator może przekroczyć wyjątkiem z powodem (B1) — reguła sprzedaży,
     * blokada, wycofanie. Zajętość i brak ceny tu nie należą: pierwszej nie omija nikt, drugą zastępuje
     * cena uzgodniona (`ReservationBooking::write()`).
     */
    public function refused(): bool
    {
        return ($this->permitRefusal() !== null || (! $this->verdict->available && $this->verdict->sellability !== null))
            && ! $this->occupied();
    }

    /** Odmowa z pozwolenia — żadna, gdy zmiana zostawia pozwolenie z warunków (`$keepsPermit`). */
    private function permitRefusal(): ?SaleUnavailabilityReason
    {
        return $this->keepsPermit ? null : $this->permit?->refusal;
    }

    /**
     * Czy odmowę trzeba uzasadnić NOWYM powodem — ta sama reguła co zapis (`BookingExceptions`): wyjątek od tej samej
     * reguły przenosi się z warunków, wyjątek od innej nie. Zmiana, która zostawia cenę, nie sprawdza pozwolenia
     * drugi raz (`BookingChange::keepsPrice()`).
     */
    public function needsExceptionReason(?Reservation $record): bool
    {
        if (! $this->refused()) {
            return false;
        }

        $exceptions = new BookingExceptions($record?->terms->exceptions ?? []);
        $permitRefusal = $this->permitRefusal();

        if ($permitRefusal !== null && $exceptions->forPermit($permitRefusal, null, null) === null) {
            return true;
        }

        $sale = $this->verdict->sellability;

        return ! $this->verdict->available && $sale !== null && $this->verdict->reason !== null
            && $exceptions->forSale($this->verdict->reason, null, null, $sale->day?->startsOn) === null;
    }

    /** Termin zajęty przez inną rezerwację albo trzymany przez zakup online — twarda odmowa, bez wyjątku (ADR-025, 074). */
    public function occupied(): bool
    {
        return $this->verdict->reason?->isOccupancy() ?? false;
    }

    public function needsServiceException(): bool
    {
        return $this->serviceException;
    }

    public function stockProblem(): bool
    {
        return $this->stock;
    }

    /** Suma do pokazania — `null`, gdy cennik nie wycenia pobytu. */
    public function totalLabel(): ?string
    {
        return $this->explanation === null ? null : AmountFormatter::cents($this->explanation->totalInCents(), $this->currency);
    }

    /**
     * Cena z rozbiciem, naruszone reguły i ostrzeżenia o usługach — HTML dla komponentu `Text`.
     */
    public function html(): HtmlString
    {
        $parts = [];

        if ($this->explanation !== null) {
            $rows = '';

            foreach ($this->explanation->stayLines as $line) {
                $rows .= self::row(e($line['label']), e(AmountFormatter::cents($line['cents'], $this->currency)));
            }

            if ($this->explanation->discountInCents > 0) {
                $rows .= self::row(e(StayPriceExplanation::discountLabel()), '−'.e(AmountFormatter::cents($this->explanation->discountInCents, $this->currency)));
            }

            foreach ($this->explanation->serviceLines as $line) {
                $rows .= self::row(e($line['label']), e(AmountFormatter::cents($line['cents'], $this->currency)));
            }

            $rows .= '<div class="flex justify-between gap-3 border-t border-gray-500/30 pt-1 font-semibold"><span>'.e(__('Total')).'</span><span data-quote-total>'
                .e((string) $this->totalLabel()).'</span></div>';

            $parts[] = '<div class="flex flex-col gap-0.5 text-sm" data-quote-breakdown>'.$rows.'</div>';
        } else {
            $parts[] = '<div class="text-sm">'.e(__('The price list does not price this stay — set an agreed price.')).'</div>';
        }

        $parts[] = $this->permitHtml();

        if ($this->occupied()) {
            $parts[] = '<div class="rounded-lg border border-red-500/50 bg-red-500/10 p-2 text-sm" data-quote-occupied><strong>'
                .e((string) $this->verdict->reason?->label()).'</strong> '.e(__('Pick other nights or another position.')).'</div>';
        } elseif ($this->refused()) {
            $parts[] = '<div class="rounded-lg border border-amber-500/50 bg-amber-500/10 p-2 text-sm" data-quote-refusal><strong>'
                .e(__('Outside the sale rules')).'</strong><ul class="list-disc ps-5">'
                .implode('', array_map(fn (string $line): string => '<li>'.e($line).'</li>', $this->refusalLines))
                .'</ul>'.e(__('You can still book it — give a reason; it is recorded as an exception.')).'</div>';
        }

        if ($this->serviceWarnings !== []) {
            $parts[] = '<div class="rounded-lg border border-amber-500/50 bg-amber-500/10 p-2 text-sm" data-quote-services><strong>'
                .e(__('Unavailable services')).'</strong><ul class="list-disc ps-5">'
                .implode('', array_map(fn (string $line): string => '<li>'.e($line).'</li>', $this->serviceWarnings))
                .'</ul>'
                .($this->stock ? e(__('Not enough units left — this can not be saved; lower the quantity or pick other nights.')).' ' : '')
                .($this->serviceException ? e(__('A service unavailable on this position can be added as an exception with a reason.')) : '')
                .'</div>';
        }

        return new HtmlString(implode('', $parts));
    }

    /**
     * „Pozwolenie: Sezon 2027 nr 2027/0042 · po tej rezerwacji zostanie: 2 naraz · 07.2027: 5 dób" (zadanie 064, R5 —
     * wynik reguły doboru, bez wyboru ręcznego). Pusto, gdy rezerwacja idzie bez pozwolenia.
     */
    private function permitHtml(): string
    {
        if ($this->keepsPermit) {
            return $this->keptPermit === null ? '' : '<div class="text-sm" data-quote-permit><strong>'.e(__('Permit')).':</strong> '
                .e($this->keptPermit['name'].' · '.__('No. :number', ['number' => $this->keptPermit['number']]))
                .'<br><span class="opacity-70">'.e(__('Kept from the reservation: the position, dates, party and services do not change.')).'</span></div>';
        }

        $used = $this->permit?->usedPermit();
        $unpaid = $this->permit?->unpaid;

        // Pozwolenie jest, ale nieopłacone (087, R82): bez uprawnień — operator widzi, że brakuje wpłaty, nie pozwolenia.
        if ($used === null && $unpaid !== null) {
            return '<div class="text-sm" data-quote-permit-unpaid><strong>'.e(__('Permit')).':</strong> '
                .e($unpaid->permit_name.' · '.__('No. :number', ['number' => $unpaid->number]))
                .'<br><span class="opacity-70">'.e(__('Unpaid — the permit gives no rights until it is paid.')).'</span></div>';
        }

        if ($used === null) {
            return '';
        }

        $limits = [];
        $remaining = $this->permit->permit !== null ? $this->permit->remaining : null;

        if ($remaining !== null && $remaining['active'] !== null) {
            $limits[] = trans_choice(':count at a time|:count at a time', max(0, $remaining['active']), ['count' => max(0, $remaining['active'])]);
        }

        foreach ($remaining['months'] ?? [] as $month => $nights) {
            $limits[] = CarbonImmutable::createFromFormat('Y-m', $month)?->format('m.Y').': '.trans_choice(':count night|:count nights', max(0, $nights), ['count' => max(0, $nights)]);
        }

        return '<div class="text-sm" data-quote-permit><strong>'.e(__('Permit')).':</strong> '
            .e($used->permit_name.' · '.__('No. :number', ['number' => $used->number]))
            .($limits === [] ? '' : '<br><span class="opacity-70">'.e(__('Left after this reservation')).': '.e(implode(' · ', $limits)).'</span>')
            .'</div>';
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
