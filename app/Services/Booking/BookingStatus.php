<?php

namespace App\Services\Booking;

use App\Enums\ConfirmationSource;
use App\Enums\PaymentStatus;
use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Stan nowej rezerwacji zakładanej ścieżką zapisu (nie z zakupu online): z terminem potwierdzenia — oczekująca,
 * bez niego — potwierdzona przez operatora (ADR-024 pkt 7). Jedna reguła dla pobytu i dnia (zadanie 084) — dniówka
 * i wejściówka wpisane ręcznie potwierdza się w tym samym oknie co dobę (ustalenie 28).
 */
final class BookingStatus
{
    /**
     * @return array<string, mixed>
     */
    public static function initial(?CarbonImmutable $confirmBy, ReservationSource $source, ?User $actor): array
    {
        $confirmed = $confirmBy === null;

        return [
            'status' => $confirmed ? ReservationStatus::Confirmed : ReservationStatus::Pending,
            'payment_status' => PaymentStatus::Unpaid,
            'confirm_by' => $confirmBy,
            'confirmed_at' => $confirmed ? CarbonImmutable::now() : null,
            'confirmation_source' => $confirmed ? ConfirmationSource::Operator : null,
            'source' => $source,
            'created_by' => $actor?->getKey(),
        ];
    }
}
