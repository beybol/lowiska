<?php

namespace App\Services;

use App\Enums\DocumentType;
use App\Enums\PlatformAudience;
use App\Enums\ReservationKind;
use App\Models\Document;
use App\Models\Fishery;
use App\Services\Orders\DayPurchaseState;
use App\Services\Orders\StayPurchaseState;
use Illuminate\Routing\Route;

/**
 * Adresy portalu wędkarza — JEDYNE miejsce ze slugami stron (zadanie 031, ADR-021).
 *
 * ⚠️ **Strony informacyjne mają inny adres w każdym języku** (treści pisze się osobno, nie tłumaczy),
 * więc trasa strony istnieje raz na język: `portal.page.{strona}.{język}`. Przełącznik języka szuka
 * odpowiednika po nazwie strony, nie po adresie.
 *
 * ⚠️ Każda strona z treścią ma prefiks języka. Poza nim żyją wyłącznie wejścia przekierowujące
 * (`/`, krótki adres łowiska) i trasy techniczne — patrz `PortalSlugs::RESERVED`.
 */
final class PortalRoutes
{
    public const LOCALES = ['pl', 'en'];

    /**
     * Nazwy języków do wyboru w formularzach (język konta, język dokumentu) — każda we własnym języku, więc lista
     * nie zależy od języka interfejsu. Jedyny dom tych nazw; klucze muszą odpowiadać `LOCALES`.
     *
     * @var array<string, string>
     */
    public const LOCALE_NAMES = ['pl' => 'Polski', 'en' => 'English'];

    public const DEFAULT_LOCALE = 'pl';

    /** Middleware stron pod tokenem z maila i strony łączenia konta — odpowiedzi z danymi wędkarza bez cache. */
    public const NO_STORE = 'cache.headers:no_store;private';

    /**
     * Strona → slug w każdym języku. Kolejność = kolejność w mapie strony.
     *
     * @var array<string, array{pl: string, en: string}>
     */
    public const PAGES = [
        'for-fisheries' => ['pl' => 'dla-lowisk', 'en' => 'for-fisheries'],
        'how-it-works' => ['pl' => 'jak-to-dziala', 'en' => 'how-it-works'],
        'listing-rules' => ['pl' => 'jak-ukladamy-liste', 'en' => 'listing-rules'],
        'contact' => ['pl' => 'kontakt', 'en' => 'contact'],
        'terms' => ['pl' => 'dokumenty-prawne/regulamin', 'en' => 'legal/terms'],
        'privacy' => ['pl' => 'dokumenty-prawne/polityka-prywatnosci', 'en' => 'legal/privacy'],
        // Dokumenty Fisherya dla łowisk (zadanie 065, ADR-035) — pola zgód rejestracji łowiska linkują tutaj.
        'fishery-terms' => ['pl' => 'dokumenty-prawne/regulamin-dla-lowisk', 'en' => 'legal/fishery-terms'],
        'fishery-privacy' => ['pl' => 'dokumenty-prawne/polityka-prywatnosci-dla-lowisk', 'en' => 'legal/fishery-privacy'],
        'cookies' => ['pl' => 'dokumenty-prawne/pliki-cookie', 'en' => 'legal/cookies'],
        'report-content' => ['pl' => 'dokumenty-prawne/zglos-nielegalna-tresc', 'en' => 'legal/report-content'],
    ];

    /**
     * Zakładki strony łowiska → kotwica w każdym języku (zadania 032 i 034). Wszystkie zakładki są
     * w jednym dokumencie; kotwica pierwszej nie trafia do adresu (adres łowiska zostaje kanoniczny).
     *
     * @var array<string, array{pl: string, en: string}>
     */
    public const FISHERY_TABS = [
        'map' => ['pl' => 'mapa-i-terminy', 'en' => 'map-and-dates'],
        'details' => ['pl' => 'szczegoly', 'en' => 'details'],
        'pricing' => ['pl' => 'cennik', 'en' => 'pricing'],
        // Oferta pozwoleń do kupienia online (zadanie 077, 073 R35) — zakładka istnieje tylko przy niepustej ofercie.
        'permits' => ['pl' => 'pozwolenia', 'en' => 'permits'],
        'documents' => ['pl' => 'dokumenty', 'en' => 'documents'],
    ];

