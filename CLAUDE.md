# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

Ten plik jest **konstytucją projektu** — obowiązuje w każdej sesji, niezależnie od tematu zadania.
Reguły związane z konkretną powierzchnią aplikacji żyją w [`docs/conventions/`](docs/conventions/)
i wczytuje się je na żądanie — patrz sekcja „Konwencje powierzchni" niżej. **To nie jest materiał
opcjonalny: wejście w powierzchnię bez przeczytania jej pliku jest błędem procesu.**

> ℹ️ **Workflow tego repozytorium został przeniesiony z bliźniaczego projektu.** Część
> proceduralna (komendy, tiery testów, kryterium ADR, struktura dokumentacji) jest kompletna
> i obowiązuje od razu. Część opisująca **samą aplikację** została odtworzona z kodu i uzupełniona ręcznie.

## Co to jest

**Łowiska** — aplikacja Laravel 13 z dwoma panelami Filament 5, obsługująca katalog i zarządzanie
łowiskami wędkarskimi. Model domenowy widoczny w kodzie: `Fishery` (łowisko) z `Position`
(stanowiska), `FisheryType`, `Convenience`, `AdditionalService`, `Fish`, `FishingMethod`,
`LongTermPermit` (zezwolenia długoterminowe — rodzaje), `PermitPurchase` (pozwolenie wędkarza — zakup rodzaju, posiadacz
to relacja wędkarza z łowiskiem sprzedaży, [ADR-033](docs/adr/ADR-033-posiadacz-pozwolenia-wedkarza.md)),
`FisheryAngler` (wędkarz jako relacja z łowiskiem, ADR-024) z `OrganizationAngler` (osoba wędkarza wspólna w łowiskach
organizacji, [ADR-034](docs/adr/ADR-034-tozsamosc-wedkarza-w-organizacji.md)),
`Order` z `OrderItem` (zamówienie zakupu online — pozycje rezerwacji i pozwoleń z zamrożoną migawką, czasowa blokada
zasobów do płatności, [ADR-036](docs/adr/ADR-036-zamowienie-blokada-i-realizacja.md)),
`Payment` z `PaymentEvent` (płatność zamówienia u operatora i dziennik jej zdarzeń; w wersji demonstracyjnej atrapa,
[ADR-037](docs/adr/ADR-037-kontrakt-operatora-platnosci.md)),
`Company` (podmiot gospodarczy) z `CompanyPaymentAccount` (konto sprzedawcy firmy w Tpay — jego stan decyduje
o weryfikacji firmy, [ADR-041](docs/adr/ADR-041-konto-sprzedawcy-u-operatora-platnosci.md)) oraz słowniki
`Country`/`State`/`Currency`. **Właścicielem łowisk i firm jest `Organization`**, nie konto użytkownika —
konto należy do organizacji przez członkostwo z rolą ([ADR-030](docs/adr/ADR-030-wlasciciel-jako-byt.md),
`docs/conventions/autoryzacja.md` §8).

**Kontekst produktowy:** Aplikacja jest adresowana do dwóch grup użytkowników:
Właścicieli/operatorów łowisk komercyjnych oraz wędkarzy. Operatorzy, dzięki aplikacji, mogą zarządzać łowiskami i sprzedawać online pozwolenia dla wędkarzy.
Wędkarze mogą wygodnie wykupić sobie pozwolenie na łowienie i zarezerwować miejsce nad łowiskiem.
Aplikacja jest w fazie tworzenia i nie działa jeszcze produkcyjnie.

## Język — ważna konwencja

- **Dokumentacja** (`docs/`, ADR-y, zadania, `CHANGELOG.md`, opisy commitów, rozmowa z użytkownikiem)
  — **po polsku**.
- **Kod** (klasy, zmienne, tabele, kolumny, migracje, trasy) oraz **UI aplikacji** — **po angielsku**.
- **Aplikacja** od samego początku musi być wielojęzyczna i na start oferuje język polski i angielski.

## Architektura — big picture

