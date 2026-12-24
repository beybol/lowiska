<?php

namespace App\Services\Payments\Accounts;

use RuntimeException;

/**
 * Nieudane pytanie do API kont operatora (zadanie 089).
 *
 * ⚠️ Niesie wyłącznie opis kroku i kod HTTP — nigdy treści odpowiedzi ani wyjątku klienta HTTP (`RequestException`
 * wkleja fragment odpowiedzi do komunikatu, a stamtąd trafiłby do logów i zgłoszeń błędów).
 */
final class MerchantApiException extends RuntimeException
{
    private function __construct(string $message, public readonly bool $refused, public readonly ?int $httpStatus)
    {
        parent::__construct($message);
    }

    /** Brak odpowiedzi albo odpowiedź niezrozumiała — wynik operacji jest NIEZNANY. */
    public static function unavailable(string $step, ?int $httpStatus = null): self
    {
        return new self("Tpay accounts API: no usable answer ({$step}".($httpStatus === null ? '' : ", HTTP {$httpStatus}").').', false, $httpStatus);
    }

    /** Operator odmówił — operacja na pewno się nie wykonała. */
    public static function refused(string $step, int $httpStatus): self
    {
        return new self("Tpay accounts API: request refused ({$step}, HTTP {$httpStatus}).", true, $httpStatus);
    }

    /**
     * Czy wygląda to na awarię po stronie operatora (brak odpowiedzi, złe dane dostępowe). ⚠️ Pojedynczy przypadek może
     * dotyczyć jednego konta — o awarii świadczy dopiero kilka z rzędu.
     */
    public function isOutage(): bool
    {
        return ! $this->refused || in_array($this->httpStatus, [401, 403], true);
    }
}