    /**
     * Parametry adresu kalendarza strony łowiska → nazwa w każdym języku (zadanie 033, Rozstrzygnięcie 1).
     * Canonical ich nie zawiera; przełącznik języka przenosi stan pod nazwami drugiego języka.
     *
     * Zaznaczony pobyt (zadanie 080, R279) mówi tym samym słownikiem co konfigurator (`STAY_PURCHASE_PARAMS`):
     * `position` — ID stanowiska, `from` — pierwsza doba, `nights` — liczba dób. `position` + `from` bez `nights`
     * to pierwszy klik (długość dobiera warstwa oferty). `day` zostaje dobą oglądaną na telefonie.
     * `ticket=1` obok `position` i `from` — zaznaczony cały DZIEŃ w łowisku z dniówkami (zadanie 086, 086-R8).
     *
     * @var array<string, array{pl: string, en: string}>
     */
    public const CALENDAR_PARAMS = [
        'week' => ['pl' => 'tydzien', 'en' => 'week'],
        'anglers' => ['pl' => 'lowiacych', 'en' => 'anglers'],
        'group' => ['pl' => 'grupa', 'en' => 'group'],
        'features' => ['pl' => 'cecha', 'en' => 'feature'],
        'day' => ['pl' => 'doba', 'en' => 'night'],
        'position' => ['pl' => 'st', 'en' => 'pos'],
        'from' => ['pl' => 'od', 'en' => 'from'],
        'nights' => ['pl' => 'doby', 'en' => 'nights'],
        'ticket' => ['pl' => 'dniowka', 'en' => 'day-ticket'],
    ];

    /** Kotwica sekcji kalendarza — powrót na kalendarz po przeładowaniu bez skryptu. */
    public const CALENDAR_ANCHOR = ['pl' => 'kalendarz', 'en' => 'calendar'];

    public static function calendarParam(string $key, ?string $locale = null): string
    {
        return self::CALENDAR_PARAMS[$key][$locale ?? app()->getLocale()];
    }

    /**
     * Stan kalendarza z zapytania w danym języku → klucze techniczne (`week`, `anglers`, …).
     *
     * @param  array<string, mixed>  $query
     * @return array<string, string>
     */
    public static function calendarStateFrom(array $query, string $locale): array
    {
        $state = [];

        foreach (self::CALENDAR_PARAMS as $key => $names) {
            $value = $query[$names[$locale]] ?? null;

            if (is_string($value) && $value !== '') {
                $state[$key] = $value;
            }
        }

        return $state;
    }

    /**
     * Stan kalendarza → zapytanie w danym języku.
     *
     * @param  array<string, string>  $state
     * @return array<string, string>
     */
    public static function calendarQueryFor(array $state, string $locale): array
    {
        $query = [];

        foreach (self::CALENDAR_PARAMS as $key => $names) {
            if (isset($state[$key]) && $state[$key] !== '') {
                $query[$names[$locale]] = $state[$key];
            }
        }

        return $query;
    }

    /**
     * Adresy przełącznika języka — odpowiednik strony RAZEM z jej stanem kalendarza pod nazwami
     * parametrów drugiego języka. ⚠️ Canonical i `hreflang` biorą `alternates()` — bez parametrów.
     *
     * @return array<string, string>
     */
    public static function switchUrls(?Route $route, array $query): array
    {
        $purchase = $route === null ? null : self::purchaseSwitchUrls($route, $query);

        if ($purchase !== null) {
            return $purchase;
        }

        $alternates = self::alternates($route);

        if ($route?->getName() !== 'portal.fishery') {
            return $alternates;
        }

        $state = self::calendarStateFrom($query, (string) $route->parameter('locale'));

        foreach ($alternates as $locale => $url) {
            $translated = self::calendarQueryFor($state, $locale);

            if ($translated !== []) {
                $alternates[$locale] = $url.'?'.http_build_query($translated);
            }
        }

        return $alternates;
    }

    public static function fisheryTabAnchor(string $tab, ?string $locale = null): string
    {
        return self::FISHERY_TABS[$tab][$locale ?? app()->getLocale()];
    }

    public static function pageRouteName(string $page, string $locale): string
    {
        return "portal.page.{$page}.{$locale}";
    }

