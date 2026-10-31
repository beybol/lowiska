# 055 — Limity prób odporne na podmianę adresu IP w `X-Forwarded-For`

## Opis problemu

`bootstrap/app.php` ufa każdemu proxy (`trustProxies(at: '*')`). Laravel realizuje `*` jako zakresy `0.0.0.0/0`
i `::/0` (`TrustProxies::setTrustedProxyIpAddressesToTheCallingIp()`), więc Symfony uznaje **każdy** wpis
`X-Forwarded-For` za zaufane proxy, usuwa wszystkie i oddaje **pierwszy** — ten wpisany przez klienta.
`$request->ip()` jest więc podmienialne jednym nagłówkiem. Front Google na Cloud Run nie usuwa nagłówka od
klienta, tylko dokleja na końcu prawdziwy adres. Założenie z „ryzyka rezydualnego” ADR-003, że ruch przez front
Google czyni `X-Forwarded-For` bezpiecznym, jest błędne.

Niezależnie od IP limit logowania portalu da się obejść **wariantem Unicode adresu**: `LoginRequest::throttleKey()`
bierze e-mail z wpisanego tekstu (`Str::lower` + `transliterate`), a `users.email` ma kolację `utf8mb4_unicode_ci`,
która zrównuje akcenty i znaki pełnej szerokości. `jöhn@…`, `ｊohn@…` logują do tego samego wiersza co `john@…`,
a `transliterate` nie zbija wszystkich wariantów (np. pełna szerokość, U+00AD). Każdy niezbity wariant to świeży
licznik. Do tego portalowe `POST /register` nie ma żadnego limitu żądań.

Ta sama luka IP została naprawiona w WorkSnapie (zadanie 127, 2026-10-20) i w ArticlePublisherze.

### Inwentarz (sprawdzony w kodzie 2026-10-31)

| Miejsce | Klucz / zapis | Podatne na XFF? |
|---|---|---|
| `LoginRequest::throttleKey()` — logowanie portalu | `e-mail\|ip()`, 5 prób | **tak** (oraz wariant Unicode) |
| Logowanie paneli (`App\Filament\Pages\Auth\Login`, `rateLimit()` Filamenta) | `ip()` | **tak** |
| Rejestracja paneli (`App\Filament\Pages\Auth\Register`, `rateLimit()` Filamenta) | `ip()` | **tak** |
| `POST /register` portalu | brak limitu | brak limitu (dokładane w tym zadaniu) |
| Strony pod tokenem rezerwacji (`routes/web.php`, `throttle:ReservationLinkController::ATTEMPTS_PER_MINUTE`, gość) | `ip()` | **tak** (niski wpływ: token 20–100 znaków) |
| Strona łączenia konta (`two_factor`, `throttle`) | id użytkownika | nie |
| `verification.*`, `verify.store`, `verify.resend` (`routes/auth.php`, grupa `auth`) | id użytkownika | nie |
| Licznik prób 2FA w `TwoFactorController` | id użytkownika | nie |
| Dowody zgód: `Register.php:37`, `RegisteredUserController:62`, `SocialAuthController:165`, `ReservationLinkController:214/247` | zapis `ip()` | **tak** (zapisany adres wybiera klient) |

`throttle` dla zalogowanego użytkownika kluczuje po jego id, więc trasy z grupy `auth` nie są podatne. Pierwsza
wersja tego zadania zaliczała je do podatnych.

## Wymagania

- **Zaufanie do proxy wg decyzji z [ADR-003, aktualizacja z 2026-10-31](../adr/ADR-003-zaufanie-do-proxy-i-maska-naglowkow.md).**
  Po zmianie `ip()` w całej aplikacji zwraca najprawszy wpis `X-Forwarded-For` (doklejony przez front Google),
  którego klient nie może wybrać. Maska nagłówków bez zmian (`X-Forwarded-Host` nadal odcięty). Komentarz przy
  `trustProxies` nazywa założenie o infrastrukturze wprost.
