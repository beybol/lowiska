<?php

namespace App\Services\Permits;

use App\Enums\AnglerDataField;
use App\Enums\CancellationReason;
use App\Enums\ConfirmationSource;
use App\Enums\PermitPurchaseStatus;
use App\Enums\PermitSaleProblem;
use App\Models\Fishery;
use App\Models\FisheryAngler;
use App\Models\LongTermPermit;
use App\Models\Organization;
use App\Models\PermitPurchase;
use App\Models\User;
use App\Services\AnglerDataSharing;
use App\Services\AnglerPhotos;
use App\Services\FisheryAnglerResolver;
use App\Services\PortalRoutes;
use App\Services\WriteTransaction;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * JEDYNA ścieżka zapisu pozwoleń wędkarzy (zadanie 062, ADR-033): wpis, potwierdzenie, anulacja i zwrot,
 * „Do kontaktu". Reguły: `docs/conventions/pozwolenia-wedkarzy.md`.
 *
 * Wpis: transakcja → blokada wiersza RODZAJU pozwolenia (`lockForUpdate`) → reguły (aktywny rodzaj obejmujący
 * łowisko sprzedaży, koniec sezonu, limit sprzedaży) → przy pozwoleniu dla dziecka blokada pozwoleń OPIEKUNA →
 * relacja wędkarza z łowiskiem (`FisheryAnglerResolver::resolve()`, blokada po adresie) → „jedno na osobę" →
 * blokada wiersza ORGANIZACJI → numer → zapis z zamrożonym zakresem.
 *
 * ⚠️ Blokada rodzaju szereguje każdy wpis tego rodzaju, więc limit i „jedno na osobę" liczone pod nią są prawdziwe
 * także przy równoległych zapisach. Blokada organizacji szereguje numerację (automat i numer ręczny dzielą
 * przestrzeń `unique(organization_id, number)`).
 *
 * ⚠️ Kolejność blokad: rodzaj → pozwolenia opiekuna → relacja wędkarza → organizacja. Pozwolenia PRZED relacją, jak
 * w zapisie rezerwacji (`ReservationBooking::write()`: pozwolenia-kandydaci w kroku 4a, relacja w kroku 8) —
 * odwrotna kolejność zakleszczała równoległą sprzedaż pozwolenia dziecka i rezerwację tego samego wędkarza.
 *
 * ⚠️ Serwis nie wysyła maili — prośbę o potwierdzenie albo powiadomienie wysyła wołający po zatwierdzeniu zapisu
 * (`PermitLinking::requestConfirmation()`), jak przy rezerwacjach.
 */
final class PermitSale
{
    public function sell(PermitSaleRequest $request): PermitSaleOutcome
    {
        if ($request->agreedPriceCents !== null && trim((string) $request->agreedPriceReason) === '') {
            return PermitSaleOutcome::refused(PermitSaleProblem::AgreedPriceReasonRequired);
        }

        return $this->attempt(fn (): PermitPurchase => $this->write($request));
    }

    public function confirm(PermitPurchase $purchase, ConfirmationSource $source): PermitSaleOutcome
    {
        return $this->attempt(function () use ($purchase, $source): PermitPurchase {
            $locked = $this->locked($purchase);

            if (! $locked->isLive()) {
                throw new PermitSaleRefused(PermitSaleProblem::NotLive);
            }

            if ($locked->status === PermitPurchaseStatus::Pending) {
                $locked->update([
                    'status' => PermitPurchaseStatus::Active,
                    'confirmed_at' => CarbonImmutable::now(),
                    'confirmation_source' => $source,
                ]);
            }

            return $locked;
        });
    }

