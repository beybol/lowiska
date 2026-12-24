<?php

namespace App\Models;

use App\Enums\CompanyAccountStatus;
use App\Services\CSOService;
use App\Services\Payments\Accounts\CompanyPaymentAccounts;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Company extends Model
{
    use HasFactory, LogsActivity;

    protected $fillable = [
        'organization_id',
        'name',
        'tin',
        'renae',
        'street',
        'house_number',
        'flat_number',
        'postal_code',
        'city',
        'state_id',
        'cso_response',
    ];

    /**
     * ⚠️ Zmiana organizacji firmy przepina jej łowiska, także usunięte miękko (zadania 054 R3, 056).
     * Przez `save()` na każdym łowisku, nie masowy `UPDATE` — inaczej zmiana nie trafiłaby do
     * dziennika łowiska. Organizację łowiska liczy hak `saving` w `Fishery`.
     */
    protected static function booted(): void
    {
        static::updated(function (Company $company): void {
            if (! $company->wasChanged('organization_id')) {
                return;
            }

            $company->fisheries()->withTrashed()->each(function (Fishery $fishery) use ($company): void {
                $fishery->organization_id = $company->organization_id;
                $fishery->save();
            });
        });

        // Zmiana NIP zgłoszonej firmy unieważnia jej weryfikację u operatora płatności (zadanie 089, R10).
        static::updated(function (Company $company): void {
            if ($company->wasChanged('tin') && CSOService::digits($company->getOriginal('tin')) !== CSOService::digits($company->tin)) {
                app(CompanyPaymentAccounts::class)->taxIdChanged($company);
            }
        });

        // ⚠️ Jedyna bramka usunięcia (089-R15): `delete()` zwraca `false`, a akcje Filamenta — także zbiorcza — pokazują
        // odmowę. Usunięcie zostawiałoby opublikowane łowisko bez firmy i gubiło powiązanie z kontem rozliczeń.
        static::deleting(function (Company $company): ?bool {
            if (! $company->isDeletable()) {
                return false;
            }

            $company->paymentAccounts()->delete();
            // Łowisko w koszu nie może wrócić do portalu bez firmy.
            $company->fisheries()->onlyTrashed()->whereNotNull('published_at')->get()
                ->each(fn (Fishery $fishery) => $fishery->update(['published_at' => null]));

            return null;
        });
    }

    public function isDeletable(): bool
    {
        return ! $this->hasSubmittedAccount() && ! $this->fisheries()->whereNotNull('published_at')->exists();
    }

    /**
     * Konta sprzedawcy u operatora płatności — bieżące i historyczne (zadanie 089, ADR-041).
     *
     * @return HasMany<CompanyPaymentAccount, $this>
     */
    public function paymentAccounts(): HasMany
    {
        return $this->hasMany(CompanyPaymentAccount::class);
    }

    /**
     * Bieżące konto sprzedawcy.
     *
     * @return HasOne<CompanyPaymentAccount, $this>
     */
    public function paymentAccount(): HasOne
    {
        return $this->hasOne(CompanyPaymentAccount::class)->ofMany('sequence', 'max');
    }

    /** ⚠️ Stan konta, nie odpowiedź „czy wolno sprzedawać" — o tę pytaj `CompanyVerification::allows()`. */
    public function hasVerifiedAccount(): bool
    {
        $account = $this->paymentAccount;

        return $account !== null
            && $account->status === CompanyAccountStatus::Verified
            // Weryfikacja dotyczy numeru, który operator sprawdził.
            && $account->tax_id === $this->tin;
    }

    public function hasSubmittedAccount(): bool
    {
        return $this->paymentAccounts()->submitted()->exists();
    }

    /**
     * Właściciel firmy (ADR-030). Organizację wyznacza `OrganizationProvisioner`, nie formularz.
     *
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * @return HasMany<Fishery, $this>
     */
    public function fisheries(): HasMany
    {
        return $this->hasMany(Fishery::class);
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly($this->fillable);
    }

    #[Scope]
    protected function forCurrentUser(Builder $query): void
    {
        // ⚠️ Fail-CLOSED. Wcześniej brak zalogowanego użytkownika oznaczał, że scope
        // nie dokłada NICZEGO — czyli prymityw, który cała reszta kodu traktuje jak
        // bramkę, przy gościu przepuszczał wszystko. Trasy paneli są za `Authenticate`,
        // więc dziś nieosiągalne, ale to nie jest powód, żeby zostawiać fail-open.
        if (! auth()->check()) {
            $query->whereRaw('0 = 1');

            return;
        }

        // Zbiór organizacji konta — jeden dom tej odpowiedzi to `User::organizationIds()` (zadanie 056).
        $user = auth()->user();
        $query->whereIn('organization_id', $user instanceof User ? $user->organizationIds() : []);
    }

    #[Scope]
    protected function findByNumber(Builder $query, string $tin, string $renae): void
    {
        // ⚠️ Warunki DOMKNIĘTE w grupę. Bez tego `orWhere` wychodził poza scope
        // i każdy przyszły wołający, który dołożyłby własny warunek, dostałby go
        // po cichu zniesionego przez alternatywę.
        $query->where(function (Builder $grouped) use ($tin, $renae): void {
            if (filled($tin)) {
                $grouped->orWhere('tin', $tin);
            }

            if (filled($renae)) {
                $grouped->orWhere('renae', $renae);
            }

            // Komplet pustych numerów nie ma dopasowywać niczego — wcześniej trafiał
            // w pierwszą firmę z pustym `renae` i zgłaszał ją jako kolizję.
            if (blank($tin) && blank($renae)) {
                $grouped->whereRaw('0 = 1');
            }
        });
    }
}
