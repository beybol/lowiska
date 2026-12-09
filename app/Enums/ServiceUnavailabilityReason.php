<?php

namespace App\Enums;

/**
 * Dlaczego usługa jest na stanowisku niedostępna — odpowiedź `PositionServices` (zadanie 020).
 *
 * ⚠️ To NIE jest powód odmowy sprzedaży doby ani pobytu. Niedostępna usługa nie wyłącza stanowiska,
 * więc nie dokłada wartości do `SaleUnavailabilityReason` — tamten enum odpowiada na inne pytanie.
 */
enum ServiceUnavailabilityReason: string
{
    /** Stanowisko nie ma wartości wymaganej cechy — „nikt się nie wypowiedział" liczy się jako brak. */
    case AttributeNotSpecified = 'attribute_not_specified';

    /** Wymagana cecha jest na stanowisku ustawiona na „nie". */
    case AttributeAbsent = 'attribute_absent';

    /** Ograniczenie zawiesza wymaganą cechę w części pokazywanego okna. */
    case AttributeSuspended = 'attribute_suspended';

    /**
     * Usługa wymaga pozwolenia, którego pytający nie ma ważnego w całym pobycie (zadanie 059, R1; rodzaje z
     * `PermitEntitlements`, zadanie 064). Bez znanego wędkarza — dla każdego; operator dobiera ją wyjątkiem z powodem (ADR-026).
     */
    case PermitRequired = 'permit_required';

    /**
     * Pytający ma wymagane pozwolenie ważne w całym pobycie, ale nieopłacone — jedynym brakiem jest płatność (zadanie
     * 087, R82). Nieopłacone pozwolenie nie spełnia wymogu (R77).
     */
    case PermitUnpaid = 'permit_unpaid';
}
