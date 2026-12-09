<?php

namespace App\Services\Orders;

use App\Enums\AnglerLinkStatus;
use App\Enums\OrderItemKind;
use App\Enums\OrderProblem;
use App\Enums\OrderStatus;
use App\Enums\ReservationSource;
use App\Models\Fishery;
use App\Models\FisheryAngler;
use App\Models\LongTermPermit;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PermitPurchase;
use App\Models\Position;
use App\Models\User;
use App\Services\AnglerDetails;
use App\Services\Booking\BookingRefused;
use App\Services\Booking\BookingRequest;
use App\Services\Booking\PreparedBooking;
use App\Services\Booking\ReservationBooking;
use App\Services\Permits\PermitEntitlements;
use App\Services\Permits\PermitGuardians;
use App\Services\Permits\PermitSale;
use App\Services\Permits\PermitSaleRefused;
use App\Services\Permits\SameOrderPermits;
use App\Services\ReservationTermsSnapshot;
use App\Services\WriteTransaction;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * JEDYNE miejsce tworzące zamówienie wędkarza (zadanie 074, ADR-036 opcja A): zamówienie powstaje razem z blokadą
 * zasobów — stanowiska na doby pobytu, egzemplarzy usług i miejsca w limicie sprzedaży pozwoleń — na
 * `config('orders.hold_minutes')` minut, w jednej transakcji `WriteTransaction::run()`.
 *
 * Reguły sprzedaży sprawdzają ścieżki zapisu, nie ta klasa: pobyt — `ReservationBooking::hold()` (kroki 1–7, kanał
 * `Online`: bez wyjątków operatora i bez ceny uzgodnionej), dzień — `ReservationBooking::holdDay()` przez
 * `OrderDayItem` (zadanie 086), pozwolenie — `PermitSale::reserve()`. Odmowa którejkolwiek
 * pozycji wycofuje całość, także porzucenie poprzedniego zamówienia. Pozwolenie własne kupowane razem z pobytem
 * liczy się dla niego jak posiadane (zadanie 076, R145) — pobyt dostaje rodzaje z żądania, regułę niesie `PermitEntitlements`.
 *
 * ⚠️ Kolejność blokad wierszy (R111, bez zakleszczeń z zapisem operatora): konto → poprzednie zamówienia konta →
 * stanowisko → rodzaje pozwoleń rosnąco po id. Relacja wędkarza z łowiskiem, rezerwacja i pozwolenie NIE powstają —
 * dopiero przy realizacji (`OrderFulfilment`); do opłacenia łowisko nie widzi wędkarza (R52).
 *
 * ⚠️ Konto ma najwyżej jedno zamówienie oczekujące (R113): blokada wiersza konta szereguje równoległe „Dalej"
 * z dwóch kart, a nowe zamówienie porzuca poprzednie i zwalnia jego blokadę w tej samej transakcji.
 */
final class OrderPlacement
{
    public function __construct(
        private readonly ReservationBooking $booking,
        private readonly PermitSale $permits,
        private readonly OrderLifecycle $lifecycle,
    ) {}

    public function place(OrderRequest $request): OrderOutcome
    {
        // Limit nowych zamówień na konto i IP (R264) — po odmowach bez blokad, żeby „zakup niedostępny” brzmiał jak zawsze.
        $problem = $this->problemWith($request) ?? (OrderPlacementLimit::allows($request) ? null : OrderProblem::TooManyOrders);

        if ($problem !== null) {
            return OrderOutcome::refused($problem);
        }

        try {
            $order = WriteTransaction::run(fn (): Order => $this->write($request));
            OrderPlacementLimit::record($request);

            return OrderOutcome::succeeded($order);
        } catch (BookingRefused $refusal) {
            return OrderOutcome::stayRefused($refusal->outcome);
        } catch (PermitSaleRefused $refusal) {
            return OrderOutcome::permitRefused($refusal->problem);
        }
    }

    /** Odmowy, które nie potrzebują blokad: zakup online niedostępny, puste zamówienie, stanowisko obcego łowiska. */
    private function problemWith(OrderRequest $request): ?OrderProblem
    {
        if (! OnlineSale::availableIn($request->fishery)) {
            return OrderProblem::OnlineSaleUnavailable;
        }

        if ($request->isEmpty()) {
            return OrderProblem::Empty;
        }

        // Rodzaj pozwolenia spoza łowiska odrzuca `PermitSale` (zakres rodzaju czytany pod blokadą wiersza).
        $position = $request->position();

        return $position !== null && (int) $position->fishery_id !== (int) $request->fishery->getKey()
            ? OrderProblem::ForeignItem
            : null;
    }

