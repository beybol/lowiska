<?php

namespace App\Services\Permits;

use App\Enums\AnglerDataField;
use App\Enums\CancellationReason;
use App\Enums\ConfirmationSource;
use App\Enums\PaymentStatus;
use App\Enums\PermitPurchaseStatus;
use App\Enums\PermitSaleProblem;
use App\Enums\ReservationSource;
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
use Illuminate\Support\Facades\DB;

/**
 * JEDYNA ścieżka zapisu pozwoleń wędkarzy (zadanie 062, ADR-033): wpis, potwierdzenie, płatność (087), anulacja,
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
     * Ręczna zmiana płatności pozwolenia (zadanie 087) — wzór `ReservationBooking::setPaymentStatus()`: blokada wiersza,
     * reguła `PermitPurchase::manualPaymentProblem()` pod blokadą (zakup online, pozwolenie nieżywe, „do zwrotu”), zapis
     * w dzienniku zmian (kolumna wypełnialna). Wpłata („opłacone” albo „płatne na miejscu”) potwierdza pozwolenie
     * oczekujące — źródło `Payment` (R75, R84).
     */
    public function setPaymentStatus(PermitPurchase $purchase, PaymentStatus $status): PermitSaleOutcome
    {
        return $this->attempt(function () use ($purchase, $status): PermitPurchase {
            $locked = $this->locked($purchase);
            $problem = $locked->manualPaymentProblem($status);

            if ($problem !== null) {
                throw new PermitSaleRefused($problem);
            }

            $locked->update(['payment_status' => $status, ...self::confirmedByPayment($locked->status, $status)]);

            return $locked;
        });
    }

    /**
     * Anulacja pozwolenia — wyłącznie przed dniem rozpoczęcia ważności (062, R3). Stan „anulowane”; pozwolenie wpłacone
     * (opłacone albo płatne na miejscu) dostaje płatność „do zwrotu” i trafia na „Do kontaktu”, gdzie sprawę zwrotu
     * zamyka „Oznacz jako załatwione” (087, R76, R84). Nieopłacone — bez zmiany płatności.
     */
    public function cancel(
        PermitPurchase $purchase,
        CancellationReason $reason,
        ?User $actor = null,
        ?string $message = null,
        bool $needsContact = false,
    ): PermitSaleOutcome {
        return $this->attempt(function () use ($purchase, $reason, $actor, $message, $needsContact): PermitPurchase {
            $locked = $this->locked($purchase);

            // Pozwolenia opłaconego online łowisko w wersji demonstracyjnej nie anuluje (078 R72, R150).
            if ($locked->isOnlinePurchase()) {
                throw new PermitSaleRefused(PermitSaleProblem::OnlineCancellation);
            }

            $this->assertWithdrawable($locked);
            $this->withdrawWithChildren($locked, $reason, $actor, $message, $needsContact);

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

            // Rezygnacja zawsze trafia na „Do kontaktu” — także z nieopłaconego pozwolenia (087, R83).
            $this->withdrawWithChildren($locked, CancellationReason::Angler, null, $message, true);

            return $locked;
        });
    }

    /**
     * Anulacja zablokowanego pozwolenia razem z zależnymi pozwoleniami dzieci (`PermitGuardians`) — każde według WŁASNEJ
     * płatności (087, R79): wpłacone dostaje „do zwrotu”.
     */
    private function withdrawWithChildren(PermitPurchase $locked, CancellationReason $reason, ?User $actor, ?string $message, bool $needsContact): void
    {
        $now = CarbonImmutable::now();
        // Zależne pozwolenia dzieci ustalone PRZED zmianą opiekuna — po niej opiekun nie jest już żywy.
        $children = PermitGuardians::dependentChildren($locked, lock: true);

        // Kaskada nie obchodzi blokady anulacji zakupu online (078 R72): pozwolenie dziecka opłacone online zostaje,
        // więc pozwolenie opiekuna, od którego zależy, też.
        if ($children->contains(fn (PermitPurchase $child): bool => $child->isOnlinePurchase())) {
            throw new PermitSaleRefused(PermitSaleProblem::OnlineCancellation);
        }

        $this->withdraw($locked, $reason, $actor, filled($message) ? $message : null, $needsContact, $now);

        // Anulacja kaskadowa (przegląd 058–064): dzieci tracą wymagane pozwolenie opiekuna. Komunikat jest dla
        // wędkarza, więc w języku portalu (jak maile, `PortalRoutes::DEFAULT_LOCALE`), nie w języku sesji operatora.
        $childMessage = __('Cancelled together with the guardian permit :number.', ['number' => $locked->number], PortalRoutes::DEFAULT_LOCALE);

        foreach ($children as $child) {
            $this->withdraw($child, $reason, $actor, $childMessage, $needsContact, $now);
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

        [$number, $year, $sequence] = $this->number($fishery, (int) $permit->valid_from->format('Y'), $request->number);
        $pending = (bool) $fishery->manual_reservation_confirmation_required;
        $payment = $request->paymentStatus;
        // Wpłata przy wpisie potwierdza pozwolenie od razu — ta sama reguła co późniejsza zmiana płatności (087, R75).
        $confirmed = $pending ? self::confirmedByPayment(PermitPurchaseStatus::Pending, $payment) : [];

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
            'payment_status' => $payment,
            'source' => $request->source,
            'created_by' => $request->actor?->getKey(),
            ...$confirmed,
            ...$this->holderCopy($fishery, (bool) $permit->is_for_child, $angler, $request->holderCardNumber),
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
     * @param  SameOrderPermits|null  $siblings  pozwolenia już przyjęte do TEGO zamówienia (077, R132/R133): opiekun
     *                                           kupowany razem z dzieckiem i „jedno na osobę" między pozycjami
     * @return array<string, mixed>
     */
    public function reserve(
        Fishery $fishery,
        LongTermPermit $permit,
        ?int $person,
        ?string $childName = null,
        ?int $excludingOrderId = null,
        ?SameOrderPermits $siblings = null,
    ): array {
        $siblings ??= new SameOrderPermits;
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

        // Opiekun kupujący własne pozwolenie w tym samym zamówieniu wystarcza (R132) — realizacja zapisze je pierwsze.
        if ($locked->is_for_child && ! $siblings->hasGuardianPermit($locked->valid_from->toDateString(), $locked->valid_to->toDateString())) {
            $this->assertGuardian($locked, $person, $fishery);
        }

        $child = PermitPurchase::normalizeChildName($childName);

        // „Jedno na osobę" obejmuje pozycje tego samego zamówienia (R133) — w bazie jeszcze ich nie ma.
        if ($siblings->holds((int) $locked->getKey(), $child)) {
            throw new PermitSaleRefused(PermitSaleProblem::AlreadyHolds);
        }

        $this->assertOnePerPerson($locked, $person, $child);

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
     * Pozwolenie z OPŁACONEJ pozycji zamówienia (zadanie 077, ADR-036 R1, R130/R131) — woła wyłącznie realizator pozycji
     * (`PermitItemFulfiller`), WEWNĄTRZ transakcji `OrderFulfilment`: wiersz rodzaju jest już zablokowany, relacja
     * wędkarza istnieje i jest połączona z kontem. Zapis z zamrożonej migawki pozycji — bez ponownego sprawdzania reguł
     * sprzedaży i limitu, bez ceny uzgodnionej.
     *
     * Pozwolenie jest od razu `Active` ze źródłem `online` i potwierdzeniem `payment` — niezależnie od ustawienia
     * „wymagaj potwierdzenia" łowiska; maila z prośbą o potwierdzenie nie ma (wędkarz działa sam), tokenu zarządzania też.
     * Numer nadaje się TUTAJ, pod blokadą wiersza organizacji, więc porzucone koszyki nie zostawiają dziur.
     * Kopia numeru karty i zdjęcia (072, R135) powstaje z danych konta udostępnionych łowisku sprzedaży.
     *
     * @param  array<string, mixed>  $snapshot  migawka z `reserve()`
     */
    public function issue(Fishery $fishery, FisheryAngler $angler, array $snapshot, ?User $buyer = null): PermitPurchase
    {
        $forChild = (bool) ($snapshot['is_for_child'] ?? false);
        $childName = $forChild ? trim((string) ($snapshot['child_name'] ?? '')) : '';
        [$number, $year, $sequence] = $this->number($fishery, (int) substr((string) $snapshot['valid_from'], 0, 4), null);

        $purchase = PermitPurchase::query()->create([
            'organization_id' => $fishery->organization_id,
            'fishery_id' => $fishery->getKey(),
            'long_term_permit_id' => (int) $snapshot['permit_id'],
            'fishery_angler_id' => $angler->getKey(),
            'child_name' => $childName === '' ? null : $childName,
            'child_name_normalized' => PermitPurchase::normalizeChildName($childName),
            'permit_name' => $snapshot['permit_name'],
            'valid_from' => $snapshot['valid_from'],
            'valid_to' => $snapshot['valid_to'],
            'is_for_child' => $forChild,
            'currency' => $snapshot['currency'] ?? null,
            'price_cents' => (int) $snapshot['price_cents'],
            'number' => $number,
            'number_year' => $year,
            'number_sequence' => $sequence,
            'status' => PermitPurchaseStatus::Active,
            // Pozwolenie powstaje wyłącznie z OPŁACONEGO zamówienia (087) — operator płatności nie zmienia.
            'payment_status' => PaymentStatus::Paid,
            'source' => ReservationSource::Online,
            'created_by' => $buyer?->getKey(),
            'confirmed_at' => CarbonImmutable::now(),
            'confirmation_source' => ConfirmationSource::Payment,
            ...$this->holderCopy($fishery, $forChild, $angler, AnglerDataSharing::visibleValue($angler, AnglerDataField::CardNumber)),
        ]);

        // Zakres zamrożony w chwili ZAMÓWIENIA; łowisko usunięte w międzyczasie wypada (klucz obcy).
        $purchase->coveredFisheries()->sync(
            Fishery::withTrashed()->whereKey(array_map('intval', (array) ($snapshot['covered_fishery_ids'] ?? [])))->pluck('id')->all(),
        );

        return $purchase;
    }

    /**
     * Kopia zamrożona danych posiadacza przy pozwoleniu (zadanie 072, ADR-033, R29/R91): pola wymagane DZIŚ przez łowisko
     * sprzedaży (R33). Numer karty — wartość z wpisu (operator dostaje podpowiedź z konta, gdy udostępniona), a przy
     * zakupie online wartość z konta; zdjęcie — OSOBNA kopia pliku z konta, wyłącznie gdy łowisko sprzedaży je widzi
     * (relacja `linked` i udostępnienie). Operator zdjęcia nie wgrywa, a brak danych nie blokuje wpisu. Pozwolenie dla
     * dziecka — bez kopii (R24).
     *
     * @return array{holder_card_number?: string, holder_photo_path?: string}
     */
    private function holderCopy(Fishery $fishery, bool $forChild, FisheryAngler $angler, ?string $cardNumber): array
    {
        if ($forChild) {
            return [];
        }

        $required = AnglerDataSharing::required($fishery);
        $copy = [];
        $number = trim((string) $cardNumber);

        if ($number !== '' && in_array(AnglerDataField::CardNumber, $required, true)) {
            $copy['holder_card_number'] = mb_substr($number, 0, AnglerDataSharing::CARD_NUMBER_MAX);
        }

        $photo = in_array(AnglerDataField::Photo, $required, true)
            ? AnglerDataSharing::visibleValue($angler, AnglerDataField::Photo)
            : null;
        $photoCopy = $photo === null ? null : AnglerPhotos::copyForPermit($photo);

        if ($photoCopy !== null) {
            $copy['holder_photo_path'] = $photoCopy;
            // Plik powstaje w trakcie transakcji (kopia musi istnieć, zanim pozwolenie ją wskaże — pozwolenie nigdy
            // nie jest widoczne „bez zdjęcia"); gdy transakcja się wycofa (odmowa dalszej reguły, nieudana realizacja
            // zamówienia), plik bez wiersza jest sprzątany.
            DB::afterRollBack(fn () => AnglerPhotos::delete($photoCopy));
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

        $holds = PermitGuardians::justifying($person, (int) $fishery->getKey(), $permit->valid_from, $permit->valid_to)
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
    private function number(Fishery $fishery, int $year, ?string $manual): array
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

    /**
     * Potwierdzenie wpłatą (087, R75, R84): pozwolenie oczekujące z płatnością „wpłaconą” staje się aktywne, źródło
     * `Payment`. Jedyny zapis tej reguły dla wpisu i dla zmiany płatności.
     *
     * @return array<string, mixed>
     */
    private static function confirmedByPayment(PermitPurchaseStatus $current, PaymentStatus $payment): array
    {
        return $current === PermitPurchaseStatus::Pending && $payment->isSettled()
            ? ['status' => PermitPurchaseStatus::Active, 'confirmed_at' => CarbonImmutable::now(), 'confirmation_source' => ConfirmationSource::Payment]
            : [];
    }

    public static function formatNumber(int $year, int $sequence): string
    {
        return sprintf('%d/%04d', $year, $sequence);
    }

    private function locked(PermitPurchase $purchase): PermitPurchase
    {
        return PermitPurchase::query()->with('fishery')->whereKey($purchase->getKey())->lockForUpdate()->firstOrFail();
    }

    private function withdraw(PermitPurchase $purchase, CancellationReason $reason, ?User $actor, ?string $message, bool $needsContact, CarbonImmutable $now): void
    {
        // Wpłata do oddania (087, R76, R84): „do zwrotu” i „Do kontaktu” — zwrot rozlicza łowisko poza systemem (D7).
        $refund = $purchase->isSettled();
        $needsContact = $needsContact || $refund;

        $purchase->update([
            'status' => PermitPurchaseStatus::Cancelled,
            'payment_status' => $refund ? PaymentStatus::Refund : $purchase->payment_status,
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
