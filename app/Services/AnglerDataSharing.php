<?php

namespace App\Services;

use App\Enums\AnglerDataField;
use App\Enums\AnglerLinkStatus;
use App\Models\AnglerProfile;
use App\Models\Fishery;
use App\Models\FisheryAngler;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Dane dodatkowe wędkarza i ich udostępnianie łowiskom (zadanie 072) — JEDNO miejsce odpowiedzi na pytania
 * „czego brakuje do zakupu w łowisku", „komu udostępniam" i „co widzi łowisko" (R95). Lista w koncie, panel łowiska,
 * ekran połączenia, wpis pozwolenia i trasa zdjęcia czytają stąd.
 *
 * Reguły:
 * - **Wymagania są globalne w łowisku** (`fisheries.requires_*`, R21) i dotyczą każdego zakupu online (R32).
 * - ⚠️ **O wglądzie decyduje udostępnienie zapisane przy relacji** (`fishery_anglers.*_shared_at`), nie bieżące
 *   ustawienie łowiska (R26): łowisko, które przestało wymagać pola, nadal je widzi u dotychczasowych wędkarzy;
 *   nowe połączenie niesie wyłącznie pola wymagane w chwili połączenia i uzupełnione w koncie (R34).
 * - **Wgląd wyłącznie przy relacji `linked`** (bieżące dane konta) — relacja niepołączona, z cofniętym dostępem albo
 *   bez udostępnienia nie pokazuje niczego.
 * - **Udostępnienie przy połączeniu** (`shareRequired()`) — każde wejście połączenia (049, 067, etap 7) przechodzi
 *   przez `AnglerLinking::attach()`, który woła tę metodę pod blokadą wiersza relacji (R97).
 * - **Usunięcie pola udostępnianego połączonemu łowisku — odmowa** (R28); zmiana na nową wartość dozwolona.
 *
 * ⚠️ Zapisy konta i udostępnienie blokują wiersz `angler_profiles` — usunięcie pola i równoległe połączenie nie
 * rozminą się (połączenie albo widzi usunięte pole, albo usunięcie widzi nowe udostępnienie).
 */
final class AnglerDataSharing
{
    /** Najdłuższy numer karty (R99) — tekst bez walidacji formatu. */
    public const CARD_NUMBER_MAX = 50;

    public const LOG_EVENT = 'additional_data_shared';

    /**
     * Pola wymagane przez łowisko przy zakupie online (R21).
     *
     * @return list<AnglerDataField>
     */
    public static function required(Fishery $fishery): array
    {
        return array_values(array_filter(
            AnglerDataField::cases(),
            fn (AnglerDataField $field): bool => (bool) $fishery->getAttribute($field->requirementColumn()),
        ));
    }

    /**
     * Czego brakuje w koncie do zakupu online w łowisku (R95) — pola wymagane, nieuzupełnione w koncie. Gość — wszystkie
     * wymagane. Z tej odpowiedzi korzysta etap 7 (uzupełnienie w zakupie, zapis w koncie, kopia przy pozwoleniu).
     *
     * @return list<AnglerDataField>
     */
    public static function missingForPurchase(?User $user, Fishery $fishery): array
    {
        $profile = $user?->anglerProfile;

        return array_values(array_filter(
            self::required($fishery),
            fn (AnglerDataField $field): bool => ! ($profile?->has($field) ?? false),
        ));
    }

    /**
     * Pola, które łowisko relacji WIDZI w koncie wędkarza: relacja `linked` z kontem i pole udostępnione temu łowisku.
     *
     * @return list<AnglerDataField>
     */
    public static function visibleFields(FisheryAngler $angler): array
    {
        if ($angler->status !== AnglerLinkStatus::Linked || $angler->user_id === null) {
            return [];
        }

        return array_values(array_filter(
            AnglerDataField::cases(),
            fn (AnglerDataField $field): bool => $angler->getAttribute($field->sharedColumn()) !== null,
        ));
    }

    public static function canSee(FisheryAngler $angler, AnglerDataField $field): bool
    {
        return in_array($field, self::visibleFields($angler), true);
    }

    /** Bieżąca wartość pola z konta — wyłącznie, gdy łowisko relacji ją widzi. */
    public static function visibleValue(FisheryAngler $angler, AnglerDataField $field): ?string
    {
        return self::canSee($angler, $field) ? $angler->user?->anglerProfile?->value($field) : null;
    }