Jedna aplikacja Laravel, **dwa panele Filament**:

- **`/admin`** ([`AdminPanelProvider`](app/Providers/Filament/AdminPanelProvider.php)) — panel
  administracyjny; dwadzieścia jeden zasobów w [`app/Filament/Resources/`](app/Filament/Resources/)
  pokrywających cały model domenowy i słowniki.
- **`/owner`** ([`OwnerPanelProvider`](app/Providers/Filament/OwnerPanelProvider.php)) — panel
  właściciela łowiska; rejestruje jawnie część zasobów z `app/Filament/Resources/` (m.in. `FisheryResource`
  z ekranami jednego łowiska w sub-nawigacji), a katalogi `app/Filament/Owner/{Resources,Pages}` przegląda
  provider, choć dziś są puste.

**Autoryzacja** stoi na dwóch warstwach naraz i obie trzeba respektować: `bezhansalleh/filament-shield`
(role i uprawnienia, stąd `RolePolicy`) oraz dwadzieścia dwie polityki w [`app/Policies/`](app/Policies/) —
po jednej na **zasób Filamenta**, nie na model (model bez zasobu autoryzuje się przez rodzica). Pokrycie testowe granic paneli żyje w `tests/Feature/AdminPanelTest.php`
i `tests/Feature/OwnerPanelTest.php`.

**Uwierzytelnianie** — Laravel Breeze (widoki i trasy w `routes/`) plus `laravel/socialite`.
Przełącznik języka: `bezhansalleh/filament-language-switch`.

**Integracje zewnętrzne** — [`CSOService`](app/Services/CSOService.php) odpytuje rejestr GUS przez
`gusapi/gusapi`; [`IbanValidation`](app/Rules/IbanValidation.php) waliduje numery rachunków.

** granica między panelem administratora a panelem właściciela** - panel administratora jest aplikacją dla twórców i właścicieli usługi i służy do zarządzania portalem, rozliczeń z łowiskami tip.
Panel właśiciela to aplikacja dla właściciela/operatora/pracownika łowiska, która pozwala mu konfigurować parametry swojego obiektu w systemi i zarządzać nim (rezerwacjami, cenami itp)

## Konwencje powierzchni — wczytaj przed pracą

Wiedza „jak to jest zrobione i dlaczego akurat tak" żyje w [`docs/conventions/`](docs/conventions/),
pogrupowana po powierzchni aplikacji. Ustal, której powierzchni dotyka zadanie, i **przeczytaj jej plik
przed pierwszą edycją kodu** — te pliki niosą niezmienniki, świadome odstępstwa i pułapki, których nie
da się odtworzyć z samego kodu.

