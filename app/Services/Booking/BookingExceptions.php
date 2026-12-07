<?php

namespace App\Services\Booking;

use App\Enums\SaleUnavailabilityReason;
use App\Enums\TermsExceptionKind;
use App\Models\User;
use App\Services\ReservationTermsSnapshot;
use App\Services\StayServiceLine;
use Carbon\CarbonImmutable;

/**
 * JEDNA reguła wyjątków operatora przy zapisie rezerwacji (ADR-026 pkt 8, ADR-027 pkt 7; zadanie 061).
 *
 * ⚠️ Zmiana warunków (047, C2) NIE zaczyna od zera: istniejące wyjątki są punktem wyjścia. Wyjątek
 * od tej samej reguły nie wymaga ponownego powodu; „zostaw" z kolizji (`block_id`) i zwroty zostają
 * zawsze; wyjątki od reguł, których nowy termin już nie narusza, odpadają (historia w dzienniku).
 *
 * Dla każdego naruszenia: (a) wybierz wcześniejsze wyjątki tego samego naruszenia, (b) wymagaj powodu,
 * gdy nie ma ani podanego, ani przeniesionego, ani „pokrycia", (c) dopisz nowy wyjątek z podanym
 * powodem, jeśli nie powtarza przeniesionego. Różnice między naruszeniami są w metodach `for*()`.
 *
 * Klasa tylko decyduje — nie pisze i nie odmawia. `null` z `for*()` znaczy „brak wymaganego powodu";
 * odmowę zgłasza `ReservationBooking`.
 */
