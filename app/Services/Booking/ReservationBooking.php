<?php

namespace App\Services\Booking;

use App\Enums\BookingProblem;
use App\Enums\ConfirmationSource;
use App\Enums\PaymentStatus;
use App\Enums\ReservationKind;
use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Enums\SaleUnavailabilityReason;
use App\Enums\SlotType;
use App\Enums\TermsExceptionKind;
use App\Models\AdditionalService;
use App\Models\FisheryAngler;
use App\Models\LongTermPermit;
use App\Models\OrderItem;
use App\Models\PermitPurchase;
use App\Models\Position;
use App\Models\Reservation;
use App\Models\ReservationServiceItem;
use App\Models\ReservationSlot;
use App\Models\User;
use App\Services\AnglerDetails;
use App\Services\FisheryAnglerResolver;
use App\Services\FisheryReadCache;
use App\Services\FishingDay;
use App\Services\FishingDayCalendar;
use App\Services\Permits\PermitEntitlement;
use App\Services\Permits\PermitEntitlements;
use App\Services\PositionAvailability;
use App\Services\ReservationTermsSnapshot;
use App\Services\ServiceStock;
use App\Services\StayOffer;
use App\Services\StayServiceLine;
use App\Services\StayServicesQuote;
use App\Services\WriteTransaction;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;
use LogicException;

/**
 * JEDYNA ścieżka zapisu rezerwacji (ADR-025 pkt 4, G10) — zakładanie, zmiana warunków, potwierdzenie,
 * anulacja i wygaśnięcie. Wszystkie zapisy do `reservation_slots`, `reservation_service_items`
 * i `reservation_terms` idą przez tę klasę; zapis poza nią jest defektem i pilnuje tego test.
 * Jedyny wyjątek: wiersze BLOKAD zamówień (zakup online, ADR-036) pisze `StayHold` — po krokach 1–7 tej klasy
 * (`hold()`), więc reguły sprzedaży i kolejność blokad wierszy zostają w jednym miejscu.
 *
 * Zapis: transakcja → blokada wiersza stanowiska (`lockForUpdate`) → NOWE pytanie do
 * `PositionAvailability` (przez warstwę oferty) → sloty, pozycje usług i warunki.
 *
 * ⚠️ **Zajętości nie omija nikt.** Kanał operatora może zapisać rezerwację wbrew regułom sprzedaży
 * i na zablokowanym stanowisku — jako wyjątek z powodem w warunkach (ADR-026 pkt 8, ADR-027 pkt 7) —
 * ale kolizja z innym slotem jest zawsze odmową `Occupied`. Dlatego zajętość sprawdza się WPROST
 * (`PositionAvailability::isOccupied()`), zanim zapyta się o ofertę: łańcuch powodów niesie tylko
 * pierwszy powód, a ten dla zablokowanego stanowiska przykryłby zajętość.
 *
 * ⚠️ Odmowa wewnątrz transakcji wycofuje wszystko (także usunięte przy zmianie terminu sloty) —
 * dlatego `refuseWith()` rzuca wyjątek, a wynik powstaje dopiero poza transakcją.
 *
 * ⚠️ Zapisy, blokady i odmowy żyją WYŁĄCZNIE tutaj. Decyzje zapisu (pozwolenie, wycena z wyjątkami, usługi,
 * reguła wyjątków operatora) podejmują klasy z `App\Services\Booking` bez efektów ubocznych — zwracają
 * odmowę jako `BookingOutcome` albo obiekt wyniku, a nie rzucają `BookingRefused` (zadanie 061).
 */
final class ReservationBooking
{
    public function book(BookingRequest $request): BookingOutcome
    {
        return $this->attempt(fn (): Reservation => $this->write($request));
    }

    /**
     * Zapis DNIA — dniówki albo wejściówki (zadanie 084). Kroki i zapis wykonuje `DayBooking` wewnątrz tej samej
     * transakcji i z tą samą obsługą odmowy; wydzielony, bo ta klasa jest ponad progiem złożoności.
     */
    public function bookDay(DayBookingRequest $request): BookingOutcome
    {
        return $this->attempt(fn (): Reservation => (new DayBooking)->book($request));
    }

    /**
     * Blokada zasobów dnia dla pozycji zamówienia (zakup online, ADR-036) — odpowiednik `hold()` dla dnia; woła się
     * WEWNĄTRZ transakcji zamówienia, odmowa to `BookingRefused` (zadanie 084; pozycję dnia definiuje 086).
     *
     * @param  callable(PreparedDayBooking): OrderItem  $item
     * @param  list<LongTermPermit>  $purchasedPermits
     */
    public function holdDay(DayBookingRequest $request, callable $item, CarbonInterface $until, array $purchasedPermits = []): OrderItem
    {
        return (new DayBooking)->hold($request, $item, $until, $purchasedPermits);
    }

