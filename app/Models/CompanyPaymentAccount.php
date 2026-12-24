<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Enums\CompanyAccountProblem;
use App\Enums\CompanyAccountStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Konto sprzedawcy firmy u operatora płatności (zadanie 089, ADR-041 opcja A) — wiersz na każde zgłoszenie; bieżące
 * ma najwyższy `sequence` (`Company::paymentAccount()`), starsze zostają jako historia odbiorców wpłat.
 *
 * ⚠️ Zapis wyłącznie przez `CompanyPaymentAccounts`, a kolumn przypomnień — `CompanyAccountReminders`. Surowej odpowiedzi operatora nie ma tu nigdzie: schemat konta
 * zawiera PESEL, dokumenty i numer rachunku.
 *
 * Kolumny sprawdzeń i przypomnień są poza `$fillable`, więc cogodzinne sprawdzenie nie zostawia wpisu w dzienniku.
 */
class CompanyPaymentAccount extends Model
{
    use LogsActivity;

    protected $fillable = [
        'company_id',
        'sequence',
        'driver',
        'provider_reference',
        'status',
        'failure_reason',
        'tax_id',
        'email',
        'contact_user_id',
        'submitted_at',
        'verified_at',
        'withdrawn_at',
    ];

    protected $casts = [
        'status' => CompanyAccountStatus::class,
        'failure_reason' => CompanyAccountProblem::class,
        'sequence' => 'integer',
        'attempted_at' => UtcDateTime::class,
        'submitted_at' => UtcDateTime::class,
        'verified_at' => UtcDateTime::class,
        'withdrawn_at' => UtcDateTime::class,
        'last_checked_at' => UtcDateTime::class,
        'first_reminder_at' => UtcDateTime::class,
        'second_reminder_at' => UtcDateTime::class,
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly($this->fillable)->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function contactUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'contact_user_id');
    }

    /**
     * Zgłoszone u operatora ALBO z nieznanym wynikiem zgłoszenia — konto mogło tam powstać.
     */
    #[Scope]
    protected function submitted(Builder $query): void
    {
        $query->where(fn (Builder $grouped) => $grouped->whereNotNull('provider_reference')->orWhereNotNull('attempted_at'));
    }

    public function isSubmitted(): bool
    {
        return $this->provider_reference !== null || $this->attempted_at !== null;
    }
}
