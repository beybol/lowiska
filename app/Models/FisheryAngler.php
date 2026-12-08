<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Enums\AnglerLinkStatus;
use App\Services\OrganizationAnglers;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Relacja łowisko ↔ wędkarz (ADR-024). Łowisko widzi wędkarza przez swoje rekordy relacji, a wędkarzy innych łowisk
 * swojej organizacji — wyłącznie przez `sharedWith()` i `sharedContact()` (zadanie 063). Relacje tej samej osoby
 * w łowiskach organizacji grupuje `organization_angler_id` (ADR-034 C).
 *
 * ⚠️ Operator nigdy nie zapisuje do `users` — pisze do `given_*` relacji. Powiązanie z kontem
 * (`user_id`, `Linked`) robi wyłącznie sam wędkarz linkiem z maila (zadanie 043).
 *
 * ⚠️ Token powiązania nie jest wypełnialny i nie trafia do dziennika zmian: ustawia go jawnie
 * przepływ z zadania 043 (`forceFill`), w bazie leży tylko hash.
 */
class FisheryAngler extends Model
{
    use HasFactory, LogsActivity;

    public const LOG_NAME = Reservation::LOG_NAME;

    protected $fillable = [
        'fishery_id',
        'user_id',
        'organization_angler_id',
        'status',
        'given_name',
        'given_email',
        'given_phone',
        'phone_override',
        'notes',
    ];

    protected $hidden = [
        'link_token_hash',
        'link_email',
    ];

    protected $attributes = [
        'status' => 'unlinked',
    ];

    protected $casts = [
        'status' => AnglerLinkStatus::class,
        'link_expires_at' => UtcDateTime::class,
        'linked_at' => UtcDateTime::class,
        // Udostępnienie danych dodatkowych łowisku (zadanie 072, R26) — ustawia wyłącznie `AnglerDataSharing`.
        'card_number_shared_at' => UtcDateTime::class,
        'photo_shared_at' => UtcDateTime::class,
        'revoked_at' => UtcDateTime::class,
        'link_rejected_at' => UtcDateTime::class,
    ];

    protected static function booted(): void
    {
        // Każda relacja należy do osoby w organizacji łowiska (zadanie 063, ADR-034 C). Relacja wpisana od zera
        // to nowa osoba; relację osoby z innego łowiska zakłada `OrganizationAnglers::adopt()` z podaną osobą.
        static::creating(function (self $angler): void {
            if (blank($angler->organization_angler_id)) {
                $angler->organization_angler_id = OrganizationAnglers::newPersonFor((int) $angler->fishery_id);
            }
        });

        // Klucz unikalności adresu w łowisku liczy się z każdej ścieżki zapisu, nie z formularza.
        static::saving(function (self $angler): void {
            $angler->given_email_normalized = self::normalizeEmail($angler->given_email);

            // Odrzucenie przez właściciela adresu dotyczy TEGO adresu (zadanie 067, R77) — poprawiony adres to nowa
            // propozycja i zwykła prośba o potwierdzenie.
            if ($angler->exists && $angler->isDirty('given_email_normalized')) {
                $angler->link_rejected_at = null;
            }
        });
    }

    /**
     * Jedyne miejsce normalizacji adresu e-mail relacji (ADR-024 pkt 1).
     */
    public static function normalizeEmail(?string $email): ?string
    {
        $email = $email === null ? '' : mb_strtolower(trim($email));

        return $email === '' ? null : $email;
    }

    /**
     * Same cyfry numeru telefonu — jedyne miejsce tej normalizacji: numery porównuje się po cyfrach, bo ten sam numer
     * bywa zapisany z kierunkowym, spacjami i myślnikami.
     */
    public static function phoneDigits(?string $phone): string
    {
        return (string) preg_replace('/\D+/', '', (string) $phone);
    }

    /** Czy dwa zapisy to ten sam numer — konflikt telefonu przy połączeniu i „numer podany łowisku" w koncie. */
    public static function samePhone(?string $first, ?string $second): bool
    {
        return self::phoneDigits($first) === self::phoneDigits($second);
    }

