<?php

namespace App\Filament\Resources\ReservationResource;

use App\Enums\ReservationKind;
use App\Enums\ReservationSource;
use App\Enums\SaleUnavailabilityReason;
use App\Filament\Resources\FisheryResource\CalendarQuickBook;
use App\Models\Fishery;
use App\Models\FisheryAngler;
use App\Models\Position;
use App\Models\Reservation;
use App\Services\AnglerDetails;
use App\Services\Booking\BookingOutcome;
use App\Services\Booking\BookingRequest;
use App\Services\Booking\DayBookingRequest;
use App\Services\Booking\ReservationBooking;
use App\Services\FisheryAccess;
use App\Services\FishingDayCalendar;
use App\Services\OrganizationAnglers;
use App\Services\ReservationConfirmation;

/**
 * JEDNO przejście z danych formularza rezerwacji do `ReservationBooking` — dla pełnej strony C
 * (`CreateReservation`), krótkiego formularza w kalendarzu (zadanie 042) oraz szybkiej i pełnej edycji
 * (zadanie 047). Jedna interpretacja pól: stanowisko i relacja wędkarza tylko z TEGO łowiska, kanał
 * operatora/admina, termin potwierdzenia z ustawień łowiska (najpóźniej początek pobytu), po zapisie —
 * dalszy przepływ (`ReservationConfirmation`).
 *
 * Dniówka i wejściówka (zadanie 085) idą tą samą drogą do `ReservationBooking::bookDay()` — typ wyłącznie spośród
 * sprzedawanych przez łowisko (`ReservationKindFields::fromData()`), stanowisko tylko przy dniówce.
 *
 * ⚠️ `$fishery` musi być już zweryfikowane przez wołającego (bramka dostępu do łowiska) — klasa
 * pilnuje wyłącznie przynależności stanowiska i relacji do niego.
 */