    /**
     * Jawna zmiana warunków rezerwacji — terminu, stanowiska, składu, usług, ceny (ADR-026 pkt 3).
     * Zawsze z powodem i wpisem w kanale `reservations`; stare i nowe wartości zostają w dzienniku.
     */
    public function rebook(Reservation $reservation, BookingRequest $request, string $reason, ?AnglerDetails $contact = null): BookingOutcome
    {
        if (trim($reason) === '') {
            throw new InvalidArgumentException('A change of the reservation terms needs a reason.');
        }

        return $this->attempt(function () use ($reservation, $request, $reason, $contact): Reservation {
            // ⚠️ Kolejność blokad jak w każdej ścieżce: NAJPIERW wiersze stanowisk (rosnąco po id), potem
            // rezerwacja — ta sama co w usłudze kolizji, więc równoległe operacje się nie zakleszczają (047, F2).
            $current = Reservation::query()->whereKey($reservation->getKey())->firstOrFail();
            $this->lockPositions([(int) $request->position->getKey(), (int) $current->position_id]);
            $locked = Reservation::query()->with(['terms', 'angler'])->whereKey($reservation->getKey())->lockForUpdate()->firstOrFail();

            // Rezerwacja opłacona online — termin, stanowisko, obsada i usługi zablokowane (078 R73, R150).
            if ($locked->operatorChangeProblem() !== null || (int) $locked->position_id !== (int) $current->position_id) {
                $this->refuseWith(BookingOutcome::problem($locked->operatorChangeProblem() ?? BookingProblem::NotActive));
            }

            if ((int) $request->position->fishery_id !== (int) $locked->fishery_id) {
                throw new InvalidArgumentException('A reservation can not move to a position of another fishery.');
            }

            if ($contact !== null && $locked->angler !== null) {
                FisheryAnglerResolver::applyContact($locked->angler, $contact, fn () => $this->refuseWith(BookingOutcome::problem(BookingProblem::EmailTaken)));
            }

            return $this->write($request, new BookingChange($locked, $reason));
        });
    }

    /**
     * Zmiana samych danych kontaktowych relacji i notatki — BEZ przeliczania warunków (047, C2).
     *
     * Dane operatora poprawiają wyłącznie relację niepowiązaną (ADR-024 — do `users` operator nie pisze).
     * ⚠️ Zmiana adresu unieważnia wysłaną prośbę o powiązanie (047, D2) — inaczej stary link z maila
     * wysłanego na pomylony adres dowiązałby rezerwację do konta właściciela poprawionego adresu.
     */
    public function updateContact(Reservation $reservation, AnglerDetails $contact, ?string $internalNote, ?User $actor = null): BookingOutcome
    {
        return $this->attempt(function () use ($reservation, $contact, $internalNote): Reservation {
            $locked = Reservation::query()->with('angler')->whereKey($reservation->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->isActive()) {
                $this->refuseWith(BookingOutcome::problem(BookingProblem::NotActive));
            }

            if ($locked->angler !== null) {
                FisheryAnglerResolver::applyContact($locked->angler, $contact, fn () => $this->refuseWith(BookingOutcome::problem(BookingProblem::EmailTaken)));
            }

            $note = $internalNote !== null && trim($internalNote) !== '' ? $internalNote : null;

            if ($locked->internal_note !== $note) {
                $locked->update(['internal_note' => $note]);
            }

            return $locked->refresh();
        });
    }

    public function confirm(Reservation $reservation, ConfirmationSource $source, ?User $actor = null): BookingOutcome
    {
        return $this->attempt(function () use ($reservation, $source): Reservation {
            $locked = Reservation::query()->whereKey($reservation->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->isActive()) {
                $this->refuseWith(BookingOutcome::problem(BookingProblem::NotActive));
            }

            if ($locked->status === ReservationStatus::Pending) {
                $locked->update([
                    'status' => ReservationStatus::Confirmed,
                    'confirmed_at' => CarbonImmutable::now(),
                    'confirmation_source' => $source,
                    'confirm_by' => null,
                ]);
            }

            return $locked;
        });
    }

