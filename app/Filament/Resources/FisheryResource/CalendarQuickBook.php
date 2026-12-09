<?php

namespace App\Filament\Resources\FisheryResource;

use App\Enums\ReservationKind;
use App\Models\Fishery;
use App\Models\Position;
use App\Services\ReservationCalendar;
use Carbon\CarbonImmutable;

/**
 * Krótki formularz rezerwacji w kalendarzu panelu (`ManageCalendar::quickBookAction()`) — etykieta przycisku,
 * nagłówek i wartości początkowe dla trzech typów (zadania 042, 085): „Zarezerwuj…" / „+ Doba…" (doba), „+ Dniówka…"
 * (dzień na stanowisku z kliknięcia) i „+ Wejściówka" (nad siatką, wybór dnia). Wydzielone z `ManageCalendar`, który
 * jest ponad progiem złożoności (085-R8).
 *
 * ⚠️ Argumenty akcji to dane od klienta (popover i widok telefonu podają je jawnie): typ spoza enuma to doba,
 * stanowisko wyłącznie z TEGO łowiska, data — tylko poprawna `Y-m-d`.
 */
final class CalendarQuickBook
{
    /**
     * @param  array<string, mixed>  $arguments
     */
    public static function kind(array $arguments): ReservationKind
    {
        return ReservationKind::tryFrom((string) ($arguments['kind'] ?? '')) ?? ReservationKind::Stay;
    }

    /**
     * Etykieta przycisku: doba z popovera dnia (`day`) mówi, ile dób proponuje (R1 — najkrótszy sprzedawalny pobyt).
     *
     * @param  array<string, mixed>  $arguments
     */
    public static function label(array $arguments): string
    {
        $nights = max(1, (int) ($arguments['nights'] ?? 1));

        return match (true) {
            self::kind($arguments) === ReservationKind::DayTicket => __('+ Day ticket…'),
            self::kind($arguments) === ReservationKind::DayPass => __('+ Day pass'),
            ! empty($arguments['day']) => trans_choice('+ :count night…|+ :count nights…', $nights, ['count' => $nights]),
            default => __('Book…'),
        };
    }

    /**
     * Nagłówek: „Rezerwacja stanowiska: X" (doba), „Dniówka: X" albo „Wejściówka" — stanowisko w samym nagłówku, bo
     * sama nazwa pod nagłówkiem bywa gołym numerem.
     *
     * @param  array<string, mixed>  $arguments
     */
    public static function heading(Fishery $fishery, array $arguments): string
    {
        $kind = self::kind($arguments);
        $position = self::position($fishery, $arguments);

        return match (true) {
            $kind === ReservationKind::DayPass => $kind->label(),
            $position === null => __('New reservation'),
            $kind === ReservationKind::DayTicket => $kind->label().': '.$position->name,
            default => __('Position reservation: :position', ['position' => $position->name]),
        };
    }

    /**
     * Wartości formularza z ARGUMENTÓW akcji (`kind`, `position`, `date`, `nights`) — formularz nie zależy od
     * zaznaczenia, które klik poza siatką (np. w modalu) czyści. Długość doby nie przekracza wolnych dób
     * (`ReservationCalendar::freeNightsFrom()`); wejściówka bez daty — dziś w strefie łowiska.
     *
     * @param  array<string, mixed>  $arguments
     * @return array{kind: string, position_id: int|null, starts_on: string|null, nights: int, max_nights: int, anglers: int, companions: int}
     */
    public static function defaults(Fishery $fishery, ReservationCalendar $calendar, array $arguments): array
    {
        $kind = self::kind($arguments);
        $day = self::day($fishery, $arguments['date'] ?? null);
        $position = $kind->hasPosition() ? self::position($fishery, $arguments) : null;
        $max = ReservationCalendar::MAX_FREE_NIGHTS;

        if ($kind === ReservationKind::Stay && $position !== null && $day !== null) {
            $max = max(1, $calendar->freeNightsFrom($position, $day));
        }

        $nights = is_numeric($arguments['nights'] ?? null) ? (int) $arguments['nights'] : 1;

        return [
            'kind' => $kind->value,
            'position_id' => $position?->getKey(),
            'starts_on' => ($day ?? ($kind === ReservationKind::DayPass ? CarbonImmutable::now($fishery->timezoneName()) : null))?->toDateString(),
            'nights' => max(1, min($nights, $max)),
            'max_nights' => $max,
            'anglers' => 1,
            'companions' => 0,
        ];
    }

    /** Dzień `Y-m-d` w strefie łowiska — `null` dla wartości nieczytelnej (dane od klienta). */
    public static function day(Fishery $fishery, mixed $date): ?CarbonImmutable
    {
        if (! is_string($date) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return null;
        }

        try {
            return CarbonImmutable::parse($date, $fishery->timezoneName())->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * ⚠️ Stanowisko z argumentu — wyłącznie z TEGO łowiska.
     *
     * @param  array<string, mixed>  $arguments
     */
    private static function position(Fishery $fishery, array $arguments): ?Position
    {
        $id = $arguments['position'] ?? null;
        $position = is_numeric($id) ? $fishery->positions()->whereKey((int) $id)->first() : null;
        $position?->setRelation('fishery', $fishery);

        return $position;
    }
}
