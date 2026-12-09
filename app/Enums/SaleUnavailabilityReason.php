<?php

namespace App\Enums;

/**
 * Powód, dla którego doby ALBO POBYTU nie da się sprzedać.
 *
 * Istnieje, bo odmowa ma nieść powód, a nie samo „nie" — wędkarz musi wiedzieć,
 * czy trafił przed sezon, za sezon, czy w łowisko bez skonfigurowanej sprzedaży
 * (zadanie 015, kryteria akceptacji).
 *
 * ⚠️ Enum jest JEDEN dla całej sprzedaży (`docs/conventions/dostepnosc.md` §2).
 * Pierwsze dziewięć wartości dotyczy pojedynczej DOBY (`PositionAvailability`; zajętość — zadania 039 i 074),
 * kolejne sześć — POBYTU, czyli ciągu dób kupowanego razem (`StaySellability`,
 * zadanie 017, ADR-013), dalej — braku ceny, który też jest odmową sprzedaży
 * (zadanie 018, ADR-014/ADR-015), pozwolenia (058, 064), a ostatnie — DNIA (dniówka, wejściówka; zadanie 084).
 * Nowy warunek dokłada wartość tutaj, nie zakłada własnego słownika komunikatów.
 *
 * ⚠️ Każda nowa wartość wymaga DWÓCH zmian: gałęzi w wyczerpującym `match`
 * w `label()` — brak którejkolwiek to `UnhandledMatchError` dopiero w chwili
 * odmowy — oraz wpisu w `lang/pl.json`, bo komunikat widzi wędkarz.
 */
enum SaleUnavailabilityReason: string
{
    /** Łowisko nie ma zdefiniowanych godzin doby — nie wiadomo, co sprzedaje. */
    case FishingDayNotConfigured = 'fishing_day_not_configured';

    /** Łowisko nie ma ani jednego okresu sprzedaży. */
    case NoSalePeriodDefined = 'no_sale_period_defined';

    /** Doba zaczyna się przed oknem każdego okresu sprzedaży. */
    case StartsBeforeSalePeriod = 'starts_before_sale_period';

    /** Doba kończy się po oknie każdego okresu sprzedaży. */
    case EndsAfterSalePeriod = 'ends_after_sale_period';

    /** Doba wypada między okresami sprzedaży albo przez granicę dwóch z nich. */
    case OutsideSalePeriod = 'outside_sale_period';

    /** Stanowisko wycofane ze sprzedaży decyzją operatora — niezależnie od dat (zadanie 016). */
    case PositionWithdrawn = 'position_withdrawn';

    /** Doba przecina okno blokady sprzedaży na tym stanowisku (zadanie 016). */
    case SaleBlocked = 'sale_blocked';

    /**
     * Doba nakłada się na slot rezerwacji na tym stanowisku (zadanie 039, ADR-025).
     *
     * ⚠️ Przyczyna najbardziej przemijająca, więc ostatnia w łańcuchu doby — po blokadzie.
     * Jedyna odmowa, której operator NIE może ominąć wyjątkiem: jeden slot = jedna rezerwacja.
     * Publicznie pokazuje się jako neutralne „Zajęte", bez danych rezerwującego (zadanie 046).
     */
    case Occupied = 'occupied';

    /**
     * Dobę trzyma zamówienie wędkarza na czas płatności (zadanie 074, R53, R124) — sprawdzane tam, gdzie `Occupied`.
     *
     * ⚠️ Osobny powód, nie `Occupied`: operator ma wiedzieć, że blokada minie sama (najwyżej po 30 minutach),
     * i dostaje czas jej końca. Wyjątku operatora NIE MA — tak jak dla zajętości. Portal nie odróżnia obu powodów
     * i pokazuje „Zajęte" (R54) — pytaj `isOccupancy()`, nie porównuj z `Occupied`.
     */
    case HeldByOnlineOrder = 'held_by_online_order';

