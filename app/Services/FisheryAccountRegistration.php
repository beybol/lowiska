<?php

namespace App\Services;

use App\Enums\ConsentContext;
use App\Enums\PlatformAudience;
use App\Models\Document;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * „Załóż konto łowiska" (zadanie 065, R3) — konto staje się kontem łowiska: akceptacja dokumentów Fisherya dla łowisk
 * (ADR-035) i członkostwo w organizacji z rolą `owner` (`OrganizationProvisioner`) w jednej transakcji.
 *
 * Dwie drogi: nowe konto (`register()`) albo istniejące konto wędkarza po zalogowaniu (`grant()`) — wtedy relacje
 * z łowiskami zostają nietknięte; wędkarz i członek organizacji to dwie niezależne rzeczy (R7).
 */
final class FisheryAccountRegistration
{
    public function __construct(private readonly ConsentRegistry $consents = new ConsentRegistry) {}

    /**
     * Dokumenty Fisherya dla łowisk wymagane przy zakładaniu konta łowiska.
     *
     * @return list<Document>
     */
    public function documents(): array
    {
        return $this->consents->requiredPlatformDocuments(PlatformAudience::Fishery);
    }

    /**
     * Nowe konto łowiska. Adres NIEzweryfikowany — weryfikację wysyła wołający (`Registered`), a panel jej wymaga.
     *
     * @param  array{name: string, surname: string, email: string, password: string, phone?: string|null, locale?: string|null}  $data
     * @param  iterable<Document>  $documents
     */
    public function register(array $data, iterable $documents, ?string $ipAddress = null): User
    {
        return WriteTransaction::run(function () use ($data, $documents, $ipAddress): User {
            $user = User::query()->create([
                'name' => $data['name'],
                'surname' => $data['surname'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'phone' => $data['phone'] ?? null,
                'locale' => $data['locale'] ?? null,
            ]);

            $this->grant($user, $documents, $ipAddress);

            return $user;
        });
    }

    /**
     * Istniejące konto staje się kontem łowiska. Konto, które już należy do organizacji, dostaje ją bez nowych zgód.
     *
     * @param  iterable<Document>  $documents
     */
    public function grant(User $user, iterable $documents, ?string $ipAddress = null): Organization
    {
        return WriteTransaction::run(function () use ($user, $documents, $ipAddress): Organization {
            // Blokada wiersza konta PRZED sprawdzeniem członkostwa: podwójne „Załóż konto łowiska" (dwuklik, dwie karty)
            // szereguje się tutaj, a drugie żądanie widzi organizację założoną przez pierwsze — bez drugiego kompletu
            // zgód. Członkostwa zapamiętane na instancji sprzed blokady są nieaktualne.
            User::query()->whereKey($user->getKey())->lockForUpdate()->first();
            $user->forgetOrganizationIds();

            if (! $user->hasOrganization()) {
                $this->consents->recordDocuments($user, $documents, ConsentContext::FisheryRegistration, null, $ipAddress);
            }

            return OrganizationProvisioner::forOwner($user);
        });
    }
}