    public function getActivitylogOptions(): LogOptions
    {
        // Bez pustych wpisów "updated" przy zmianie tokenu (047, H3) — tokeny nie są wypełnialne.
        return LogOptions::defaults()->useLogName(self::LOG_NAME)->logOnly($this->fillable)->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Fishery, $this>
     */
    public function fishery(): BelongsTo
    {
        return $this->belongsTo(Fishery::class);
    }

    /**
     * Osoba wędkarza w organizacji — klucz grupujący relacje tej samej osoby w łowiskach organizacji (zadanie 063).
     *
     * @return BelongsTo<OrganizationAngler, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(OrganizationAngler::class, 'organization_angler_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<Reservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /**
     * Pozwolenia kupione przez wędkarza (także dla dzieci, jako opiekun) — zadanie 062.
     *
     * @return HasMany<PermitPurchase, $this>
     */
    public function permitPurchases(): HasMany
    {
        return $this->hasMany(PermitPurchase::class);
    }

    /**
     * Pozwolenia OSOBY wędkarza (sprzedane w dowolnym łowisku organizacji, także dla dzieci, których jest opiekunem),
     * których ZAMROŻONY zakres obejmuje łowisko tej relacji (zadanie 063, ADR-033/034) — odczyt statusu posiadacza.
     *
     * @return Builder<PermitPurchase>
     */
    public function permitsCoveringFishery(): Builder
    {
        return PermitPurchase::query()->ofPerson($this->organization_angler_id)->coveringFishery((int) $this->fishery_id);
    }

    /**
     * Dane kontaktowe, które łowisko widzi DZIŚ (ADR-024 pkt 2): niepowiązana — dane od operatora;
     * powiązana — dane konta z nadpisaniem telefonu; cofnięta — nic (zostaje snapshot rezerwacji).
     *
     * @return array{name: ?string, email: ?string, phone: ?string}
     */
    public function effectiveContact(): array
    {
        return match ($this->status) {
            AnglerLinkStatus::Linked => [
                'name' => $this->user?->name !== null
                    ? trim($this->user->name.' '.($this->user->surname ?? ''))
                    : $this->given_name,
                'email' => $this->user->email ?? $this->given_email,
                'phone' => $this->phone_override ?? $this->user->phone ?? $this->given_phone,
            ],
            AnglerLinkStatus::Revoked => ['name' => null, 'email' => null, 'phone' => null],
            default => [
                'name' => $this->given_name,
                'email' => $this->given_email,
                'phone' => $this->given_phone,
            ],
        };
    }

    public function effectiveEmail(): ?string
    {
        return $this->effectiveContact()['email'];
    }

    /**
     * Właściciel adresu odrzucił propozycję połączenia („To nie moje", zadanie 067, R77) — relacja niepowiązana
     * z momentem odrzucenia. Dane efektywne bez zmian: to wciąż dane od łowiska.
     */
    public function isLinkRejected(): bool
    {
        return $this->status === AnglerLinkStatus::Unlinked && $this->link_rejected_at !== null;
    }

    /** Stan wędkarza widoczny dla łowiska: trzy stany z `AnglerLinkStatus::accountLabel()` i „odrzucone" (067). */
    public function accountLabel(): string
    {
        return $this->isLinkRejected() ? __('Rejected by the address owner') : $this->status->accountLabel();
    }

    public function accountColor(): string
    {
        return $this->isLinkRejected() ? 'danger' : $this->status->accountColor();
    }

    /**
     * Dane kontaktowe, które widzi operator INNEGO łowiska organizacji (zadanie 063, R1): dane efektywne bez telefonu
     * nadpisanego w łowisku tej relacji — nadpisanie należy do łowiska. Odpowiednik SQL: `effectiveSql($field, false)`.
     *
     * @return array{name: ?string, email: ?string, phone: ?string}
     */
    public function sharedContact(): array
    {
        $contact = $this->effectiveContact();

        if ($this->status === AnglerLinkStatus::Linked) {
            $contact['phone'] = $this->user->phone ?? $this->given_phone;
        }

        return $contact;
    }

    /**
     * Wędkarze INNYCH łowisk organizacji `$fishery`, których to łowisko jeszcze nie zna (zadanie 063): jeden wiersz
     * na osobę — relacja ostatnio aktualizowana (R5); bez cofniętego dostępu, bez łowisk usuniętych, bez osób, które
     * mają już relację z `$fishery` (wtedy obowiązuje własna relacja, R4). Operator widzi z nich wyłącznie
     * `sharedContact()` i nazwę łowiska relacji (R1).
     *
     * @param  Builder<FisheryAngler>  $query
     */
    #[Scope]
    protected function sharedWith(Builder $query, Fishery $fishery): void
    {
        $revoked = AnglerLinkStatus::Revoked->value;
        $others = Fishery::query()
            ->where('organization_id', $fishery->organization_id)
            ->whereKeyNot($fishery->getKey())
            ->select('id');
        $known = self::query()->where('fishery_id', $fishery->getKey())->select('organization_angler_id');

        $query
            ->whereIn('fishery_anglers.fishery_id', $others)
            ->where('fishery_anglers.status', '!=', $revoked)
            ->whereNotIn('fishery_anglers.organization_angler_id', $known)
            // Jedna relacja na osobę: ostatnio aktualizowana spośród widocznych (R5).
            ->whereRaw(
                'fishery_anglers.id = (select latest.id from fishery_anglers as latest'
                .' join fisheries as latest_fishery on latest_fishery.id = latest.fishery_id'
                .' where latest.organization_angler_id = fishery_anglers.organization_angler_id'
                .' and latest.status != ? and latest_fishery.organization_id = ? and latest_fishery.id <> ?'
                .' and latest_fishery.deleted_at is null'
                .' order by latest.updated_at desc, latest.id desc limit 1)',
                [$revoked, $fishery->organization_id, $fishery->getKey()],
            );
    }

    /**
     * Wyrażenie SQL tej samej reguły co `effectiveContact()` — do wyszukiwania i sortowania listy wędkarzy
     * łowiska (zadanie 048). ⚠️ Zmiana reguły w `effectiveContact()` wymaga zmiany tutaj; pilnuje tego
     * `FisheryAnglersPageTest`, który porównuje oba wyniki dla każdego stanu relacji.
     *
     * `$withOverride = false` — wariant `sharedContact()`: telefon bez nadpisania łowiska relacji (zadanie 063, R1).
     *
     * @param  'name'|'email'|'phone'  $field
     */
    public static function effectiveSql(string $field, bool $withOverride = true): string
    {
        $linked = AnglerLinkStatus::Linked->value;
        $revoked = AnglerLinkStatus::Revoked->value;
        $account = fn (string $expression): string => "(select {$expression} from users where users.id = fishery_anglers.user_id)";

        $whenLinked = match ($field) {
            'name' => 'coalesce('.$account("trim(concat(users.name, ' ', coalesce(users.surname, '')))").', fishery_anglers.given_name)',
            'email' => 'coalesce('.$account('users.email').', fishery_anglers.given_email)',
            'phone' => $withOverride
                ? 'coalesce(fishery_anglers.phone_override, '.$account('users.phone').', fishery_anglers.given_phone)'
                : 'coalesce('.$account('users.phone').', fishery_anglers.given_phone)',
        };

        return "case fishery_anglers.status when '{$linked}' then {$whenLinked} when '{$revoked}' then null else fishery_anglers.given_{$field} end";
    }

    /**
     * Wędkarze, których DANE EFEKTYWNE (imię i nazwisko, e-mail albo telefon) zawierają frazę.
     * Cofnięty dostęp nie ma danych, więc nigdy nie pasuje; notatki i dane konta niepowiązanego nie są przeszukiwane.
     *
     * @param  Builder<FisheryAngler>  $query
     */
    #[Scope]
    protected function matchingContact(Builder $query, string $term, bool $withOverride = true): void
    {
        $like = '%'.addcslashes($term, '\\%_').'%';

        $query->where(function (Builder $group) use ($like, $withOverride): void {
            foreach (['name', 'email', 'phone'] as $field) {
                $group->orWhereRaw(self::effectiveSql($field, $withOverride).' like ?', [$like]);
            }
        });
    }

    /** Minimalna długość frazy imienia i nazwiska, od której formularz podpowiada istniejących wędkarzy (052, R1). */
    public const SIMILAR_NAME_MIN_LENGTH = 3;

    /** Liczba końcowych cyfr telefonu porównywanych przy podpowiedzi (052, R2). */
    public const SIMILAR_PHONE_DIGITS = 9;

    /** Najwięcej kandydatów w podpowiedzi formularza rezerwacji (052, R1). */
    public const SIMILAR_LIMIT = 5;

    /**
     * Istniejący wędkarze TEGO łowiska, do których mogą należeć dane wpisywane przy nowej rezerwacji (zadanie 052),
     * a po nich wędkarze innych łowisk organizacji, których łowisko jeszcze nie zna (`sharedWith()`, zadanie 063).
     * Wyłącznie PODPOWIEDŹ dla operatora — nic nie dowiązuje się samo (ADR-024 pkt 4).
     *
     * Reguła: efektywna nazwa zawiera frazę (od `SIMILAR_NAME_MIN_LENGTH` znaków) albo ostatnie `SIMILAR_PHONE_DIGITS`
     * cyfr efektywnego telefonu równa się tylu ostatnim cyfrom wpisanego numeru (krótszy numer nie jest kryterium).
     * Cofnięty dostęp nie ma danych, więc nie pasuje nigdy. Najpierw nazwa równa frazie i trafienia po telefonie.
     *
     * @return Collection<int, self>
     */
    public static function similarTo(Fishery $fishery, ?string $name, ?string $phone): Collection
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', (string) $name));
        $name = mb_strlen($name) >= self::SIMILAR_NAME_MIN_LENGTH ? $name : null;
        $digits = self::phoneDigits($phone);
        $digits = strlen($digits) >= self::SIMILAR_PHONE_DIGITS ? substr($digits, -self::SIMILAR_PHONE_DIGITS) : null;

        if ($name === null && $digits === null) {
            return new Collection;
        }

        $own = self::similarQuery($name, $digits, withOverride: true)
            ->withCount('reservations')
            ->where('fishery_id', $fishery->getKey())
            ->limit(self::SIMILAR_LIMIT)
            ->get();

        if ($own->count() >= self::SIMILAR_LIMIT) {
            return $own;
        }

        // Wędkarze innych łowisk organizacji po własnych (zadanie 063): dopasowanie po danych bez nadpisania telefonu
        // łowiska relacji (R1), bez liczby rezerwacji — historia innego łowiska nie jest widoczna.
        $shared = self::similarQuery($name, $digits, withOverride: false)
            ->with('fishery')
            ->sharedWith($fishery)
            ->limit(self::SIMILAR_LIMIT - $own->count())
            ->get();

        return $own->concat($shared);
    }