| Dotykasz | Przeczytaj |
|---|---|
| `app/Filament/Resources/**`, `app/Providers/Filament/AdminPanelProvider.php` | `docs/conventions/panel-admina.md` ⛏️ |
| `app/Filament/Owner/**`, `app/Providers/Filament/OwnerPanelProvider.php`, sub-nawigacja łowiska, układ tabel paneli (`app/Support/RowActions.php`, `Table::configureUsing()` w `AppServiceProvider`) | `docs/conventions/panel-wlasciciela.md` |
| Ekrany konfiguracji jednego łowiska: `FisheryResource\Pages\Manage*` (ustawienia sprzedaży, reguły, stanowiska, grupy, cechy, dokumenty, polityka zwrotu, publikacja; „Rezerwacje" i „Wędkarze" → `rezerwacje.md`) | `docs/conventions/konfiguracja-lowiska.md` |
| `app/Policies/**`, role i uprawnienia Shielda, `User` | `docs/conventions/autoryzacja.md` |
| `app/Services/CSOService.php`, konta firm w Tpay (`app/Services/Payments/Accounts/**`, `CompanyPaymentAccount`), `app/Rules/IbanValidation.php`, `app/Helpers/**`, maile (`app/Mail/**`, `resources/views/emails/**`, `resources/views/components/mail/**`) | `docs/conventions/integracje.md` ⛏️ |
| Modele z traitem `LogsActivity`, `config/activitylog.php` | `docs/conventions/dziennik-zmian.md` |
| `app/Services/FishingDay*`, `PositionAvailability`, `StaySellability*`, `AvailabilityBlock*`, `PositionServices*`, ścieżka zapisu rezerwacji `app/Services/Booking/**`, każde miejsce pytające o sprzedawalność doby albo pobytu albo o usługi stanowiska | `docs/conventions/dostepnosc.md` |
| `app/Services/StayPricing*`, `PriceRule*`, `StayOffer*`, `RefundPolicy*`, `app/Models/PriceRule.php`, jednostka usług dodatkowych, każde miejsce pytające o cenę albo zwrot | `docs/conventions/cennik.md` |
| `routes/**`, widoki Breeze, `resources/views/**` (poza `filament/`), portal wędkarza (w tym komponenty `app/Livewire/Portal/**`) | `docs/conventions/strona-publiczna.md` |
| Ekrany i przepływy rezerwacji: `ReservationResource/**`, `ManageReservations`, `ManageAnglers`, warstwa „Rezerwacje" kalendarza (z `app/Support/CalendarBarShape.php`, wspólnym z kalendarzem portalu), `app/Services/Reservation*`, `AnglerLinking`, `AnglerLinkSession`, `OrganizationAnglers`, `FisheryAnglerResolver`, maile o rezerwacjach (rdzeń zapisu → `dostepnosc.md` §6) | `docs/conventions/rezerwacje.md` |
| Pozwolenia wędkarzy: `PermitPurchase`, `app/Services/Permits/**`, `PermitPurchaseResource*`, `ManagePermitPurchases`, `ManageToContact`, `PermitLinkController`, maile o pozwoleniach (rodzaje pozwoleń → `konfiguracja-lowiska.md` §11) | `docs/conventions/pozwolenia-wedkarzy.md` |
| Dniówki i wejściówki: `ReservationKind`, `app/Services/Day*` (`DayOffer`, `DaySellability`, `DayPricing`, `DaySaleWindow`, `DayPassCounter`), `SaleOfferVerdict`, `Booking\Day*`, `Permits\MostFavourablePermit`, każde miejsce pytające o sprzedaż albo cenę dnia (rdzeń dostępności → `dostepnosc.md`, cennik dób → `cennik.md`) | `docs/conventions/dniowki.md` |
| Zakup online: `Order`, `OrderItem`, `app/Services/Orders/**`, `Booking\StayHold`, `PermitSalesCount`, `OrderResource*`, `config/orders.php`, płatności (`Payment`, `app/Services/Payments/**`, `OrderPaymentController`, `config/payments.php`), każde miejsce czytające zajętość, stan usług albo limit pozwoleń (blokady zamówień) | `docs/conventions/zakup-online.md` |

**Dokumentacja projektu** - znajduje się w katalogu docs

**Zasady korzystania:**

1. **Zadanie dotykające dwóch powierzchni czyta oba pliki.** Nie zgaduj po analogii z sąsiedniej
   powierzchni — udokumentowane są tam także **świadome rozjazdy** między nimi.
2. **Rozstrzygnięcia w tych plikach wiążą tak samo jak decyzje z ADR-ów** — różnią się miejscem
   zapisu, nie mocą.
3. **Uzasadnienia są w ADR-ach** (`docs/adr/`), przebieg zadania w `docs/tasks/NNN-*.md`. Pliki
   konwencji niosą **niezmiennik obowiązujący dziś**, nie historię.

## Workflow (spec-driven, przez komendy)

Praca toczy się przez pliki zadań i ADR-y, nie ad-hoc. Wszystkie operacje wykonuj **bezpośrednio
w katalogu głównym** — bez git worktree, bez komend git (chyba że użytkownik poprosi).

1. **Zadania** żyją w `docs/tasks/NNN-opis.md` (szablon: [`docs/tasks/_template.md`](docs/tasks/_template.md)),
   numer trzycyfrowy. Zrealizowane przenosi **autor** do `docs/tasks/implemented/` — nie robi tego
   żadna komenda.