- **Limit nieudanych logowań per konto** (R1), wspólny dla logowania portalu i obu paneli:
  - 10 nieudanych prób w 15 minut, liczonych ze wszystkich adresów IP; udane logowanie zeruje licznik;
  - klucz to **konto dopasowane w bazie** (id użytkownika znalezionego po adresie, czyli z tą samą kolacją co
    logowanie), a dla adresu bez konta — hash znormalizowanego adresu. Warianty Unicode adresu trafiają w ten
    sam licznik;
  - ten sam komunikat dla adresów istniejących i nieistniejących (bez wycieku istnienia konta);
  - licznik zwiększany atomowo (`RateLimiter::hit()`) przed decyzją, nie „sprawdź, potem zwiększ”;
  - jeden dom reguły (klasa w `app/Services/`), wołany z `LoginRequest` i ze strony logowania Filamenta;
  - dzisiejszy limit per `e-mail|IP` w portalu i limit per IP w panelach zostają, teraz z wiarygodnym IP.
- **`POST /register` portalu dostaje `throttle:6,1`** (R3) — ten sam próg co pozostałe trasy auth w `routes/auth.php`.
- **Dowody zgód** zapisują `ip()` po zmianie zaufania — bez zmian w wołających.
- **Testy regresyjne:**
  - po wyczerpaniu limitu zmiana pierwszego wpisu `X-Forwarded-For` **nie** zeruje licznika — logowanie portalu
    (żądanie HTTP), logowanie panelu, strona pod tokenem rezerwacji;
  - `ip()` dla: wielu wpisów, portu, IPv6, braku nagłówka — zwraca najprawszy wpis / `REMOTE_ADDR`;
  - limit per konto: 10 nieudanych prób z różnych IP blokuje kolejną; udane logowanie zeruje; warianty Unicode
    (akcent, pełna szerokość) dzielą licznik; ten sam komunikat dla adresu bez konta;
  - `POST /register` po 6 żądaniach w minutę dostaje 429;
  - zgoda zapisana przy rejestracji ma adres z ostatniego wpisu, nie z pierwszego.
- **Procedura weryfikacji na stagingu** (opisana w zadaniu przy implementacji): żądanie z dopisanym
  `X-Forwarded-For: 1.2.3.4`, odczyt adresu zapisanego w dowodzie zgody albo w logu; adres ≠ `1.2.3.4`.
  ⚠️ Przed wdrożeniem potwierdzić na stagingu, że `REMOTE_ADDR` w kontenerze to front Google, a najprawszy wpis to
  adres klienta — na tym stoi cała reguła.

## Kryteria akceptacji

- [ ] Limitów logowania portalu, paneli i stron pod tokenem rezerwacji nie da się obejść zmianą `X-Forwarded-For` — testy.
- [ ] Limitu prób logowania nie da się obejść wariantem Unicode adresu (akcent, pełna szerokość) — test.
- [ ] 10 nieudanych prób na jedno konto z różnych IP blokuje logowanie na 15 minut w portalu i w obu panelach; komunikat
      jest identyczny dla adresu bez konta.
- [ ] `ip()` zwraca najprawszy wpis dla wielu wpisów, portu, IPv6, a bez nagłówka — `REMOTE_ADDR`.
- [ ] `POST /register` portalu ma limit żądań.
- [ ] Dowody zgód zapisują adres wybrany przez infrastrukturę.
- [ ] Efekt zweryfikowany ręcznie na stagingu za Cloud Run.
- [ ] Pełny pakiet testów zielony — tier T3.
- [ ] `vendor/bin/pint` bez zmian i PHPStan bez nowych wpisów w baseline.

## Zakres testów

- **Tier:** T3 — pełny pakiet.
- **Uruchamiamy:** `docker compose exec app php artisan test`
- **Uzasadnienie:** zmiana w `bootstrap/app.php` (zaufanie do proxy, globalny stos middleware) — wyzwalacz T3 z `CLAUDE.md`;
  leży na każdej ścieżce żądania.

## Zakres wyłączeń

- Model zaufania do `X-Forwarded-Host` (zostaje poza maską `headers:`).
- WAF / Cloud Armor, limity na poziomie infrastruktury.
- Blokada konta po serii nieudanych prób (limit czasowy to nie blokada).
- Adnotacja dowodów zgód zapisanych przed zmianą (R2).
- Limit `POST /forgot-password` — broker haseł Laravela ogranicza już wysyłkę per adres; limit per IP to osobna decyzja.
- Rozdzielenie kont wędkarza i właściciela (etap 4).

