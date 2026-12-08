<?php

namespace App\Models;

use App\Services\PortalRoutes;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser, HasLocalePreference, HasName, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory,
        HasRoles,
        LogsActivity,
        Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'surname',
        'email',
        'password',
        'country_id',
        'phone',
        'locale',
        'two_factor_code', 'two_factor_expires_at',
        'is_admin',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        // ⚠️ Żywy kod drugiego składnika. Bez tego trafiał do `attributesToArray()`,
        // a stamtąd hurtem do stanu formularza edycji użytkownika, czyli do snapshotu
        // Livewire widocznego dla klienta (audyt bezpieczeństwa, zadanie 012).
        'two_factor_code',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'has_password' => 'boolean',
        ];
    }

    /**
     * Wartość domyślna kolumny `has_password` — lustro migracji dla modelu przed zapisem.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'has_password' => true,
    ];

    protected static function booted(): void
    {
        static::saving(function (User $user) {
            if ($user->is_admin && ! $user->email_verified_at) {
                $user->email_verified_at = now();
            }

            // ⚠️ JEDYNY dom reguły „czy użytkownik zna hasło" (zadanie 028). Zmiana hasła bez
            // jawnego ustawienia `has_password` znaczy, że hasło ustawił człowiek — reset, profil,
            // administrator. Hasło LOSOWE (konto założone przez dostawcę, przejęcie konta
            // niezweryfikowanego) ustawia `SocialAuthController` razem z `has_password = false`.
            // `has_password` jest poza `$fillable` — jak `provider`, zapis przez `forceFill`.
            if ($user->exists && $user->isDirty('password') && ! $user->isDirty('has_password')) {
                $user->has_password = true;
            }
        });
    }

    /**
     * Wejście do panelu (zadanie 065, ADR-030 „Aktualizacja"): `/admin` — flaga `is_admin` (ADR-018); `/owner` —
     * członkostwo w organizacji, nie rola Shielda (także dla administratora). Nieznany panel — odmowa.
     * Konto bez organizacji `/owner` odsyła do portalu (`OwnerPanelAuthenticate`).
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return match ($panel->getId()) {
            'admin' => $this->is_admin == 1,
            'owner' => $this->hasOrganization(),
            default => false,
        };
    }

    /** Czy konto jest kontem łowiska — należy do co najmniej jednej organizacji (zadanie 065). */
    public function hasOrganization(): bool
    {
        return $this->organizationIds() !== [];
    }

    /**
     * Język konta (zadanie 066, R4) — maile i powiadomienia do konta idą w tym języku. `null` (konto bez wyboru albo
     * wartość spoza listy portalu) = język z chwili wysyłki.
     */
    public function preferredLocale(): ?string
    {
        return in_array($this->locale, PortalRoutes::LOCALES, true) ? $this->locale : null;
    }

    public function getFilamentName(): string
    {
        return "{$this->name} {$this->surname}";
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function generateTwoFactorCode(): void
    {
        $this->timestamps = false;
        // ⚠️ `random_int`, nie `rand`. Mersenne Twister jest deterministyczny wobec
        // stanu, który napastnik może próbkować bez ograniczeń przez ponowne wysyłanie
        // kodu na WŁASNYM koncie — a to jest drugi składnik uwierzytelnienia.
        $this->two_factor_code = random_int(100000, 999999);
        $this->two_factor_expires_at = now()->addMinutes(10);
        $this->save();
    }

    public function resetTwoFactorCode(): void
    {
        $this->timestamps = false;
        $this->two_factor_code = null;
        $this->two_factor_expires_at = null;
        $this->save();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly($this->fillable)
            // ⚠️ Bez `logExcept` dziennik zapisywał HASH HASŁA i żywy kod 2FA przy każdym
            // logowaniu: `logOnlyDirty` jest domyślnie wyłączone, więc pakiet zrzuca pełny
            // snapshot logowanych atrybutów, a `resolveAttributeValue()` czyta przez
            // `getAttribute()`, czyli **pomija `$hidden`**. Tabela `users` trzyma tylko
            // bieżący hash — dziennik kumulowałby każdy historyczny przez rok.
            ->logExcept(['password', 'two_factor_code', 'two_factor_expires_at'])
            ->logOnlyDirty();
    }

    /**
     * Dane dodatkowe konta wędkarza — numer karty i zdjęcie (zadanie 072). Brak wiersza = nic nie uzupełniono.
     *
     * @return HasOne<AnglerProfile, $this>
     */
    public function anglerProfile(): HasOne
    {
        return $this->hasOne(AnglerProfile::class);
    }

    /**
     * Organizacje, do których konto należy (ADR-030, zadanie 056).
     *
     * @return BelongsToMany<Organization, $this>
     */
    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * @var list<int>|null
     */
    private ?array $organizationIdsMemo = null;

    /**
     * ⚠️ JEDYNY dom odpowiedzi „do których organizacji konto ma dostęp" (zadanie 056 R6) — czytają go
     * polityki, `FisheryAccess` i zakresy `forCurrentUser()`. Zwraca ZBIÓR, nie jedną organizację:
     * konto będzie należeć do kilku (R5); zawężenie do organizacji bieżącej, gdy dojdzie przełącznik,
     * zmienia tylko tę metodę.
     *
     * Pamiętane na instancji: polityka pyta o każdy wiersz tabeli, a bez tego każde pytanie byłoby
     * osobnym zapytaniem. `OrganizationProvisioner` czyści pamięć po założeniu członkostwa.
     *
     * @return list<int>
     */
    public function organizationIds(): array
    {
        return $this->organizationIdsMemo ??= $this->organizations()
            ->pluck('organizations.id')
            ->map(fn (mixed $id): int => (int) $id)
            ->values()
            ->all();
    }

    public function belongsToOrganization(int|string|null $organizationId): bool
    {
        return $organizationId !== null
            && in_array((int) $organizationId, $this->organizationIds(), true);
    }

    public function forgetOrganizationIds(): void
    {
        $this->organizationIdsMemo = null;
    }
}
