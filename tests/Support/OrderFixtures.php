<?php

namespace Tests\Support;

use App\Enums\OrderItemKind;
use App\Models\Company;
use App\Models\Fishery;
use App\Models\LongTermPermit;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Position;
use App\Models\User;
use App\Services\Orders\Fulfilment\OrderItemFulfiller;
use App\Services\Orders\Fulfilment\OrderItemFulfillers;
use App\Services\Orders\Fulfilment\OrderItemRefused;
use App\Services\Orders\OrderOutcome;
use App\Services\Orders\OrderPermitRequest;
use App\Services\Orders\OrderPlacement;
use App\Services\Orders\OrderRequest;
use App\Services\Orders\OrderStayRequest;
use LogicException;

/**
 * Wspólne przygotowanie danych dla testów zamówień zakupu online (zadanie 074).
 *
 * Zamówienia tworzy WYŁĄCZNIE `OrderPlacement` — także w testach: zapis z pominięciem usługi nie zakłada blokady
 * zasobów i testowałby stan, którego aplikacja nie wytwarza.
 */
final class OrderFixtures
{
    /**
     * Łowisko z zakupem online: opublikowane, z publiczną dostępnością i firmą; sezon 2026, doba 15:00, stawka 70 zł.
     * Płatności w środowisku testowym działają bez konfiguracji — tryb demonstracyjny z atrapą (075 R65).
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: Fishery, 1: Position, 2: User}
     */
    public static function shop(array $attributes = []): array
    {
        [$fishery, $position, $owner] = ReservationFixtures::bookableFishery(array_merge([
            'published_at' => now(),
            'public_availability_enabled' => true,
        ], $attributes));

        if ($fishery->company_id === null) {
            $fishery->update(['company_id' => Company::factory()->create(['organization_id' => $fishery->organization_id])->getKey()]);
        }

        return [$fishery->fresh(), $position, $owner];
    }

    /** Konto wędkarza. */
    public static function angler(string $email = 'wedkarz@example.com'): User
    {
        return User::factory()->create(['name' => 'Wojciech Wędkarz', 'email' => $email, 'phone' => '+48500600700']);
    }

    /**
     * Rodzaj pozwolenia obejmujący łowisko (sezon maj–grudzień 2026, 450 zł).
     *
     * @param  array<string, mixed>  $state
     */
    public static function permit(Fishery $fishery, array $state = []): LongTermPermit
    {
        return LongTermPermit::factory()->forFishery($fishery)->create(array_merge([
            'name' => 'Roczne 2026',
            'is_active' => true,
            'valid_from' => '2026-05-01',
            'valid_to' => '2026-12-31',
            'price' => 450,
            'sales_limit' => null,
            'is_for_child' => false,
        ], $state))->fresh();
    }

    /**
     * @param  array<int, int>  $services
     */
    public static function stay(Position $position, string $startsOn = '2026-05-13', int $nights = 2, array $services = []): OrderStayRequest
    {
        return new OrderStayRequest($position->fresh(), $startsOn, $nights, services: $services);
    }

    /**
     * @param  list<LongTermPermit|OrderPermitRequest>  $permits
     */
    public static function attempt(User $user, Fishery $fishery, ?OrderStayRequest $stay = null, array $permits = []): OrderOutcome
    {
        $permits = array_map(fn ($permit) => $permit instanceof OrderPermitRequest ? $permit : new OrderPermitRequest($permit), $permits);

        return app(OrderPlacement::class)->place(new OrderRequest($user, $fishery->fresh(), $stay, $permits));
    }

    /**
     * Zamówienie, które MUSI powstać — inaczej test przygotowuje zły stan.
     *
     * @param  list<LongTermPermit|OrderPermitRequest>  $permits
     */
    public static function place(User $user, Fishery $fishery, ?OrderStayRequest $stay = null, array $permits = []): Order
    {
        $outcome = self::attempt($user, $fishery, $stay, $permits);

        if (! $outcome->succeeded || $outcome->order === null) {
            throw new LogicException('Fixture order failed: '.$outcome->message());
        }

        return $outcome->order;
    }

    /**
     * Zaślepki realizatorów pozycji (realizatory rezerwacji i pozwolenia dostarczają zadania 076 i 077): każda pozycja
     * „powstaje" jako wpis w dzienniku wywołań i wskazanie na pozycji; rodzaj z `$refuse` odmawia.
     *
     * @param  list<string>  $calls  kolejność wywołań: „rodzaj:id pozycji"
     */
    public static function stubFulfillers(array &$calls, ?OrderItemKind $refuse = null): void
    {
        $registry = app(OrderItemFulfillers::class);

        foreach (OrderItemKind::cases() as $kind) {
            $registry->register($kind, new class($calls, $refuse) implements OrderItemFulfiller
            {
                /**
                 * @param  list<string>  $calls
                 */
                public function __construct(private array &$calls, private readonly ?OrderItemKind $refuse) {}

                public function fulfil(OrderItem $item, Order $order): void
                {
                    $this->calls[] = $item->kind->value.':'.$item->getKey();

                    // Ślad zapisu w bazie — „wszystko albo nic" ma go wycofać razem z resztą.
                    $order->update(['documents' => [...($order->documents ?? []), $item->kind->value => $item->getKey()]]);

                    if ($item->kind === $this->refuse) {
                        throw new OrderItemRefused('refused by the stub');
                    }

                    // Zaślepka nie tworzy rezerwacji ani pozwolenia — wskazanie zostaje w pamięci pozycji.
                    $item->setAttribute($item->kind === OrderItemKind::Reservation ? 'reservation_id' : 'permit_purchase_id', 1);
                    $item->syncOriginal();
                }
            });
        }
    }
}
