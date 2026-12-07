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

    /**
     * Dane kontaktowe relacji od operatora przy zmianie rezerwacji (ADR-024) — wyłącznie relacja niepowiązana;
     * do konta wędkarza operator nie pisze. Adres używany w tym łowisku przez inną relację → odmowa wołającego.
     *
     * ⚠️ Nowy adres = stara prośba o powiązanie przestaje działać (047, D2) — inaczej link z maila wysłanego
     * na pomylony adres dowiązałby rezerwację do konta właściciela poprawionego adresu. Z tego samego powodu tracą
     * ważność linki „Zrezygnuj / to nie ja" rezerwacji i pozwoleń tej relacji — obca osoba z pomylonym adresem
     * mogłaby nimi anulować cudzą rezerwację albo pozwolenie (przegląd bezpieczeństwa 058–064).
     *
     * @param  Closure(): never  $emailTaken
     */
    public static function applyContact(FisheryAngler $angler, AnglerDetails $contact, Closure $emailTaken): void
    {
        if (! in_array($angler->status, [AnglerLinkStatus::Unlinked, AnglerLinkStatus::Pending], true)) {
            return;
        }

        $email = FisheryAngler::normalizeEmail($contact->email);
        $emailChanged = $email !== $angler->given_email_normalized;

        if ($emailChanged && $email !== null && FisheryAngler::query()
            ->where('fishery_id', $angler->fishery_id)
            ->where('given_email_normalized', $email)
            ->whereKeyNot($angler->getKey())
            ->exists()) {
            $emailTaken();
        }

        $angler->fill([
            'given_name' => filled($contact->name) ? $contact->name : $angler->given_name,
            'given_phone' => filled($contact->phone) ? $contact->phone : null,
            'given_email' => $email === null ? null : trim((string) $contact->email),
        ]);

        if ($emailChanged) {
            $angler->forceFill([
                'link_token_hash' => null,
                'link_expires_at' => null,
                'link_email' => null,
                'status' => AnglerLinkStatus::Unlinked,
            ]);
        }

        if ($angler->isDirty()) {
            $angler->save();
        }

        if ($emailChanged) {
            $angler->reservations()->whereNotNull('manage_token_hash')->update(['manage_token_hash' => null]);
            $angler->permitPurchases()->whereNotNull('manage_token_hash')->update(['manage_token_hash' => null]);
        }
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