    private function write(OrderRequest $request): Order
    {
        $user = User::query()->whereKey($request->user->getKey())->lockForUpdate()->firstOrFail();
        // Czas czytany po blokadzie konta — termin blokady liczy się od chwili, gdy zamówienie naprawdę powstaje.
        $now = CarbonImmutable::now();
        $until = $now->addMinutes((int) config('orders.hold_minutes'));

        // Stanowisko nowego pobytu blokowane razem ze stanowiskami zamykanych zamówień, PRZED zwolnieniem ich slotów.
        $this->lifecycle->closePendingOf($user, $now, array_filter([(int) $request->position()?->getKey()]));

        $order = Order::query()->create([
            'number' => OrderNumber::unique($now),
            'fishery_id' => $request->fishery->getKey(),
            'user_id' => $user->getKey(),
            'status' => OrderStatus::AwaitingPayment,
            'currency' => $request->fishery->currency?->name,
            'total_cents' => 0,
            'hold_expires_at' => $until,
        ]);

        $relation = self::relationOf($user, $request->fishery);
        $kinds = $this->lockResources($request, $relation);
        $total = 0;

        if ($request->stay !== null) {
            $total += $this->holdStay($order, $request->stay, $user, $relation, $until, self::ownKinds($request->permits, $kinds))->amount_cents;
        }

        if ($request->day !== null) {
            $total += (new OrderDayItem($this->booking))
                ->hold($order, $request->fishery, $request->day, $user, $relation, $until, self::ownKinds($request->permits, $kinds))
                ->amount_cents;
        }

        $total += $this->holdPermits($order, $request->fishery, $request->permits, $relation);

        $order->update(['total_cents' => $total]);

        return $order->refresh()->load('items');
    }

    /**
     * Blokady wierszy z góry, w kolejności jedynej ścieżki zapisu i realizacji (`OrderFulfilment::lockResources()`,
     * ADR-036): stanowisko, potem rodzaje pozwoleń rosnąco po id — dwa zamówienia z tymi samymi rodzajami w odwrotnej
     * kolejności się nie zakleszczą. ⚠️ Pobyt blokuje dalej wiersze pozwoleń-kandydatów i usług, a pozwolenia — wiersze
     * pozwoleń osoby; rodzaje MUSZĄ być zablokowane przed nimi, bo wpis operatora (`PermitSale`) idzie rodzaj → pozwolenia.
     * `ReservationBooking::hold()` i `PermitSale::reserve()` blokują te same wiersze ponownie — w tej samej transakcji to
     * nie zmienia kolejności.
     *
     * @return Collection<int, LongTermPermit> rodzaje pozwoleń żądania, świeżo odczytane pod blokadą, kluczowane id
     */
    private function lockResources(OrderRequest $request, ?FisheryAngler $relation): Collection
    {
        if ($request->position() !== null) {
            Position::query()->whereKey($request->position()->getKey())->lockForUpdate()->first();
        }

        $ids = array_values(array_unique(array_map(fn (OrderPermitRequest $permit): int => (int) $permit->permit->getKey(), $request->permits)));

        $kinds = $ids === []
            ? new Collection
            : LongTermPermit::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        $this->lockGuardianPermits($request, $relation, $kinds);

        return $kinds;
    }