## Zmiany dokumentacji

- [ ] `docs/adr/ADR-003-zaufanie-do-proxy-i-maska-naglowkow.md` — sekcja „Aktualizacja” powstała przy przeglądzie;
      po implementacji poprawić w niej „ryzyko rezydualne”, jeśli decyzja to zmieni.
- [ ] `docs/conventions/autoryzacja.md` §6 — adres klienta wyłącznie przez `ip()`, założenie o najprawszym wpisie i zmiana
      ingressu jako powód przeglądu; limit per konto (klucz = konto z bazy, jeden dom reguły).
- [ ] `docs/conventions/strona-publiczna.md` — limit na `POST /register`.
- [ ] `docs/security/2026-10-31-podmiana-x-forwarded-for.md` — wpis w rejestrze (wzór: `2026-08-15-trustproxies-bez-maski-naglowkow.md`).
- [ ] `CHANGELOG.md` — wpis w sekcji „Bezpieczeństwo”.

## Ograniczenia techniczne

- Cloud Run dokleja adres łączącego się klienta na końcu `X-Forwarded-For` i jest jedynym hopem przed kontenerem —
  najprawszy wpis jest wiarygodny. Zmiana ingressu (LB, CDN) wymaga przeglądu tej reguły.
- Nie zmieniać zaufania do `X-Forwarded-Host`; `trustProxies` nigdy bez argumentu `headers:` (ADR-003).
- Strony logowania i rejestracji Filamenta to komponenty Livewire — testy limitu w panelach idą przez
  `Livewire::test()` z ustawionym `REMOTE_ADDR`/`X-Forwarded-For` żądania; portal i trasy — przez żądania HTTP
  (`withServerVariables()`).
- Referencja: WorkSnap `app/Filament/Auth/Concerns/ThrottlesLoginPerEmail.php` (`loginRateLimitKey()`),
  `tests/Feature/Auth/LoginEmailThrottleTest.php` (`test_unicode_variants_of_an_address_share_the_accounts_counter`),
  `tests/Feature/ForwardedForTest.php`; ArticlePublisher — `trustProxies(at: ['REMOTE_ADDR'])` z testami.

## Rozstrzygnięcia

*Ustalone przy `/review-task` 31.10.2026.*

- **R1: limit nieudanych logowań per konto obejmuje portal i oba panele** (10 prób / 15 min, wzór WorkSnapa). Panel
  `/admin` to najcenniejszy cel, a jedna reguła dla trzech ekranów to jeden dom kodu (decyzja autora).
- **R2: dowody zgód zapisane przed zmianą zostają bez adnotacji.** Adresu podrobionego nie da się odróżnić od
  prawdziwego, a aplikacja nie działa jeszcze produkcyjnie (decyzja autora).
- **R3: brak limitu na portalowym `POST /register` naprawiamy w tym zadaniu**, progiem `throttle:6,1` jak pozostałe
  trasy auth (decyzja autora o zakresie; próg — rozstrzygnięcie przeglądu).
- **R4: reguła o adresie klienta trafia do `docs/conventions/autoryzacja.md`, nie do `CLAUDE.md`.** Dotyczy
  uwierzytelniania i zapisu zgód, a uzasadnienie żyje w ADR-003 (rozstrzygnięcie przeglądu).
- **R5: trasy z grupy `auth` i licznik 2FA są poza zakresem** — kluczują po id użytkownika, nie po IP
  (rozstrzygnięcie przeglądu, sprostowanie pierwszej wersji zadania).

## Powiązane ADR-y

- [ADR-003 — Zaufanie do proxy](../adr/ADR-003-zaufanie-do-proxy-i-maska-naglowkow.md), sekcja „Aktualizacja — 2026-10-31,
  zadanie 055”. **Decyzja do wypełnienia przez autora** (rekomendacja: opcja A2, `at: ['REMOTE_ADDR']`).