    public static function pageUrl(string $page, ?string $locale = null): string
    {
        return route(self::pageRouteName($page, $locale ?? app()->getLocale()));
    }

    /**
     * Strony pod tokenem z maila o rezerwacji (zadanie 043) — slug na język, token jako ostatni
     * segment. Cztery segmenty, więc nie kolidują ze stroną łowiska (trzy) ani regionem (dwa).
     *
     * @var array<string, array<string, string>>
     */
    public const RESERVATION_PAGES = [
        'confirm' => ['pl' => 'rezerwacja/potwierdzenie', 'en' => 'reservation/confirm'],
        'manage' => ['pl' => 'rezerwacja/rezygnacja', 'en' => 'reservation/manage'],
    ];

    public static function reservationRouteName(string $page, string $locale): string
    {
        return "portal.reservation.{$page}.{$locale}";
    }

    /** Adres strony pod tokenem — z jednego adresu bazowego aplikacji (Cloud Run, zadanie 002). */
    public static function reservationUrl(string $page, string $token, ?string $locale = null): string
    {
        return route(self::reservationRouteName($page, $locale ?? app()->getLocale()), ['token' => $token]);
    }

    /**
     * Strony pod tokenem z maila o pozwoleniu wędkarza (zadanie 062, R2) — „Zrezygnuj / to nie ja" dla JEDNEGO
     * pozwolenia, z własnym tokenem zakupu. Potwierdzenie idzie stroną rezerwacji (`confirm`, token relacji).
     *
     * @var array<string, array<string, string>>
     */
    public const PERMIT_PAGES = [
        'manage' => ['pl' => 'pozwolenie/rezygnacja', 'en' => 'permit/manage'],
    ];

    public static function permitRouteName(string $page, string $locale): string
    {
        return "portal.permit.{$page}.{$locale}";
    }

    public static function permitUrl(string $page, string $token, ?string $locale = null): string
    {
        return route(self::permitRouteName($page, $locale ?? app()->getLocale()), ['token' => $token]);
    }

    /**
     * Strona łączenia konta z łowiskiem (zadanie 049) — BEZ tokenu w adresie: relację wskazuje znacznik
     * w sesji (`AnglerLinkSession`), więc logowanie i rejestracja mogą na nią wrócić. Trzy segmenty —
     * trasa rejestrowana przed trasą łowiska, jak strony informacyjne.
     *
     * @var array<string, string>
     */
    public const RESERVATION_ACCOUNT_PAGE = ['pl' => 'rezerwacja/konto', 'en' => 'reservation/account'];

    public static function reservationAccountRouteName(string $locale): string
    {
        return "portal.reservation.account.{$locale}";
    }

    public static function reservationAccountUrl(?string $locale = null): string
    {
        return route(self::reservationAccountRouteName($locale ?? app()->getLocale()));
    }

    /**
     * Strona „Załóż konto łowiska" (zadanie 065, R3) — trzy segmenty, rejestrowana przed trasą łowiska jak strony
     * informacyjne. Wejście wyłącznie z landingu „Dla łowisk" (R2).
     *
     * @var array<string, string>
     */
    public const FISHERY_REGISTRATION_PAGE = ['pl' => 'dla-lowisk/zaloz-konto', 'en' => 'for-fisheries/create-account'];

    public static function fisheryRegistrationRouteName(string $locale): string
    {
        return "portal.fishery-registration.{$locale}";
    }

    public static function fisheryRegistrationUrl(?string $locale = null): string
    {
        return route(self::fisheryRegistrationRouteName($locale ?? app()->getLocale()));
    }

