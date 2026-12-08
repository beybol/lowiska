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
 * Wpisy są tylko dopisywane (`App\Services\Payments`), nigdy zmieniane. `payload` to treść od operatora w oryginale —
 * dowód przy sporze, nie dane do logiki: logika czyta znormalizowane `reported_status`.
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
        'applied',
        'payload',
    ];

    protected $casts = [
        'kind' => PaymentEventKind::class,
        'reported_status' => PaymentState::class,
        'applied' => 'boolean',
        'payload' => 'array',
    ];

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
