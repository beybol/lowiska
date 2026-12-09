<?php

namespace App\Services;

use App\Models\Fishery;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * JEDYNE miejsce odpowiadające na pytanie „jaki procent zwrotu przy odwołaniu w chwili D pobytu
 * zaczynającego się dobą S" (zadanie 021, M7).
 *
 * ⚠️ **Dotyczy wyłącznie odwołania przez WĘDKARZA.** Odwołanie przez łowisko (blokada na sprzedany
 * termin, G8) to zawsze pełny zwrot i nie przechodzi przez progi — tego nie da się skonfigurować.
 *
 * Reguły (rozstrzygnięcia zadania 021):
 * - „N dni przed" to różnica DAT KALENDARZOWYCH w strefie łowiska między dniem rozpoczęcia
 *   pierwszej doby a dniem odwołania; godziny doby nie grają roli;
 * - granica jest DOMKNIĘTA: próg „N dni" obowiązuje, gdy różnica wynosi co najmniej N; odwołanie
 *   wcześniejsze niż najdalszy próg podlega najdalszemu, bliżej niż najbliższy — daje 0%;
 * - odwołać można wyłącznie PRZED rozpoczęciem pierwszej doby — później to przerwanie pobytu;
 * - brak progów to „polityka nieustawiona", a nie 0% ani 100%.
 *
 * ⚠️ Procent liczy się od całej zapłaconej kwoty, ze wszystkimi usługami — samo liczenie kwoty
 * powstaje z płatnościami (D1, D7). Konfiguracja jest bieżąca; zamrożenie w chwili zakupu robi
 * snapshot transakcji (G1, Z1).
 *
 * **Dniówka i wejściówka (zadanie 086, 086-R4, R7) mają OSOBNE progi** (`fisheries.day_sale_refund_policy`), te same
 * reguły z dwiema różnicami: „N dni przed" liczy się do DATY dnia, a odwołać można przed POCZĄTKIEM dnia łowiska
 * (`FishingDayCalendar::daySaleWindowOn()`); brak progów to **bez zwrotu** (0%), nie „polityka nieustawiona" —
 * łowisko ustawia ją świadomie. Brzmienie progów dla wędkarza i panelu ma jeden dom: `lines()`.
 */
final class RefundPolicy
{
    /**
     * @param  array<int, mixed>|null  $frozenTiers  progi zamrożone w warunkach rezerwacji
     *                                               (`reservation_terms.refund_policy`, ADR-026 pkt 5);
     *                                               `null` = bieżąca polityka łowiska
     * @param  bool  $day  polityka dniówek i wejściówek (zadanie 086)
     */
    public function __construct(
        private readonly Fishery $fishery,
        private readonly ?array $frozenTiers = null,
        private readonly bool $day = false,
    ) {}

    /** Bieżąca polityka zwrotu dniówek i wejściówek łowiska (zadanie 086). */
    public static function forDays(Fishery $fishery): self
    {
        return new self($fishery, null, true);
    }

    /**
     * Polityka z chwili umowy — zwrot i anulacja liczą się wyłącznie z warunków rezerwacji,
     * nigdy z bieżącej konfiguracji (ADR-026 pkt 5). Reguły progów zostają tutaj, w jednym domu.
     *
     * @param  array<int, mixed>|null  $tiers
     * @param  bool  $day  warunki dniówki albo wejściówki (zadanie 086)
     */
    public static function frozen(Fishery $fishery, ?array $tiers, bool $day = false): self
    {
        return new self($fishery, $tiers ?? [], $day);
    }

    /**
     * Brzmienie progów dla wędkarza i panelu — podsumowanie zakupu, potwierdzenie, mail, „Moje rezerwacje",
     * szczegóły rezerwacji. Puste progi doby to „polityka nieustawiona", puste progi dnia — „bez zwrotu" (086-R7).
     *
     * @param  array<int, mixed>|null  $tiers  progi zamrożone (`reservation_terms.refund_policy`)
     * @return list<string>
     */
    public static function lines(?array $tiers, bool $day = false): array
    {
        $normalized = self::normalize($tiers);

        if ($normalized === []) {
            return [$day ? __('No refund after a day ticket or day pass is cancelled') : __('Refund policy not set')];
        }

        return array_values(array_map(
            fn (array $tier): string => __($day
                ? ':percent% when cancelled at least :days days before the day'
                : ':percent% when cancelled at least :days days before', $tier),
            $normalized,
        ));
    }

