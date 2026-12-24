<?php

namespace App\Services\Payments\Accounts;

use App\Enums\CompanyAccountProblem;
use App\Models\Company;
use App\Models\CompanyPaymentAccount;
use App\Models\User;
use App\Services\CSOService;
use App\Services\FisheryAccess;
use App\Services\Payments\PaymentDrivers;

/**
 * JEDYNY dom pytania „czy firma jest zweryfikowana" (zadanie 089, R1, R16) — publikacja łowiska, `OnlineSale`,
 * przepięcie firmy i formularze pytają tylko tutaj.
 *
 * | Dostęp do API kont | Płatności               | Zgłoszenia (`active()`) | Warunek (`required()`)            |
 * |--------------------|-------------------------|-------------------------|-----------------------------------|
 * | jest               | dowolne, także demo     | działają                | obowiązuje                        |
 * | brak               | demo                    | nie wychodzą            | uznany za spełniony               |
 * | brak               | wyłączone albo operator | nie wychodzą            | obowiązuje — publikacja zablokowana |
 */
final class CompanyVerification
{
    /** Czy firmy są zgłaszane do operatora i sprawdzane. */
    public static function active(): bool
    {
        return TpayAccounts::configured();
    }

    /** Czy łowisko potrzebuje zweryfikowanej firmy. */
    public static function required(): bool
    {
        return self::active() || ! PaymentDrivers::isDemo();
    }

    /**
     * Czy firma spełnia warunek publikacji i sprzedaży; brak firmy go nie spełnia.
     * ⚠️ Czyta relację `paymentAccount` — wołający w pętli ładuje ją z góry.
     */
    public static function allows(?Company $company): bool
    {
        return ! self::required() || ($company !== null && $company->hasVerifiedAccount());
    }

    /**
     * Czego brakuje w profilu konta, żeby mogło być osobą kontaktową w zgłoszeniu (R14) — etykiety pól.
     *
     * @return list<string>
     */
    public static function missingContactFields(User $user): array
    {
        return array_values(array_filter([
            blank($user->name) ? __('Name') : null,
            blank($user->surname) ? __('Surname') : null,
            blank($user->phone) ? __('Phone') : null,
        ]));
    }

    /** Osoba kontaktowa: konto, które dodało firmę, dopóki należy do jej organizacji; inaczej właściciel organizacji. */
    public static function contact(Company $company, ?CompanyPaymentAccount $account): ?User
    {
        $user = $account?->contactUser;

        return $user !== null && $user->belongsToOrganization($company->organization_id)
            ? $user
            : $company->organization?->owner();
    }

    /** Dlaczego firmy nie da się dziś zgłosić; `null` — można. */
    public static function problem(Company $company, ?User $contact): ?CompanyAccountProblem
    {
        return match (true) {
            // Numer z kreskami to powtórzony NIP, którego nie oczyścił `CompanyTaxIdNormalizer` — rozstrzyga go człowiek.
            CSOService::digits($company->tin) !== $company->tin,
            ! CSOService::isValidTIN((string) $company->tin) => CompanyAccountProblem::TaxIdInvalid,
            $contact === null => CompanyAccountProblem::ContactMissing,
            self::missingContactFields($contact) !== [] => CompanyAccountProblem::ContactIncomplete,
            default => null,
        };
    }

    /** NIP zgłoszonej firmy zmienia wyłącznie administrator (R10, R13). ⚠️ Fail-closed: poza `/admin` zawsze zablokowany. */
    public static function taxIdLocked(?Company $company): bool
    {
        return $company !== null && ! FisheryAccess::isAdminPanel() && $company->hasSubmittedAccount();
    }
}
