<?php

namespace App\Services;

use App\Enums\AnglerLinkStatus;
use App\Models\Fishery;
use App\Models\FisheryAngler;
use App\Models\OrganizationAngler;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Wędkarze wspólni w organizacji (zadanie 063, ADR-034 C) — jedyny dom reguł osoby wędkarza w organizacji.
 *
 * - Relacja z łowiskiem zostaje per łowisko (ADR-024): dane od operatora, notatki, nadpisany telefon, status połączenia
 *   i zgody. Osoba (`organization_anglers`) to wyłącznie klucz grupujący.
 * - Tożsamość tworzy jawny wybór operatora (relacja w nowym łowisku dziedziczy osobę) albo zweryfikowane konto
 *   (`joinAccount()`), nigdy niezweryfikowany adres e-mail.
 * - Osoba należy do organizacji łowisk swoich relacji — przeniesienie łowiska do innej organizacji przepina osoby
 *   jego relacji (`moveFishery()`).
 */
final class OrganizationAnglers
{
    /** Nowa osoba w organizacji łowiska (także usuniętego miękko). */
    public static function newPersonFor(int $fisheryId): int
    {
        $organizationId = Fishery::withTrashed()->whereKey($fisheryId)->value('organization_id')
            ?? throw new InvalidArgumentException("Fishery {$fisheryId} does not exist.");

        return (int) OrganizationAngler::query()->create(['organization_id' => $organizationId])->getKey();
    }

    /**
     * Relacja wędkarza, którą formularz nowego wpisu w łowisku może wskazać: własna relacja łowiska albo relacja osoby
     * z innego łowiska tej samej organizacji, której łowisko jeszcze nie zna (R1, R5). Id to dane od klienta.
     */
    public static function selectable(?Fishery $fishery, mixed $id): ?FisheryAngler
    {
        if ($fishery === null || ! is_numeric($id)) {
            return null;
        }

        return FisheryAngler::query()->where('fishery_id', $fishery->getKey())->whereKey((int) $id)->first()
            ?? FisheryAngler::query()->sharedWith($fishery)->whereKey((int) $id)->first();
    }

    /**
     * Relacja osoby z łowiskiem `$fisheryId` dla wędkarza wybranego z innego łowiska organizacji (zadanie 063).
     * Osoba ma już relację z tym łowiskiem → ta relacja (R4); inaczej nowa relacja `unlinked` z danymi kontaktowymi
     * widocznymi dla operatora (bez nadpisania telefonu innego łowiska, R1), które dalej żyją niezależnie (R2).
     *
     * ⚠️ Woła się WEWNĄTRZ transakcji zapisu: wiersz osoby jest blokowany, więc dwa równoległe wybory tej samej osoby
     * nie założą dwóch relacji. Adres używany w łowisku przez inną osobę → `AnglerEmailTaken` (R4).
     */
    public static function adopt(FisheryAngler $source, int $fisheryId): FisheryAngler
    {
        if ((int) $source->fishery_id === $fisheryId) {
            return $source;
        }

        $organizationId = (int) Fishery::withTrashed()->whereKey($fisheryId)->value('organization_id');

        if ($source->status === AnglerLinkStatus::Revoked
            || (int) OrganizationAngler::query()->whereKey($source->organization_angler_id)->value('organization_id') !== $organizationId) {
            throw new InvalidArgumentException('The angler can not be used in this fishery.');
        }

        OrganizationAngler::query()->whereKey($source->organization_angler_id)->lockForUpdate()->first();

        $existing = FisheryAngler::query()
            ->where('fishery_id', $fisheryId)
            ->where('organization_angler_id', $source->organization_angler_id)
            ->orderBy('id')
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $contact = $source->sharedContact();
        $email = FisheryAngler::normalizeEmail($contact['email']);

        if ($email !== null && FisheryAngler::query()->where('fishery_id', $fisheryId)->where('given_email_normalized', $email)->exists()) {
            throw new AnglerEmailTaken;
        }

        return FisheryAngler::query()->create([
            'fishery_id' => $fisheryId,
            'organization_angler_id' => $source->organization_angler_id,
            'status' => AnglerLinkStatus::Unlinked,
            'given_name' => (string) $contact['name'],
            'given_email' => $contact['email'],
            'given_phone' => $contact['phone'],
        ]);
    }

