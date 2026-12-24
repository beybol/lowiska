<?php

namespace App\Services\Orders;

use App\Models\Fishery;
use App\Services\Payments\Accounts\CompanyVerification;
use App\Services\Payments\PaymentDrivers;
use App\Services\PortalRoutes;

/**
 * JEDYNE miejsce odpowiadające, czy łowisko może sprzedawać online — rezerwacje i pozwolenia (073 R105, R127).
 *
 * Łowisko nie ma (jeszcze) przełącznika „sprzedaż online" — zakup jest dostępny, gdy: w środowisku działają płatności
 * (`PaymentDrivers::enabled()` — poza produkcją bez konfiguracji to tryb demonstracyjny z atrapą, na produkcji bez
 * konfiguracji płatności są wyłączone; 075 R65), łowisko jest opublikowane i ma firmę (odbiorcę płatności)
 * zweryfikowaną u operatora (`CompanyVerification::allows()`, zadanie 089).
 *
 * ⚠️ Przełącznik „Pokazuj zajęte doby w portalu" (`public_availability_enabled`) NIE jest warunkiem sprzedaży — steruje
 * wyłącznie pokazywaniem zajętości (decyzja autora z 08.12.2026, odwraca 074 R55). Przy wyłączonym kalendarz
 * i konfigurator nie zdradzają zajętości, a zajęty termin odrzuca dopiero zapis zamówienia (neutralny komunikat, R230).
 *
 * ⚠️ Ekrany portalu (przycisk „Rezerwuj", konfigurator, zakładka „Pozwolenia", strona zakupu pozwolenia) i tworzenie
 * zamówienia pytają TĘ metodę — warunek napisany obok niej rozjedzie się przy pierwszej zmianie (przełącznik łowiska
 * przyjdzie z onboardingiem operatora).
 */
final class OnlineSale
{
    /** ⚠️ Woła się na każdą komórkę kalendarza: firma i jej konto wczytują się raz na egzemplarz łowiska (relacje). */
    public static function availableIn(Fishery $fishery): bool
    {
        return PaymentDrivers::enabled()
            && $fishery->isPublished()
            && $fishery->company_id !== null
            && CompanyVerification::allows($fishery->company);
    }

    /**
     * Adres konfiguratora rezerwacji dla pobytu z kalendarza portalu — przycisk „Rezerwuj" (zadanie 076, 073 R49);
     * `null`, gdy w łowisku nie działa zakup online (przycisku wtedy nie ma). ⚠️ Woła się na każdą komórkę siatki —
     * niczego tu nie pytaj w bazie.
     */
    public static function stayUrl(Fishery $fishery, StayPurchaseState $state, ?string $locale = null): ?string
    {
        return self::availableIn($fishery) ? PortalRoutes::stayPurchaseUrl($fishery, $state, $locale) : null;
    }

    /**
     * Adres konfiguratora dniówki albo wejściówki (zadanie 086) — przyciski „Kup dniówkę" i „Kup wejściówkę";
     * `null`, gdy w łowisku nie działa zakup online. ⚠️ Jak `stayUrl()` — niczego tu nie pytaj w bazie.
     */
    public static function dayUrl(Fishery $fishery, DayPurchaseState $state, ?string $locale = null): ?string
    {
        return self::availableIn($fishery) ? PortalRoutes::dayPurchaseUrl($fishery, $state, $locale) : null;
    }

    /**
     * Łowisko stron zakupu w portalu (zakup pozwolenia — 077, konfigurator rezerwacji — 076) po slugu z adresu:
     * opublikowane i z działającym zakupem online; każde inne — `null` (strona odpowiada 404).
     */
    public static function fisheryBySlug(string $slug): ?Fishery
    {
        $fishery = Fishery::query()->published()->with(['state', 'currency', 'company.paymentAccount'])->where('slug', $slug)->first();

        return $fishery !== null && self::availableIn($fishery) ? $fishery : null;
    }
}
