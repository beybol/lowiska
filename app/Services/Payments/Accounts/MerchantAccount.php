<?php

namespace App\Services\Payments\Accounts;

/** Konto sprzedawcy odczytane z API operatora — WYŁĄCZNIE pola, których używamy (zadanie 089). */
final readonly class MerchantAccount
{
    public function __construct(
        public string $id,
        public ?string $taxId,
        public ?string $email,
    ) {}
}