    /**
     * Anulacja (`Cancelled`, bez wpłaty) albo zwrot (`Refunded`, wpłata oddana poza systemem) — wyłącznie przed
     * dniem rozpoczęcia ważności (062, R3). Wyjątek: pozwolenie już anulowane (np. rezygnacja wędkarza) można
     * w każdej chwili oznaczyć jako zwrócone — to zapis rozliczenia, nie zmiana ważności.
     */
    public function cancel(
        PermitPurchase $purchase,
        PermitPurchaseStatus $to,
        CancellationReason $reason,
        ?User $actor = null,
        ?string $message = null,
        bool $needsContact = false,
    ): PermitSaleOutcome {
        if (! in_array($to, [PermitPurchaseStatus::Cancelled, PermitPurchaseStatus::Refunded], true)) {
            throw new \InvalidArgumentException('A permit can only be cancelled or refunded.');
        }

        return $this->attempt(function () use ($purchase, $to, $reason, $actor, $message, $needsContact): PermitPurchase {
            $locked = $this->locked($purchase);

            if ($to === PermitPurchaseStatus::Refunded && $locked->status === PermitPurchaseStatus::Cancelled) {
                $locked->update(['status' => PermitPurchaseStatus::Refunded]);

                return $locked;
            }

            $this->assertWithdrawable($locked);
            $this->withdrawWithChildren($locked, $to, $reason, $actor, $message, $needsContact);

            return $locked;
        });
    }

    /**
     * Rezygnacja wędkarza (link z maila 062 i konto 068) — anulacja z „Do kontaktu", bo zwrot rozlicza łowisko poza
     * systemem. Reguła `PermitPurchase::anglerResignProblem()` sprawdzana ponownie POD blokadą wiersza pozwolenia:
     * zapis rezerwacji blokuje pozwolenia-kandydatów przed zapisem (`ReservationBooking`, krok 4a), więc rezerwacja zapisana
     * równolegle albo czeka na tę blokadę, albo jest już widoczna (READ COMMITTED) i rezygnacja odmawia (R84).
     */
    public function resignByAngler(PermitPurchase $purchase, ?string $message = null): PermitSaleOutcome
    {
        return $this->attempt(function () use ($purchase, $message): PermitPurchase {
            $locked = $this->locked($purchase);
            $problem = $locked->anglerResignProblem();

            if ($problem !== null) {
                throw new PermitSaleRefused($problem);
            }

            $this->withdrawWithChildren($locked, PermitPurchaseStatus::Cancelled, CancellationReason::Angler, null, $message, true);

            return $locked;
        });
    }

    /** Anulacja albo zwrot zablokowanego pozwolenia razem z zależnymi pozwoleniami dzieci (`PermitGuardians`). */
    private function withdrawWithChildren(PermitPurchase $locked, PermitPurchaseStatus $to, CancellationReason $reason, ?User $actor, ?string $message, bool $needsContact): void
    {
        $now = CarbonImmutable::now();
        // Zależne pozwolenia dzieci ustalone PRZED zmianą opiekuna — po niej opiekun nie jest już żywy.
        $children = PermitGuardians::dependentChildren($locked, lock: true);

        $this->withdraw($locked, $to, $reason, $actor, filled($message) ? $message : null, $needsContact, $now);

        // Anulacja kaskadowa (przegląd 058–064): dzieci tracą wymagane pozwolenie opiekuna. Komunikat jest dla
        // wędkarza, więc w języku portalu (jak maile, `PortalRoutes::DEFAULT_LOCALE`), nie w języku sesji operatora.
        $childMessage = __('Cancelled together with the guardian permit :number.', ['number' => $locked->number], PortalRoutes::DEFAULT_LOCALE);

        foreach ($children as $child) {
            $this->withdraw($child, $to, $reason, $actor, $childMessage, $needsContact, $now);
        }
    }

    /** Wędkarza trzeba powiadomić inną drogą — brak adresu, błąd wysyłki, „To nie ja". */
    public function markNeedsContact(PermitPurchase $purchase): void
    {
        $purchase->update(['needs_contact_at' => CarbonImmutable::now(), 'contacted_at' => null]);
    }

    /** „Oznacz jako załatwione" na liście „Do kontaktu". */
    public function markContacted(PermitPurchase $purchase): void
    {
        $purchase->update(['contacted_at' => CarbonImmutable::now()]);
    }

