<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\OrganizationProvisioner;
use App\Services\PortalRoutes;

/**
 * Regresja dla zadania 012: wejścia do kreatora zakładania łowiska.
 *
 * Kreator przeniósł się z `companies/create?wizard=1` (trzy sklejone strony) na
 * `fisheries/create` (natywny `Wizard`). Stary URL nie tworzy już kreatora —
 * prowadzi do zwykłego formularza firmy.
 *
 * ⚠️ Ten test istnieje, bo przy refaktorze poprawiono jedno wejście, a przeoczono
 * cztery: przycisk „Utwórz łowisko" na liście łowisk, dwa linki w nawigacji
 * (desktop i mobile) oraz link na stronie powitalnej. Każdy z nich prowadził
 * użytkownika do formularza firmy zamiast do kreatora — i żaden test tego nie
 * widział, bo wszystkie sprawdzały kreator wyłącznie po wejściu wprost na jego URL.
 */
test('no view links to the retired wizard entry point', function () {
    $owner = User::factory()->create();
    OrganizationProvisioner::forOwner($owner);

    $pages = [
        '/owner/fisheries',
        '/owner/companies',
    ];

    foreach ($pages as $page) {
        $html = $this->actingAs($owner)->get($page)->getContent();

        expect($html)->not->toContain(
            'companies/create?wizard',
            "Strona {$page} linkuje do wycofanego wejścia kreatora."
        );
    }
});

test('the create button on the fisheries list opens the wizard', function () {
    $owner = User::factory()->create();
    OrganizationProvisioner::forOwner($owner);

    $html = $this->actingAs($owner)->get('/owner/fisheries')->getContent();

    expect($html)->toContain('/owner/fisheries/create');
    expect($html)->not->toContain('/owner/companies/create');
});

test('the Breeze screens no longer invite to register a fishery', function () {
    // Zadanie 065 (R2): rejestracja łowiska jest linkowana wyłącznie z landingu „Dla łowisk". Ekrany logowania
    // i rejestracji Breeze zakładają konto wędkarza — bez odnośnika do kreatora łowiska.
    foreach (['/login', '/register'] as $path) {
        $html = $this->get($path)->assertOk()->getContent();

        expect($html)->not->toContain('/owner/fisheries/create')
            ->and($html)->not->toContain(PortalRoutes::fisheryRegistrationUrl());
    }
});
