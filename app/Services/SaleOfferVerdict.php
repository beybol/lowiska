<?php

namespace App\Services;

use App\Enums\SaleUnavailabilityReason;

/**
 * Wspólny kształt odpowiedzi warstwy oferty doby i dnia (zadanie 084, 084-R3, ADR-040): dostępne, powód odmowy
 * i cena z rozbiciem. Ekrany zaznaczenia, formularze i konfiguratory obsługują pobyt i dzień jednym kodem.
 *
 * ⚠️ Pola specyficzne dla doby (spoiwo, noc bez ceny, rola i obsada bez stawki) zostają wyłącznie w `StayOfferVerdict`;
 * dniowe (dzień łowiska) — w `DayOfferVerdict`. Interfejs nie przenosi reguł, tylko odpowiedź.
 */
interface SaleOfferVerdict
{
    public function isAvailable(): bool;

    /** Jeden powód odmowy — `null`, gdy oferta jest dostępna. */
    public function refusalReason(): ?SaleUnavailabilityReason;

    /** Suma do zapłaty w groszach — `null`, gdy oferty nie wyceniono. */
    public function totalInCents(): ?int;

    /**
     * Rozbicie ceny do pokazania człowiekowi (`StayPriceExplanation` — jedyne miejsce składania linii) — `null`, gdy
     * oferty nie wyceniono.
     *
     * @param  string|null  $permitName  nazwa pozwolenia, z którego idzie ulga posiadacza — dopisek linii
     */
    public function priceExplanation(?string $permitName = null): ?StayPriceExplanation;
}