    /**
     * Anulacja: zwalnia sloty i egzemplarze usług, rezerwacja zostaje w historii (ADR-025 pkt 6).
     *
     * Zwrot domyślnie wynika z warunków umowy — przy anulacji przez łowisko zawsze pełny (G8),
     * przy rezygnacji wędkarza z polityki zwrotu zamrożonej w warunkach. Inny zwrot to jawny wyjątek
     * z powodem (ADR-026, aktualizacja 10.10). W etapie 3 zwrot jest STATUSEM płatności (ADR-027 pkt 5).
     */
    public function cancel(Reservation $reservation, CancellationRequest $request): BookingOutcome
    {
        if ($request->refundPercent !== null && trim((string) $request->refundReason) === '') {
            throw new InvalidArgumentException('A refund other than the policy needs a reason.');
        }

        return $this->attempt(function () use ($reservation, $request): Reservation {
            $locked = Reservation::query()->whereKey($reservation->getKey())->lockForUpdate()->firstOrFail();

            // Rezerwacji opłaconej online w wersji demonstracyjnej nie anuluje nikt — także łowisko (078 R72, R150).
            $problem = $locked->operatorChangeProblem();

            if ($problem !== null) {
                $this->refuseWith(BookingOutcome::problem($problem));
            }

            $now = CarbonImmutable::now();
            $refund = BookingRefund::decide($locked, $request, $now);

            if ($refund->exception !== null) {
                // Wyjątek od zwrotu ma powód i autora — bez warunków nie ma go gdzie zapisać, więc nie
                // stosujemy procentu po cichu (047, C6). Warunki powstają z każdą rezerwacją.
                $terms = $locked->terms ?? throw new LogicException("Reservation {$locked->getKey()} has no terms to record the refund exception.");
                $terms->update(['exceptions' => array_merge($terms->exceptions ?? [], [$refund->exception])]);
            }

            $locked->update([
                'status' => ReservationStatus::Cancelled,
                'cancelled_at' => $now,
                'cancelled_by' => $request->actor?->getKey(),
                'cancel_reason' => $request->reason,
                'cancel_message' => filled($request->message) ? $request->message : null,
                'confirm_by' => null,
                'payment_status' => $locked->payment_status === PaymentStatus::Paid && $refund->percent > 0
                    ? PaymentStatus::Refund
                    : $locked->payment_status,
                'needs_contact_at' => $request->needsContact ? $now : $locked->needs_contact_at,
            ]);

            $this->release($locked);

            return $locked;
        });
    }

    /**
     * Jawny wyjątek dopisany do warunków istniejącej rezerwacji — np. decyzja „zostaw" przy blokadzie
     * albo wycofaniu stanowiska (ADR-027 pkt 3, 7). Zawsze z powodem, autorem i chwilą.
     *
     * @param  array<string, mixed>  $details
     */
    public function recordException(Reservation $reservation, TermsExceptionKind $kind, string $reason, ?User $actor = null, array $details = []): void
    {
        WriteTransaction::run(function () use ($reservation, $kind, $reason, $actor, $details): void {
            $terms = Reservation::query()->whereKey($reservation->getKey())->lockForUpdate()->firstOrFail()->terms;

            if ($terms === null) {
                return;
            }

            $terms->update(['exceptions' => array_merge($terms->exceptions ?? [], [
                ReservationTermsSnapshot::exception($kind, $reason, $actor, $details),
            ])]);
        });
    }

    /**
     * Status płatności (etap 3: płatność na łowisku). Zwrot ustawia wyłącznie anulacja.
     *
     * ⚠️ **Opłacona rezerwacja jest zawsze potwierdzona** — oznaczenie płatności potwierdza oczekującą
     * rezerwację (źródło „płatność") i zdejmuje termin wygaśnięcia.
     *
     * ⚠️ **Rezerwacji z zakupu online (źródło `Online`) operator nie zmienia statusu płatności** — ustawia go
     * płatność zamówienia przy realizacji (075 R64, R162). Regułę niesie `Reservation::manualPaymentProblem()`.
     */
    public function setPaymentStatus(Reservation $reservation, PaymentStatus $status): BookingOutcome
    {
        return $this->attempt(function () use ($reservation, $status): Reservation {
            $locked = Reservation::query()->whereKey($reservation->getKey())->lockForUpdate()->firstOrFail();

            $problem = $locked->manualPaymentProblem($status);

            if ($problem !== null) {
                $this->refuseWith(BookingOutcome::problem($problem));
            }

            $attributes = ['payment_status' => $status];

            if ($status === PaymentStatus::Paid && $locked->status === ReservationStatus::Pending) {
                $attributes += [
                    'status' => ReservationStatus::Confirmed,
                    'confirmed_at' => CarbonImmutable::now(),
                    'confirmation_source' => ConfirmationSource::Payment,
                    'confirm_by' => null,
                ];
            }

            $locked->update($attributes);

            return $locked;
        });
    }

    /** Wędkarza trzeba powiadomić inną drogą — brak adresu albo błąd wysyłki (ADR-027 pkt 4). */
    public function markNeedsContact(Reservation $reservation): void
    {
        $reservation->update(['needs_contact_at' => CarbonImmutable::now(), 'contacted_at' => null]);
    }

    /** „Oznacz jako załatwione" na liście „Do kontaktu". */
    public function markContacted(Reservation $reservation): void
    {
        $reservation->update(['contacted_at' => CarbonImmutable::now()]);
    }