    /** Pobyt jest krótszy niż `min_nights` łowiska (zadanie 017). */
    case StayTooShort = 'stay_too_short';

    /** Pobyt jest dłuższy niż `max_nights` łowiska (zadanie 017). */
    case StayTooLong = 'stay_too_long';

    /**
     * Pobyt przecina weekend sprzedawany w całości, nie obejmując go cały
     * (zadanie 017). Werdykt niesie PEŁNY zakres pakietu, który trzeba objąć.
     */
    case WeekendBroken = 'weekend_broken';

    /**
     * Pobyt przecina święto sprzedawane w całości, nie obejmując całego pakietu
     * (zadanie 017). ⚠️ Ten powód niesie także pakiet ZLANY ze weekendem, o ile
     * jest w nim choć jedna doba święta — rozstrzygnięcie 22 zadania 017.
     */
    case WholeTermBroken = 'whole_term_broken';

    /** Któraś doba pobytu leży dalej niż `sale_horizon_days` łowiska (zadanie 017). */
    case BeyondSaleHorizon = 'beyond_sale_horizon';

    /**
     * Pobyt jest krótszy niż `presale_min_nights` okresu, którego okno przedsprzedaży
     * jest właśnie otwarte (zadanie 017). Przedsprzedaż jest ofertą hurtową.
     */
    case BelowPresaleMinimum = 'below_presale_minimum';

    /**
     * Do doby w otwartym sezonie nie pasuje żadna stawka cennika (zadanie 018, ADR-014).
     *
     * ⚠️ Dziura w cenniku jest ODMOWĄ, nie ceną zerową. Powód nazywa **warstwa oferty**,
     * nie wycena — ta zgłasza tylko, że nie umie wycenić doby, i dzięki temu zostaje wolna
     * od słownika odmów sprzedaży (ADR-015).
     */
    case NoPriceDefined = 'no_price_defined';

    /**
     * Stawka na tę dobę istnieje, ale nie ma kwoty za osobę towarzyszącą (zadanie 018).
     *
     * ⚠️ **Osobny powód, nie `NoPriceDefined`** — te dwie odmowy prowadzą operatora
     * w przeciwne strony: tam trzeba DOPISAĆ stawkę, tu POPRAWIĆ jedno pole w stawce,
     * która już istnieje. Kalendarz (019) pokazuje powód wprost, więc zlanie ich w jedno
     * posłałoby go szukać nieistniejącej dziury w cenniku.
     */
    case NoCompanionPrice = 'no_companion_price';

    /**
     * Stanowisko wymaga pozwolenia długookresowego (058), a pytający go nie ma (zadanie 060, R8).
     *
     * Zgłaszają go: warstwa oferty pytana jawnie „bez pozwolenia" (`PermitHolding::None` — kalendarz podglądowy
     * panelu) i zapis rezerwacji, gdy wędkarz nie ma żadnego z wymaganych rodzajów (zadanie 064, `PermitEntitlements`).
     */
    case PermitHoldersOnly = 'permit_holders_only';

    /**
     * Wędkarz ma wymagany rodzaj pozwolenia, ale jego sezon nie obejmuje całego pobytu (zadanie 064, R1) —
     * stanowisko z wymogiem przyjmuje wyłącznie pozwolenie ważne w każdej dobie.
     */
    case PermitNotCoveringStay = 'permit_not_covering_stay';

    /**
     * Każde pasujące pozwolenie wędkarza wyczerpało limit rezerwacji rodzaju — aktywnych naraz albo dób w miesiącu
     * (zadanie 064, limity z 058). Dotyczy wyłącznie stanowiska z wymogiem; bez wymogu rezerwacja idzie bez pozwolenia.
     */
    case PermitLimitReached = 'permit_limit_reached';