    /**
     * Co widzi operator przy wędkarzu (panel): dla relacji `linked` — pola udostępnione (bieżąca wartość z konta i moment
     * udostępnienia) oraz pola wymagane dziś, a nieudostępnione („nie udostępniono", R34). Relacja niepołączona — nic.
     *
     * @return list<array{field: AnglerDataField, shared: bool, value: ?string, shared_at: ?CarbonImmutable}>
     */
    public static function operatorView(FisheryAngler $angler): array
    {
        if ($angler->status !== AnglerLinkStatus::Linked || $angler->user_id === null) {
            return [];
        }

        $rows = [];
        $required = $angler->fishery instanceof Fishery ? self::required($angler->fishery) : [];

        foreach (AnglerDataField::cases() as $field) {
            $sharedAt = $angler->getAttribute($field->sharedColumn());

            if ($sharedAt === null && ! in_array($field, $required, true)) {
                continue;
            }

            $rows[] = [
                'field' => $field,
                'shared' => $sharedAt !== null,
                'value' => $sharedAt !== null ? $angler->user?->anglerProfile?->value($field) : null,
                'shared_at' => $sharedAt,
            ];
        }

        return $rows;
    }

    /**
     * Lista udostępnień w koncie (R27): połączone łowiska, pola udostępnione z momentem i pola, których łowisko wymaga,
     * a wędkarz jeszcze nie udostępnił.
     *
     * @return list<array{fishery: string, shared: array<string, CarbonImmutable>, pending: list<AnglerDataField>}>
     */
    public static function sharesFor(User $user): array
    {
        $anglers = FisheryAngler::query()
            ->with('fishery')
            ->where('user_id', $user->getKey())
            ->where('status', AnglerLinkStatus::Linked->value)
            ->orderBy('linked_at')
            ->get();

        $rows = [];

        foreach ($anglers as $angler) {
            $shared = [];

            foreach (self::visibleFields($angler) as $field) {
                $shared[$field->value] = $angler->getAttribute($field->sharedColumn());
            }

            $required = $angler->fishery instanceof Fishery ? self::required($angler->fishery) : [];

            $rows[] = [
                'fishery' => (string) $angler->fishery?->name,
                'shared' => $shared,
                'pending' => array_values(array_filter($required, fn (AnglerDataField $field): bool => ! isset($shared[$field->value]))),
            ];
        }

        return $rows;
    }