    /**
     * Wygaszenie niepotwierdzonej rezerwacji po `confirm_by` (ADR-024 pkt 7). Idempotentne: rezerwacja
     * już potwierdzona, anulowana albo wygaszona — albo przed terminem — zwraca `false` i niczego nie zmienia.
     */
    public function expire(Reservation $reservation, ?CarbonInterface $now = null): bool
    {
        $now = CarbonImmutable::instance($now ?? now());

        return WriteTransaction::run(function () use ($reservation, $now): bool {
            $locked = Reservation::query()->whereKey($reservation->getKey())->lockForUpdate()->first();

            if ($locked === null
                || $locked->status !== ReservationStatus::Pending
                || $locked->confirm_by === null
                || $locked->confirm_by > $now) {
                return false;
            }

            // Pobyt w toku nie wygasa (047, E1). Termin potwierdzenia nie przekracza początku pobytu, więc
            // rezerwacja wygasa najpóźniej w chwili rozpoczęcia — harmonogram co 5 minut może to zrobić chwilę
            // po starcie. Pomijamy wyłącznie rezerwacje z terminem PO początku pobytu (sprzed tej reguły).
            if ($locked->starts_at <= $now && $locked->confirm_by > $locked->starts_at) {
                return false;
            }

            $locked->update([
                'status' => ReservationStatus::Expired,
                'expired_at' => $now,
            ]);

            $this->release($locked);

            return true;
        });
    }

    /**
     * Blokada zasobów pobytu dla pozycji zamówienia (zadanie 074, ADR-036): kroki 1–7 jak każda rezerwacja kanału
     * wędkarza — bez wyjątków operatora i bez ceny uzgodnionej — a w kroku 8 sloty i egzemplarze usług należą do
     * pozycji zamówienia i wygasają o `$until`. Rezerwacja, warunki i relacja wędkarza NIE powstają (dopiero przy
     * realizacji); `$item` dostaje wynik kroków 1–7 i zwraca pozycję z zamrożoną migawką.
     *
     * ⚠️ Woła się WEWNĄTRZ transakcji zamówienia (`WriteTransaction::run()` w `OrderPlacement`) — odmowa to
     * `BookingRefused`, który wycofuje całe zamówienie; wynik z odmową składa wołający.
     *
     * @param  callable(PreparedBooking): OrderItem  $item
     * @param  list<LongTermPermit>  $purchasedPermits  rodzaje pozwoleń kupowane w TYM SAMYM zamówieniu (zadanie 076,
     *                                                  R145) — liczą się jak posiadane (`PermitEntitlements`); przyjmuje
     *                                                  je wyłącznie ta metoda, zapis rezerwacji (`book()`) ich nie zna
     */
    public function hold(BookingRequest $request, callable $item, CarbonInterface $until, array $purchasedPermits = []): OrderItem
    {
        if ($request->source->allowsExceptions()) {
            throw new InvalidArgumentException('Resources are held for the angler channel only.');
        }

        $prepared = $this->prepare($request, null, $purchasedPermits);
        $held = $item($prepared);
        $quantities = [];

        foreach ($prepared->quote->chosen() as $line) {
            $quantities[(int) $line->service->getKey()] = $line->quantity;
        }

        StayHold::place($held, $prepared->stay, $quantities, $until);

        return $held;
    }