    /**
     * Konto wędkarza (zadanie 066, R2) — sekcja portalu z własną nawigacją. Strona → ścieżka w każdym języku;
     * `reservation` i `resign` mają id rezerwacji jako parametr, `link` i `reject` — id propozycji połączenia
     * z łowiskiem (zadanie 067), `permit` i `permit-resign` — id pozwolenia (zadanie 068). Dwa i trzy segmenty mają kształt regionu i strony łowiska, więc trasy rejestrowane
     * są PRZED nimi (jak strony informacyjne).
     *
     * @var array<string, array{pl: string, en: string}>
     */
    public const ACCOUNT_PAGES = [
        'reservations' => ['pl' => 'moje-konto', 'en' => 'my-account'],
        'profile' => ['pl' => 'moje-konto/profil', 'en' => 'my-account/profile'],
        'reservation' => ['pl' => 'moje-konto/rezerwacje/{reservation}', 'en' => 'my-account/reservations/{reservation}'],
        'resign' => ['pl' => 'moje-konto/rezerwacje/{reservation}/rezygnacja', 'en' => 'my-account/reservations/{reservation}/cancel'],
        'link' => ['pl' => 'moje-konto/lowiska/{proposal}/przekaz-dane', 'en' => 'my-account/fisheries/{proposal}/share-details'],
        'reject' => ['pl' => 'moje-konto/lowiska/{proposal}/to-nie-moje', 'en' => 'my-account/fisheries/{proposal}/not-mine'],
        'permits' => ['pl' => 'moje-konto/pozwolenia', 'en' => 'my-account/permits'],
        'permit' => ['pl' => 'moje-konto/pozwolenia/{permit}', 'en' => 'my-account/permits/{permit}'],
        'permit-resign' => ['pl' => 'moje-konto/pozwolenia/{permit}/rezygnacja', 'en' => 'my-account/permits/{permit}/cancel'],
        // „Dane dodatkowe" — numer karty i zdjęcie (zadanie 072).
        'details' => ['pl' => 'moje-konto/dane-dodatkowe', 'en' => 'my-account/additional-details'],
    ];

    /** Formularze kart profilu (zadanie 066) — każda karta zapisuje się osobno. */
    public const ACCOUNT_PROFILE_FORMS = ['details', 'password', 'consents', 'notifications'];

    public static function accountRouteName(string $page, string $locale): string
    {
        return "portal.account.{$page}.{$locale}";
    }

    /** @param  int|string|null  $id  id rezerwacji, propozycji albo pozwolenia — parametr ścieżki strony (`accountParameter()`) */
    public static function accountUrl(string $page, ?string $locale = null, int|string|null $id = null): string
    {
        $parameter = self::accountParameter($page);

        return route(
            self::accountRouteName($page, $locale ?? app()->getLocale()),
            $id === null || $parameter === null ? [] : [$parameter => $id],
        );
    }

    /** Nazwa parametru ścieżki strony konta (`reservation`, `proposal`, `permit`) albo `null` dla strony bez parametru. */
    public static function accountParameter(string $page): ?string
    {
        return preg_match('/\{(\w+)\}/', self::ACCOUNT_PAGES[$page]['pl'] ?? '', $match) === 1 ? $match[1] : null;
    }

    /**
     * Zamówienie zakupu online (zadanie 075): strona stanu zamówienia (adres powrotu z płatności), rozpoczęcie
     * płatności (wyłącznie POST) i strona atrapy płatności. Parametr `{order}` to numer zamówienia w kształcie adresu
     * (`2027-K7Q2XM`, `Order::routeNumber()`). Trzy segmenty strony stanu mają kształt strony łowiska — trasy
     * rejestrowane są PRZED nią.
     *
     * @var array<string, array{pl: string, en: string}>
     */
    public const ORDER_PAGES = [
        'status' => ['pl' => 'zamowienie/{order}', 'en' => 'order/{order}'],
        // Wspólne podsumowanie zamówienia (zadanie 077): GET — ekran; `details` (POST) — uzupełnienie telefonu i danych
        // wymaganych przez łowisko; `abandon` (POST) — „Zmień wybór".
        'summary' => ['pl' => 'zamowienie/{order}/podsumowanie', 'en' => 'order/{order}/summary'],
        'details' => ['pl' => 'zamowienie/{order}/dane', 'en' => 'order/{order}/details'],
        'abandon' => ['pl' => 'zamowienie/{order}/zmien-wybor', 'en' => 'order/{order}/change'],
        'payment' => ['pl' => 'zamowienie/{order}/platnosc', 'en' => 'order/{order}/payment'],
        'demo-payment' => ['pl' => 'zamowienie/{order}/platnosc-demo', 'en' => 'order/{order}/demo-payment'],
    ];

