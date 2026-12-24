<?php

namespace App\Mail;

use App\Models\Fishery;
use App\Models\FisheryAngler;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PermitPurchase;
use App\Models\Position;
use App\Models\Reservation;
use App\Models\ReservationTerms;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * Rejestr podglądu wiadomości z danymi przykładowymi (zadanie 040) — trasa `/dev/mail-preview`.
 *
 * ⚠️ **Nowa wiadomość dopisuje tu swój wpis** — inaczej nie da się obejrzeć jej wyglądu bez wysyłki,
 * a test podglądu przestaje ją obejmować. Wpis buduje wiadomość bez zapisu w bazie (modele `make()`
 * albo obiekty w pamięci), bo podgląd nie może zostawiać śladów w danych.
 *
 * Podgląd działa wyłącznie w środowiskach `local` i `testing` — trasa nie jest rejestrowana nigdzie
 * indziej, a kontroler sprawdza środowisko jeszcze raz.
 */
final class MailPreviews
{
    /** @var array<int, string> */
    public const ENVIRONMENTS = ['local', 'testing'];

    public static function allowed(): bool
    {
        return app()->environment(self::ENVIRONMENTS);
    }

    /**
     * @return array<string, Closure(): PortalMailable>
     */
    public static function all(): array
    {
        return [
            VerifyEmailMail::key() => fn (): PortalMailable => new VerifyEmailMail(url('/verify-email/1/preview')),
            TwoFactorCodeMail::key() => fn (): PortalMailable => new TwoFactorCodeMail('123456', url('/verify')),
            PasswordChangedMail::key() => fn (): PortalMailable => new PasswordChangedMail,
            ReservationRequestMail::key() => fn (): PortalMailable => new ReservationRequestMail(
                self::sampleReservation(),
                url('/pl/rezerwacja/potwierdzenie/preview-token-preview-token'),
                url('/pl/rezerwacja/rezygnacja/preview-token-preview-token'),
            ),
            PermitRequestMail::key() => fn (): PortalMailable => new PermitRequestMail(
                self::samplePermit(['status' => 'pending']),
                url('/pl/rezerwacja/potwierdzenie/preview-token-preview-token'),
                url('/pl/pozwolenie/rezygnacja/preview-token-preview-token'),
            ),
            PermitNoticeMail::key() => fn (): PortalMailable => new PermitNoticeMail(
                self::samplePermit(),
                url('/pl/pozwolenie/rezygnacja/preview-token-preview-token'),
            ),
            ReservationExpiredMail::key() => fn (): PortalMailable => new ReservationExpiredMail(self::sampleReservation(['status' => 'expired'])),
            AnglerLinkRejectedMail::key() => function (): PortalMailable {
                $angler = new FisheryAngler(['given_name' => 'Jan Kowalski', 'given_email' => 'jan@example.com', 'given_phone' => '+48 600 000 000']);
                $angler->setRelation('fishery', new Fishery(['name' => 'Łowisko Pod Lasem', 'email' => 'kontakt@example.com']));

                return new AnglerLinkRejectedMail($angler, url('/owner/fisheries/preview/anglers'));
            },
            ReservationCancelledMail::key() => fn (): PortalMailable => new ReservationCancelledMail(self::sampleReservation(
                ['status' => 'cancelled', 'cancel_reason' => 'fishery_decision', 'cancel_message' => "Awaria pomostu na stanowisku.\nPrzepraszamy za kłopot."],
            )),
            CompanyAccountSubmittedMail::key() => fn (): PortalMailable => new CompanyAccountSubmittedMail('Pod Lasem sp. z o.o.', url('/owner/companies/preview/edit')),
            CompanyAccountReadyMail::key() => fn (): PortalMailable => new CompanyAccountReadyMail('Pod Lasem sp. z o.o.', url('/owner/fisheries')),
            CompanyAccountReminderMail::key() => fn (): PortalMailable => new CompanyAccountReminderMail('Pod Lasem sp. z o.o.', url('/owner/companies/preview/edit')),
            CompanyAccountWithdrawnMail::key() => fn (): PortalMailable => new CompanyAccountWithdrawnMail('Pod Lasem sp. z o.o.', url('/owner/companies/preview/edit')),
            CompanyAccountAdminMail::key() => fn (): PortalMailable => new CompanyAccountAdminMail('Pod Lasem sp. z o.o.', url('/admin/companies/preview/edit'), contactEmail: 'kontakt@example.com'),
            OrderPaidMail::key() => fn (): PortalMailable => new OrderPaidMail(self::sampleOrder()),
            OrderSoldMail::key() => fn (): PortalMailable => new OrderSoldMail(self::sampleOrder(), url('/owner/fisheries/preview/reservations')),
        ];
    }

