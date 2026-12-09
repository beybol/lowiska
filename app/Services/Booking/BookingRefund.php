<?php

namespace App\Services\Booking;

use App\Enums\TermsExceptionKind;
use App\Models\Reservation;
use App\Services\RefundPolicy;
use App\Services\ReservationTermsSnapshot;
use Carbon\CarbonImmutable;

/**
 * Zwrot przy anulacji rezerwacji (ADR-026, aktualizacja 10.10; G8) — decyzja bez efektów ubocznych (zadanie 061).
 *
 * Zwrot domyślnie wynika z warunków umowy: anulacja przez łowisko — 100%; rezygnacja wędkarza — polityka
 * zamrożona w warunkach; pobyt rozpoczęty albo polityka nieustawiona — 0%. Inny procent to jawny wyjątek
 * z powodem (`exception`), który zapis dopisuje do warunków.
 */
final readonly class BookingRefund
{
    /**
     * @param  array<string, mixed>|null  $exception
     */
    private function __construct(
        public int $percent,
        public ?array $exception,
    ) {}

    public static function decide(Reservation $reservation, CancellationRequest $request, CarbonImmutable $now): self
    {
        $policy = self::fromTerms($reservation, $request, $now);

        if ($request->refundPercent === null) {
            return new self($policy, null);
        }

        return new self($request->refundPercent, ReservationTermsSnapshot::exception(
            TermsExceptionKind::Refund,
            (string) $request->refundReason,
            $request->actor,
            ['percent' => $request->refundPercent, 'policy_percent' => $policy],
        ));
    }

    private static function fromTerms(Reservation $reservation, CancellationRequest $request, CarbonImmutable $now): int
    {
        if ($request->reason->isByFishery()) {
            return 100;
        }

        // Dniówka i wejściówka — progi dnia, od ZAMROŻONEGO początku dnia (zadanie 086, 084-R5): zmiana godzin łowiska
        // po zakupie nie przesuwa granicy „dzień się zaczął".
        $decision = RefundPolicy::frozen($reservation->fishery, $reservation->terms?->refund_policy, $reservation->isDay())
            ->forCancellation($reservation->first_night_on, $now, $reservation->isDay() ? $reservation->starts_at : null);

        return $decision->percent ?? 0;
    }
}
