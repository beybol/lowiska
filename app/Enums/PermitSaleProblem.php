<?php

namespace App\Enums;

/**
 * Powód odmowy zapisu albo zmiany pozwolenia wędkarza (zadanie 062) — komunikat dla operatora.
 */
enum PermitSaleProblem: string
{
    /** Rodzaj wyłączony, bez zakresu albo z innej organizacji. */
    case PermitInactive = 'permit_inactive';

    /** Rodzaj nie obejmuje łowiska sprzedaży. */
    case NotCovering = 'not_covering';

    /** Po końcu sezonu rodzaju wpisu nie ma. */
    case SeasonOver = 'season_over';

    /** Limit sprzedaży rodzaju wyczerpany (oczekujące i aktywne zajmują miejsce). */
    case SalesLimitReached = 'sales_limit_reached';

    /** Osoba (posiadacz albo dziecko) ma już pozwolenie tego rodzaju w nakładającym się sezonie. */
    case AlreadyHolds = 'already_holds';

    /** Pozwolenie dla dziecka bez imienia i nazwiska dziecka. */
    case ChildNameRequired = 'child_name_required';

    /** Opiekun nie ma własnego ważnego pozwolenia obejmującego łowisko sprzedaży. */
    case GuardianWithoutPermit = 'guardian_without_permit';

    /** Numer zajęty w organizacji. */
    case NumberTaken = 'number_taken';

    /** Wędkarz wybrany z innego łowiska organizacji ma adres używany w tym łowisku przez inną osobę (zadanie 063). */
    case EmailTaken = 'email_taken';

    /** Cena uzgodniona bez powodu. */
    case AgreedPriceReasonRequired = 'agreed_price_reason_required';

    /** Pozwolenie nie jest już oczekujące ani aktywne. */
    case NotLive = 'not_live';

    /** Anulacja, zwrot i rezygnacja wyłącznie przed rozpoczęciem ważności. */
    case ValidityStarted = 'validity_started';

    /** Rezygnacja wędkarza z pozwolenia, na którym są oczekujące albo potwierdzone rezerwacje (zadanie 068, R84). */
    case HasReservations = 'has_reservations';

    /** Rezygnacja wędkarza z pozwolenia opłaconego online — do czasu płatności online (etap 7) odsyła do łowiska (R85). */
    case PaidOnline = 'paid_online';

    /** Pozwolenie dla dziecka nie ma kopii danych posiadacza — tylko imię i nazwisko dziecka (zadanie 072, R24). */
    case ChildWithoutHolderData = 'child_without_holder_data';

    /**
     * Anulacja albo zwrot przez łowisko pozwolenia opłaconego online — także kaskadą z pozwolenia opiekuna — zablokowane
     * w wersji demonstracyjnej (078 R72, R150).
     */
    case OnlineCancellation = 'online_cancellation';

    public function label(): string
    {
        return match ($this) {
            self::PermitInactive => __('This permit type is not active'),
            self::NotCovering => __('This permit type does not cover this fishery'),
            self::SeasonOver => __('The season of this permit type has ended'),
            self::SalesLimitReached => __('The sales limit of this permit type has been reached'),
            self::AlreadyHolds => __('This person already holds this permit type for an overlapping season'),
            self::ChildNameRequired => __('Give the name of the child'),
            self::GuardianWithoutPermit => __('The guardian needs their own valid permit covering this fishery'),
            self::NumberTaken => __('Another permit of this organization already has this number'),
            self::EmailTaken => __('Another angler of this fishery already uses this email address'),
            self::AgreedPriceReasonRequired => __('Give a reason for the agreed price'),
            self::NotLive => __('The permit is no longer active'),
            self::ValidityStarted => __('The permit is already valid — it can no longer be cancelled'),
            self::HasReservations => __('There are reservations on this permit — cancel them first'),
            self::PaidOnline => __('The permit was paid online — contact the fishery to cancel it'),
            self::ChildWithoutHolderData => __('A permit for a child has no fishing card number'),
            self::OnlineCancellation => __('This permit (or a child permit depending on it) was paid online — online purchases can not be cancelled or refunded yet'),
        };
    }
}