    /**
     * Opłacone zamówienie przykładowe w pamięci (zadanie 078) — rezerwacja i pozwolenie, oba już zrealizowane.
     */
    public static function sampleOrder(): Order
    {
        $reservation = self::sampleReservation(['source' => 'online', 'payment_status' => 'paid'])->forceFill(['id' => 4182]);
        $permit = self::samplePermit(['source' => 'online', 'number' => '2027/0241', 'permit_name' => '2 jeziora']);

        $stay = new OrderItem([
            'kind' => 'reservation',
            'first_night_on' => '2026-07-10',
            'nights' => 2,
            'starts_at' => '2026-07-10 13:00:00',
            'ends_at' => '2026-07-12 13:00:00',
            'amount_cents' => 10000,
            'snapshot' => ['terms' => [
                'position_snapshot' => ['name' => 'Stanowisko 11'],
                'anglers' => 1,
                'refund_policy' => [['days' => 14, 'percent' => 100], ['days' => 7, 'percent' => 50]],
            ]],
        ]);
        $stay->setRelation('reservation', $reservation);

        $permitItem = new OrderItem([
            'kind' => 'permit',
            'amount_cents' => 45000,
            'snapshot' => ['permit_name' => '2 jeziora', 'valid_from' => '2027-01-01', 'valid_to' => '2027-12-31'],
        ]);
        $permitItem->setRelation('permitPurchase', $permit);

        $order = new Order(['number' => '2027/K7Q2XM', 'status' => 'paid', 'currency' => 'PLN', 'total_cents' => 55000, 'documents' => []]);
        $order->setRelation('fishery', $reservation->fishery);
        $order->setRelation('user', new User(['name' => 'Tomasz Nowak', 'email' => 'tomasz.nowak@example.com', 'phone' => '+48 601 222 333']));
        $order->setRelation('angler', $reservation->angler);
        $order->setRelation('items', new EloquentCollection([$stay, $permitItem]));

        return $order;
    }

    /**
     * Rezerwacja przykładowa w pamięci — bez zapisu w bazie.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function sampleReservation(array $attributes = []): Reservation
    {
        $fishery = new Fishery(['name' => 'Łowisko Pod Lasem', 'phone' => '+48 500 100 200', 'email' => 'kontakt@example.com', 'timezone' => Fishery::DEFAULT_TIMEZONE]);
        $position = new Position(['name' => 'Stanowisko 7']);
        $angler = new FisheryAngler(['given_name' => 'Jan Kowalski', 'given_email' => 'jan@example.com', 'given_phone' => '+48 600 000 000']);

        $reservation = new Reservation(array_merge([
            'status' => 'confirmed',
            'payment_status' => 'unpaid',
            'starts_at' => '2026-07-10 13:00:00',
            'ends_at' => '2026-07-12 13:00:00',
            'first_night_on' => '2026-07-10',
            'nights' => 2,
            'source' => 'operator',
        ], $attributes));

        $terms = new ReservationTerms([
            'anglers' => 2,
            'companions' => 1,
            'total_cents' => 28000,
            'currency' => 'PLN',
            'position_snapshot' => ['name' => 'Stanowisko 7'],
        ]);

        $reservation->setRelation('fishery', $fishery);
        $reservation->setRelation('position', $position);
        $reservation->setRelation('angler', $angler);
        $reservation->setRelation('terms', $terms);

        return $reservation;
    }

    /**
     * Pozwolenie wędkarza przykładowe w pamięci — bez zapisu w bazie (zadanie 062).
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function samplePermit(array $attributes = []): PermitPurchase
    {
        $fishery = new Fishery(['name' => 'Łowisko Pod Lasem', 'phone' => '+48 500 100 200', 'email' => 'kontakt@example.com', 'timezone' => Fishery::DEFAULT_TIMEZONE]);
        $angler = new FisheryAngler(['given_name' => 'Jan Kowalski', 'given_email' => 'jan@example.com', 'given_phone' => '+48 600 000 000']);

        $purchase = new PermitPurchase(array_merge([
            'permit_name' => 'Pozwolenie roczne 2027',
            'number' => '2027/0042',
            'valid_from' => '2027-01-01',
            'valid_to' => '2027-12-31',
            'is_for_child' => false,
            'price_cents' => 45000,
            'currency' => 'PLN',
            'status' => 'active',
            'source' => 'operator',
        ], $attributes));

        $purchase->setRelation('fishery', $fishery);
        $purchase->setRelation('angler', $angler);

        return $purchase;
    }

    public static function make(string $key): ?PortalMailable
    {
        $factory = self::all()[$key] ?? null;

        return $factory === null ? null : $factory();
    }
}