    /** „Dodaj do łowiska" z listy wędkarzy organizacji (R3) — `adopt()` we własnej transakcji. */
    public static function addToFishery(FisheryAngler $source, Fishery $fishery): FisheryAngler
    {
        return DB::transaction(fn (): FisheryAngler => self::adopt($source, (int) $fishery->getKey()));
    }

    /**
     * Relacja właśnie połączona z kontem: jeśli konto jest już osobą w tej organizacji (inna relacja z tym `user_id`),
     * cała osoba relacji przechodzi do tamtej — zweryfikowany e-mail jest tożsamością (ADR-024 pkt 4, ADR-034).
     * Wołane w transakcji połączenia, po zapisie `user_id`.
     */
    public static function joinAccount(FisheryAngler $angler): void
    {
        if ($angler->user_id === null) {
            return;
        }

        $organizationId = (int) OrganizationAngler::query()->whereKey($angler->organization_angler_id)->value('organization_id');
        $target = FisheryAngler::query()
            ->where('user_id', $angler->user_id)
            ->where('organization_angler_id', '!=', $angler->organization_angler_id)
            ->whereIn('fishery_id', self::organizationFisheries($organizationId))
            ->orderBy('id')
            ->value('organization_angler_id');

        if ($target !== null) {
            self::merge((int) $angler->organization_angler_id, (int) $target);
            $angler->organization_angler_id = (int) $target;
            $angler->syncOriginalAttribute('organization_angler_id');
        }
    }

    /**
     * Łowisko przeszło do innej organizacji (ADR-030): jego relacje dostają osoby nowej organizacji — tę samą osobę,
     * gdy konto relacji jest już osobą w nowej organizacji, inaczej nową (relacje jednej osoby w tym łowisku zostają
     * razem). Osoby starej organizacji bez relacji znikają.
     */
    public static function moveFishery(Fishery $fishery): void
    {
        $organizationId = (int) $fishery->organization_id;
        $people = [];

        DB::transaction(function () use ($fishery, $organizationId, &$people): void {
            foreach (FisheryAngler::query()->where('fishery_id', $fishery->getKey())->orderBy('id')->get() as $angler) {
                $old = (int) $angler->organization_angler_id;

                if ((int) OrganizationAngler::query()->whereKey($old)->value('organization_id') === $organizationId) {
                    continue;
                }

                $people[$old] ??= (int) ($angler->user_id === null ? null : FisheryAngler::query()
                    ->where('user_id', $angler->user_id)
                    ->where('fishery_id', '!=', $fishery->getKey())
                    ->whereIn('fishery_id', self::organizationFisheries($organizationId))
                    ->value('organization_angler_id'))
                    ?: (int) OrganizationAngler::query()->create(['organization_id' => $organizationId])->getKey();

                $angler->forceFill(['organization_angler_id' => $people[$old]])->save();
                self::forgetIfEmpty($old);
            }
        });
    }

    /** Przepięcie wszystkich relacji osoby `$from` do osoby `$to` — przez model, żeby zmiana trafiła do dziennika. */
    private static function merge(int $from, int $to): void
    {
        foreach (FisheryAngler::query()->where('organization_angler_id', $from)->get() as $relation) {
            $relation->forceFill(['organization_angler_id' => $to])->save();
        }

        self::forgetIfEmpty($from);
    }

    private static function forgetIfEmpty(int $person): void
    {
        if (! FisheryAngler::query()->where('organization_angler_id', $person)->exists()) {
            OrganizationAngler::query()->whereKey($person)->delete();
        }
    }

    /**
     * Łowiska organizacji, także usunięte miękko — osoba obejmuje relacje wszystkich.
     *
     * @return Builder<Fishery>
     */
    private static function organizationFisheries(int $organizationId): Builder
    {
        return Fishery::withTrashed()->where('organization_id', $organizationId)->select('id');
    }
}
