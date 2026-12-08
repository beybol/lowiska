<?php

namespace App\Services;

use App\Enums\AnglerLinkStatus;
use App\Enums\BookingProblem;
use App\Enums\CancellationReason;
use App\Enums\ConfirmationSource;
use App\Enums\ConsentContext;
use App\Enums\PermitPurchaseStatus;
use App\Enums\ReservationStatus;
use App\Mail\ReservationRequestMail;
use App\Models\Document;
use App\Models\FisheryAngler;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Booking\BookingOutcome;
use App\Services\Booking\CancellationRequest;
use App\Services\Booking\ReservationBooking;
use App\Services\Permits\PermitSale;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Potwierdzenie rezerwacji linkiem z maila i połączenie wędkarza z kontem (zadania 043 i 049, ADR-024
 * z aktualizacją 2026-10-11, ADR-028).
 *
 * ⚠️ **Potwierdzenie rezerwacji NIE wymaga konta** (`confirmReservations()`): kliknięcie dowodzi dostępu do
 * skrzynki, a tego potrzebuje łowisko. Nie tworzy i nie zmienia żadnego rekordu `users` i nie zużywa tokenu.
 *
 * ⚠️ **Połączenie z kontem wymaga konta o adresie RÓWNYM adresowi z prośby** (`link_email`) — istniejące
 * wyłącznie po zalogowaniu (`link()`), nowe zakłada sam wędkarz hasłem (`registerAndLink()`) albo przez
 * Google. System nie zakłada kont bez udziału wędkarza. Przy połączeniu wędkarz akceptuje wymagane
 * dokumenty łowiska, przy założeniu konta — także Fisherya (rejestr: `ConsentRegistry`). Zapis telefonu
 * w profilu (konflikt telefonu, ADR-024 pkt 5) jest możliwy wyłącznie w kroku połączenia.
 *
 * Operator nigdy nie pisze do `users` i zawsze widzi ten sam komunikat („wysłano prośbę o potwierdzenie"),
 * więc nie da się z panelu sprawdzić, czy adres jest w portalu. Telefon nie łączy kont.
 *
 * Dwa tokeny, w bazie tylko hash (SHA-256), ważność `link_expires_at`:
 * - `fishery_anglers.link_token_hash` — „Potwierdź rezerwację": potwierdza oczekujące rezerwacje wędkarza
 *   w łowisku i pozwala połączyć konto do upływu ważności (R1); zużywa go dopiero połączenie;
 * - `reservations.manage_token_hash` — „Zrezygnuj / to nie ja": rezygnacja z JEDNEJ rezerwacji albo
 *   „to nie ja" (unieważnienie prośby i oznaczenie rezerwacji do weryfikacji przez operatora).
 *
 * Pozwolenia wędkarzy (zadanie 062) dzielą token „Potwierdź" z rezerwacjami — jedno kliknięcie potwierdza
 * oczekujące rezerwacje i pozwolenia wędkarza w łowisku; własny token pozwolenia i jego maile prowadzi
 * `App\Services\Permits\PermitLinking`.
 *
 * Limity wysyłki (ADR-024 pkt 8): oczekujące prośby na jeden adres w całym portalu i wysyłki na łowisko
 * w ciągu doby. Przekroczenie nie blokuje rezerwacji — mail nie wychodzi, rezerwacja trafia do „Do kontaktu".
 */
final class AnglerLinking
{
    /** Ważność linków z maila. */
    public const VALID_DAYS = 14;

    /** Oczekujące prośby o powiązanie na jeden adres, w całym portalu. */
    public const MAX_PENDING_PER_EMAIL = 3;

    /** Wysyłki próśb z jednego łowiska w ciągu doby. */
    public const MAX_SENDS_PER_FISHERY_PER_DAY = 30;

    /**
     * Wysyłki na jeden adres w ciągu doby, w całym portalu — rezerwacje i pozwolenia razem, niezależnie od statusu
     * relacji. Powiadomienie o pozwoleniu nie zakłada prośby o powiązanie, więc limit oczekujących próśb go nie liczy
     * (przegląd bezpieczeństwa 058–064).
     */
    public const MAX_SENDS_PER_EMAIL_PER_DAY = 20;

    public function __construct(
        private readonly ReservationBooking $booking = new ReservationBooking,
        private readonly ReservationMailer $mailer = new ReservationMailer,
        private readonly ConsentRegistry $consents = new ConsentRegistry,
        private readonly PermitSale $permits = new PermitSale,
    ) {}

    /**
     * Prośba o potwierdzenie po zapisie rezerwacji. Bez adresu e-mail — nic (relacja zostaje niepowiązana).
     *
     * @return bool czy wiadomość wyszła
     */
    public function requestConfirmation(Reservation $reservation): bool
    {
        $reservation->loadMissing(['angler.user', 'fishery', 'terms', 'position']);
        $angler = $reservation->angler;
        $email = FisheryAngler::normalizeEmail($angler?->effectiveEmail());

        if ($angler === null || $email === null || $angler->status === AnglerLinkStatus::Revoked) {
            return false;
        }

        if ($this->sendLimited($angler, $email, (int) $reservation->fishery_id)) {
            $this->booking->markNeedsContact($reservation);

            return false;
        }

        $linkToken = $this->issueLinkToken($angler, $email);
        $manageToken = Str::random(48);

        $reservation->forceFill(['manage_token_hash' => self::hash($manageToken)])->save();
        $this->recordSend((int) $reservation->fishery_id, $email);
        $locale = MailLocale::forAngler($angler);

        return $this->mailer->deliver($reservation, new ReservationRequestMail(
            $reservation,
            PortalRoutes::reservationUrl('confirm', $linkToken, $locale),
            PortalRoutes::reservationUrl('manage', $manageToken, $locale),
            $locale,
        ));
    }

    /**
     * Limit wysyłki (ADR-024 pkt 8) — wspólny dla maili o rezerwacjach i pozwoleniach (062). Przekroczenie
     * zostawia ślad w dzienniku relacji; wołający oznacza rekord „do kontaktu".
     */
    public function sendLimited(FisheryAngler $angler, string $email, int $fisheryId): bool
    {
        if (! $this->limited($angler, $email, $fisheryId)) {
            return false;
        }

        $this->log($angler, 'link_request_limited');

        return true;
    }

    /** Wysyłka wliczona do dobowych limitów łowiska i adresu (`MAX_SENDS_PER_FISHERY_PER_DAY`, `MAX_SENDS_PER_EMAIL_PER_DAY`). */
    public function recordSend(int $fisheryId, string $email): void
    {
        RateLimiter::hit(self::fisheryKey($fisheryId), 86400);
        RateLimiter::hit(self::emailKey($email), 86400);
    }

    /**
     * Nowy token „Potwierdź" na relacji wędkarza — wspólny dla rezerwacji i pozwoleń (062, R2). Ważny
     * `VALID_DAYS` dni i wyłącznie dla adresu z chwili wysyłki (047, D2). W bazie tylko hash.
     *
     * @return string token jawny — do adresu w mailu, nigdzie indziej
     */
    public function issueLinkToken(FisheryAngler $angler, string $email): string
    {
        $linkToken = Str::random(48);

        $angler->forceFill([
            'link_token_hash' => self::hash($linkToken),
            'link_expires_at' => CarbonImmutable::now()->addDays(self::VALID_DAYS),
            'link_email' => $email,
            'status' => $angler->status === AnglerLinkStatus::Linked ? AnglerLinkStatus::Linked : AnglerLinkStatus::Pending,
            // Nowa prośba łowiska zeruje „To nie moje" (067, R76/R77) — propozycja wraca też do konta.
            'link_rejected_at' => null,
        ])->save();

        $this->log($angler, 'link_requested');

        return $linkToken;
    }

    /**
     * Relacja po tokenie powiązania. `expired` = token istnieje, ale minął termin; `null` = brak
     * (nieznany albo już użyty).
     *
     * @return array{angler: FisheryAngler|null, expired: bool}
     */
    public function findByLinkToken(string $token): array
    {
        return $this->findByLinkHash(self::hash($token));
    }

    /**
     * Relacja po HASHU tokenu powiązania — strona łączenia konta zna tylko hash ze znacznika w sesji
     * (`AnglerLinkSession`). Te same warunki co `findByLinkToken()`.
     *
     * @return array{angler: FisheryAngler|null, expired: bool}
     */
    public function findByLinkHash(?string $hash): array
    {
        $angler = $hash === null ? null : FisheryAngler::query()->with(['fishery', 'user'])->where('link_token_hash', $hash)->first();

        // Adres zmieniony po wysyłce — link z maila na stary adres jest nieważny (047, D2).
        if ($angler === null || ! self::sentToCurrentEmail($angler)) {
            return ['angler' => null, 'expired' => false];
        }

        $expired = $angler->link_expires_at === null || $angler->link_expires_at < CarbonImmutable::now();

        return ['angler' => $expired ? null : $angler, 'expired' => $expired];
    }

    /**
     * Rezerwacja po tokenie zarządzania — ważna, dopóki rezerwacja jest aktywna, a link nie wygasł.
     *
     * @return array{reservation: Reservation|null, expired: bool}
     */
    public function findByManageToken(string $token): array
    {
        $reservation = Reservation::query()->with(['fishery', 'angler', 'terms', 'position'])
            ->where('manage_token_hash', self::hash($token))
            ->first();

        if ($reservation === null) {
            return ['reservation' => null, 'expired' => false];
        }

        // Rezygnacja ma sens, dopóki rezerwacja jest aktywna — także po potwierdzeniu powiązania.
        $expired = ! $reservation->isActive();

        return ['reservation' => $expired ? null : $reservation, 'expired' => $expired];
    }

    /**
     * Adres, na który poszła prośba — tylko z kontem o TYM adresie wolno połączyć relację (049).
     * Prośby sprzed zadania 047 nie mają `link_email`; wtedy obowiązuje adres podany łowisku.
     */
    public static function linkEmail(FisheryAngler $angler): ?string
    {
        return $angler->link_email ?? FisheryAngler::normalizeEmail($angler->given_email);
    }

    /**
     * Istniejące konto o adresie z prośby albo `null`. Wołane WYŁĄCZNIE na stronach pod tokenem i na stronie
     * łączenia (posiadacz linku), nigdy w panelu — brak enumeracji kont.
     */
    public function accountFor(FisheryAngler $angler): ?User
    {
        if ($angler->user !== null) {
            return $angler->user;
        }

        $email = self::linkEmail($angler);
        $user = $email === null ? null : User::query()->where('email', $email)->first();

        return $user !== null && self::sameAddress($user, $email) ? $user : null;
    }

    /** Czy konto ma DOKŁADNIE adres z prośby — warunek połączenia relacji z kontem (049). */
    public static function matchesAccount(FisheryAngler $angler, User $user): bool
    {
        $email = self::linkEmail($angler);

        return $email !== null && self::sameAddress($user, $email);
    }

    /** Numer z konta różni się od numeru podanego łowisku — wędkarz wybiera (ADR-024 pkt 5). */
    public function hasPhoneConflict(FisheryAngler $angler, ?User $account = null): bool
    {
        $account ??= $this->accountFor($angler);

        return $account !== null
            && filled($account->phone)
            && filled($angler->given_phone)
            && ! FisheryAngler::samePhone($account->phone, $angler->given_phone);
    }

    /**
     * „Potwierdź rezerwację" — BEZ konta (049): oczekujące rezerwacje wędkarza w łowisku przechodzą
     * w potwierdzone (`ConfirmationSource::Link`). Nie tworzy ani nie zmienia rekordu `users` i nie zużywa
     * tokenu — link dalej pozwala połączyć konto do `link_expires_at` (R1).
     *
     * @return int|null liczba potwierdzonych rezerwacji albo `null`, gdy token przestał być ważny
     */
    public function confirmReservations(FisheryAngler $angler, string $token): ?int
    {
        // Ważność tokenu sprawdzana PONOWNIE pod blokadą (047, D3): "To nie ja" wysłane równolegle
        // zeruje token, a adres mógł się zmienić od otwarcia strony. Potwierdzenie biegnie POD TĄ SAMĄ blokadą —
        // inaczej "To nie ja" albo poprawka adresu między sprawdzeniem a potwierdzeniem przegrałyby z nim
        // (przegląd bezpieczeństwa 058–064). `WriteTransaction` — zapisy rezerwacji i pozwoleń w środku zagnieżdżają się.
        return WriteTransaction::run(function () use ($angler, $token): ?int {
            $locked = FisheryAngler::query()->whereKey($angler->getKey())->lockForUpdate()->firstOrFail();

            return self::tokenStillValid($locked, self::hash($token)) ? $this->confirmPending($locked) : null;
        });
    }

    /**
     * „Potwierdź" w „Moich rezerwacjach" (zadanie 066, M2): oczekująca rezerwacja przechodzi w potwierdzoną bez linku —
     * kliknięcie zalogowanego właściciela konta połączonego z łowiskiem dowodzi tego samego co kliknięcie w link.
     * Warunki sprawdzane POD blokadą relacji: relacja wciąż `linked` z TYM kontem (odłączenie albo cofnięcie dostępu
     * równoległe z kliknięciem wygrywa).
     *
     * @return bool czy rezerwacja jest potwierdzona
     */
    public function confirmFromAccount(Reservation $reservation, User $user): bool
    {
        return WriteTransaction::run(function () use ($reservation, $user): bool {
            $locked = FisheryAngler::query()->whereKey($reservation->fishery_angler_id)->lockForUpdate()->first();

            if ($locked === null || $locked->status !== AnglerLinkStatus::Linked || (int) $locked->user_id !== (int) $user->getKey()) {
                return false;
            }

            $outcome = $this->booking->confirm($reservation, ConfirmationSource::Account);

            if (! $outcome->succeeded) {
                return false;
            }

            $this->log($locked, 'reservations_confirmed');

            return true;
        });
    }

    /**
     * Oczekujące rezerwacje i pozwolenia wędkarza w łowisku → potwierdzone linkiem (062: jedno kliknięcie
     * obejmuje oba typy).
     *
     * @return int liczba potwierdzonych rekordów
     */
    private function confirmPending(FisheryAngler $angler, ConfirmationSource $source = ConfirmationSource::Link): int
    {
        $reservations = 0;

        foreach ($angler->reservations()->where('status', ReservationStatus::Pending->value)->get() as $reservation) {
            $this->booking->confirm($reservation, $source);
            $reservations++;
        }

        $permits = 0;

        foreach ($angler->permitPurchases()->where('status', PermitPurchaseStatus::Pending->value)->get() as $purchase) {
            $this->permits->confirm($purchase, $source);
            $permits++;
        }

        if ($reservations > 0) {
            $this->log($angler, 'reservations_confirmed');
        }

        if ($permits > 0) {
            $this->log($angler, 'permits_confirmed');
        }

        return $reservations + $permits;
    }

    /**
     * Połączenie relacji z kontem ZALOGOWANEGO wędkarza (049). Warunki sprawdzane pod blokadą wiersza
     * relacji: token wciąż ważny, prośba poszła na adres, który relacja ma dziś (047, D2/D3), konto ma adres
     * równy adresowi z prośby. Zapisuje akceptację wymaganych dokumentów łowiska, rozstrzyga konflikt
     * telefonu, zużywa token i potwierdza oczekujące rezerwacje (kliknięcie dowiodło skrzynki).
     *
     * @param  list<Document>  $fisheryDocuments  wymagane dokumenty łowiska zaakceptowane w formularzu
     * @param  string  $phoneChoice  przy konflikcie telefonu: `profile` · `save` · `fishery`
     */
    public function link(
        FisheryAngler $angler,
        User $user,
        string $tokenHash,
        array $fisheryDocuments,
        string $phoneChoice = 'profile',
        ?string $ipAddress = null,
    ): ?FisheryAngler {
        return $this->attach(
            $angler,
            new AnglerLinkAttempt($user, $fisheryDocuments, $phoneChoice, $ipAddress, 'linked', ConfirmationSource::Link),
            fn (FisheryAngler $locked): bool => self::tokenStillValid($locked, $tokenHash) && self::matchesAccount($locked, $user),
        );
    }

    /**
     * „Przekaż dane do łowiska" z konta wędkarza (zadanie 067, R78) — połączenie BEZ tokenu: wejście inne niż link
     * z maila, reszta wspólna z `link()` (zgody łowiska, konflikt telefonu, osoba w organizacji, potwierdzenie
     * oczekujących rekordów). Pod blokadą wiersza relacji ponownie: relacja jest wciąż propozycją dla tego konta
     * (`AnglerLinkProposals::stillProposed()` — bez konta, adres równy dokładnie, adres konta zweryfikowany, bez
     * odrzucenia). Oczekujące rekordy potwierdzają się ze źródłem `account`.
     *
     * @param  list<Document>  $fisheryDocuments  wymagane dokumenty łowiska zaakceptowane w formularzu
     * @param  string  $phoneChoice  przy konflikcie telefonu: `profile` · `save` · `fishery`
     */
    public function linkFromAccount(
        FisheryAngler $angler,
        User $user,
        array $fisheryDocuments,
        string $phoneChoice = 'profile',
        ?string $ipAddress = null,
    ): ?FisheryAngler {
        return $this->attach(
            $angler,
            new AnglerLinkAttempt($user, $fisheryDocuments, $phoneChoice, $ipAddress, 'linked_from_account', ConfirmationSource::Account, adoptsFisheryPhone: false),
            fn (FisheryAngler $locked): bool => AnglerLinkProposals::stillProposed($locked, $user),
        );
    }

    /**
     * Połączenie relacji z kontem przy REALIZACJI opłaconego zakupu online (zadanie 077, R137, R138) — woła wyłącznie
     * `Orders\Fulfilment\PurchaseRelation`, wewnątrz transakcji realizacji. Ten sam rdzeń co `link()`: `linked`, osoba
     * w organizacji (`joinAccount()`), dane dodatkowe wymagane przez łowisko (072, R97), dziennik.
     *
     * Różnice wobec połączenia z maila i z konta: obowiązuje telefon z profilu (bez nadpisania dla łowiska), dokumenty
     * łowiska wędkarz zaakceptował już na podsumowaniu zakupu (`ConsentContext::Purchase`), a oczekujące rezerwacje
     * i pozwolenia wpisane przez łowisko NIE potwierdzają się same — wędkarz widzi je w koncie i potwierdza przyciskiem.
     * Relację wskazuje realizacja (nie klient): własna relacja konta w tym łowisku albo relacja bez konta — pod blokadą
     * wiersza sprawdza się tylko, czy w międzyczasie nie połączyło jej inne konto.
     */
    public function linkFromPurchase(FisheryAngler $angler, User $user): ?FisheryAngler
    {
        return $this->attach(
            $angler,
            // Numer podany łowisku nie staje się numerem konta — zakup go wędkarzowi nie pokazuje (R267, jak R167/R249).
            new AnglerLinkAttempt($user, [], 'profile', null, 'linked_from_purchase', null, adoptsFisheryPhone: false),
            fn (FisheryAngler $locked): bool => $locked->user_id === null || (int) $locked->user_id === (int) $user->getKey(),
        );
    }

    /**
     * Wspólny rdzeń połączenia relacji z kontem — pod blokadą wiersza relacji `$allowed` sprawdza wejście (token albo
     * propozycja z konta), potem zapis: telefon, `linked`, osoba w organizacji, zgody łowiska, dziennik, a po
     * transakcji potwierdzenie oczekujących rezerwacji i pozwoleń.
     *
     * @param  Closure(FisheryAngler): bool  $allowed
     */
    private function attach(FisheryAngler $angler, AnglerLinkAttempt $attempt, Closure $allowed): ?FisheryAngler
    {
        $user = $attempt->user;

        // `WriteTransaction`, nie `DB::transaction()` (dostepnosc.md §6): połączenie blokuje wiersz relacji i w tej samej
        // transakcji czyta to, co zapisały inne (osoba w organizacji, dane udostępniane łowisku). Wołane z realizacji
        // zakupu (`linkFromPurchase()`) zagnieżdża się w jej transakcji i dziedziczy jej poziom izolacji.
        $linked = WriteTransaction::run(function () use ($angler, $attempt, $allowed, $user): ?FisheryAngler {
            /** @var FisheryAngler $locked */
            $locked = FisheryAngler::query()->whereKey($angler->getKey())->lockForUpdate()->firstOrFail();

            if (! $allowed($locked)) {
                return null;
            }

            $locked->forceFill([
                'user_id' => $user->getKey(),
                'status' => AnglerLinkStatus::Linked,
                'linked_at' => CarbonImmutable::now(),
                'phone_override' => $this->settlePhone($locked, $attempt),
                'link_token_hash' => null,
                'link_expires_at' => null,
                'link_email' => null,
                'link_rejected_at' => null,
            ])->save();

            // Konto jest już osobą w organizacji (relacja w innym łowisku) → jedna osoba (zadanie 063, ADR-034).
            OrganizationAnglers::joinAccount($locked);
            // Dane dodatkowe wymagane dziś przez łowisko i uzupełnione w koncie (zadanie 072, R25/R97) — połączenie jest
            // zgodą; każde wejście połączenia (link 049 z `registerAndLink()`, konto 067, zakup w etapie 7) przechodzi tędy.
            AnglerDataSharing::shareRequired($locked, $user);

            $this->consents->recordDocuments($user, $attempt->fisheryDocuments, ConsentContext::AnglerLink, $locked, $attempt->ipAddress);
            $this->log($locked, $attempt->event);

            return $locked;
        });

        if ($linked === null) {
            return null;
        }

        if ($attempt->confirmationSource !== null) {
            $this->confirmPending($linked, $attempt->confirmationSource);
        }

        return $linked;
    }

    /**
     * Rozstrzygnięcie telefonu przy połączeniu (ADR-024 pkt 5) — zwraca numer nadpisany dla TEGO łowiska albo `null`.
     *
     * - konflikt (konto i relacja mają różne numery): `save` zapisuje numer relacji w profilu, `fishery` zostawia go
     *   wyłącznie temu łowisku (`phone_override`), `profile` — obowiązuje numer z profilu;
     * - konto bez numeru, relacja z numerem: numer trafia do profilu TYLKO tam, gdzie wędkarz go widział i mógł
     *   odrzucić (`AnglerLinkAttempt::$adoptsFisheryPhone` — link z maila). ⚠️ Wejście z konta (067) numeru podanego
     *   łowisku nie pokazuje, więc go nie przejmuje: numer wpisany przez operatora nie staje się po cichu numerem konta.
     */
    private function settlePhone(FisheryAngler $locked, AnglerLinkAttempt $attempt): ?string
    {
        $user = $attempt->user;

        if (! $this->hasPhoneConflict($locked, $user)) {
            if ($attempt->adoptsFisheryPhone && blank($user->phone) && filled($locked->given_phone)) {
                $user->forceFill(['phone' => $locked->given_phone])->save();
            }

            return null;
        }

        if ($attempt->phoneChoice === 'save' && $attempt->adoptsFisheryPhone) {
            $user->forceFill(['phone' => $locked->given_phone])->save();
        }

        return $attempt->phoneChoice === 'fishery' ? $locked->given_phone : null;
    }

    /**
     * Założenie konta hasłem ze strony łączenia i od razu połączenie (049). Adres konta to adres z prośby —
     * NIGDY wartość z żądania; kliknięcie w link go zweryfikowało, więc konto ma `email_verified_at` bez
     * osobnego maila. Konto wędkarza nie dostaje roli. Akceptacje Fisherya zapisują się z kontekstem
     * rejestracji, łowiska — z kontekstem połączenia.
     *
     * @param  array{name: string, surname: string, password: string, locale?: string|null}  $data
     * @param  list<Document>  $platformDocuments
     * @param  list<Document>  $fisheryDocuments
     */
    public function registerAndLink(
        FisheryAngler $angler,
        string $tokenHash,
        array $data,
        array $platformDocuments,
        array $fisheryDocuments,
        ?string $ipAddress = null,
    ): ?User {
        return WriteTransaction::run(function () use ($angler, $tokenHash, $data, $platformDocuments, $fisheryDocuments, $ipAddress): ?User {
            $locked = FisheryAngler::query()->whereKey($angler->getKey())->lockForUpdate()->firstOrFail();
            $email = self::linkEmail($locked);

            if ($email === null || ! self::tokenStillValid($locked, $tokenHash) || User::query()->where('email', $email)->exists()) {
                return null;
            }

            $user = new User([
                'name' => $data['name'],
                'surname' => $data['surname'],
                'email' => $email,
                'password' => $data['password'],
                'locale' => $data['locale'] ?? null,
            ]);
            // Adres zweryfikowany kliknięciem w link; hasło ustawił człowiek (`has_password` domyślnie `true`).
            $user->forceFill(['email_verified_at' => CarbonImmutable::now()])->save();

            $this->consents->recordDocuments($user, $platformDocuments, ConsentContext::Registration, null, $ipAddress);

            return $this->link($locked, $user, $tokenHash, $fisheryDocuments, 'profile', $ipAddress) === null ? null : $user;
        });
    }

    /**
     * „Zrezygnuj": anulacja tej rezerwacji przez wędkarza, zwrot z warunków umowy.
     *
     * ⚠️ Rezerwacji opłaconej online wędkarz w wersji demonstracyjnej nie anuluje (076 R142) — odmowa zapada TUTAJ,
     * dla każdej drogi (konto, link z maila); brak przycisku w koncie jest tylko podpowiedzią.
     */
    public function resign(Reservation $reservation, ?string $reason = null): BookingOutcome
    {
        if ($reservation->isOnlinePurchase()) {
            return BookingOutcome::problem(BookingProblem::OnlineResignation);
        }

        $outcome = $this->booking->cancel($reservation, new CancellationRequest(
            reason: CancellationReason::Angler,
            message: filled($reason) ? $reason : null,
        ));

        $reservation->forceFill(['manage_token_hash' => null])->save();

        return $outcome;
    }

    /**
     * „Zrezygnuj" w „Moich rezerwacjach" (zadanie 066) — reguła i zapis jak z linku (`resign()`), ale relacja
     * sprawdzona POD blokadą wiersza: wciąż `linked` z TYM kontem. Odłączenie albo cofnięcie dostępu równoległe
     * z kliknięciem wygrywa — zakres odczytu konta (`AnglerAccount::find()`) sprawdził relację przed blokadą.
     * Kolejność blokad jak w `confirmFromAccount()`: relacja → rezerwacja. Wzór: `PermitLinking::resignFromAccount()`.
     */
    public function resignFromAccount(Reservation $reservation, User $user, ?string $reason = null): BookingOutcome
    {
        return WriteTransaction::run(function () use ($reservation, $user, $reason): BookingOutcome {
            $locked = FisheryAngler::query()->whereKey($reservation->fishery_angler_id)->lockForUpdate()->first();

            if ($locked === null || $locked->status !== AnglerLinkStatus::Linked || (int) $locked->user_id !== (int) $user->getKey()) {
                return BookingOutcome::problem(BookingProblem::NotActive);
            }

            return $this->resign($reservation, $reason);
        });
    }

    /**
     * „To nie ja": prośba o powiązanie przestaje działać, rezerwacja trafia do weryfikacji przez
     * operatora („Do kontaktu") — bez anulacji (makieta H).
     */
    public function notMe(Reservation $reservation): void
    {
        $this->withdrawRequest($reservation->angler);

        $reservation->forceFill(['manage_token_hash' => null])->save();
        $this->booking->markNeedsContact($reservation);
    }

    /**
     * „To nie ja" po stronie relacji — wspólne dla rezerwacji i pozwoleń (062): token „Potwierdź" przestaje
     * działać, prośba o powiązanie wraca do stanu niepowiązanego.
     */
    public function withdrawRequest(?FisheryAngler $angler): void
    {
        if ($angler === null) {
            return;
        }

        $angler->forceFill([
            'link_token_hash' => null,
            'link_expires_at' => null,
            'link_email' => null,
            'status' => $angler->status === AnglerLinkStatus::Pending ? AnglerLinkStatus::Unlinked : $angler->status,
        ])->save();
        $this->log($angler, 'not_me');
    }

    /** Prośba poszła na adres, który relacja ma dziś (047, D2). */
    private static function sentToCurrentEmail(FisheryAngler $angler): bool
    {
        return $angler->link_email === null || $angler->link_email === FisheryAngler::normalizeEmail($angler->effectiveEmail());
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Token w bazie wciąż ten sam, nie wygasł, a prośba poszła na adres, który relacja ma dziś. */
    private static function tokenStillValid(FisheryAngler $angler, string $tokenHash): bool
    {
        return $angler->link_token_hash !== null
            && hash_equals($angler->link_token_hash, $tokenHash)
            && $angler->link_expires_at !== null
            && $angler->link_expires_at >= CarbonImmutable::now()
            && self::sentToCurrentEmail($angler);
    }

    /**
     * ⚠️ Kolacja `utf8mb4_unicode_ci` ignoruje akcenty (`josé@` = `jose@`) — zapytanie po adresie to tylko
     * pierwsze sito, adres musi się zgadzać dokładnie (`autoryzacja.md` §6).
     */
    private static function sameAddress(User $user, string $normalizedEmail): bool
    {
        return mb_strtolower((string) $user->email) === $normalizedEmail;
    }

    private function limited(FisheryAngler $angler, string $email, int $fisheryId): bool
    {
        $pending = FisheryAngler::query()
            ->where('given_email_normalized', $email)
            ->where('status', AnglerLinkStatus::Pending->value)
            ->where('link_expires_at', '>', CarbonImmutable::now('UTC')->format('Y-m-d H:i:s'))
            ->whereKeyNot($angler->getKey())
            ->count();

        return $pending >= self::MAX_PENDING_PER_EMAIL
            || RateLimiter::tooManyAttempts(self::fisheryKey($fisheryId), self::MAX_SENDS_PER_FISHERY_PER_DAY)
            || RateLimiter::tooManyAttempts(self::emailKey($email), self::MAX_SENDS_PER_EMAIL_PER_DAY);
    }

    private static function fisheryKey(int $fisheryId): string
    {
        return "angler-link-requests:fishery:{$fisheryId}";
    }

    /** Klucz po skrócie adresu — adres wędkarza nie trafia do pamięci podręcznej jawnie. */
    public static function emailKey(string $email): string
    {
        return 'angler-link-requests:email:'.hash('sha256', $email);
    }

    private function log(FisheryAngler $angler, string $event): void
    {
        activity(FisheryAngler::LOG_NAME)
            ->performedOn($angler)
            ->event($event)
            ->log($event);
    }
}