2. **`/create-task <temat>`** — zakłada plik zadania: kolejny wolny numer, szkielet z szablonu, krótki
   wywiad (problem, wymagania, wyłączenia) i **dobór zakresu testów** (niżej). Nie ocenia kompletności
   i **nie tworzy ADR-ów** — po utworzeniu przekazuje do `/review-task`.
3. **`/review-task <numer>`** — ocenia kompletność zadania i wykrywa decyzje architektoniczne. Dla każdej
   decyzji **spełniającej kryterium ADR** (niżej) tworzy `docs/adr/ADR-NNN-temat.md` (szablon:
   [`docs/adr/_template.md`](docs/adr/_template.md)) z Kontekstem, Alternatywami i Rekomendacją, ale
   **z pustą sekcją Decyzja** — wypełnia ją autor. Drobne nieścisłości rozstrzyga na miejscu, wpisując
   je do sekcji `## Rozstrzygnięcia` zadania.
4. **`/implement-task <numer>`** — implementuje zadanie. **Zatrzymuje się, jeśli którykolwiek powiązany
   ADR ma pustą sekcję Decyzja.** Respektuje decyzje z ADR-ów, rozstrzygnięcia z zadania oraz **plik
   konwencji powierzchni**, której zadanie dotyka. Uruchamia testy w zadeklarowanym zakresie
   i **raportuje, czego nie uruchomił**.
5. Po zmianach aktualizuj dokumentację wskazaną w sekcji „Zmiany dokumentacji" zadania — w tym **plik
   konwencji powierzchni**, jeśli zadanie ustaliło nowy niezmiennik. Wpis w `CHANGELOG.md` realizuje
   **skill `changelog`** (format keepachangelog 1.0.0 PL, wersjonowanie semantyczne, opis z perspektywy
   użytkownika w czasie przeszłym).
6. **`/review-implementation`** — na koniec sesji: pełny pakiet testów (Krok 1), przegląd wg frameworka,
   testy mutacyjne i security-review. Tu domyka się zakres testów odroczony w zadaniach.

Poza tym: **`/security-audit`** — pełny audyt bezpieczeństwa całego kodu (nie diff), na żądanie.

#### Zakres testów — dobierany do zadania, nie domyślnie pełny

Każde zadanie deklaruje **jeden tier** w sekcji `## Zakres testów` i to on, nie nawyk, ląduje
w kryteriach akceptacji. Powód: pełny pakiet trwa swoje, a im drobniejsze zadania definiujemy, tym
częściej implementacja jest krótsza niż przebieg testów całości.

- **T1 — punktowy**: testy klas nowych i zmienionych
  (`docker compose exec app php artisan test --filter="NazwaKlasy"`). Domyślny dla
  zmian treści, copy, CSS, pojedynczej metody. Pusty **wyłącznie** wtedy, gdy zmiana nie dotyka kodu
  wykonywalnego (sama `docs/**`) — zmiana widoku Blade, klucza tłumaczenia, trasy albo pliku
  konfiguracyjnego **nie jest** pusta.
- **T2 — zależności**: T1 + testy klas i procesów, które z dotkniętych korzystają (wołający, test
  funkcjonalny przepływu). Domyślny, gdy zmiana rusza kontrakt używany gdzie indziej.
- **T3 — pełny pakiet** (`docker compose exec app php artisan test`): fundamenty i wszystko, co leży
  na każdej ścieżce.

**T3 jest obowiązkowy, gdy zmiana dotyka czegokolwiek z tej listy:**

- `bootstrap/app.php` — w Laravelu 12 mieszkają tu middleware, routing i obsługa wyjątków
- `User`, role i uprawnienia Shielda, dowolna klasa w `app/Policies/`
- providery paneli (`AdminPanelProvider`, `OwnerPanelProvider`)
- `phpunit.xml`, `tests/TestCase.php`, `tests/Pest.php`, `tests/Unit/PhpunitConfigInvariantTest.php`
- migracje, `composer.json`, `Dockerfile`, `docker-compose.yml`, `docker/**`

