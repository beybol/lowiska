<?php

namespace App\Models;

use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Właściciel łowisk i firm (ADR-030, zadanie 056).
 *
 * Dziś wyłącznie klucz techniczny — bez nazwy i bez ekranu, więc bez zasobu Filamenta i bez polityki
 * (`autoryzacja.md` §5). Użytkownicy należą do organizacji przez członkostwo z rolą; jedyna dziś rola
 * to `owner`. Rola członkostwa mówi, CZYJE dane widzi konto — co wolno mu robić w panelu, mówi rola
 * Shielda (`OwnerRoleProvisioner::ROLE`). To dwa osobne pojęcia.
 *
 * Organizację wyznacza i zakłada wyłącznie `OrganizationProvisioner`.
 */
class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory;

    /** Jedyny literał roli członkostwa. */
    public const ROLE_OWNER = 'owner';

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function owners(): BelongsToMany
    {
        return $this->users()
            ->wherePivot('role', self::ROLE_OWNER)
            ->orderBy('users.id');
    }

    /**
     * Konto z rolą `owner` — dziś dokładnie jedno. Czyta załadowaną relację `owners`, więc na liście
     * łowisk ładuj ją z góry (`with('organization.owners')`).
     */
    public function owner(): ?User
    {
        return $this->owners->first();
    }

    /**
     * @return HasMany<Fishery, $this>
     */
    public function fisheries(): HasMany
    {
        return $this->hasMany(Fishery::class);
    }

    /**
     * @return HasMany<Company, $this>
     */
    public function companies(): HasMany
    {
        return $this->hasMany(Company::class);
    }
}