    /**
     * Zapytanie podpowiedzi z regułą dopasowania i kolejnością (052) — wspólne dla relacji własnych i organizacji.
     *
     * @return Builder<FisheryAngler>
     */
    private static function similarQuery(?string $name, ?string $digits, bool $withOverride): Builder
    {
        $nameSql = self::effectiveSql('name');
        $phoneSql = 'right(regexp_replace('.self::effectiveSql('phone', $withOverride).", '[^0-9]', ''), ".self::SIMILAR_PHONE_DIGITS.')';
        // Warunki z wiązaniami — ten sam tekst w filtrze i w kolejności.
        $strong = [];
        $strongBindings = [];

        if ($name !== null) {
            $strong[] = "{$nameSql} = ?";
            $strongBindings[] = $name;
        }

        if ($digits !== null) {
            $strong[] = "{$phoneSql} = ?";
            $strongBindings[] = $digits;
        }

        return self::query()
            ->with('user')
            ->where('fishery_anglers.status', '!=', AnglerLinkStatus::Revoked->value)
            ->where(function (Builder $group) use ($name, $digits, $nameSql, $phoneSql): void {
                if ($name !== null) {
                    $group->orWhereRaw("{$nameSql} like ?", ['%'.addcslashes($name, '\\%_').'%']);
                }

                if ($digits !== null) {
                    $group->orWhereRaw("{$phoneSql} = ?", [$digits]);
                }
            })
            ->orderByRaw('case when '.implode(' or ', $strong).' then 0 else 1 end', $strongBindings)
            ->orderByRaw($nameSql);
    }

    /**
     * Rezerwacje wędkarza w tym łowisku, od najnowszej — podgląd wędkarza (zadanie 048).
     *
     * @return HasMany<Reservation, $this>
     */
    public function reservationHistory(): HasMany
    {
        return $this->hasMany(Reservation::class)->with(['position', 'fishery'])->orderByDesc('starts_at')->orderByDesc('id');
    }
}