    /**
     * Zamówienie z pozycją „dla dziecka": pozwolenia opiekuna blokuje się Z GÓRY, razem z pozwoleniami-kandydatami
     * pobytu — jednym zapytaniem, rosnąco po id. Bez tego pobyt zablokowałby usługi, a dopiero potem
     * `PermitSale::reserve()` sięgnęłoby po pozwolenia opiekuna — odwrotnie niż zapis rezerwacji tej samej osoby
     * (pozwolenia-kandydaci → usługi), czyli zakleszczenie. Obie ścieżki blokują te wiersze ponownie, w tej samej
     * transakcji. Zamówienie bez pozycji „dla dziecka" niczego tu nie blokuje — kandydatów blokuje `hold()`.
     *
     * @param  Collection<int, LongTermPermit>  $kinds
     */
    private function lockGuardianPermits(OrderRequest $request, ?FisheryAngler $relation, Collection $kinds): void
    {
        $person = $relation?->organization_angler_id;
        $children = $kinds->filter(fn (LongTermPermit $kind): bool => (bool) $kind->is_for_child);

        if ($person === null || $children->isEmpty()) {
            return;
        }

        $fisheryId = (int) $request->fishery->getKey();
        $ids = $request->stay === null ? [] : PermitEntitlements::candidateIds((int) $person, $fisheryId, $request->stay->startsOn, $request->stay->nights);

        foreach ($children as $kind) {
            $ids = [...$ids, ...PermitGuardians::justifying((int) $person, $fisheryId, $kind->valid_from, $kind->valid_to)->pluck('id')->all()];
        }

        PermitPurchase::query()->whereKey(array_unique($ids))->orderBy('id')->lockForUpdate()->get();
    }

    /**
     * Rodzaje pozwoleń WŁASNYCH kupowane w tym zamówieniu — pobyt liczy je jak posiadane (zadanie 076, R145):
     * wymóg stanowiska, limity rodzaju, cena posiadacza i wymóg usług. Pozwolenie dla dziecka nie uprawnia do
     * rezerwacji. Regułę niesie `PermitEntitlements`; czy rodzaj wolno sprzedać, sprawdza `PermitSale::reserve()`
     * niżej w tej samej transakcji — odmowa pozwolenia wycofuje także blokadę pobytu.
     *
     * @param  list<OrderPermitRequest>  $permits
     * @param  Collection<int, LongTermPermit>  $kinds
     * @return list<LongTermPermit>
     */
    private static function ownKinds(array $permits, Collection $kinds): array
    {
        $own = [];

        foreach ($permits as $permit) {
            $kind = $kinds->get((int) $permit->permit->getKey());

            if ($kind !== null && ! $kind->is_for_child) {
                $own[(int) $kind->getKey()] = $kind;
            }
        }

        return array_values($own);
    }

    /**
     * Pozycja rezerwacji: kroki 1–7 jedynej ścieżki zapisu, w kroku 8 sloty i egzemplarze należą do pozycji.
     * Migawka niesie komplet warunków (`ReservationTermsSnapshot`) i przedziały dób — realizacja nie liczy ich od nowa.
     *
     * @param  list<LongTermPermit>  $purchasedPermits  pozwolenia własne z tego samego zamówienia (`ownKinds()`)
     */
    private function holdStay(Order $order, OrderStayRequest $stay, User $user, ?FisheryAngler $relation, CarbonImmutable $until, array $purchasedPermits): OrderItem
    {
        $contact = ['name' => $user->name, 'email' => $user->email, 'phone' => $user->phone];

        return $this->booking->hold(
            new BookingRequest(
                position: $stay->position,
                startsOn: $stay->startsOn,
                nights: $stay->nights,
                // Konto bez połączonej relacji nie ma osoby w organizacji — pozwolenia rozpoznaje się wyłącznie po
                // relacji połączonej z kontem, nigdy po samym adresie e-mail.
                angler: $relation ?? new AnglerDetails((string) $user->name),
                source: ReservationSource::Online,
                actor: $user,
                anglers: $stay->anglers,
                companions: $stay->companions,
                services: $stay->services,
            ),
            fn (PreparedBooking $prepared): OrderItem => $this->stayItem($order, $prepared, $stay, $contact),
            $until,
            $purchasedPermits,
        );
    }

