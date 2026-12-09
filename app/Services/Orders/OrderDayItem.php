<?php

namespace App\Services\Orders;

use App\Enums\OrderItemKind;
use App\Enums\ReservationSource;
use App\Models\Fishery;
use App\Models\FisheryAngler;
use App\Models\LongTermPermit;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Services\AnglerDetails;
use App\Services\Booking\DayBookingRequest;
use App\Services\Booking\PreparedDayBooking;
use App\Services\Booking\ReservationBooking;
use App\Services\ReservationTermsSnapshot;
use Carbon\CarbonImmutable;

/**
 * Pozycja DNIA zamówienia (zadanie 086, 086-R9) — dniówka albo wejściówka. Wydzielona z `OrderPlacement`, który woła
 * ją WEWNĄTRZ transakcji zamówienia: kroki decyzyjne i blokadę slotu dniówki robi `ReservationBooking::holdDay()`
 * (kanał `Online` — bez wyjątków operatora, z horyzontem i godziną graniczną), tutaj powstaje pozycja z migawką.
 *
 * Kształt migawki (`OrderItem::SNAPSHOT_VERSION` 2): jak pozycja pobytu (`slots`, `permit_purchase_id`,
 * `future_permit_id`, `terms` w kształcie `reservation_terms` z blokiem `day`) plus `day` — typ i data. Wejściówka nie
 * trzyma zasobów: `slots` jest pusta, a liczy ją dopiero rezerwacja po płatności (086-R7 → `DayPassCounter`).
 */
final class OrderDayItem
{
    public function __construct(private readonly ReservationBooking $booking) {}

    /**
     * @param  list<LongTermPermit>  $purchasedPermits  pozwolenia własne z tego samego zamówienia (zadanie 076, R145)
     */
    public function hold(Order $order, Fishery $fishery, OrderDayRequest $day, User $user, ?FisheryAngler $relation, CarbonImmutable $until, array $purchasedPermits): OrderItem
    {
        $contact = ['name' => $user->name, 'email' => $user->email, 'phone' => $user->phone];

        return $this->booking->holdDay(
            new DayBookingRequest(
                kind: $day->kind,
                fishery: $fishery,
                position: $day->position,
                date: $day->date,
                // Pozwolenia rozpoznaje się wyłącznie po relacji połączonej z kontem (jak pobyt).
                angler: $relation ?? new AnglerDetails((string) $user->name),
                source: ReservationSource::Online,
                actor: $user,
                anglers: $day->anglers,
                companions: $day->companions,
            ),
            fn (PreparedDayBooking $prepared): OrderItem => self::item($order, $prepared, $day, $contact),
            $until,
            $purchasedPermits,
        );
    }

    /**
     * @param  array{name: ?string, email: ?string, phone: ?string}  $contact
     */
    private static function item(Order $order, PreparedDayBooking $prepared, OrderDayRequest $day, array $contact): OrderItem
    {
        $window = $prepared->window;
        $terms = ReservationTermsSnapshot::buildDay(
            $prepared->fishery,
            $prepared->position,
            $prepared->kind,
            $window,
            $day->anglers,
            $day->companions,
            $prepared->breakdown,
            null,
            [],
            $contact,
            $prepared->permit->permit,
        );
        $slots = $prepared->position === null
            ? []
            : [['starts_at' => $window->startsAt->utc()->toIso8601String(), 'ends_at' => $window->endsAt->utc()->toIso8601String()]];

        return OrderItem::query()->create([
            'order_id' => $order->getKey(),
            'kind' => OrderItemKind::Reservation,
            'position_id' => $prepared->position?->getKey(),
            'first_night_on' => $window->date->toDateString(),
            'nights' => 1,
            'starts_at' => $window->startsAt,
            'ends_at' => $window->endsAt,
            'amount_cents' => (int) $terms['total_cents'],
            'snapshot' => [
                'schema_version' => OrderItem::SNAPSHOT_VERSION,
                'day' => ['kind' => $prepared->kind->value, 'date' => $window->date->toDateString()],
                'starts_on' => $window->date->toDateString(),
                'nights' => 1,
                'slots' => $slots,
                'permit_purchase_id' => $prepared->permit->permit?->getKey(),
                'future_permit_id' => $prepared->permit->future?->getKey(),
                'terms' => $terms,
            ],
        ]);
    }
}
