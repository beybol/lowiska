<?php

namespace App\Services;

use App\Enums\AnglerLinkStatus;
use App\Models\FisheryAngler;
use Closure;

/**
 * Relacja łowiska z wędkarzem dla zapisu rezerwacji i pozwolenia (ADR-024) — jedna reguła dla obu ścieżek
 * zapisu (`ReservationBooking`, `PermitSale`; zadanie 062).
 *
 * Relacja wskazana wprost należy do TEGO łowiska albo do innego łowiska tej samej organizacji — wtedy zapis idzie na
 * relację tej osoby z łowiskiem zapisu (`OrganizationAnglers::adopt()`, zadanie 063). Dane od operatora szukają relacji po adresie e-mail
 * w tym łowisku (pkt 2 — bez globalnej wyszukiwarki); telefon nie łączy relacji automatycznie (pkt 4).
 *
 * ⚠️ Woła się WEWNĄTRZ transakcji zapisu — wiersz znaleziony po adresie jest blokowany (`lockForUpdate`).
 */
final class FisheryAnglerResolver
{
    /**
     * @param  (Closure(): never)|null  $emailTaken  odmowa wołającego, gdy wędkarz wybrany z innego łowiska ma adres
     *                                               używany w tym łowisku przez inną osobę (063, R4); bez niej —
     *                                               `AnglerEmailTaken`
     */
    public static function resolve(AnglerDetails|FisheryAngler $angler, int $fisheryId, ?Closure $emailTaken = null): FisheryAngler
    {
        if ($angler instanceof FisheryAngler) {
            // Wędkarz wybrany z innego łowiska organizacji → relacja osoby z TYM łowiskiem (zadanie 063, ADR-034).
            return (int) $angler->fishery_id === $fisheryId ? $angler : self::adopt($angler, $fisheryId, $emailTaken);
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

    /**
     * Relacja, na którą zapis by poszedł, BEZ zakładania czegokolwiek — dla pytań poprzedzających zapis (osoba
     * wędkarza dla pozwoleń, zadanie 064). Relacja wskazana wprost — ona sama (jej osoba jest osobą zapisu także
     * przy wędkarzu z innego łowiska organizacji); dane od operatora — relacja tego łowiska o tym adresie, inaczej `null`.
     */
    public static function known(AnglerDetails|FisheryAngler $angler, int $fisheryId): ?FisheryAngler
    {
        if ($angler instanceof FisheryAngler) {
            return $angler;
        }

        $email = FisheryAngler::normalizeEmail($angler->email);

        return $email === null ? null : FisheryAngler::query()
            ->where('fishery_id', $fisheryId)
            ->where('given_email_normalized', $email)
            ->first();
    }

    private static function adopt(FisheryAngler $angler, int $fisheryId, ?Closure $emailTaken): FisheryAngler
    {
        try {
            return OrganizationAnglers::adopt($angler, $fisheryId);
        } catch (AnglerEmailTaken $taken) {
            if ($emailTaken !== null) {
                $emailTaken();
            }

            throw $taken;
        }
    }
}