    /**
     * Rezerwacja z OPŁACONEJ pozycji zamówienia (zadanie 076, ADR-036 R1, R143/R144) — woła wyłącznie realizator pozycji
     * (`Orders\Fulfilment\ReservationItemFulfiller`), WEWNĄTRZ transakcji `OrderFulfilment`: wiersz stanowiska jest
     * zablokowany, blokada zasobów pozycji trwa, relacja wędkarza istnieje i jest połączona z kontem.
     *
     * Zapis WYŁĄCZNIE z zamrożonej migawki pozycji: bez ponownej wyceny, bez ponownego sprawdzania reguł sprzedaży,
     * zajętości i limitów — sloty i egzemplarze usług przejmuje się od pozycji (`StayHold::transfer()`), a warunki
     * przepisuje z `snapshot.terms`. ⚠️ Metoda nie przyjmuje wyjątków operatora ani ceny uzgodnionej — kanał wędkarza
     * ich nie ma (R148), więc nie ma tu czego przekazać.
     *
     * Rezerwacja jest od razu potwierdzona i opłacona (źródło `online`, potwierdzenie `payment`, autor — konto
     * kupującego); maila z prośbą o potwierdzenie nie ma. Z bieżących danych pochodzą tylko: kontakt relacji
     * (telefon wędkarz mógł dopisać na podsumowaniu) i pozwolenie zapisane chwilę wcześniej z tego samego zamówienia.
     *
     * @param  PermitPurchase|null  $permit  pozwolenie użyte w rezerwacji — posiadane w chwili zamówienia albo
     *                                       zrealizowane przed chwilą z tego samego zamówienia; `null` = bez pozwolenia
     */
    public function fulfil(OrderItem $item, FisheryAngler $angler, ?User $buyer, ?PermitPurchase $permit): Reservation
    {
        $now = CarbonImmutable::now();
        $terms = (array) ($item->snapshot['terms'] ?? []);

        $reservation = Reservation::query()->create([
            'fishery_id' => $angler->fishery_id,
            'position_id' => $item->position_id,
            // Typ z zamrożonych warunków pozycji — pobyt nie niesie bloku dnia (zadanie 084).
            'kind' => ReservationKind::ofTerms($terms),
            'fishery_angler_id' => $angler->getKey(),
            'permit_purchase_id' => $permit?->getKey(),
            'starts_at' => $item->starts_at,
            'ends_at' => $item->ends_at,
            'first_night_on' => $item->first_night_on?->toDateString(),
            'nights' => $item->nights,
            'status' => ReservationStatus::Confirmed,
            'payment_status' => PaymentStatus::Paid,
            'confirmed_at' => $now,
            'confirmation_source' => ConfirmationSource::Payment,
            'source' => ReservationSource::Online,
            'created_by' => $buyer?->getKey(),
        ]);

        // Odmowa (`OrderItemRefused`), gdy rezerwacja nie przejęła kompletu slotów z migawki — wycofuje całą realizację.
        StayHold::takeOver($item, $reservation);

        $reservation->terms()->create([
            ...$terms,
            'contact_snapshot' => $angler->effectiveContact(),
            // Zakup usunięty między zamówieniem a płatnością zostaje w zamrożonych warunkach (jak `BookingPermitResult::kept()`).
            'permit' => ReservationTermsSnapshot::permit($permit) ?? ($terms['permit'] ?? null),
        ]);

        return $reservation->refresh();
    }

    /**
     * @param  callable(): Reservation  $operation
     */
    private function attempt(callable $operation): BookingOutcome
    {
        try {
            return BookingOutcome::succeeded(WriteTransaction::run($operation));
        } catch (BookingRefused $refusal) {
            return $refusal->outcome;
        }
    }

    /**
     * Zapis nowej rezerwacji albo nowych warunków istniejącej (`$change`). Kroki 1–8 w kolejności, która
     * jest niezmiennikiem (`dostepnosc.md` §6): kroki 1–7 w `prepare()`, krok 8 tutaj. Decyzje kroków 3–7 podejmują
     * klasy bez efektów ubocznych (`BookingOccupancy`, `BookingPermit`, `BookingPricing`, `BookingServiceCheck`,
     * `BookingExceptions`); każda odmowa zapada w tej klasie, przez `refuseWith()` (zadanie 061, R1).
     */
    private function write(BookingRequest $request, ?BookingChange $change = null): Reservation
    {
        $existing = $change?->reservation;
        $prepared = $this->prepare($request, $change);
        $position = $prepared->position;
        $stay = $prepared->stay;
        $quote = $prepared->quote;
        $permit = $prepared->permit;
        $pricing = $prepared->pricing;
        $exceptions = $prepared->exceptions;

        // 8. Zapis.
        // Wędkarz z innego łowiska organizacji z adresem zajętym tutaj przez inną osobę → odmowa (063, R4).
        $angler = FisheryAnglerResolver::resolve(
            $request->angler,
            (int) $position->fishery_id,
            fn () => $this->refuseWith(BookingOutcome::problem(BookingProblem::EmailTaken)),
        );
        $reservation = $this->saveReservation($request, $stay, $angler, $existing, $permit->permit);
        $this->occupy($reservation, $stay, $quote);

        $terms = ReservationTermsSnapshot::build(
            $position,
            $stay->nights,
            $request->anglers,
            $request->companions,
            $pricing->breakdown,
            $quote,
            $request->agreedTotalCents,
            [
                ...$exceptions->unaffected(),
                ...$permit->exceptions,
                ...$pricing->exceptions,
                ...$prepared->services->exceptions,
                ...$exceptions->forAgreedPrice($request, $pricing->agreedPriceUnchanged, $pricing->computedTotalCents($quote)),
            ],
            $angler->effectiveContact(),
            $permit->permit,
        );

        $this->saveTerms($reservation, $terms, $request, $change, $prepared->keepsPrice);

        return $reservation->refresh();
    }

