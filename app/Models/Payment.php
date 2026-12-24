<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Enums\PaymentState;
use App\Services\AmountFormatter;
use App\Services\Payments\FakePaymentDriver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Płatność zamówienia — jedna próba zapłaty u operatora (zadanie 075, ADR-037 opcja A). Zamówienie może mieć ich
 * kilka (ponowna płatność — etap 6); wersja demonstracyjna zakłada jedną.
 *
 * ⚠️ **Zapis wyłącznie przez `App\Services\Payments`**: płatność zakłada `PaymentCheckout`, a stan zmienia
 * WYŁĄCZNIE obsługa powiadomienia (`PaymentNotifications`) — powrót klienta z bramki niczego nie zmienia.
 *
 * ⚠️ Odbiorcą środków jest firma łowiska sprzedaży (`company_id`, niezmiennik S1) — model nie zakłada, że
 * pieniądze przechodzą przez rachunek Fisherya.
 *
 * Polityki nie ma: płatność nie ma zasobu Filamenta, autoryzuje się przez zamówienie (`autoryzacja.md` §5).
 */
class Payment extends Model
{
    protected $fillable = [
        'order_id',
        'driver',
        'provider_reference',
        'status',
        'amount_cents',
        'currency',
        'idempotency_key',
        'company_id',
        'recipient_name',
        'redirect_url',
        'paid_at',
        'closed_at',
    ];

    protected $casts = [
        'status' => PaymentState::class,
        'amount_cents' => 'integer',
        'paid_at' => UtcDateTime::class,
        'closed_at' => UtcDateTime::class,
    ];

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Odbiorca środków — firma łowiska sprzedaży (S1).
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return HasMany<PaymentEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(PaymentEvent::class)->orderBy('id');
    }

    /** Płatność symulowana (R161) — wynika ze sterownika, bez osobnej flagi. */
    public function isSimulated(): bool
    {
        return $this->driver === FakePaymentDriver::NAME;
    }

    /** Nazwa operatora dla panelu. */
    public function driverLabel(): string
    {
        return $this->isSimulated() ? __('Demo (simulated)') : $this->driver;
    }

    /** Czy zgłoszona kwota i waluta to dokładnie kwota i waluta płatności — ścisłe, także dla nadpłaty (088-R3). */
    public function matchesAmount(?int $amountCents, ?string $currency): bool
    {
        return $amountCents === $this->amount_cents && $currency === $this->currency;
    }

    public function amountLabel(): string
    {
        return AmountFormatter::cents((int) $this->amount_cents, $this->currency);
    }
}