    /**
     * @param  callable(): PermitPurchase  $operation
     */
    private function attempt(callable $operation): PermitSaleOutcome
    {
        try {
            return PermitSaleOutcome::succeeded(WriteTransaction::run($operation));
        } catch (PermitSaleRefused $refusal) {
            return PermitSaleOutcome::refused($refusal->problem);
        }
    }

    private function write(PermitSaleRequest $request): PermitPurchase
    {
        $fishery = $request->fishery;
        $permit = LongTermPermit::query()->whereKey($request->permit->getKey())->lockForUpdate()->first()
            ?? throw new PermitSaleRefused(PermitSaleProblem::PermitInactive);

        $scope = $this->assertSellable($permit, $fishery);
        $this->assertLimit($permit);

        $childName = $permit->is_for_child ? trim((string) $request->childName) : '';

        if ($permit->is_for_child && $childName === '') {
            throw new PermitSaleRefused(PermitSaleProblem::ChildNameRequired);
        }

        if ($permit->is_for_child) {
            // Osoba bez blokady relacji — pozwolenia opiekuna blokuje się PRZED relacją (kolejność blokad wyżej).
            $known = FisheryAnglerResolver::known($request->angler, (int) $fishery->getKey());
            $this->assertGuardian($permit, $known?->organization_angler_id, $fishery);
        }

        $angler = FisheryAnglerResolver::resolve(
            $request->angler,
            (int) $fishery->getKey(),
            fn () => throw new PermitSaleRefused(PermitSaleProblem::EmailTaken),
        );
        $this->assertOnePerPerson($permit, $angler->organization_angler_id, PermitPurchase::normalizeChildName($childName));

        [$number, $year, $sequence] = $this->number($fishery, $permit, $request->number);
        $pending = (bool) $fishery->manual_reservation_confirmation_required;

        $purchase = PermitPurchase::query()->create([
            'organization_id' => $fishery->organization_id,
            'fishery_id' => $fishery->getKey(),
            'long_term_permit_id' => $permit->getKey(),
            'fishery_angler_id' => $angler->getKey(),
            'child_name' => $childName === '' ? null : $childName,
            'child_name_normalized' => PermitPurchase::normalizeChildName($childName),
            'permit_name' => $permit->name,
            'valid_from' => $permit->valid_from,
            'valid_to' => $permit->valid_to,
            'is_for_child' => (bool) $permit->is_for_child,
            'currency' => $fishery->currency?->name,
            'price_cents' => $permit->priceInCents(),
            'agreed_price_cents' => $request->agreedPriceCents,
            'agreed_price_reason' => $request->agreedPriceCents === null ? null : trim((string) $request->agreedPriceReason),
            'number' => $number,
            'number_year' => $year,
            'number_sequence' => $sequence,
            'status' => $pending ? PermitPurchaseStatus::Pending : PermitPurchaseStatus::Active,
            'source' => $request->source,
            'created_by' => $request->actor?->getKey(),
            ...$this->holderCopy($request, $permit, $angler),
        ]);

        // Zamrożony zakres (ADR-031, ADR-033) — status posiadacza sprawdza się po nim, nie po bieżącym rodzaju.
        $purchase->coveredFisheries()->sync($scope);

        return $purchase;
    }