    /**
     * Kroki 1–7 zapisu: blokada stanowiska, doby, zajętość, pojemność, pozwolenie, oferta z ceną i usługi z limitem.
     * Wspólne dla rezerwacji (`write()`) i blokady zasobów zamówienia (`hold()`) — reguły sprzedaży mają jeden dom.
     *
     * @param  list<LongTermPermit>  $purchasedPermits  wyłącznie z `hold()` — pozwolenia kupowane w tym samym zamówieniu
     */
    private function prepare(BookingRequest $request, ?BookingChange $change = null, array $purchasedPermits = []): PreparedBooking
    {
        if ($request->nights < 1 || $request->anglers < 1 || $request->companions < 0) {
            throw new InvalidArgumentException('A stay needs at least one night and one angler.');
        }

        $existing = $change?->reservation;

        // 1. Blokada wiersza stanowiska, świeży odczyt łowiska.
        $position = $this->lockedPosition($request, $existing);
        $fishery = $position->fishery ?? throw new InvalidArgumentException("Position {$position->id} has no fishery.");

        // Zmiana warunków: własne sloty i egzemplarze nie kolidują z nowym terminem. Odmowa niżej
        // wycofa ich usunięcie razem z całą transakcją.
        if ($existing !== null) {
            $this->release($existing);
        }

        // 2. Doby pobytu — liczy je wyłącznie `FishingDayCalendar` (`dostepnosc.md` §1).
        $first = CarbonImmutable::parse($request->startsOn, $fishery->timezoneName())->startOfDay();
        $stay = new BookingStay($position, $first, $this->nights(new FishingDayCalendar($fishery), $first, $request->nights));

        // 3. Zajętość i 4. pojemność.
        $this->assertFree($stay);
        $this->assertCapacity($position, $request);

        // 4a. Pozwolenie — status posiadacza, wymóg stanowiska i limity rodzaju, pod blokadą wierszy pozwoleń (064).
        // Wycena usług zależy tylko od rodzajów pozwoleń, więc powstaje tu: z nią widać, czy zmiana zostawia cenę
        // zamrożoną — wtedy pozwolenie idzie razem z ceną, bez ponownego doboru (`BookingChange::keepsPrice()`).
        $exceptions = new BookingExceptions($existing?->terms->exceptions ?? []);
        $entitlement = $this->entitlement($request, $stay, $existing, $purchasedPermits);
        $quote = (new StayOffer($position, heldPermitIds: $entitlement->heldPermitIds, unpaidPermitIds: $entitlement->unpaidPermitIds))->services($first, $request->nights, $request->services, $existing?->getKey());
        $keepsPrice = $change?->keepsPrice($request, $stay, $quote) ?? false;
        $permit = $change !== null && $keepsPrice
            ? BookingPermitResult::kept($entitlement, $change->reservation, $exceptions->keptPermit())
            : $this->unlessRefused((new BookingPermit($exceptions))->check($entitlement, $request));

        // 5–6. Oferta: sprzedawalność, potem cena — z wyjątkami operatora; cena uzgodniona.
        $offer = new StayOffer($position, holding: $permit->holding(), heldPermitIds: $permit->heldPermitIds(), unpaidPermitIds: $permit->unpaidPermitIds());
        $pricing = $this->unlessRefused((new BookingPricing($position, $exceptions, $existing?->terms?->agreed_total_cents, $permit->holding()->isHolder()))
            ->resolve($request, $first, $offer->offer($first, $request->nights, $request->anglers, $request->companions)));

        // 7. Usługi — niedostępne jako wyjątek operatora, potem limit egzemplarzy pod blokadą.
        $services = $this->unlessRefused((new BookingServiceCheck($exceptions))->check($quote, $request));

        $this->assertStock($services->limited, $stay, $existing);

        return new PreparedBooking($position, $first, $stay, $exceptions, $permit, $pricing, $quote, $services, $keepsPrice);
    }

