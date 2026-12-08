<?php

namespace App\Models;

use App\Enums\AnglerDataField;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Dane dodatkowe konta wędkarza (zadanie 072, R91) — 1:1 z `users`: numer karty wędkarskiej i zdjęcie.
 *
 * ⚠️ Zdjęcie to dane osobowe: plik na dysku PRYWATNYM (`AnglerPhotos`), w bazie wyłącznie losowa ścieżka. Dziennik
 * zapisuje zmiany kolumn — ścieżkę i moment zmiany, nigdy treść zdjęcia. Zapisuje wyłącznie konto wędkarza
 * (`AnglerDataSharing`); łowisko danych konta nie zmienia.
 */
class AnglerProfile extends Model
{
    use LogsActivity;

    protected $fillable = [
        'user_id',
        'card_number',
        'photo_path',
        'photo_updated_at',
    ];

    protected $casts = [
        'photo_updated_at' => 'datetime',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly($this->fillable)->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function value(AnglerDataField $field): ?string
    {
        $value = $this->getAttribute($field->profileColumn());

        return blank($value) ? null : (string) $value;
    }

    public function has(AnglerDataField $field): bool
    {
        return $this->value($field) !== null;
    }
}