    /**
     * Zakup samego pozwolenia (zadanie 077, makieta 073 §3): strona wyboru przed zamówieniem — GET bez logowania, stan
     * w adresie (ADR-038, 073 R36); POST pod tym samym adresem tworzy zamówienie (073 R101); `…/zaloguj` prowadzi gościa
     * do logowania z powrotem na TEN adres. Parametr `{fishery}` to slug łowiska. Trzy segmenty mają kształt strony
     * łowiska — trasy rejestrowane są PRZED nią.
     *
     * @var array<string, string>
     */
    public const PERMIT_PURCHASE_PAGE = ['pl' => 'zakup-pozwolenia/{fishery}', 'en' => 'buy-permit/{fishery}'];

    /** Segment wejścia do logowania i rejestracji ze strony zakupu pozwolenia. */
    public const PERMIT_PURCHASE_SIGN_IN = ['pl' => 'zaloguj', 'en' => 'sign-in'];

    /**
     * Parametry adresu strony zakupu pozwolenia → nazwa w każdym języku: kupowany rodzaj i — przy pozwoleniu dla
     * dziecka — własne pozwolenie opiekuna dokładane do tego samego zamówienia (073 R42).
     *
     * @var array<string, array{pl: string, en: string}>
     */
    public const PERMIT_PURCHASE_PARAMS = [
        'permit' => ['pl' => 'pozwolenie', 'en' => 'permit'],
        'guardian' => ['pl' => 'opiekun', 'en' => 'guardian'],
    ];

    public static function permitPurchaseRouteName(string $locale): string
    {
        return "portal.permit-purchase.{$locale}";
    }

    public static function permitPurchaseUrl(Fishery $fishery, int $permitId, ?int $guardianId = null, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return route(self::permitPurchaseRouteName($locale), [
            'fishery' => $fishery->slug,
            ...self::permitPurchaseQueryFor($permitId, $guardianId, $locale),
        ]);
    }

    /**
     * @return array<string, int>
     */
    public static function permitPurchaseQueryFor(?int $permitId, ?int $guardianId, string $locale): array
    {
        return array_filter([
            self::PERMIT_PURCHASE_PARAMS['permit'][$locale] => $permitId,
            self::PERMIT_PURCHASE_PARAMS['guardian'][$locale] => $guardianId,
        ], fn (?int $id): bool => $id !== null);
    }

    /**
     * Stan strony zakupu pozwolenia z zapytania w danym języku — wyłącznie dodatnie liczby całkowite; reszta to `null`.
     *
     * @param  array<array-key, mixed>  $query
     * @return array{permit: int|null, guardian: int|null}
     */
    public static function permitPurchaseStateFrom(array $query, string $locale): array
    {
        $state = ['permit' => null, 'guardian' => null];

        foreach (self::PERMIT_PURCHASE_PARAMS as $key => $names) {
            $value = $query[$names[$locale]] ?? null;

            if (is_scalar($value) && preg_match('/^[1-9][0-9]{0,9}$/', (string) $value) === 1) {
                $state[$key] = (int) $value;
            }
        }

        return $state;
    }

    private static function isPermitPurchase(Route $route): bool
    {
        return $route->getName() === self::permitPurchaseRouteName((string) ($route->defaults['locale'] ?? ''));
    }

    /**
     * Konfigurator rezerwacji (zadanie 076, makieta 073 §2): GET bez logowania, stan w adresie (ADR-038, 073 R36);
     * POST pod tym samym adresem tworzy zamówienie (073 R101); `…/zaloguj` prowadzi gościa do logowania z powrotem na
     * TEN adres. Parametr `{fishery}` to slug łowiska. Trzy segmenty mają kształt strony łowiska — trasy rejestrowane
     * są PRZED nią. ⚠️ Nie `rezerwacja/…` — ten prefiks mają strony pod tokenem z maila (`RESERVATION_PAGES`).
     *
     * @var array<string, string>
     */
    public const STAY_PURCHASE_PAGE = ['pl' => 'rezerwuj/{fishery}', 'en' => 'book/{fishery}'];