    /**
     * Progi od najdalszego do najbliższego.
     *
     * @return array<int, array{days: int, percent: int}>
     */
    public function tiers(): array
    {
        return self::normalize($this->frozenTiers ?? ($this->day ? $this->fishery->day_sale_refund_policy : $this->fishery->refund_policy));
    }

    public function isSet(): bool
    {
        return $this->tiers() !== [];
    }

    /**
     * „0% zawsze" — żaden próg nie zwraca więcej niż 0%. Warunek ROBOCZY ostrzeżenia w panelu:
     * właściwy należy do prawnika (TODO-3, pytanie 3).
     */
    public function refundsNothing(): bool
    {
        return self::refundsNothingIn($this->day ? $this->fishery->day_sale_refund_policy : $this->fishery->refund_policy);
    }

    /**
     * Ten sam warunek dla stanu formularza, zanim trafi do łowiska.
     */
    public static function refundsNothingIn(mixed $tiers): bool
    {
        $normalized = self::normalize($tiers);

        return $normalized !== [] && max(array_column($normalized, 'percent')) === 0;
    }

    /**
     * @param  CarbonInterface|null  $startsAt  zamrożony początek zapisanej rezerwacji (`starts_at`) — rezerwacja dnia
     *                                          ma godziny z chwili zakupu (084-R5); bez niego — z bieżących godzin łowiska
     */
    public function forCancellation(CarbonInterface|string $firstNight, CarbonInterface $cancelledAt, ?CarbonInterface $startsAt = null): RefundDecision
    {
        $timezone = $this->fishery->timezoneName();
        $stayStartsOn = CarbonImmutable::parse($firstNight, $timezone)->startOfDay();
        $cancelled = CarbonImmutable::instance($cancelledAt)->setTimezone($timezone);
        $cutoff = $startsAt !== null ? CarbonImmutable::instance($startsAt) : $this->startsAt($stayStartsOn);

        if ($cancelled >= $cutoff) {
            return RefundDecision::stayStarted();
        }

        // ⚠️ Różnica DAT, liczona w UTC: w strefie łowiska doba przy zmianie czasu ma 23 albo
        // 25 godzin, a `diffInDays()` na momentach dałby ułamek i uciął dzień.
        $daysBefore = (int) CarbonImmutable::parse($cancelled->toDateString(), 'UTC')
            ->diffInDays(CarbonImmutable::parse($stayStartsOn->toDateString(), 'UTC'), false);
        $tiers = $this->tiers();

        // Dzień bez progów to świadome „bez zwrotu" (086-R7); doba bez progów — „polityka nieustawiona".
        if ($tiers === []) {
            return $this->day ? RefundDecision::refund(0, $daysBefore) : RefundDecision::policyNotSet($daysBefore);
        }

        foreach ($tiers as $tier) {
            if ($daysBefore >= $tier['days']) {
                return RefundDecision::refund($tier['percent'], $daysBefore);
            }
        }

        return RefundDecision::refund(0, $daysBefore);
    }

    /**
     * Postać zapisywana i czytana: liczby całkowite, bez duplikatów liczby dni, od najdalszego progu.
     *
     * @return array<int, array{days: int, percent: int}>
     */
    public static function normalize(mixed $tiers): array
    {
        if (! is_array($tiers)) {
            return [];
        }

        $normalized = [];

        foreach ($tiers as $tier) {
            if (! is_array($tier) || ! is_numeric($tier['days'] ?? null) || ! is_numeric($tier['percent'] ?? null)) {
                continue;
            }

            $normalized[(int) $tier['days']] = ['days' => (int) $tier['days'], 'percent' => (int) $tier['percent']];
        }

        krsort($normalized);

        return array_values($normalized);
    }

    /**
     * Chwila, po której odwołania już nie ma — początek pierwszej doby albo, dla dnia, początek dnia łowiska;
     * z `FishingDayCalendar`. Bez godzin — północ dnia rozpoczęcia (łowisko bez godzin i tak nic nie sprzedaje).
     */
    private function startsAt(CarbonImmutable $startsOn): CarbonImmutable
    {
        $calendar = new FishingDayCalendar($this->fishery);

        if ($this->day) {
            return $calendar->daySaleWindowOn($startsOn)->startsAt ?? $startsOn;
        }

        $night = $calendar->dayStartingOn($startsOn);

        return $night instanceof FishingDay ? $night->startsAt : $startsOn;
    }
}