final readonly class BookingExceptions
{
    /** Rodzaje, które zapis wylicza od nowa przy każdej zmianie warunków. */
    private const RECOMPUTED = [
        TermsExceptionKind::SaleRule,
        TermsExceptionKind::SaleBlocked,
        TermsExceptionKind::AgreedPrice,
        TermsExceptionKind::Service,
        TermsExceptionKind::Permit,
    ];

    /**
     * @param  list<array<string, mixed>>  $previous  wyjątki z warunków sprzed zmiany (pusta lista przy nowej rezerwacji)
     */
    public function __construct(private array $previous = []) {}

    /**
     * Wyjątki, które przechodzą bez zmian: rodzaje spoza wyliczanych od nowa (np. zwrot) i każdy
     * wyjątek „zostaw" z decyzji przy kolizji (`block_id`).
     *
     * @return list<array<string, mixed>>
     */
    public function unaffected(): array
    {
        $recomputed = array_map(fn (TermsExceptionKind $kind): string => $kind->value, self::RECOMPUTED);

        return $this->carried(fn (array $exception): bool => ! in_array($exception['kind'] ?? null, $recomputed, true)
            || isset($exception['block_id']));
    }

    /**
     * Pobyt niesprzedawalny zapisany wbrew regule sprzedaży albo blokadzie. Dopasowanie po rodzaju
     * i regule, bez wyjątków z kolizji; blokada zostawiona decyzją przy kolizji już uzasadnia dobę.
     *
     * @return list<array<string, mixed>>|null
     */
    public function forSale(SaleUnavailabilityReason $reason, ?string $given, ?User $actor, ?CarbonImmutable $night): ?array
    {
        $kind = $reason === SaleUnavailabilityReason::SaleBlocked ? TermsExceptionKind::SaleBlocked : TermsExceptionKind::SaleRule;

        $carried = $this->carried(fn (array $exception): bool => ($exception['kind'] ?? null) === $kind->value
            && ($exception['rule'] ?? null) === $reason->value
            && ! isset($exception['block_id']));

        $coveredByCollision = $kind === TermsExceptionKind::SaleBlocked && $this->carried(
            fn (array $exception): bool => ($exception['kind'] ?? null) === TermsExceptionKind::SaleBlocked->value && isset($exception['block_id']),
        ) !== [];

        return $this->justify($carried, $kind, $given, $actor, ['rule' => $reason->value, 'night' => $night?->toDateString()], $coveredByCollision);
    }

    /**
     * Usługa nieoferowana na stanowisku albo bez wymaganej cechy (047, B6). Dopasowanie po usłudze.
     *
     * @return list<array<string, mixed>>|null
     */
    public function forService(StayServiceLine $line, ?string $given, ?User $actor): ?array
    {
        $serviceId = (int) $line->service->getKey();

        $carried = $this->carried(fn (array $exception): bool => ($exception['kind'] ?? null) === TermsExceptionKind::Service->value
            && (int) ($exception['service_id'] ?? 0) === $serviceId);

        return $this->justify($carried, TermsExceptionKind::Service, $given, $actor, [
            'service_id' => $serviceId,
            'service' => $line->service->name,
            'causes' => $line->warnings(),
        ]);
    }

    /**
     * Rezerwacja wbrew wymogowi pozwolenia stanowiska albo ponad limit pozwolenia (zadanie 064, R2). Dopasowanie
     * po rodzaju i powodzie odmowy — ten sam wzorzec co reguła sprzedaży.
     *
     * @return list<array<string, mixed>>|null
     */
    public function forPermit(SaleUnavailabilityReason $reason, ?string $given, ?User $actor): ?array
    {
        $carried = $this->carried(fn (array $exception): bool => ($exception['kind'] ?? null) === TermsExceptionKind::Permit->value
            && ($exception['rule'] ?? null) === $reason->value);

        return $this->justify($carried, TermsExceptionKind::Permit, $given, $actor, ['rule' => $reason->value]);
    }

    /**
     * Wyjątki od wymogu pozwolenia przy zmianie, która zostawia cenę i pozwolenie zamrożone — przechodzą bez zmian,
     * bo krok pozwolenia nie zapada drugi raz (zadanie 064).
     *
     * @return list<array<string, mixed>>
     */
    public function keptPermit(): array
    {
        return $this->carried(fn (array $exception): bool => ($exception['kind'] ?? null) === TermsExceptionKind::Permit->value);
    }

    /**
     * Cena uzgodniona. Ta sama kwota co dotąd bez nowego powodu przenosi WSZYSTKIE wyjątki tego rodzaju
     * (047, C2); inaczej powstaje nowy, bez porównania z dotychczasowymi. Powód wymusza wcześniej
     * `BookingPricing`, więc tu go nie sprawdzamy.
     *
     * @return list<array<string, mixed>>
     */
    public function forAgreedPrice(BookingRequest $request, bool $unchanged, ?int $computedTotalCents): array
    {
        if ($unchanged) {
            return $this->carried(fn (array $exception): bool => ($exception['kind'] ?? null) === TermsExceptionKind::AgreedPrice->value);
        }

        if ($request->agreedTotalCents === null) {
            return [];
        }

        return [ReservationTermsSnapshot::exception(
            TermsExceptionKind::AgreedPrice,
            (string) $request->agreedPriceReason,
            $request->actor,
            ['computed_total_cents' => $computedTotalCents, 'agreed_total_cents' => $request->agreedTotalCents],
        )];
    }

    /**
     * @param  callable(array<string, mixed>): bool  $matches
     * @return list<array<string, mixed>>
     */
    private function carried(callable $matches): array
    {
        return array_values(array_filter($this->previous, $matches));
    }

    /**
     * @param  list<array<string, mixed>>  $carried
     * @param  array<string, mixed>  $details
     * @return list<array<string, mixed>>|null
     */
    private function justify(array $carried, TermsExceptionKind $kind, ?string $given, ?User $actor, array $details, bool $covered = false): ?array
    {
        $given = trim((string) $given);

        if ($given === '' && $carried === [] && ! $covered) {
            return null;
        }

        if ($given !== '' && ! collect($carried)->contains(fn (array $exception): bool => ($exception['reason'] ?? null) === $given)) {
            $carried[] = ReservationTermsSnapshot::exception($kind, $given, $actor, $details);
        }

        return $carried;
    }
}
