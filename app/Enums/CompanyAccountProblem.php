<?php

namespace App\Enums;

/** Powód, dla którego firma nie ma zgłoszenia u operatora płatności (zadanie 089) — pokazywany w panelach. */
enum CompanyAccountProblem: string
{
    case TaxIdInvalid = 'tax_id_invalid';

    case ContactMissing = 'contact_missing';

    case ContactIncomplete = 'contact_incomplete';

    case OperatorUnavailable = 'operator_unavailable';

    case OperatorRefused = 'operator_refused';

    /** U operatora jest już konto z tym NIP, którego nie wolno przypiąć samemu (089-R17) — decyduje administrator. */
    case AccountExists = 'account_exists';

    public function label(): string
    {
        return match ($this) {
            self::TaxIdInvalid => __('The company has no valid TIN.'),
            self::ContactMissing => __('The company has no owner account.'),
            self::ContactIncomplete => __('The contact person has no surname or phone number in the profile.'),
            self::OperatorUnavailable => __('Tpay did not respond. We will try again automatically.'),
            self::OperatorRefused => __('Tpay did not accept the application. We will try again automatically.'),
            self::AccountExists => __('Tpay already has an account with this TIN. Contact the Fisherya administrator.'),
        };
    }
}
