<?php

namespace App\Services;

use App\Enums\AnglerLinkStatus;
use App\Models\FisheryAngler;
use InvalidArgumentException;

/**
 * Relacja łowiska z wędkarzem dla zapisu rezerwacji i pozwolenia (ADR-024) — jedna reguła dla obu ścieżek
 * zapisu (`ReservationBooking`, `PermitSale`; zadanie 062).
 *
 * Relacja wskazana wprost musi należeć do TEGO łowiska. Dane od operatora szukają relacji po adresie e-mail
 * w tym łowisku (pkt 2 — bez globalnej wyszukiwarki); telefon nie łączy relacji automatycznie (pkt 4).
 *
 * ⚠️ Woła się WEWNĄTRZ transakcji zapisu — wiersz znaleziony po adresie jest blokowany (`lockForUpdate`).
 */
final class FisheryAnglerResolver
{
    public static function resolve(AnglerDetails|FisheryAngler $angler, int $fisheryId): FisheryAngler
    {
        if ($angler instanceof FisheryAngler) {
            if ((int) $angler->fishery_id !== $fisheryId) {
                throw new InvalidArgumentException('The angler relation belongs to another fishery.');
            }

            return $angler;
        }

        $email = FisheryAngler::normalizeEmail($angler->email);
        $existing = $email === null ? null : FisheryAngler::query()
            ->where('fishery_id', $fisheryId)
            ->where('given_email_normalized', $email)
            ->lockForUpdate()
            ->first();

        if ($existing === null) {
            return FisheryAngler::query()->create([
                'fishery_id' => $fisheryId,
                'status' => AnglerLinkStatus::Unlinked,
                'given_name' => $angler->name,
                'given_email' => $angler->email,
                'given_phone' => $angler->phone,
                'notes' => $angler->notes,
            ]);
        }

        // Dane operatora poprawiają WYŁĄCZNIE relację niepowiązaną — konta wędkarza operator nie pisze.
        if (in_array($existing->status, [AnglerLinkStatus::Unlinked, AnglerLinkStatus::Pending], true)) {
            $existing->fill(array_filter([
                'given_name' => $angler->name,
                'given_phone' => $angler->phone,
            ], fn ($value): bool => filled($value)));

            if ($existing->isDirty()) {
                $existing->save();
            }
        }

        return $existing;
    }
}