⚠️ **Tier niższy niż T3 to odroczenie, nie zwolnienie** — pełny pakiet nadal ma się wykonać, tylko
**na koniec sesji** (Krok 1 `/review-implementation` albo ręcznie). Dlatego `/implement-task` **zawsze**
raportuje, co uruchomił **i czego nie**; brak tej informacji = podsumowanie niekompletne.

#### ADR czy rozstrzygnięcie w treści zadania

ADR powstaje, gdy spełnione są **wszystkie trzy** warunki: (1) **zasięg** — rozstrzygnięcie wiąże kod
poza tym zadaniem; (2) **koszt odwrócenia** — zmiana po fakcie wymaga migracji danych, przepisania wielu
miejsc albo złamania niezmiennika; (3) **uzasadnienie warte zapamiętania** — za rok ktoś zapyta
„dlaczego tak", a odpowiedź nie wynika z samego kodu.

⚠️ **„Więcej niż jedna sensowna opcja" NIE jest kryterium ADR** — spełnia je prawie każda decyzja.
Anti-sygnały → **rozstrzygnij w treści zadania** (sekcja `## Rozstrzygnięcia`), nie ADR-em: wygląd,
copy, ikona, kolejność w menu, wartość progu, nazwa pola/trasy/kolumny, umiejscowienie jednego
przycisku, wybór między dwoma równoważnymi zapisami tego samego wzorca — wszystko, co odwracasz jedną
linijką.

**Rozstrzygnięcia wiążą `/implement-task` dokładnie tak samo jak decyzje z ADR-ów** — różnią się
wyłącznie zasięgiem i miejscem zapisu, nie mocą.

#### Gdzie ląduje wiedza z zakończonego zadania

Żeby ten plik nie odrósł do rozmiaru, w którym reguły zawsze-obowiązujące toną w sytuacyjnych:

- **Nowy niezmiennik powierzchni → plik w `docs/conventions/`**, nie do `CLAUDE.md`. Do `CLAUDE.md`
  trafia wyłącznie to, co obowiązuje **niezależnie od tematu zadania** (workflow, tiery, model danych,
  bezpieczeństwo, komendy).