    /**
     * Parametry adresu konfiguratora → nazwa w każdym języku. Kształt wartości pilnuje `Orders\StayPurchaseState`;
     * usługi to tablica `uslugi[ID]=liczba`.
     *
     * ⚠️ `to` (dzień wyjazdu) to parametr wyłącznie WEJŚCIOWY — pole „Wyjazd" formularza bez skryptu (zadanie 080,
     * R279). Stan przelicza go na `nights` i nigdy nie oddaje w adresie; adres z nim wraca do postaci kanonicznej.
     *
     * @var array<string, array{pl: string, en: string}>
     */
    public const STAY_PURCHASE_PARAMS = [
        'position' => ['pl' => 'st', 'en' => 'pos'],
        'from' => ['pl' => 'od', 'en' => 'from'],
        'nights' => ['pl' => 'doby', 'en' => 'nights'],
        'to' => ['pl' => 'do', 'en' => 'to'],
        'anglers' => ['pl' => 'lowiacych', 'en' => 'anglers'],
        'companions' => ['pl' => 'towarzyszacych', 'en' => 'companions'],
        'services' => ['pl' => 'uslugi', 'en' => 'services'],
        'permit' => ['pl' => 'pozwolenie', 'en' => 'permit'],
    ];

    public static function stayPurchaseRouteName(string $locale): string
    {
        return "portal.stay-purchase.{$locale}";
    }

    /**
     * Adres konfiguratora z jego stanem — składany z ROZPOZNANEGO stanu, nigdy przepisany z żądania.
     *
     * @param  string|null  $week  tydzień wiersza kalendarza w konfiguratorze (zadanie 080) — pod tą samą nazwą co
     *                             tydzień kalendarza strony łowiska; `null` = tydzień pierwszej doby
     */
    public static function stayPurchaseUrl(Fishery $fishery, StayPurchaseState $state, ?string $locale = null, ?string $week = null): string
    {
        $locale ??= app()->getLocale();
        $query = $state->toQuery($locale);

        if ($week !== null) {
            $query[self::calendarParam('week', $locale)] = $week;
        }

        return route(self::stayPurchaseRouteName($locale), ['fishery' => $fishery->slug, ...$query]);
    }

    private static function isStayPurchase(Route $route): bool
    {
        return $route->getName() === self::stayPurchaseRouteName((string) ($route->defaults['locale'] ?? ''));
    }

    /**
     * Konfigurator DNIA (zadanie 086, 086-R5) — dniówka i wejściówka, każda pod własnym adresem, z tym samym podziałem
     * co konfigurator pobytu: GET publiczny i bez zapisu, POST tworzy zamówienie, `…/zaloguj` zapisuje adres powrotu.
     * Typ niesie trasa (`defaults['kind']`), nie adres. Trzy segmenty mają kształt strony łowiska — trasy rejestrowane
     * są PRZED nią (jak `STAY_PURCHASE_PAGE`).
     *
     * @var array<string, array<string, string>>
     */
    public const DAY_PURCHASE_PAGE = [
        'day_ticket' => ['pl' => 'dniowka/{fishery}', 'en' => 'day-ticket/{fishery}'],
        'day_pass' => ['pl' => 'wejsciowka/{fishery}', 'en' => 'day-pass/{fishery}'],
    ];

    /**
     * Parametry adresu konfiguratora dnia → nazwa w każdym języku; kształt wartości pilnuje `Orders\DayPurchaseState`.
     * Stanowisko, skład i pozwolenie pod tymi samymi nazwami co konfigurator pobytu.
     *
     * @var array<string, array{pl: string, en: string}>
     */
    public const DAY_PURCHASE_PARAMS = [
        'position' => ['pl' => 'st', 'en' => 'pos'],
        'date' => ['pl' => 'dzien', 'en' => 'day'],
        'anglers' => ['pl' => 'lowiacych', 'en' => 'anglers'],
        'companions' => ['pl' => 'towarzyszacych', 'en' => 'companions'],
        'permit' => ['pl' => 'pozwolenie', 'en' => 'permit'],
    ];

    public static function dayPurchaseRouteName(ReservationKind $kind, string $locale): string
    {
        return "portal.day-purchase.{$kind->value}.{$locale}";
    }

    /** Adres konfiguratora dnia z jego stanem — składany z ROZPOZNANEGO stanu, nigdy przepisany z żądania. */
    public static function dayPurchaseUrl(Fishery $fishery, DayPurchaseState $state, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return route(self::dayPurchaseRouteName($state->kind, $locale), ['fishery' => $fishery->slug, ...$state->toQuery($locale)]);
    }

