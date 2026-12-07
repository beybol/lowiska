<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Osoba wędkarza w organizacji (zadanie 063, ADR-034 C) — WYŁĄCZNIE klucz grupujący relacje `fishery_anglers` tej samej
 * osoby w łowiskach jednej organizacji. Nie ma danych osobowych, ekranu ani polityki: dane zostają w relacjach łowisk
 * (ADR-024), a dostęp wynika z dostępu do łowiska.
 *
 * Osoby zakłada, łączy i przepina wyłącznie `App\Services\OrganizationAnglers` (i hak `creating` relacji).
 */
class OrganizationAngler extends Model
{
    protected $fillable = ['organization_id'];

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * @return HasMany<FisheryAngler, $this>
     */
    public function anglers(): HasMany
    {
        return $this->hasMany(FisheryAngler::class);
    }
}