    /**
     * Miejsce w sprzedaży rodzaju dla POZYCJI ZAMÓWIENIA (zadanie 074, ADR-036): te same reguły co wpis — rodzaj
     * aktywny i obejmujący łowisko sprzedaży, sezon, limit sprzedaży (z blokadami innych zamówień), opiekun przy
     * pozwoleniu dla dziecka, „jedno na osobę" — pod blokadą wiersza rodzaju. Pozwolenie, numer i relacja wędkarza
     * NIE powstają; miejsce trzyma pozycja zamówienia do terminu blokady (`PermitSalesCount`). Zwraca migawkę
     * warunków, z której pozwolenie powstanie przy realizacji — bez ponownego sprawdzania reguł i limitu (R1).
     *
     * ⚠️ Woła się WEWNĄTRZ transakcji zamówienia (`WriteTransaction::run()` w `OrderPlacement` albo
     * `OrderFulfilment`); odmowa to `PermitSaleRefused`, który wycofuje całość.
     *
     * @param  int|null  $person  osoba wędkarza w organizacji (ADR-034); `null` — konto bez relacji z organizacją
     * @param  int|null  $excludingOrderId  zamówienie zakładające blokadę ponownie (R117) — nie liczy się samo ze sobą
     * @return array<string, mixed>
     */
    public function reserve(Fishery $fishery, LongTermPermit $permit, ?int $person, ?string $childName = null, ?int $excludingOrderId = null): array
    {
        $locked = LongTermPermit::query()->whereKey($permit->getKey())->lockForUpdate()->first()
            ?? throw new PermitSaleRefused(PermitSaleProblem::PermitInactive);

        $scope = $this->assertSellable($locked, $fishery);
        $this->assertLimit($locked, $excludingOrderId);

        $childName = $locked->is_for_child ? trim((string) $childName) : '';
        $price = $locked->priceInCents();

        if ($locked->is_for_child && $childName === '') {
            throw new PermitSaleRefused(PermitSaleProblem::ChildNameRequired);
        }

        // Zakup online zawsze ma cenę — rodzaj bez ceny sprzedaje wyłącznie operator.
        if ($price === null) {
            throw new PermitSaleRefused(PermitSaleProblem::PermitInactive);
        }

        if ($locked->is_for_child) {
            $this->assertGuardian($locked, $person, $fishery);
        }

        $this->assertOnePerPerson($locked, $person, PermitPurchase::normalizeChildName($childName));

        return [
            'permit_id' => (int) $locked->getKey(),
            'permit_name' => $locked->name,
            'valid_from' => $locked->valid_from->toDateString(),
            'valid_to' => $locked->valid_to->toDateString(),
            'is_for_child' => (bool) $locked->is_for_child,
            'child_name' => $childName === '' ? null : $childName,
            'currency' => $fishery->currency?->name,
            'price_cents' => $price,
            'covered_fishery_ids' => $scope,
        ];
    }

    /**
     * Kopia zamrożona danych posiadacza przy pozwoleniu (zadanie 072, ADR-033, R29/R91): pola wymagane DZIŚ przez łowisko
     * sprzedaży (R33). Numer karty — wartość z wpisu (operator dostaje podpowiedź z konta, gdy udostępniona); zdjęcie —
     * OSOBNA kopia pliku z konta, wyłącznie gdy łowisko sprzedaży je widzi (relacja `linked` i udostępnienie). Operator
     * zdjęcia nie wgrywa, a brak danych nie blokuje wpisu. Pozwolenie dla dziecka — bez kopii (R24).
     *
     * @return array{holder_card_number?: string, holder_photo_path?: string}
     */
    private function holderCopy(PermitSaleRequest $request, LongTermPermit $permit, FisheryAngler $angler): array
    {
        if ($permit->is_for_child) {
            return [];
        }

        $required = AnglerDataSharing::required($request->fishery);
        $copy = [];
        $number = trim((string) $request->holderCardNumber);

        if ($number !== '' && in_array(AnglerDataField::CardNumber, $required, true)) {
            $copy['holder_card_number'] = mb_substr($number, 0, AnglerDataSharing::CARD_NUMBER_MAX);
        }

        $photo = in_array(AnglerDataField::Photo, $required, true)
            ? AnglerDataSharing::visibleValue($angler, AnglerDataField::Photo)
            : null;
        $photoCopy = $photo === null ? null : AnglerPhotos::copyForPermit($photo);

        if ($photoCopy !== null) {
            $copy['holder_photo_path'] = $photoCopy;
        }

        return $copy;
    }