    /**
     * @param  array{name: ?string, email: ?string, phone: ?string}  $contact
     */
    private function stayItem(Order $order, PreparedBooking $prepared, OrderStayRequest $stay, array $contact): OrderItem
    {
        $terms = ReservationTermsSnapshot::build(
            $prepared->position,
            $prepared->stay->nights,
            $stay->anglers,
            $stay->companions,
            $prepared->pricing->breakdown,
            $prepared->quote,
            null,
            [],
            $contact,
            $prepared->permit->permit,
        );
        $slots = [];

        foreach ($prepared->stay->nights as $night) {
            $slots[] = ['starts_at' => $night->startsAt->utc()->toIso8601String(), 'ends_at' => $night->endsAt->utc()->toIso8601String()];
        }

        return OrderItem::query()->create([
            'order_id' => $order->getKey(),
            'kind' => OrderItemKind::Reservation,
            'position_id' => $prepared->position->getKey(),
            'first_night_on' => $prepared->first->toDateString(),
            'nights' => $stay->nights,
            'starts_at' => $prepared->stay->startsAt(),
            'ends_at' => $prepared->stay->endsAt(),
            'amount_cents' => (int) $terms['total_cents'],
            'snapshot' => [
                'schema_version' => OrderItem::SNAPSHOT_VERSION,
                'starts_on' => $prepared->first->toDateString(),
                'nights' => $stay->nights,
                'slots' => $slots,
                'permit_purchase_id' => $prepared->permit->permit?->getKey(),
                // „Pozwolenie przyszłe" (zadanie 076, R145): rodzaj kupowany w tym zamówieniu, który dał pobytowi
                // uprawnienia posiadacza — realizacja wskaże w rezerwacji zakup powstały z pozycji tego rodzaju.
                'future_permit_id' => $prepared->permit->entitlement->future?->getKey(),
                'terms' => $terms,
            ],
        ]);
    }

    /**
     * Pozycje pozwoleń: reguły sprzedaży i limit pod blokadą wiersza rodzaju; miejsce trzyma sama pozycja.
     *
     * ⚠️ Dwie kolejności naraz (zadanie 077, R132/R133). **Blokady** wierszy rodzajów zakłada się z góry, rosnąco po id
     * (`lockResources()`, przed pobytem) — dwa zamówienia z tymi samymi rodzajami w odwrotnej kolejności się nie zakleszczą. **Reguły** sprawdza się
     * w kolejności realizacji: pozwolenia własne przed pozwoleniami dzieci, bo opiekun kupowany w tym samym zamówieniu
     * uzasadnia pozwolenie dziecka, a „jedno na osobę" liczy też wcześniejsze pozycje (`SameOrderPermits`).
     * `PermitSale::reserve()` blokuje wiersz rodzaju ponownie — w tej samej transakcji to nie zmienia kolejności blokad.
     *
     * @param  list<OrderPermitRequest>  $permits
     * @return int suma kwot pozycji w groszach
     */
    private function holdPermits(Order $order, Fishery $fishery, array $permits, ?FisheryAngler $relation): int
    {
        $siblings = new SameOrderPermits;
        $total = 0;

        foreach ($this->ownBeforeChildren($permits) as $permit) {
            $snapshot = $this->permits->reserve($fishery, $permit->permit, $relation?->organization_angler_id, $permit->childName, siblings: $siblings);
            $siblings = $siblings->with($snapshot);

            $total += OrderItem::query()->create([
                'order_id' => $order->getKey(),
                'kind' => OrderItemKind::Permit,
                'long_term_permit_id' => $snapshot['permit_id'],
                'child_name' => $snapshot['child_name'],
                'amount_cents' => (int) $snapshot['price_cents'],
                'snapshot' => ['schema_version' => OrderItem::SNAPSHOT_VERSION, ...$snapshot],
            ])->amount_cents;
        }

        return $total;
    }

    /**
     * Pozwolenia własne przed pozwoleniami dzieci, w obu grupach rosnąco po id rodzaju.
     *
     * @param  list<OrderPermitRequest>  $permits
     * @return list<OrderPermitRequest>
     */
    private function ownBeforeChildren(array $permits): array
    {
        usort($permits, fn (OrderPermitRequest $a, OrderPermitRequest $b): int => [(bool) $a->permit->is_for_child, $a->permit->getKey()] <=> [(bool) $b->permit->is_for_child, $b->permit->getKey()]);

        return $permits;
    }

    /**
     * Relacja wędkarza POŁĄCZONA z kontem — w łowisku sprzedaży, a gdy jej nie ma, w innym łowisku tej samej
     * organizacji (osoba wędkarza jest wspólna, ADR-034). Tylko odczyt: nowej relacji zamówienie nie zakłada.
     */
    public static function relationOf(User $user, Fishery $fishery): ?FisheryAngler
    {
        return FisheryAngler::query()
            ->where('user_id', $user->getKey())
            ->where('status', AnglerLinkStatus::Linked->value)
            ->whereHas('fishery', fn (Builder $fisheries) => $fisheries->where('organization_id', $fishery->organization_id))
            ->orderByRaw('fishery_id = ? desc', [$fishery->getKey()])
            ->orderBy('id')
            ->first();
    }
}
