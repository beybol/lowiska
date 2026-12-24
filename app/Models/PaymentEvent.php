<?php

namespace App\Models;

use App\Enums\PaymentEventKind;
use App\Enums\PaymentState;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Wpis dziennika surowych zdarzeń płatności (zadanie 075, ADR-037): rozpoczęcie i KAŻDE powiadomienie operatora —
 * także powtórzone (`applied = false`) i takie, którego nie dało się przypisać do płatności (`payment_id = null`).
 *
 * Wpisy są tylko dopisywane (`App\Services\Payments`), nigdy zmieniane. `payload` to pola powiadomienia z listy
 * dozwolonej sterownika (`PaymentDriver::journalFields()`), bez danych płacącego — do wglądu, nie do logiki: logika
 * czyta znormalizowane `reported_status`, `amount_cents` i `currency`.
 */
class PaymentEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'payment_id',
        'driver',
        'kind',
        'provider_reference',
        'reported_status',
        'amount_cents',
        'currency',
        'applied',
        'payload',
    ];

    protected $casts = [
        'kind' => PaymentEventKind::class,
        'reported_status' => PaymentState::class,
        'amount_cents' => 'integer',
        'applied' => 'boolean',
        'payload' => 'array',
    ];

    /** Zapłata zgłoszona inną kwotą albo walutą niż płatność — nie opłaciła zamówienia (zadanie 088). */
    public function hasWrongAmount(Payment $payment): bool
    {
        // Wpisy sprzed zadania 088 nie mają kwoty.
        return ! $this->applied
            && $this->reported_status === PaymentState::Paid
            && $this->amount_cents !== null
            && ! $payment->matchesAmount($this->amount_cents, $this->currency);
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
