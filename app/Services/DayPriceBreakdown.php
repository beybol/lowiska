<?php

namespace App\Services;

use App\Enums\DayHolderEffect;
use App\Enums\ParticipantRole;
use App\Enums\ReservationKind;

/**
 * Wycena DNIA — dniówki albo wejściówki (zadanie 084): rozbicie, nie jedna liczba, jak `StayPriceBreakdown` dla doby.
 *
 * Składowe: stawka łowiącego × łowiący, stawka osoby towarzyszącej × towarzyszący (083), opłata rezerwacyjna dniówki
 * (082, tylko dniówka) i ulga posiadacza pozwolenia wg „Wpływu na dniówki" (083, `DayHolderEffect`). Kwoty w groszach.
 *
 * ⚠️ Brak stawki łowiącego to brak ceny (`anglerRateInCents === null`, 083-R3) — odmowę nazywa warstwa oferty dnia.
 */
final readonly class DayPriceBreakdown
{
    public function __construct(
        public ReservationKind $kind,
        public int $anglers,
        public int $companions,
        public ?int $anglerRateInCents,
        public int $companionRateInCents,
        public int $reservationFeeInCents,
        // Wpływ pozwolenia użytego w wycenie — `null` = wycena bez pozwolenia.
        public ?DayHolderEffect $holderEffect = null,
        public int $holderDiscountInCents = 0,
    ) {}

    /**
     * Wycena odtworzona z zamrożonego rozbicia (`reservation_terms.price_breakdown` dnia,
     * `ReservationTermsSnapshot::dayBreakdown()`) — do opisu ceny dla wędkarza (zadanie 086). `null`, gdy rozbicia nie ma
     * (cena uzgodniona bez stawki) albo nie jest rozbiciem dnia.
     *
     * @param  array<string, mixed>|null  $snapshot
     */
    public static function fromSnapshot(?array $snapshot): ?self
    {
        $kind = ReservationKind::tryFrom((string) ($snapshot['kind'] ?? ''));

        if ($kind === null) {
            return null;
        }

        $lines = [];

        foreach ((array) ($snapshot['lines'] ?? []) as $line) {
            $lines[(string) ($line['role'] ?? '')] = $line;
        }

        $angler = $lines[ParticipantRole::Angler->value] ?? [];
        $companion = $lines[ParticipantRole::Companion->value] ?? [];

        return new self(
            $kind,
            (int) ($angler['people'] ?? 1),
            (int) ($companion['people'] ?? 0),
            isset($angler['amount_per_person_cents']) ? (int) $angler['amount_per_person_cents'] : null,
            (int) ($companion['amount_per_person_cents'] ?? 0),
            (int) ($snapshot['reservation_fee_cents'] ?? 0),
            DayHolderEffect::tryFrom((string) ($snapshot['holder_effect'] ?? '')),
            (int) ($snapshot['holder_discount_cents'] ?? 0),
        );
    }

    public function isPriced(): bool
    {
        return $this->anglerRateInCents !== null;
    }

    public function anglersInCents(): int
    {
        return $this->anglers * (int) $this->anglerRateInCents;
    }

    public function companionsInCents(): int
    {
        return $this->companions * $this->companionRateInCents;
    }

    /** Stawki osób przed ulgą posiadacza, bez opłaty rezerwacyjnej. */
    public function subtotalInCents(): int
    {
        return $this->anglersInCents() + $this->companionsInCents();
    }

    public function totalInCents(): int
    {
        return max(0, $this->subtotalInCents() + $this->reservationFeeInCents - $this->holderDiscountInCents);
    }
}
