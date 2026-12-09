<?php

namespace App\Filament\Resources\ReservationResource;

use App\Enums\ReservationKind;
use App\Models\Fishery;
use App\Models\Reservation;
use App\Services\StayDescription;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\HtmlString;

/**
 * Pola formularza rezerwacji zależne od TYPU — doba, dniówka, wejściówka (zadanie 085, 085-R2, R5). Jeden schemat
 * formularza (`ReservationFormSchema`) z polem typu; ta klasa niesie wybór typu i sekcje, które od niego zależą,
 * żeby schemat nie rósł.
 *
 * - Typ: tylko typy sprzedawane przez łowisko (doba zawsze); w łowisku bez sprzedaży dziennej pola nie ma, a formularz
 *   zapisuje dobę.
 * - Dniówka: stanowisko i dzień (godziny dnia łowiska obok), bez liczby dób i usług; wejściówka — bez stanowiska.
 *
 * ⚠️ Typ przychodzi od klienta — zapis przyjmuje wyłącznie typ z `kinds()` łowiska (`ReservationFormSubmission`).
 */
final class ReservationKindFields
{
    /**
     * Typy, które łowisko sprzedaje — doba zawsze, dzień według ustawień sprzedaży dziennej (082).
     *
     * @return list<ReservationKind>
     */
    public static function kinds(?Fishery $fishery): array
    {
        return array_values(array_filter([
            ReservationKind::Stay,
            $fishery?->day_ticket_sale_enabled ? ReservationKind::DayTicket : null,
            $fishery?->day_pass_sale_enabled ? ReservationKind::DayPass : null,
        ]));
    }

    /** @return array<string, string> */
    public static function options(?Fishery $fishery): array
    {
        $options = [];

        foreach (self::kinds($fishery) as $kind) {
            $options[$kind->value] = $kind->label();
        }

        return $options;
    }

    /** Typ z formularza — brak pola (łowisko bez dni) albo wartość spoza typów znaczy dobę. */
    public static function of(Get $get, string $prefix = ''): ReservationKind
    {
        return ReservationKind::tryFrom((string) $get($prefix.'kind')) ?? ReservationKind::Stay;
    }

    /** Typ z danych zapisu — wyłącznie typ, który łowisko sprzedaje; inny to `null` (odmowa). */
    public static function fromData(Fishery $fishery, array $data): ?ReservationKind
    {
        $kind = ReservationKind::tryFrom((string) ($data['kind'] ?? ReservationKind::Stay->value));

        return in_array($kind, self::kinds($fishery), true) ? $kind : null;
    }

    /**
     * Podgląd oferty dla stanu formularza: dzień — `DayFormQuote` (085), doba — `ReservationFormQuote`. Rezerwacji dnia
     * nie edytuje się (084), więc `$record` dotyczy wyłącznie doby.
     *
     * @param  array<string, mixed>  $state
     */
    public static function quote(Fishery $fishery, array $state, ?Reservation $record): ReservationFormQuote|DayFormQuote|null
    {
        return ReservationKind::tryFrom((string) ($state['kind'] ?? ''))?->isDay()
            ? DayFormQuote::for($fishery, $state)
            : ReservationFormQuote::for($fishery, $state, $record);
    }

    /**
     * Wybór typu na górze pełnego formularza (R8) — widoczny, gdy łowisko sprzedaje coś poza dobą; przy edycji go nie ma.
     *
     * @param  Closure  $fishery  `fn (Get $get, string $prefix = ''): ?Fishery`
     */
    public static function field(Closure $fishery, bool $editing = false): ToggleButtons
    {
        return ToggleButtons::make('kind')
            ->label(__('Reservation type'))
            ->options(fn (Get $get): array => self::options($fishery($get)))
            ->default(ReservationKind::Stay->value)
            ->inline()
            ->required()
            ->live()
            ->visible(fn (Get $get): bool => ! $editing && count(self::kinds($fishery($get))) > 1);
    }

    /** Etykieta pola daty: przyjazd (pierwsza doba) albo dzień. */
    public static function dateLabel(Get $get): string
    {
        return self::of($get)->isDay() ? __('Day') : __('Arrival (first night)');
    }

    /**
     * Godziny dnia łowiska obok daty dniówki i wejściówki — opis z `StayDescription::forDay()` (084).
     *
     * @param  Closure  $fishery  `fn (Get $get, string $prefix = ''): ?Fishery`
     */
    public static function dayPeriod(Closure $fishery): Text
    {
        return Text::make(function (Get $get) use ($fishery): HtmlString {
            $resolved = $fishery($get);
            $date = is_string($get('starts_on')) ? substr($get('starts_on'), 0, 10) : '';
            $description = $resolved === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1
                ? null
                : StayDescription::forDay($resolved, $date, self::of($get));

            return new HtmlString($description === null ? '' : '<div class="text-sm leading-snug" data-day-period>'
                .e($description->range(app()->getLocale())).'</div>');
        })->visible(fn (Get $get): bool => self::of($get)->isDay());
    }

    /**
     * Termin krótkiego formularza kalendarza — typ ustalony przez przycisk, którym go otwarto:
     * doba — liczba dób z przyjazdem i wyjazdem; dniówka — dzień z kliknięcia i godziny dnia; wejściówka („+ Wejściówka"
     * nad siatką) — wybór dnia.
     *
     * @param  Closure(): ?Fishery  $fishery
     * @param  Text  $stayPeriod  przyjazd i wyjazd doby (`ReservationFormSchema`)
     * @return array<int, mixed>
     */
    public static function quickTerm(Closure $fishery, ReservationKind $kind, int $maxNights, Text $stayPeriod): array
    {
        $resolve = fn (Get $get): ?Fishery => $fishery();

        return match ($kind) {
            ReservationKind::Stay => [
                Hidden::make('kind')->default(ReservationKind::Stay->value),
                Hidden::make('starts_on'),
                Grid::make(3)->schema([
                    TextInput::make('nights')->label(__('Nights'))->integer()->required()->minValue(1)->maxValue(max(1, $maxNights))->live(debounce: 500),
                    $stayPeriod->columnSpan(2),
                ]),
            ],
            ReservationKind::DayTicket => [
                Hidden::make('kind')->default(ReservationKind::DayTicket->value),
                Hidden::make('starts_on'),
                self::dayPeriod($resolve),
            ],
            ReservationKind::DayPass => [
                Hidden::make('kind')->default(ReservationKind::DayPass->value),
                DatePicker::make('starts_on')->label(__('Day'))->required()->live(),
                self::dayPeriod($resolve),
            ],
        };
    }
}