    /**
     * Krok 1: blokada wiersza stanowiska — przy zmianie stanowiska obu, rosnąco po id (bez zakleszczeń).
     * Kontrola w transakcji czyta ŚWIEŻO: odczyty łowiska sprzed blokady wiersza (np. z siatki kalendarza
     * w tym samym żądaniu) nie mogą trafić do nowego pytania o dostępność (ADR-029, reguła 5).
     */
    private function lockedPosition(BookingRequest $request, ?Reservation $existing): Position
    {
        $positionIds = array_values(array_unique(array_filter([
            (int) $request->position->getKey(),
            $existing !== null ? (int) $existing->position_id : null,
        ])));
        sort($positionIds);

        $locked = Position::query()->whereKey($positionIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $position = $locked->get((int) $request->position->getKey())
            ?? throw new InvalidArgumentException('The position does not exist.');
        $position->load('fishery');

        if ($position->fishery !== null) {
            FisheryReadCache::instance()->forget($position->fishery);
        }

        // Blokady zakupu online po terminie nie zajmują niczego, ale ich wiersze trzymają indeks unikalny —
        // znikają tu, pod blokadą wiersza stanowiska, zanim zapis zapyta o zajętość (zadanie 074, R114).
        StayHold::purgeExpired($positionIds);

        return $position;
    }

    /**
     * Krok 2: doby pobytu. Doba bez konfiguracji to odmowa, nie błąd.
     *
     * @return list<FishingDay>
     */
    private function nights(FishingDayCalendar $calendar, CarbonImmutable $first, int $count): array
    {
        $nights = [];

        for ($offset = 0; $offset < $count; $offset++) {
            $night = $calendar->dayStartingOn($first->addDays($offset));

            if (! $night instanceof FishingDay) {
                $this->refuseWith(BookingOutcome::refused(SaleUnavailabilityReason::FishingDayNotConfigured));
            }

            $nights[] = $night;
        }

        return $nights;
    }

    /**
     * Krok 4a: co pozwolenia wędkarza dają w tym pobycie (zadanie 064). Osoba wędkarza bez zakładania relacji —
     * relację zapis zakłada dopiero w kroku 8. ⚠️ Wiersze pozwoleń-kandydatów blokowane rosnąco po id PRZED
     * liczeniem limitów: dwie równoległe rezerwacje na tym samym pozwoleniu liczą je kolejno (R6).
     *
     * @param  list<LongTermPermit>  $purchasedPermits
     */
    private function entitlement(BookingRequest $request, BookingStay $stay, ?Reservation $existing, array $purchasedPermits): PermitEntitlement
    {
        $fisheryId = (int) $stay->position->fishery_id;
        $person = FisheryAnglerResolver::known($request->angler, $fisheryId)?->organization_angler_id;

        PermitPurchase::query()
            ->whereKey(PermitEntitlements::candidateIds($person, $fisheryId, $stay->first, count($stay->nights)))
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        return PermitEntitlements::resolve($person, $stay->position, $stay->first, count($stay->nights), $existing?->getKey(), purchasing: $purchasedPermits);
    }

    /**
     * Wynik klasy decyzyjnej albo odmowa zapisu — jedno miejsce zamiany `BookingOutcome` na wycofanie transakcji.
     *
     * @template T of object
     *
     * @param  T|BookingOutcome  $result
     * @return T
     */
    private function unlessRefused(object $result): object
    {
        if ($result instanceof BookingOutcome) {
            $this->refuseWith($result);
        }

        return $result;
    }

    /**
     * Krok 3: zajętość — nowa instancja dostępności, czyta stan PO założeniu blokady. Nieomijalna: rezerwacja
     * (`Occupied`) i blokada zakupu online (`HeldByOnlineOrder`, z czasem końca) odmawiają w każdym kanale.
     */
    private function assertFree(BookingStay $stay): void
    {
        $refusal = BookingOccupancy::refusal($stay);

        if ($refusal !== null) {
            $this->refuseWith($refusal);
        }
    }

    /** Krok 4: pojemność — walidacja składu, nie zajętość (ADR-025 pkt 8; `BookingCapacity`). */
    private function assertCapacity(Position $position, BookingRequest $request): void
    {
        $refusal = BookingCapacity::refusal($position, $request->anglers, $request->companions);

        if ($refusal !== null) {
            $this->refuseWith($refusal);
        }
    }

    /**
     * Krok 7, limit egzemplarzy: pod blokadą wiersza każdej usługi z limitem (rosnąco po id), ponowne
     * liczenie po blokadzie. Wyjątku od wyczerpanego limitu nie ma w żadnym kanale.
     *
     * @param  array<int, StayServiceLine>  $limited
     */
    private function assertStock(array $limited, BookingStay $stay, ?Reservation $existing): void
    {
        if ($limited === []) {
            return;
        }

        $services = AdditionalService::query()->whereKey(array_keys($limited))->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        foreach ($limited as $id => $line) {
            $remaining = ServiceStock::remaining($services->get($id) ?? $line->service, $stay->nights, $existing?->getKey());

            if ($remaining !== null && $line->quantity > $remaining) {
                $this->refuseWith(BookingOutcome::problem(BookingProblem::ServiceLimitExceeded, serviceId: $id));
            }
        }
    }

    /** Krok 8: wiersz rezerwacji — nowy albo zaktualizowany przy zmianie warunków. */
    private function saveReservation(BookingRequest $request, BookingStay $stay, FisheryAngler $angler, ?Reservation $existing, ?PermitPurchase $permit): Reservation
    {
        $attributes = [
            'fishery_id' => $stay->position->fishery_id,
            'position_id' => $stay->position->getKey(),
            'fishery_angler_id' => $angler->getKey(),
            'permit_purchase_id' => $permit?->getKey(),
            'starts_at' => $stay->startsAt(),
            'ends_at' => $stay->endsAt(),
            'first_night_on' => $stay->first->toDateString(),
            'nights' => $request->nights,
            'internal_note' => $request->internalNote,
        ];

        if ($existing === null) {
            return Reservation::query()->create(array_merge($attributes, BookingStatus::initial($request->confirmBy, $request->source, $request->actor)));
        }

        // Niepotwierdzona rezerwacja przeniesiona na wcześniej nie może mieć terminu potwierdzenia po starcie
        // pobytu — inaczej `expire()` nigdy by jej nie wygasił (ADR-024 akt. pkt 7). Okna nie przedłużamy.
        if ($existing->status === ReservationStatus::Pending
            && $existing->confirm_by !== null
            && $existing->confirm_by > $stay->startsAt()) {
            $attributes['confirm_by'] = $stay->startsAt();
        }

        $existing->update($attributes);

        return $existing;
    }

    /** Krok 8: zajętość — slot na każdą dobę i egzemplarze wybranych usług na cały pobyt. */
    private function occupy(Reservation $reservation, BookingStay $stay, StayServicesQuote $quote): void
    {
        foreach ($stay->nights as $night) {
            ReservationSlot::query()->create([
                'reservation_id' => $reservation->getKey(),
                'position_id' => $stay->position->getKey(),
                'slot_type' => SlotType::FishingDay,
                'starts_at' => $night->startsAt,
                'ends_at' => $night->endsAt,
            ]);
        }

        foreach ($quote->chosen() as $line) {
            ReservationServiceItem::query()->create([
                'reservation_id' => $reservation->getKey(),
                'additional_service_id' => $line->service->getKey(),
                'quantity' => $line->quantity,
                'starts_at' => $stay->startsAt(),
                'ends_at' => $stay->endsAt(),
            ]);
        }
    }

    /**
     * Krok 8: zamrożone warunki. Przy zmianie warunków zostaje to, co zamrożone (`keepFrozen()`),
     * a stare i nowe wartości trafiają do dziennika z powodem zmiany.
     *
     * @param  array<string, mixed>  $terms  świeżo złożone warunki
     */
    private function saveTerms(Reservation $reservation, array $terms, BookingRequest $request, ?BookingChange $change, bool $keepsPrice): void
    {
        if ($change === null) {
            $reservation->terms()->create($terms);

            return;
        }

        $reservation->terms()->updateOrCreate([], $this->keepFrozen($change, $terms, $keepsPrice));

        activity(Reservation::LOG_NAME)
            ->performedOn($reservation)
            ->causedBy($request->actor)
            ->event('terms_changed')
            ->withChanges([
                'old' => $change->before,
                'attributes' => $reservation->only(BookingChange::TERMS_DRIVERS),
            ])
            ->withProperties(['reason' => $change->reason])
            ->log('terms_changed');
    }

    /**
     * Przy zmianie warunków zostaje to, co zamrożone (ADR-026 pkt 3 i 5; 047, C2):
     * - polityka zwrotu, wersje dokumentów i kontakt z chwili rezerwacji — nigdy z bieżącej konfiguracji;
     * - cena z rozbiciem, usługi i pozwolenie — gdy zmiana zostawia cenę (`BookingChange::keepsPrice()`).
     *
     * @param  array<string, mixed>  $terms  świeżo złożone warunki
     * @return array<string, mixed>
     */
    private function keepFrozen(BookingChange $change, array $terms, bool $keepsPrice): array
    {
        $old = $change->reservation->terms;

        if ($old === null) {
            return $terms;
        }

        $terms['refund_policy'] = $old->refund_policy;
        $terms['documents'] = $old->documents;
        $terms['contact_snapshot'] = $old->contact_snapshot;

        if ($keepsPrice) {
            // ⚠️ `schema_version` idzie razem z rozbiciem: przepisane rozbicie ma kształt wersji, w której powstało
            // (wersja 2 z zadania 060 zmieniła wyłącznie rozbicie ceny). Pozwolenie idzie razem z ceną, którą wyznaczyło
            // (zadanie 064) — kolumnę rezerwacji ustawił już krok 4a (`BookingPermitResult::kept()`).
            foreach (['price_breakdown', 'stay_total_cents', 'services', 'services_total_cents', 'computed_total_cents', 'schema_version', 'permit'] as $field) {
                $terms[$field] = $old->{$field};
            }

            $terms['total_cents'] = $terms['agreed_total_cents'] ?? (int) $old->computed_total_cents;
        }

        return $terms;
    }

    /**
     * @param  array<int, int>  $positionIds
     */
    private function lockPositions(array $positionIds): void
    {
        $ids = array_values(array_unique(array_filter($positionIds)));
        sort($ids);

        Position::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
    }

    /**
     * Zwolnienie zasobu: sloty i egzemplarze usług znikają, rezerwacja i warunki zostają (ADR-025 pkt 6).
     */
    private function release(Reservation $reservation): void
    {
        ReservationSlot::query()->where('reservation_id', $reservation->getKey())->delete();
        ReservationServiceItem::query()->where('reservation_id', $reservation->getKey())->delete();
    }

    private function refuseWith(BookingOutcome $outcome): never
    {
        throw new BookingRefused($outcome);
    }
}