    /**
     * Wędkarz ma wymagany rodzaj pozwolenia ważny w pobycie (albo w dniu), ale pozwolenie nie jest opłacone — jedynym
     * brakiem jest płatność (zadanie 087, R82). Osobny powód, nie `PermitHoldersOnly`: wędkarz i operator wiedzą, że
     * pozwolenie jest, a brakuje wpłaty. Nieopłacone pozwolenie nie daje uprawnień (R77).
     */
    case PermitUnpaid = 'permit_unpaid';

    /**
     * Łowisko nie sprzedaje tego produktu dnia — przełącznik „Sprzedawaj dniówki" / „Sprzedawaj wejściówki" wyłączony
     * (zadanie 084). Odmowy dnia zgłasza warstwa oferty dnia (`DaySellability`), nie warstwa doby.
     */
    case DaySaleDisabled = 'day_sale_disabled';

    /** Łowisko nie ma godzin dnia (`day_sale_start_time` / `day_sale_end_time`) — nie wiadomo, kiedy dzień trwa. */
    case DaySaleHoursNotConfigured = 'day_sale_hours_not_configured';

    /** Łowisko sprzedaje dniówki tylko na wyznaczonych stanowiskach, a to stanowisko nie jest wyznaczone (082). */
    case DayTicketNotOnPosition = 'day_ticket_not_on_position';

    /** Zakup na ten dzień jest już zamknięty — minęła godzina graniczna dnia bieżącego (082 R301) albo dzień się skończył. */
    case DaySaleClosed = 'day_sale_closed';

    /** Łowisko nie ma stawki łowiącego dla tego produktu dnia (083-R3 — puste pole to brak ceny, nie 0 zł). */
    case NoDayPrice = 'no_day_price';

    /** Zajętość stanowiska — rezerwacja albo blokada zakupu online. Jedyna odmowa bez wyjątku operatora. */
    public function isOccupancy(): bool
    {
        return $this === self::Occupied || $this === self::HeldByOnlineOrder;
    }

    public function label(): string
    {
        return match ($this) {
            self::FishingDayNotConfigured => __('The fishery has no fishing day defined'),
            self::NoSalePeriodDefined => __('The fishery has no sale period defined'),
            self::StartsBeforeSalePeriod => __('The fishing day starts before the sale period'),
            self::EndsAfterSalePeriod => __('The fishing day ends after the sale period'),
            self::OutsideSalePeriod => __('The fishing day is outside every sale period'),
            self::PositionWithdrawn => __('The position is withdrawn from sale'),
            self::SaleBlocked => __('Sale at this position is blocked on that day'),
            self::Occupied => __('The position is already booked on that day'),
            self::HeldByOnlineOrder => __('The term is held by an online purchase in progress'),
            self::StayTooShort => __('The stay is shorter than this fishery allows'),
            self::StayTooLong => __('The stay is longer than this fishery allows'),
            self::WeekendBroken => __('This weekend is sold whole — take all of its nights or none'),
            self::WholeTermBroken => __('This term is sold whole — take all of its nights or none'),
            self::BeyondSaleHorizon => __('That date is further ahead than this fishery sells'),
            self::BelowPresaleMinimum => __('The presale of this season requires a longer stay'),
            self::NoPriceDefined => __('This fishery has no price for that night'),
            self::NoCompanionPrice => __('The rate for that night has no price for a companion'),
            self::PermitHoldersOnly => __('This position is for long-term permit holders only'),
            self::PermitNotCoveringStay => __('The permit of the angler does not cover the whole stay'),
            self::PermitLimitReached => __('The permit of the angler has reached its reservation limit'),
            self::PermitUnpaid => __('The permit is not paid — pay for it at the fishery to use its benefits'),
            self::DaySaleDisabled => __('This fishery does not sell this kind of day reservation'),
            self::DaySaleHoursNotConfigured => __('The fishery has no day hours defined'),
            self::DayTicketNotOnPosition => __('Day tickets are not sold at this position'),
            self::DaySaleClosed => __('The sale for that day is already closed'),
            self::NoDayPrice => __('This fishery has no price for that day'),
        };
    }
}
