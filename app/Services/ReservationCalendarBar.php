<?php

namespace App\Services;

use App\Enums\TermsExceptionKind;
use App\Models\Reservation;

/**
 * Pasek rezerwacji w siatce dni kalendarzowych (model połówek): pobyt zaczyna się w DRUGIEJ połowie dnia
 * przyjazdu i kończy w PIERWSZEJ połowie dnia wyjazdu. `column` — pierwszy dotknięty dzień okna, `span` —
 * liczba dotkniętych dni (z dniem wyjazdu). `startsBefore` — pobyt zaczął się przed oknem (◀, bez ukosu
 * na początku); `endsAfter` — dzień wyjazdu wypada po oknie (bez ukosu na końcu).
 * `kind`: `pending` · `confirmed` · `paid` · `in_progress` (kolor paska). `dimmed` — pasek nie pasuje
 * do wybranego filtra (licznik, status, „wymagają reakcji"); zostaje w siatce, bo doba i tak jest zajęta.
 */
final readonly class ReservationCalendarBar
{
    public function __construct(
        public Reservation $reservation,
        public int $column,
        public int $span,
        public bool $startsBefore,
        public bool $endsAfter,
        public string $kind,
        public bool $dimmed = false,
        public bool $day = false,
    ) {}

    /**
     * Dniówka (zadanie 085): prostokąt na całą komórkę dnia, bez ukosów — godziny dnia nie dzielą komórki na połówki
     * (dniówka wyklucza doby kończące się i zaczynające tego dnia, `dniowki.md` §2). Nie obejmuje żadnej doby.
     */
    public static function dayTicket(Reservation $reservation, int $column, string $kind, bool $dimmed = false): self
    {
        return new self($reservation, $column, 1, false, false, $kind, $dimmed, true);
    }

    /** Czy doba zaczynająca się w dniu o tym indeksie należy do pobytu (dzień wyjazdu już nie). */
    public function coversNight(int $index): bool
    {
        if ($this->day) {
            return false;
        }

        $lastNight = $this->column + $this->span - ($this->endsAfter ? 1 : 2);

        return $index >= $this->column && $index <= $lastNight;
    }

    public function label(): string
    {
        $contact = $this->reservation->angler?->effectiveContact() ?? [];

        return (string) ($contact['name'] ?? $this->reservation->terms->contact_snapshot['name'] ?? '#'.$this->reservation->getKey());
    }

    /** Liczba osób z zamrożonych warunków (łowiący + towarzyszący). */
    public function people(): int
    {
        $terms = $this->reservation->terms;

        return (int) ($terms->anglers ?? 1) + (int) ($terms->companions ?? 0);
    }

    /**
     * Wyjątki od dzisiejszej konfiguracji, które pasek oznacza (044): rezerwacja zostawiona przy blokadzie albo wycofaniu
     * stanowiska (decyzja „zostaw"), rezerwacja zapisana wbrew regułom sprzedaży i wbrew regułom pozwolenia (064).
     * Pusta lista = bez oznaczenia.
     *
     * @return array<int, string>
     */
    public function exceptionLabels(): array
    {
        $terms = $this->reservation->terms;

        if ($terms === null) {
            return [];
        }

        return collect([TermsExceptionKind::SaleBlocked, TermsExceptionKind::SaleRule, TermsExceptionKind::Permit])
            ->filter(fn (TermsExceptionKind $kind): bool => $terms->hasException($kind))
            ->map(fn (TermsExceptionKind $kind): string => $kind->label())
            ->values()
            ->all();
    }

    /**
     * Rezerwacja posiadacza pozwolenia (zadanie 064): „Sezon 2027 · nr 2027/0042" z zamrożonych warunków; `null` = bez
     * pozwolenia.
     */
    public function permitLabel(): ?string
    {
        $permit = $this->reservation->terms?->permit;

        return $permit === null ? null : $permit['name'].' · '.__('No. :number', ['number' => $permit['number']]);
    }

    /** Kwota z zamrożonych warunków — z usługami i ceną uzgodnioną (047, A3). */
    public function totalInCents(): ?int
    {
        return $this->reservation->terms?->total_cents;
    }
}