    /** Typ dnia strony konfiguratora dnia — `null` dla każdej innej trasy. */
    private static function dayPurchaseKind(Route $route): ?ReservationKind
    {
        $kind = ReservationKind::tryFrom((string) ($route->defaults['kind'] ?? ''));

        return $kind !== null && $route->getName() === self::dayPurchaseRouteName($kind, (string) ($route->defaults['locale'] ?? '')) ? $kind : null;
    }

    /**
     * Przełącznik języka na stronach zakupu (pozwolenie — 077, konfigurator rezerwacji — 076): ten sam wybór pod
     * nazwami parametrów drugiego języka. `null` — to nie strona zakupu.
     *
     * @param  array<array-key, mixed>  $query
     * @return array<string, string>|null
     */
    private static function purchaseSwitchUrls(Route $route, array $query): ?array
    {
        $current = (string) ($route->defaults['locale'] ?? self::DEFAULT_LOCALE);
        $permit = self::permitPurchaseStateFrom($query, $current);
        $stay = StayPurchaseState::fromQuery($query, $current);
        $dayKind = self::dayPurchaseKind($route);

        $translate = match (true) {
            self::isPermitPurchase($route) => fn (string $locale): array => self::permitPurchaseQueryFor($permit['permit'], $permit['guardian'], $locale),
            self::isStayPurchase($route) => fn (string $locale): array => $stay->toQuery($locale),
            $dayKind !== null => fn (string $locale): array => DayPurchaseState::fromQuery($dayKind, $query, $current)->toQuery($locale),
            default => null,
        };

        if ($translate === null) {
            return null;
        }

        $urls = self::alternates($route);

        foreach ($urls as $locale => $url) {
            $translated = $translate($locale);
            $urls[$locale] = $translated === [] ? $url : $url.'?'.http_build_query($translated);
        }

        return $urls;
    }

    /** Kształt numeru zamówienia w adresie; alfabet zawęża `OrderNumber::fromRoute()`. */
    public const ORDER_NUMBER_PATTERN = '[0-9]{4}-[A-Z0-9]{6}';

    public static function orderRouteName(string $page, string $locale): string
    {
        return "portal.order.{$page}.{$locale}";
    }

    /** @param  string  $routeNumber  numer zamówienia w kształcie adresu (`Order::routeNumber()`) */
    public static function orderUrl(string $page, string $routeNumber, ?string $locale = null): string
    {
        return route(self::orderRouteName($page, $locale ?? app()->getLocale()), ['order' => $routeNumber]);
    }

    /**
     * Strona dokumentu Fisherya dla pary (rodzaj, adresat) — `null`, gdy portal takiej strony nie ma (rodzaj „inny").
     */
    public static function platformDocumentPage(DocumentType $type, PlatformAudience $audience): ?string
    {
        return match ([$audience, $type]) {
            [PlatformAudience::Angler, DocumentType::Terms] => 'terms',
            [PlatformAudience::Angler, DocumentType::PrivacyPolicy] => 'privacy',
            [PlatformAudience::Fishery, DocumentType::Terms] => 'fishery-terms',
            [PlatformAudience::Fishery, DocumentType::PrivacyPolicy] => 'fishery-privacy',
            default => null,
        };
    }

    /**
     * Gdzie przeczytać dokument z pola zgody (049): dokument Fisherya — strona regulaminu albo polityki
     * prywatności portalu; dokument łowiska — zakładka „Dokumenty" strony łowiska. `null` = brak strony.
     */
    public static function documentUrl(Document $document, ?string $locale = null): ?string
    {
        if ($document->fishery_id === null) {
            $page = self::platformDocumentPage($document->type, $document->audience ?? PlatformAudience::Angler);

            return $page === null ? null : self::pageUrl($page, $locale);
        }

        $fishery = $document->fishery;
        $url = $fishery instanceof Fishery ? self::fisheryUrl($fishery, $locale) : null;

        return $url === null ? null : $url.'#'.self::fisheryTabAnchor('documents', $locale);
    }

    public static function homeUrl(?string $locale = null): string
    {
        return route('portal.home', ['locale' => $locale ?? app()->getLocale()]);
    }