    /**
     * Łowiska, którym konto udostępnia pole przy relacji `linked` — niepuste = usunięcie pola zablokowane (R28).
     *
     * @return list<string> nazwy łowisk
     */
    public static function blockingFisheries(User $user, AnglerDataField $field): array
    {
        return FisheryAngler::query()
            ->join('fisheries', 'fisheries.id', '=', 'fishery_anglers.fishery_id')
            ->where('fishery_anglers.user_id', $user->getKey())
            ->where('fishery_anglers.status', AnglerLinkStatus::Linked->value)
            ->whereNotNull('fishery_anglers.'.$field->sharedColumn())
            ->orderBy('fisheries.name')
            ->pluck('fisheries.name')
            ->map(fn ($name): string => (string) $name)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Ekran połączenia (049, 067): pola wymagane przez łowisko z wartością z konta — `null` = nieuzupełnione (połączenie
     * przechodzi, pole udostępni się przy zakupie, R34).
     *
     * @return list<array{field: AnglerDataField, value: ?string}>
     */
    public static function linkPreview(?User $user, Fishery $fishery): array
    {
        $profile = $user?->anglerProfile;

        return array_map(
            fn (AnglerDataField $field): array => ['field' => $field, 'value' => $profile?->value($field)],
            self::required($fishery),
        );
    }

    /**
     * Udostępnia łowisku relacji pola, które łowisko wymaga DZIŚ, a konto ma uzupełnione i jeszcze ich nie udostępniło
     * (R26, R34). Woła ją połączenie (`AnglerLinking::attach()`) — wewnątrz jego transakcji, po blokadzie wiersza relacji —
     * i zakup online (etap 7). Udostępnienie trwa: wcześniejszych znaczników nie zmienia.
     *
     * @return list<AnglerDataField> pola udostępnione teraz
     */
    public static function shareRequired(FisheryAngler $locked, User $user): array
    {
        $fishery = $locked->fishery;

        if (! $fishery instanceof Fishery) {
            return [];
        }

        $profile = AnglerProfile::query()->where('user_id', $user->getKey())->lockForUpdate()->first();
        $fields = array_values(array_filter(
            self::required($fishery),
            fn (AnglerDataField $field): bool => ($profile?->has($field) ?? false) && $locked->getAttribute($field->sharedColumn()) === null,
        ));

        if ($fields === []) {
            return [];
        }

        $now = CarbonImmutable::now();

        foreach ($fields as $field) {
            $locked->forceFill([$field->sharedColumn() => $now]);
        }

        $locked->save();

        activity(FisheryAngler::LOG_NAME)
            ->performedOn($locked)
            ->event(self::LOG_EVENT)
            ->withProperties(['fields' => array_map(fn (AnglerDataField $field): string => $field->value, $fields)])
            ->log(self::LOG_EVENT);

        return $fields;
    }

    /**
     * Zapis numeru karty w koncie. Pusty numer = usunięcie — odmowa, gdy pole jest udostępniane połączonemu łowisku.
     *
     * @return list<string> łowiska blokujące usunięcie (puste = zapisano)
     */
    public static function saveCardNumber(User $user, ?string $number): array
    {
        $number = trim((string) $number);

        return $number === ''
            ? self::remove($user, AnglerDataField::CardNumber)
            : self::write($user, fn (AnglerProfile $profile) => $profile->update(['card_number' => $number]));
    }

    /**
     * Nowe zdjęcie w koncie (zmiana dozwolona zawsze, R28) — stary plik znika po zapisie.
     *
     * Plik, którego nie da się przekodować (uszkodzony albo udający obraz), to błąd pola `photo`, nie błąd serwera —
     * walidacja formularza sprawdza tylko typ i rozmiar. Gdy zapis w koncie się nie powiedzie, świeży plik znika.
     *
     * @throws ValidationException gdy pliku nie da się odczytać jako zdjęcia
     */
    public static function savePhoto(User $user, UploadedFile $file): void
    {
        try {
            $path = AnglerPhotos::store($file);
        } catch (Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages(['photo' => __('This file can not be read as a photo. Choose another JPG, PNG or WebP file.')]);
        }

        $previous = null;

        try {
            self::write($user, function (AnglerProfile $profile) use ($path, &$previous): void {
                $previous = $profile->photo_path;
                $profile->update(['photo_path' => $path, 'photo_updated_at' => CarbonImmutable::now()]);
            });
        } catch (Throwable $exception) {
            AnglerPhotos::delete($path);

            throw $exception;
        }

        AnglerPhotos::delete($previous);
    }

    /**
     * Usunięcie pola z konta — pod blokadą wiersza danych konta; odmowa, gdy pole jest udostępniane połączonemu łowisku.
     *
     * @return list<string> łowiska blokujące usunięcie (puste = usunięto)
     */
    public static function remove(User $user, AnglerDataField $field): array
    {
        $previous = null;
        self::ensureProfile($user);

        $blocking = WriteTransaction::run(function () use ($user, $field, &$previous): array {
            $profile = self::lockedProfile($user);
            // Odczyt PO blokadzie musi widzieć udostępnienie zatwierdzone przez równoległe połączenie, które tę blokadę
            // trzymało (`shareRequired()`) — stąd `WriteTransaction` (READ COMMITTED) i żaden odczyt przed blokadą.
            $blocking = self::blockingFisheries($user, $field);

            if ($blocking !== []) {
                return $blocking;
            }

            $previous = $field === AnglerDataField::Photo ? $profile->photo_path : null;
            $profile->update($field === AnglerDataField::Photo
                ? ['photo_path' => null, 'photo_updated_at' => null]
                : ['card_number' => null]);

            return [];
        });

        AnglerPhotos::delete($previous);

        return $blocking;
    }

    /**
     * @param  callable(AnglerProfile): mixed  $change
     * @return list<string>
     */
    private static function write(User $user, callable $change): array
    {
        self::ensureProfile($user);

        WriteTransaction::run(function () use ($user, $change): void {
            $change(self::lockedProfile($user));
        });

        return [];
    }

    /**
     * Wiersz danych konta zakładany PRZED transakcją zapisu: w jej środku pierwszym zapytaniem ma być blokada wiersza,
     * a nie odczyt, który ustaliłby migawkę sprzed oczekiwania na blokadę.
     */
    private static function ensureProfile(User $user): void
    {
        AnglerProfile::query()->firstOrCreate(['user_id' => $user->getKey()]);
    }

    private static function lockedProfile(User $user): AnglerProfile
    {
        return AnglerProfile::query()->where('user_id', $user->getKey())->lockForUpdate()->firstOrFail();
    }
}