- **Wpis opisuje stan obowiązujący, nie przebieg zadania.** Historia („najpierw zrobiliśmy X, pękło,
  potem Y"), pomiary i archeologia zostają w `docs/tasks/NNN-*.md`; do konwencji wchodzi reguła
  + jednozdaniowe „nie wracaj do X", jeśli powrót jest realnym ryzykiem.
- **Reguła unieważniona jest PRZEPISYWANA, nie dopisywana obok korekty.** Nie zostawiaj w pliku wersji
  błędnej razem z „⚠️ nieaktualne od zadania NNN" — czytelnik musi wtedy przyswoić obie. Odwrócenie
  decyzji odnotowuj w ADR-ze (sekcja „Aktualizacja") i w zadaniu, nie w konwencjach.
- **Uzasadnienie zostaje w ADR-ze.** Konwencje niosą niezmiennik + odsyłacz; nie streszczaj ADR-a
  w całości.
- **Miękki limit ~40 KB na plik konwencji** — po przekroczeniu skonsoliduj albo podziel wzdłuż granicy
  tematycznej, zamiast dopisywać kolejną sekcję.

#### Gdzie żyje reszta dokumentacji

- **Dokumentacja operacyjna** — [`docs/operations/`](docs/operations/); dziś
  [`docker.md`](docs/operations/docker.md) (układ sześciu usług, porty, baza, izolacja testów)
  oraz [`obraz-produkcyjny.md`](docs/operations/obraz-produkcyjny.md) (cel `prod`, FrankenPHP).
- **Decyzje architektoniczne** — [`docs/adr/`](docs/adr/).
- **Opisy procesów** — [`docs/processes/`](docs/processes/): jeden przepływ od początku do końca (diagram Mermaid
  + krótki opis dla osób biznesowych + wskazanie kodu). Tylko obszary kluczowe i złożone. **Zadanie, które
  zmienia opisany proces, aktualizuje jego opis** — pozycja w „Zmianach dokumentacji" zadania.
- **Zadania** — [`docs/tasks/`](docs/tasks/), zrealizowane w `docs/tasks/implemented/`.

## Komendy

Środowisko deweloperskie jest skonteneryzowane; host to Windows + PowerShell (podstawowy) lub Bash tool.
Szczegóły: [`docs/operations/docker.md`](docs/operations/docker.md).

```bash
docker compose up --build                      # app 11000 · vite 8173 · mysql 6306 · mailpit 11025
docker compose exec app php artisan migrate    # migracje
docker compose exec app vendor/bin/pint        # formatowanie/lint — przed zakończeniem zadania
docker compose exec app php artisan test                       # pełny pakiet testów (Pest)
docker compose exec app php artisan test --filter="NazwaKlasy" # pojedyncza klasa / metoda
docker build --target prod -t lowiska:prod .   # obraz produkcyjny (FrankenPHP)
```

**Testy** biegną na **Pest 5**. `tests/Pest.php` rozszerza `Tests\TestCase` i dokłada `RefreshTestDatabase`
(`RefreshDatabase` z trybem procesów mutantów, `tests/Concerns/`) całemu katalogowi `Feature`, więc **każdy** test funkcjonalny czyści bazę, do której akurat wskazuje
połączenie.

## Bezpieczeństwo bazy danych — twarda zasada

⚠️ **Nigdy nie uruchamiaj `php artisan migrate:fresh` (ani `migrate:refresh`, `db:wipe`,
`migrate:fresh --seed`, `docker compose down -v`) bez wcześniejszego wprost zapytania użytkownika
i uzyskania zgody** — niezależnie od flag typu `--env=testing` czy `--database=…` i niezależnie od
tego, jak bardzo kontekst wygląda na bezpieczny.

**Testy biegną na MySQL-u, w schemacie `lowiska_test`** ([ADR-001](docs/adr/ADR-001-silnik-bazy-w-pakiecie-testow.md)),
w tym samym kontenerze co baza robocza `lowiska`. Ponieważ `tests/Pest.php` dokłada `RefreshDatabase`
całemu katalogowi `Feature`, **każdy** test funkcjonalny czyści bazę, do której akurat wskazuje
połączenie — dlatego izolacja stoi na **pięciu warstwach naraz**:

1. `phpunit.xml` — komplet `DB_*` z `force="true"`, w tym **`DB_URL` wymuszony pusty**.
2. `docker-compose.yml` — usługi `app`, `queue`, `scheduler` **nie dostają zmiennych `DB_*`** ani
   `env_file`; zmienne z listy `environment:` trafiają do `$_SERVER` i przebiłyby `phpunit.xml`.
3. `tests/TestCase.php` — bramka w `createApplication()` sprawdzająca **rozwiązane** połączenie;
   niezgodność przerywa cały pakiet przez `exit(1)`. Dozwolone wyłącznie `lowiska_test`
   i schematy równoległe `lowiska_test_test_{N}` (jedna funkcja: `tests/Support/TestDatabaseGuard.php`);
   w przebiegu równoległym **druga kontrola** w callbacku `ParallelTesting::setUpTestCase`
   sprawdza schemat faktycznie używany, przed migracjami. Proces zwykły niezrównoleglony czyści
   pozostałe schematy `lowiska_test_test_{N}` (ściśle ten wzorzec) — zadanie 026.
4. `tests/Unit/PhpunitConfigInvariantTest.php` — czerwienieje, gdy ktoś zdejmie `force="true"`.
5. Uprawnienia w bazie — skrypt `docker/mysql/initdb/01-test-schema.sql`.

⚠️ **Nie osłabiaj żadnej z tych warstw pojedynczo** — każda zakłada, że pozostałe działają. W
szczególności nie dopisuj `DB_*` do `environment:` w Compose i nie zdejmuj `force="true"`. Bliźniaczy
projekt PunktySzczepień ma udokumentowaną historię wielokrotnego wyczyszczenia realnej bazy dokładnie
przez brak warstwy drugiej.

⚠️ **Nie wprowadzaj `.env.testing`** — `phpunit.xml` i bramka są jedynym źródłem prawdy o bazie
testowej; kolejny plik z tą samą prawdą to kolejne miejsce cichego rozjazdu.

## Bezpieczeństwo w CI — bramka przed wdrożeniem

`.github/workflows/deploy.yml` ma **dwa joby**: `security` i `deploy` z `needs: [security]`.
Kierunek zależności jest celowy — czerwony krok bezpieczeństwa sprawia, że `deploy` **w ogóle
nie startuje**. Job `security` nie dostaje `id-token: write` ani sekretów chmurowych; nie rozmawia
z GCP.

Trzy warstwy, wszystkie blokujące, opisane w
[`docs/operations/obraz-produkcyjny.md`](docs/operations/obraz-produkcyjny.md):

1. **SCA** — `composer audit --locked` w CI plus `roave/security-advisories` w `require-dev`,
   które blokuje podatną zależność już przy `composer install`/`update`, także lokalnie.
2. **SAST** — PHPStan/Larastan, poziom 5, strategia **„ratchet"**: `phpstan-baseline.neon`
   zamraża istniejące naruszenia, CI czerwienieje **wyłącznie na nowe**.
3. **Sekrety** — gitleaks (pinowana wersja + suma SHA-256) po **pełnej historii** gita, plus
   hook `.githooks/pre-commit` na `--staged`.

⚠️ **Baseline PHPStana zmniejsza się, nigdy nie jest regenerowany hurtem** — regeneracja ukrywa
świeżo wprowadzony błąd razem ze starym długiem.

**Złożoność kognitywna** to reguła PHPStana (`tomasvotruba/cognitive-complexity`), progi **metoda 15 /
klasa 80**. Przekroczenia zastane przy jej włączeniu żyją w osobnym `phpstan-complexity-baseline.neon`
z **dokładną wartością** — ten sam ratchet: wzrost metody lub klasy ponad zamrożoną wartość czerwieni CI
(naprawa = uproszczenie kodu, nie podbicie liczby), spadek daje „not matched” (naprawa = zmniejszenie
wpisu). Migracje są z reguły wyłączone (`phpstan.neon`). Klasy już ponad progiem — m.in.
`PortalCalendar`, `ManageCalendar` — **czerwienią CI przy każdym dołożeniu gałęzi**,
dopóki logika nie zostanie wydzielona. **CRAP** (złożoność × brak pokrycia) jest wyłącznie doradczy:
liczy go `/review-implementation` (Krok 1B, `scripts/crap-report.php`), bez bramki w CI.

⚠️ **PHP 8.4 jest przypięte w CZTERECH miejscach i zmienia się wyłącznie razem** — podniesienie
wersji wymaga zmiany wszystkich naraz **oraz przegenerowania baseline'u**:

| # | Plik | Wpis |
|---|---|---|
| 1 | `Dockerfile` | `php:8.4.29-cli-bookworm`, `dunglas/frankenphp:1.14.2-php8.4.29-trixie` (tagi przypięte co do łatki) i **obie** bramki minimalnej wersji |
| 2 | `composer.json` | `config.platform.php` (dziś `8.4.29`) |
| 3 | `phpstan.neon` | `phpVersion` (dziś `80400`) |
| 4 | `.github/workflows/deploy.yml` | krok `shivammathur/setup-php` |

Powód dla pozycji 2: Composer rozwiązuje zależności wobec wersji PHP **interpretera, na którym
akurat działa**, nie wobec `require.php` — bez `config.platform` lock potrafi zawierać pakiety
niewdrażalne w kontenerze (wywróciło to pierwsze wdrożenie bramki w bliźniaczym projekcie).

⚠️ **`config.platform.php` trzyma PEŁNĄ wersję z łatką (`8.4.29`), nie sam próg `8.4.0`** —
i to jest świadome (zadanie 009). Zaniżony pin nie jest „bezpieczniejszy": blokuje pakiety
wymagające nowszej łatki (`symfony/*` 8.1 wymaga ≥ 8.4.1), więc lock cicho zostaje na starszych
wersjach, których `composer outdated` nie umie wytłumaczyć. Wartość ma odpowiadać temu, co
naprawdę jest w obrazach — **zweryfikuj OBA** przed zmianą, bo pin nad-deklarowany (wyższy niż
obraz) to dokładnie ten scenariusz „pakiety niewdrażalne w kontenerze":

```bash
docker compose exec app php -r 'echo PHP_VERSION;'                    # obraz dev
docker run --rm dunglas/frankenphp:1.14.2-php8.4.29-trixie php -r 'echo PHP_VERSION;' # obraz prod
```

## Konwencje kodu

- Kod i UI po angielsku; dokumentacja po polsku (patrz wyżej).
- **Autoryzacja idzie przez polityki i Shielda, nie przez warunki w widoku ani w zasobie.** Nowy model
  dostaje własną politykę **albo autoryzuje się przez rodzica, gdy nie ma własnego zasobu Filamenta**
  — polityka odpowiada zasobowi, nie modelowi, bo `shield:generate` wyprowadza uprawnienia
  z zarejestrowanych zasobów. Zasób Filamenta nie jest miejscem na regułę dostępu.
  Niezmiennik i droga wyjścia: [`docs/conventions/autoryzacja.md`](docs/conventions/autoryzacja.md) §5.
- **Każde ID i każda właściwość publiczna komponentu to dane od klienta.** Akcje na rekordach:
  pobranie z zakresem widoczności + jawna autoryzacja. Nigdy generyczny setter przyjmujący nazwę
  kolumny od klienta.
- **Logika obliczeniowa i walidacyjna ma jeden dom** — reguła idzie do `app/Rules/`, usługa do
  `app/Services/`, a nie do zasobu Filamenta czy kontrolera. Drugi literał tej samej stałej to defekt.
- ⚠️ **Eager-load wszędzie, gdzie renderujesz relacje po wielu wierszach** — tabele Filamenta nad
  zasobami z relacjami to najczęstsze źródło N+1 w projektach o tym kształcie.
- **Standardowy CRUD Filamenta przekierowuje po utworzeniu rekordu na listę zasobu, nie na widok
  edycji** — nadpisaniem `getRedirectUrl()` na stronie `Create*`, wzorem
  `LongTermPermitResource\Pages\CreateLongTermPermit` (zadanie 011). Domyślne zachowanie Filamenta
  (przejście do edycji) jest zbędnym krokiem pośrednim dla typowego CRUD-u w tym projekcie.
  Odstępstwo od tej reguły wymaga świadomej decyzji zapisanej w treści zadania — patrz
  `docs/conventions/panel-admina.md` po listę dzisiejszych wyjątków.
- **Relacje Eloquenta deklaruj z generykami** (`@return HasMany<Position, $this>`). Bez nich
  Larastan nie rozwija typu, więc wywołanie scope'a na relacji (`->positions()->isActive()`)
  zgłasza się jako nieistniejąca metoda i ląduje w baseline — z generykami znika u źródła.
  Tą drogą zadanie 012 zdjęło z baseline'u cztery błędy; sięgaj po nią, zanim dopiszesz wpis.
- Nowa decyzja architektoniczna (wybór biblioteki/wzorca) → ADR wg kryterium wyżej, nie milcząco w kodzie.

⛏️ **Do uzupełnienia:** konwencje wynikające z realnych decyzji tego projektu — nazewnictwo, granica
między `Helper` a usługą, sposób obsługi słowników (`Country`/`State`/`Currency`), reguła widoczności
danych właściciela. Każda z nich powinna trafić do właściwego pliku w `docs/conventions/`, nie tutaj.