    /**
     * Adres kanoniczny strony łowiska — `null`, gdy łowisko nie ma województwa (bez niego nie ma
     * adresu; publikacja jest wtedy zablokowana, ale województwo mogło zniknąć ze słownika).
     */
    public static function fisheryUrl(Fishery $fishery, ?string $locale = null): ?string
    {
        $stateSlug = $fishery->state?->slug;

        if ($stateSlug === null) {
            return null;
        }

        return route('portal.fishery', [
            'locale' => $locale ?? app()->getLocale(),
            'state' => $stateSlug,
            'fishery' => $fishery->slug,
        ]);
    }

    /**
     * Odpowiednik bieżącej strony w każdym języku — do `hreflang` i przełącznika języka.
     * Strona spoza portalu (404, fallback) dostaje strony główne.
     *
     * @return array<string, string> język → adres
     */
    public static function alternates(?Route $route): array
    {
        $alternates = [];

        foreach (self::LOCALES as $locale) {
            $alternates[$locale] = self::counterpart($route, $locale);
        }

        return $alternates;
    }

    private static function counterpart(?Route $route, string $locale): string
    {
        $name = $route?->getName();

        if ($route === null || ! is_string($name)) {
            return self::homeUrl($locale);
        }

        $page = $route->defaults['page'] ?? null;

        if (is_string($page) && $name === self::pageRouteName($page, (string) ($route->defaults['locale'] ?? ''))) {
            return self::pageUrl($page, $locale);
        }

        $accountPage = $route->defaults['account_page'] ?? null;

        if (is_string($accountPage) && $name === self::accountRouteName($accountPage, (string) ($route->defaults['locale'] ?? ''))) {
            $parameter = self::accountParameter($accountPage);
            $id = $parameter === null ? null : $route->parameter($parameter);

            return self::accountUrl($accountPage, $locale, is_scalar($id) ? (string) $id : null);
        }

        if ($name === 'portal.fishery') {
            return route('portal.fishery', [
                'locale' => $locale,
                'state' => $route->parameter('state'),
                'fishery' => $route->parameter('fishery'),
            ]);
        }

        return self::tokenPageCounterpart($route, $name, $locale) ?? self::homeUrl($locale);
    }

    /**
     * Strony pod tokenem (043, 062) i strony bez treści do indeksowania (049, 065): przełącznik języka zostaje na tej
     * samej stronie. Widoki tych stron wyłączają canonical i hreflang (`$noCanonical`), więc token nie trafia do znaczników.
     */
    private static function tokenPageCounterpart(Route $route, string $name, string $locale): ?string
    {
        if (str_ends_with($name, '.submit')) {
            return null;
        }

        foreach (array_keys(self::RESERVATION_PAGES) as $reservationPage) {
            if (str_starts_with($name, "portal.reservation.{$reservationPage}.")) {
                return self::reservationUrl($reservationPage, (string) $route->parameter('token'), $locale);
            }
        }

        foreach (array_keys(self::PERMIT_PAGES) as $permitPage) {
            if (str_starts_with($name, "portal.permit.{$permitPage}.")) {
                return self::permitUrl($permitPage, (string) $route->parameter('token'), $locale);
            }
        }

        // Strony zamówienia (075): stan i atrapa płatności — ten sam numer zamówienia w drugim języku.
        if (self::isPermitPurchase($route)) {
            return route(self::permitPurchaseRouteName($locale), ['fishery' => $route->parameter('fishery')]);
        }

        if (self::isStayPurchase($route)) {
            return route(self::stayPurchaseRouteName($locale), ['fishery' => $route->parameter('fishery')]);
        }

        $dayKind = self::dayPurchaseKind($route);

        if ($dayKind !== null) {
            return route(self::dayPurchaseRouteName($dayKind, $locale), ['fishery' => $route->parameter('fishery')]);
        }

        foreach (['status', 'summary', 'demo-payment'] as $orderPage) {
            if ($name === self::orderRouteName($orderPage, (string) ($route->defaults['locale'] ?? ''))) {
                return self::orderUrl($orderPage, (string) $route->parameter('order'), $locale);
            }
        }

        return match (true) {
            str_starts_with($name, 'portal.reservation.account.') => self::reservationAccountUrl($locale),
            str_starts_with($name, 'portal.fishery-registration.') && ! str_ends_with($name, '.sign-in') => self::fisheryRegistrationUrl($locale),
            default => null,
        };
    }
}