    /**
     * Poprawka numeru karty w kopii przy pozwoleniu przez operatora (zadanie 072, R30/R98) — zmiana kolumny wypełnialnej,
     * więc trafia do kanału dziennika pozwoleń. Konto wędkarza zostaje bez zmian. Pozwolenie dla dziecka nie ma kopii.
     */
    public function correctHolderCardNumber(PermitPurchase $purchase, ?string $number): PermitSaleOutcome
    {
        return $this->attempt(function () use ($purchase, $number): PermitPurchase {
            $locked = $this->locked($purchase);

            if ($locked->is_for_child) {
                throw new PermitSaleRefused(PermitSaleProblem::ChildWithoutHolderData);
            }

            $number = trim((string) $number);
            $locked->update(['holder_card_number' => $number === '' ? null : mb_substr($number, 0, AnglerDataSharing::CARD_NUMBER_MAX)]);

            return $locked;
        });
    }

    /**
     * Rodzaj aktywny, tej samej organizacji, obejmujący łowisko sprzedaży; sezon jeszcze trwa albo się nie zaczął.
     *
     * @return list<int> bieżący zakres rodzaju (łowiska nieusunięte tej organizacji)
     */
    private function assertSellable(LongTermPermit $permit, Fishery $fishery): array
    {
        $scope = $permit->fisheries()
            ->where('fisheries.organization_id', $permit->organization_id)
            ->pluck('fisheries.id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        // Rodzaj bez sezonu (dane sprzed wymogu dat w formularzu) nie jest sprzedawalny — zakup zamraża oba dni.
        if (! $permit->is_active || $scope === [] || $permit->valid_from === null || $permit->valid_to === null
            || (int) $permit->organization_id !== (int) $fishery->organization_id) {
            throw new PermitSaleRefused(PermitSaleProblem::PermitInactive);
        }

        if (! in_array((int) $fishery->getKey(), $scope, true)) {
            throw new PermitSaleRefused(PermitSaleProblem::NotCovering);
        }

        $today = CarbonImmutable::now($fishery->timezoneName())->toDateString();

        if ($today > $permit->valid_to->toDateString()) {
            throw new PermitSaleRefused(PermitSaleProblem::SeasonOver);
        }

        return $scope;
    }

    /**
     * Limit sprzedaży — miejsce zajmują pozwolenia oczekujące i aktywne (062) oraz pozycje zamówień z niewygasłą
     * blokadą (074, ADR-036). Liczony pod blokadą wiersza rodzaju; reguła w `PermitSalesCount`.
     */
    private function assertLimit(LongTermPermit $permit, ?int $excludingOrderId = null): void
    {
        if (PermitSalesCount::limitReached($permit, excludingOrderId: $excludingOrderId)) {
            throw new PermitSaleRefused(PermitSaleProblem::SalesLimitReached);
        }
    }

    /**
     * Jedno pozwolenie danego rodzaju na osobę w nakładającym się sezonie: osoba = osoba wędkarza w organizacji
     * (relacje posiadacza we wszystkich łowiskach, ADR-034), a przy pozwoleniu dla dziecka — para (osoba opiekuna,
     * znormalizowane imię i nazwisko dziecka) — ADR-033.
     */
    private function assertOnePerPerson(LongTermPermit $permit, ?int $person, ?string $child): void
    {
        // Osoba nieznana organizacji (pierwszy zakup online) nie ma jeszcze żadnego pozwolenia.
        if ($person === null) {
            return;
        }

        $taken = $permit->purchases()
            ->live()
            ->ofPerson($person)
            ->when($child === null, fn (Builder $query) => $query->whereNull('child_name_normalized'))
            ->when($child !== null, fn (Builder $query) => $query->where('child_name_normalized', $child))
            ->overlapping($permit->valid_from, $permit->valid_to)
            ->exists();

        if ($taken) {
            throw new PermitSaleRefused(PermitSaleProblem::AlreadyHolds);
        }
    }

    /**
     * Opiekun (osoba w organizacji, ADR-034) ma WŁASNE (nie dla dziecka) żywe pozwolenie — kupione w dowolnym łowisku
     * organizacji — którego zamrożony zakres obejmuje łowisko sprzedaży,
     * a sezon nakłada się na sezon pozwolenia dziecka. Oczekujące się liczy — opiekun i dziecko często
     * dostają pozwolenia jednym wpisem, a potwierdzenie przychodzi jednym kliknięciem.
     *
     * Pozwolenia opiekuna są blokowane (rosnąco po id): równoległa anulacja opiekuna blokuje najpierw jego wiersz,
     * potem dzieci (`PermitGuardians::dependentChildren()`), więc sprzedaż dziecka albo czeka i widzi anulację,
     * albo kończy się przed nią i kaskada ją obejmie.
     */
    private function assertGuardian(LongTermPermit $permit, ?int $person, Fishery $fishery): void
    {
        // Osoba nieznana łowisku nie ma żadnego pozwolenia, więc nie ma też opiekuńczego.
        if ($person === null) {
            throw new PermitSaleRefused(PermitSaleProblem::GuardianWithoutPermit);
        }

        $holds = PermitPurchase::query()
            ->live()
            ->ofPerson($person)
            ->where('is_for_child', false)
            ->overlapping($permit->valid_from, $permit->valid_to)
            ->coveringFishery((int) $fishery->getKey())
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id')
            ->all();

        if ($holds === []) {
            throw new PermitSaleRefused(PermitSaleProblem::GuardianWithoutPermit);
        }
    }

    /**
     * Numer pozwolenia (062, R4): ręczny z papierowego pozwolenia albo automatyczny „RRRR/kolejny" — rok
     * początku sezonu i kolejny numer tego roku w organizacji. Pod blokadą wiersza organizacji.
     *
     * @return array{0: string, 1: ?int, 2: ?int}
     */
    private function number(Fishery $fishery, LongTermPermit $permit, ?string $manual): array
    {
        $organizationId = (int) $fishery->organization_id;
        Organization::query()->whereKey($organizationId)->lockForUpdate()->first();

        $taken = fn (string $number): bool => PermitPurchase::query()
            ->where('organization_id', $organizationId)
            ->where('number', $number)
            ->exists();

        $manual = trim((string) $manual);

        if ($manual !== '') {
            if ($taken($manual)) {
                throw new PermitSaleRefused(PermitSaleProblem::NumberTaken);
            }

            return [$manual, null, null];
        }

        $year = (int) $permit->valid_from->format('Y');
        $sequence = (int) PermitPurchase::query()
            ->where('organization_id', $organizationId)
            ->where('number_year', $year)
            ->max('number_sequence');

        // Numer ręczny może wyglądać jak automatyczny — kolejny wolny, nie błąd.
        do {
            $sequence++;
            $number = self::formatNumber($year, $sequence);
        } while ($taken($number));

        return [$number, $year, $sequence];
    }

    public static function formatNumber(int $year, int $sequence): string
    {
        return sprintf('%d/%04d', $year, $sequence);
    }

    private function locked(PermitPurchase $purchase): PermitPurchase
    {
        return PermitPurchase::query()->with('fishery')->whereKey($purchase->getKey())->lockForUpdate()->firstOrFail();
    }

    private function withdraw(PermitPurchase $purchase, PermitPurchaseStatus $to, CancellationReason $reason, ?User $actor, ?string $message, bool $needsContact, CarbonImmutable $now): void
    {
        $purchase->update([
            'status' => $to,
            'cancelled_at' => $now,
            'cancelled_by' => $actor?->getKey(),
            'cancel_reason' => $reason,
            'cancel_message' => $message,
            'needs_contact_at' => $needsContact ? $now : $purchase->needs_contact_at,
            'contacted_at' => $needsContact ? null : $purchase->contacted_at,
        ]);
    }

    private function assertWithdrawable(PermitPurchase $purchase): void
    {
        if (! $purchase->isLive()) {
            throw new PermitSaleRefused(PermitSaleProblem::NotLive);
        }

        if (! $purchase->beforeValidity()) {
            throw new PermitSaleRefused(PermitSaleProblem::ValidityStarted);
        }
    }
}