final class ReservationFormSubmission
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function book(Fishery $fishery, array $data): BookingOutcome
    {
        $kind = ReservationKindFields::fromData($fishery, $data);

        // Typ spoza sprzedawanych przez łowisko — odmowa, nie wyjątek operatora.
        if ($kind === null) {
            return BookingOutcome::refused(SaleUnavailabilityReason::DaySaleDisabled);
        }

        if ($kind->isDay()) {
            return self::bookDay($fishery, $kind, $data);
        }

        // ⚠️ Stanowisko i relacja wędkarza przychodzą od klienta — wyłącznie z TEGO łowiska.
        $position = Position::query()->where('fishery_id', $fishery->getKey())->whereKey($data['position_id'] ?? null)->first();
        abort_if($position === null, 404);

        $angler = self::angler($fishery, $data);

        $outcome = (new ReservationBooking)->book(new BookingRequest(
            position: $position,
            startsOn: (string) $data['starts_on'],
            nights: (int) $data['nights'],
            angler: $angler,
            source: FisheryAccess::isAdminPanel() ? ReservationSource::Admin : ReservationSource::Operator,
            actor: auth()->user(),
            anglers: (int) ($data['anglers'] ?? 1),
            companions: (int) ($data['companions'] ?? 0),
            services: self::services($data['services'] ?? []),
            agreedTotalCents: ! empty($data['agreed']) ? ReservationActions::toCents($data['agreed_total'] ?? null) : null,
            agreedPriceReason: ! empty($data['agreed']) ? ($data['agreed_reason'] ?? null) : null,
            exceptionReason: $data['exception_reason'] ?? null,
            serviceExceptionReason: $data['service_exception_reason'] ?? null,
            internalNote: $data['internal_note'] ?? null,
            // Niepotwierdzona wygasa najpóźniej w chwili rozpoczęcia pobytu (047, E1).
            confirmBy: ReservationConfirmation::deadlineFor(
                $fishery,
                stayStartsAt: (new FishingDayCalendar($fishery))->dayStartingOn((string) $data['starts_on'])?->startsAt,
            ),
        ));

        return self::afterBooking($outcome);
    }

    /**
     * Dniówka albo wejściówka z formularza (zadanie 085): dzień z pola daty, stanowisko tylko przy dniówce, bez usług.
     * Termin potwierdzenia — to samo okno co przy dobie, najpóźniej początek dnia (ustalenie 28).
     *
     * @param  array<string, mixed>  $data
     */
    private static function bookDay(Fishery $fishery, ReservationKind $kind, array $data): BookingOutcome
    {
        // ⚠️ Stanowisko przychodzi od klienta — wyłącznie z TEGO łowiska; wejściówka stanowiska nie ma.
        $position = $kind->hasPosition()
            ? (Position::query()->where('fishery_id', $fishery->getKey())->whereKey($data['position_id'] ?? null)->first() ?? abort(404))
            : null;
        // ⚠️ Data też od klienta (pole ukryte szybkiego formularza) — pusta albo nieczytelna to nie „dziś" (przegląd 081–087).
        $date = (CalendarQuickBook::day($fishery, $data['starts_on'] ?? null) ?? abort(404))->toDateString();

        return self::afterBooking((new ReservationBooking)->bookDay(new DayBookingRequest(
            kind: $kind,
            fishery: $fishery,
            position: $position,
            date: $date,
            angler: self::angler($fishery, $data),
            source: FisheryAccess::isAdminPanel() ? ReservationSource::Admin : ReservationSource::Operator,
            actor: auth()->user(),
            anglers: (int) ($data['anglers'] ?? 1),
            companions: (int) ($data['companions'] ?? 0),
            agreedTotalCents: ! empty($data['agreed']) ? ReservationActions::toCents($data['agreed_total'] ?? null) : null,
            agreedPriceReason: ! empty($data['agreed']) ? ($data['agreed_reason'] ?? null) : null,
            exceptionReason: $data['exception_reason'] ?? null,
            internalNote: $data['internal_note'] ?? null,
            confirmBy: ReservationConfirmation::deadlineFor(
                $fishery,
                stayStartsAt: (new FishingDayCalendar($fishery))->daySaleWindowOn($date)?->startsAt,
            ),
        )));
    }

    /**
     * Wędkarz z formularza: wybrany z listy (relacja łowiska albo innego łowiska organizacji) albo nowy z danych.
     *
     * @param  array<string, mixed>  $data
     */
    private static function angler(Fishery $fishery, array $data): AnglerDetails|FisheryAngler
    {
        return filled($data['fishery_angler_id'] ?? null)
            ? (self::findAngler($fishery, $data['fishery_angler_id']) ?? abort(404))
            : new AnglerDetails(
                name: (string) $data['angler_name'],
                email: $data['angler_email'] ?? null,
                phone: $data['angler_phone'] ?? null,
                notes: $data['angler_notes'] ?? null,
            );
    }

    private static function afterBooking(BookingOutcome $outcome): BookingOutcome
    {
        if ($outcome->succeeded && $outcome->reservation !== null) {
            ReservationConfirmation::afterBooking($outcome->reservation);
        }

        return $outcome;
    }

    /**
     * Zmiana rezerwacji z szybkiej albo pełnej edycji (047, C1–C4).
     *
     * - Bez zmiany tego, co kształtuje cenę (`ReservationFormSchema::priceDriversChanged()`), idzie wyłącznie
     *   kontakt i notatka — warunki zostają nietknięte.
     * - Inaczej `rebook()` z powodem zmiany: kontakt w tej samej transakcji co termin; usługi z formularza
     *   (pełna edycja) albo z warunków (szybka edycja nie ma pola usług).
     *
     * ⚠️ Notatka: klucz `internal_note` obecny w danych = wartość z formularza (pusta czyści, C4); brak klucza
     * (szybka edycja) = bez zmiany.
     *
     * @param  array<string, mixed>  $data
     */
    public static function update(Reservation $record, array $data): BookingOutcome
    {
        $record->loadMissing(['angler', 'terms', 'fishery']);
        $note = array_key_exists('internal_note', $data) ? $data['internal_note'] : $record->internal_note;
        $contact = new AnglerDetails(
            name: (string) ($data['angler_name'] ?? $record->angler->given_name ?? ''),
            email: $data['angler_email'] ?? null,
            phone: $data['angler_phone'] ?? null,
        );

        if (! ReservationFormSchema::priceDriversChanged($record, $data)) {
            return (new ReservationBooking)->updateContact($record, $contact, $note, auth()->user());
        }

        // ⚠️ Stanowisko przychodzi od klienta — wyłącznie z łowiska rezerwacji.
        $position = Position::query()->where('fishery_id', $record->fishery_id)->whereKey($data['position_id'] ?? $record->position_id)->first();
        abort_if($position === null || $record->angler === null, 404);

        $services = array_key_exists('services', $data)
            ? self::services((array) $data['services'])
            : ($record->terms?->serviceQuantities() ?? []);
        $agreed = array_key_exists('agreed', $data)
            ? (! empty($data['agreed']) ? ReservationActions::toCents($data['agreed_total'] ?? null) : null)
            : $record->terms?->agreed_total_cents;

        return (new ReservationBooking)->rebook($record, new BookingRequest(
            position: $position,
            startsOn: (string) ($data['starts_on'] ?? $record->first_night_on->toDateString()),
            nights: (int) ($data['nights'] ?? $record->nights),
            angler: $record->angler,
            source: FisheryAccess::isAdminPanel() ? ReservationSource::Admin : ReservationSource::Operator,
            actor: auth()->user(),
            anglers: (int) ($data['anglers'] ?? $record->terms->anglers ?? 1),
            companions: (int) ($data['companions'] ?? $record->terms->companions ?? 0),
            services: $services,
            agreedTotalCents: $agreed,
            agreedPriceReason: filled($data['agreed_reason'] ?? null) ? (string) $data['agreed_reason'] : null,
            exceptionReason: $data['exception_reason'] ?? null,
            serviceExceptionReason: $data['service_exception_reason'] ?? null,
            internalNote: filled($note) ? (string) $note : null,
        ), (string) ($data['change_reason'] ?? ''), $contact);
    }

    /**
     * @param  array<int|string, mixed>  $rows  wiersze repeatera `services`
     * @return array<int, int>
     */
    public static function services(array $rows): array
    {
        $services = [];

        foreach ($rows as $row) {
            if (is_array($row) && is_numeric($row['service_id'] ?? null)) {
                $services[(int) $row['service_id']] = ($services[(int) $row['service_id']] ?? 0) + max(1, (int) ($row['quantity'] ?? 1));
            }
        }

        return $services;
    }

    /**
     * Wędkarz wskazany w formularzu nowego wpisu: relacja TEGO łowiska albo wędkarz innego łowiska tej samej
     * organizacji, którego łowisko jeszcze nie zna (zadanie 063) — zapis założy wtedy relację z tym łowiskiem.
     */
    public static function findAngler(?Fishery $fishery, mixed $id): ?FisheryAngler
    {
        return OrganizationAnglers::selectable($fishery, $id);
    }
}
