<?php

namespace App\Services\Orders;

use App\Models\Fishery;
use App\Services\Payments\PaymentDrivers;
use App\Services\PortalRoutes;

/**
 * JEDYNE miejsce odpowiadające, czy w łowisku działa zakup online (073 R105, 074 R55, R127).
 *
 * Łowisko nie ma przełącznika „sprzedaż online" — zakup jest dostępny, gdy: w środowisku działają płatności
 * (`PaymentDrivers::enabled()` — poza produkcją bez konfiguracji to tryb demonstracyjny z atrapą, na produkcji bez
 * konfiguracji płatności są wyłączone; 075 R65), łowisko jest opublikowane, ma włączoną publiczną dostępność (bez
 * niej portal nie pokazuje zajętości, więc blokada nie miałaby sensu) i ma firmę (odbiorcę płatności).
 *
 * ⚠️ Ekrany portalu (przycisk „Rezerwuj", zakładka „Pozwolenia") i tworzenie zamówienia pytają TĘ metodę — warunek
 * napisany obok niej rozjedzie się przy pierwszej zmianie (przełącznik łowiska przyjdzie z onboardingiem operatora).
 */
final class OnlineSale
{
    public static function availableIn(Fishery $fishery): bool
    {
        return PaymentDrivers::enabled()
            && $fishery->isPublished()
            && (bool) $fishery->public_availability_enabled
            && $fishery->company_id !== null;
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
     * Łowisko stron zakupu w portalu (zakup pozwolenia — 077, konfigurator rezerwacji — 076) po slugu z adresu:
     * opublikowane i z działającym zakupem online; każde inne — `null` (strona odpowiada 404).
     */
    public static function fisheryBySlug(string $slug): ?Fishery
    {
        $fishery = Fishery::query()->published()->with(['state', 'currency'])->where('slug', $slug)->first();

        return $fishery !== null && self::availableIn($fishery) ? $fishery : null;
    }
}
