# TODO

Rzeczy odłożone świadomie — z powodem i momentem, w którym wracamy. To **nie jest** backlog zadań
(te żyją w [`docs/tasks/`](docs/tasks/)), tylko lista pozycji czekających na warunek zewnętrzny.

---

## ~~Po upgrade do Laravel 13 + najnowszego Filamenta~~ — ZAŁATWIONE (2026-08-16)

### ~~Drugi składnik uwierzytelniania w panelu `/owner`~~

**Zamknięte w zadaniu 012**, po tym jak audyt bezpieczeństwa wykazał, że warunek odroczenia
(„po upgrade do Laravel 13 + najnowszego Filamenta") **spełnił się zadaniem 009**, a pozycja
nie została podjęta. `TwoFactorMiddleware::class` jest teraz w stosie obu paneli.

⚠️ **Ostrzeżenie z tej pozycji sprawdziło się co do joty** i warto je zapamiętać: ustawienie
bezpieczeństwa dodane do jednego panelu i niedodane do drugiego przetrwało tu **dwa** zadania
i trzy tury przeglądu kodu — wyłapał je dopiero audyt czytający konfigurację paneli obok siebie.
Odroczenie z warunkiem zewnętrznym wymaga sprawdzenia tego warunku przy każdym większym
upgradzie, inaczej zamienia się w ciche zaniechanie.

Przy okazji audytu naprawiono dwie pokrewne dziury tej samej klasy: logowanie społecznościowe
pomijało 2FA w całości, a `MakeAdmin` ustawiało hasło równe adresowi e-mail. Szczegóły:
`docs/tasks/012-poprawki-panelu-wlasciciela-po-laravel-13.md` §20.

---

## Przed pierwszym wdrożeniem produkcyjnym

### ~~Hasło konta administratora i wymuszone 2FA dla `is_admin`~~ — NIEAKTUALNE (2026-10-16)

Pozycja opierała się na błędnych założeniach i nie ma tu nic do zrobienia:

- **2FA działa od pierwszego logowania.** Kod jest generowany przy samym logowaniu
  (`Login`, `AuthenticatedSessionController`, `SocialAuthController`), więc świeże konto admina
  ma drugi składnik już przy pierwszym wejściu — pusty `two_factor_code` przed logowaniem
  niczego nie otwiera.
- **Wdrożenie nie zakłada admina.** `deploy.yml` nie uruchamia `MakeAdmin` (`ADMIN_EMAIL` to
  wyłącznie adres kontaktowy w konfiguracji); admina zakłada się ręcznie, na produkcji
  z `--password`.

Hasła zakładanego konta pilnuje `tests/Feature/MakeAdminCommandTest.php`.

---

## Do rozstrzygnięcia — zakres obowiązywania 2FA

### Czy właściciel może sobie wyłączyć drugi składnik?

**Stan dziś:** drugi składnik jest **bezwarunkowy dla wszystkich** — `TwoFactorMiddleware`
stoi w stosie obu paneli (`/admin` i `/owner`, zadanie 012 §20), a `Login::authenticate()`
generuje kod przy każdym logowaniu hasłem i przez dostawcę społecznościowego. Nie ma
przełącznika ani po stronie konta, ani po stronie roli.

**Założenie wstępne (do potwierdzenia analizą):** konta z `is_admin = 1` **muszą** mieć 2FA
włączone bez możliwości wyłączenia; właściciel łowiska **być może** będzie mógł je sobie
wyłączyć.

**Dlaczego to wymaga analizy, a nie decyzji z marszu:**

- **Sesja jest wspólna (guard `web`).** Administrator ma dostęp do panelu właściciela
  (pilnuje tego `OwnerPanelTest`), więc „wyłączone dla ownera" nie może oznaczać „wyłączone
  dla sesji" — inaczej administrator z rolą `owner` obchodziłby własne wymuszenie. To jest
  dokładnie ten kształt błędu, który zadanie 012 właśnie naprawiało.
- **`TwoFactorMiddleware` nie zna pojęcia „ta sesja przeszła drugi składnik"** — traktuje
  *obecność* `two_factor_code` jako *oczekujące wyzwanie*, a jego brak jako „przepuść".
  Dodanie opcji wyłączenia bez zmiany tego modelu da flagę, której nie da się bezpiecznie
  odróżnić od stanu spoczynkowego.
- **Właściciel obraca pieniędzmi** — sprzedaje pozwolenia i przyjmuje rezerwacje, a jego konto
  trzyma numer rachunku (`Fishery::bank_account_number`). Wyłączalne 2FA to decyzja produktowa
  o akceptowanym ryzyku, nie wygoda UI.
- **Filament 5 ma natywne MFA** (`->multiFactorAuthentication(...)`, konfigurowane per panel).
  Zanim dołożymy własny przełącznik do własnego middleware'u, warto sprawdzić, czy natywny
  mechanizm nie rozwiązuje tego lepiej — łącznie z aplikacjami TOTP zamiast kodu na e-mail.

**Kandydat na ADR**, jeśli analiza potwierdzi, że wybór wiąże kod poza jednym zadaniem
(model „sesja przeszła 2FA", miejsce przechowywania flagi, granica ról).

**Powiązane:** wymuszone 2FA dla `is_admin` z pozycji „Przed pierwszym wdrożeniem produkcyjnym"
wyżej — te dwie rzeczy trzeba rozstrzygnąć razem, bo opisują dwie strony tej samej reguły.

---

## Edycja profilu w panelach — zmiana własnego hasła

**Stan dziś:** ani `/admin`, ani `/owner` nie ma strony profilu. Zmiana własnego hasła jest
możliwa **wyłącznie** przez Breeze (`/profile`, poza panelami) albo przez `UserResource`
w panelu administratora — czyli użytkownik z rolą `owner` **nie ma jak zmienić sobie hasła
z panelu, w którym pracuje**, a administrator robi to przez formularz zarządzania cudzymi
kontami.

**Co jest potrzebne:**

- Strona profilu w obu panelach: zmiana hasła (z potwierdzeniem obecnego), dane kontaktowe,
  docelowo przełącznik 2FA — jeśli rozstrzygnięcie wyżej na to pozwoli.
- Filament ma to wbudowane (`->profile()` na panelu); do sprawdzenia, czy domyślna strona
  wystarczy, czy potrzebna jest własna (projekt ma `surname`, `country_id`, `phone` poza
  standardowym zestawem).

**Dlaczego to nie jest kosmetyka:** dopóki nie ma tej strony, „wymuszona zmiana hasła przy
pierwszym logowaniu" z pozycji o wdrożeniu produkcyjnym **nie ma gdzie się wydarzyć**.
Te dwie pozycje są od siebie zależne — profil jest warunkiem koniecznym tamtej.

⚠️ Przy okazji: `UserResource` pozwala administratorowi ustawić hasło dowolnego konta bez
podania obecnego. To jest w porządku dla zarządzania cudzymi kontami, ale **nie** jest
wzorcem do skopiowania na stronę profilu — tam obecne hasło musi być wymagane.

---

## `Role` bez własnej tablicy uprawnień w `createSuperAdmin()`

**Stan dziś:** [`tests/TestCase.php`](tests/TestCase.php) trzyma osobną tablicę uprawnień per
zasób (`$companyPermissions`, `$fisheryPermissions`, … `$currencyPermissions`), które
`createSuperAdmin()` tworzy przez `Permission::firstOrCreate()` przed przypisaniem ich do roli
super admina. `RolePolicy` sprawdza uprawnienia `view_any:role`, `view:role`, `create:role`,
`update:role`, `delete:role`, `delete_any:role` (zasób `Role` z `filament-shield`) — ale w
`TestCase.php` nie ma odpowiadającej im `$rolePermissions`, więc nic ich nie tworzy jawnie
przed testami.

**Dlaczego to odnotowujemy:** to dokładnie ten sam wzorzec, co brakujące `$currencyPermissions`
naprawione w [zadaniu 011](docs/tasks/implemented/011-redirect-po-utworzeniu-rekordu-na-liste.md)
— zasób ma politykę i (przez `filament-shield`) zasób administracyjny, ale nikt nie dopisał go do
listy w `createSuperAdmin()`. Tam problem ujawnił się dopiero przy pisaniu testu sprawdzającego
konkretne zachowanie zasobu; tu żaden istniejący test nie zarządza rolami jako super admin, więc
luka jest dziś niewidoczna. Zgłoszone przez użytkownika 2026-08-16 przy okazji przeglądu zadania
011.

**Dlaczego nie naprawiamy teraz:** nic dziś nie psuje — brak testu, który by to ujawnił, więc nie
ma czerwonego testu prowadzącego naprawę, a dodanie samej tablicy „na zapas" bez testu
wymuszającego jej użycie byłoby zgadywaniem, czy nazwy uprawnień (`role` vs `roles` — do
sprawdzenia względem `config/permission.php`) są aktualne.

**Warunek powrotu:** pierwszy test lub zadanie dotykające zarządzania rolami w panelu admina
(np. zasób `RoleResource` z `filament-shield`) jako super admin — wtedy dopisać
`$rolePermissions` do `createSuperAdmin()` tym samym wzorcem co pozostałe zasoby.

---

## Cykliczne wygaszanie obiektów po końcu ich okresu ważności

**Co:** zadanie uruchamiane cyklicznie (harmonogram Laravela, wzorem `reservations:expire`
w `routes/console.php`), które ustawia `is_active = false` na obiektach, których okres ważności
minął. Pierwszy przypadek: **rodzaj pozwolenia długookresowego po końcu sezonu**
(`long_term_permits.valid_to` w przeszłości). To samo zadanie ma objąć **inne obiekty o tej
charakterystyce** (flaga aktywności + data końca ważności), zamiast osobnej komendy dla każdego.

**Dlaczego odłożone:** zadanie 057 (R4) świadomie zostawiło aktywność pozwolenia wyłącznie ręczną —
o tym, czy pozwolenie da się kupić po sezonie, rozstrzygnie zakup (etap 4.2). Decyzja autora
z 2026-12-03.

**Do ustalenia przy podjęciu:**
- lista obiektów objętych regułą (dziś: pozwolenia długookresowe; sprawdzić pozostałe modele
  z `is_active` i datą końca);
- jedno źródło reguły „okres minął" dla wszystkich obiektów (np. interfejs/kontrakt modelu
  zamiast warunku przeklejanego per model) — `CLAUDE.md`: logika ma jeden dom;
- strefa czasowa „końca dnia" (łowisko ma własną `timezone`) i pora uruchomienia;
- wpis w dzienniku zmian przy automatycznej zmianie (przez `save()` na modelu, nie masowy `UPDATE`
  — `dziennik-zmian.md` §7, ten sam powód co przy przepięciu łowisk);
- czy ręczne włączenie pozwolenia po sezonie ma być potem blokowane.

**Warunek powrotu:** zadanie zakupu pozwoleń (etap 4.2) albo wcześniejsza potrzeba operatora.

---

## Blokada rezerwacji z konta, które ma już pobyt w pokrywającym się terminie

**Stan dziś:** z jednego konta wędkarza da się kupić online **kilka pobytów w tym samym terminie**
— na różnych stanowiskach tego samego łowiska i na stanowiskach innych łowisk. Ścieżka zapisu
(`ReservationBooking::hold()` / `write()`) pilnuje zajętości **stanowiska**
(`PositionAvailability::isOccupied()`), pojemności i limitów usług, ale nie pyta o pozostałe pobyty
tego samego wędkarza; słownik odmów `BookingProblem` nie ma takiego powodu. Zauważone 2026-12-08
w testach ręcznych po zadaniu 080.

**Co:** odmowa rezerwacji (zakupu online), gdy konto ma już rezerwację pokrywającą się z wybranym
terminem — niezależnie od stanowiska i łowiska.

**Do ustalenia przy podjęciu:**
- zasięg: konto (`user_id` relacji `linked`) we wszystkich łowiskach portalu, czy osobno w obrębie
  łowiska albo organizacji (`OrganizationAngler`, ADR-034);
- co liczy się jako „już ma": rezerwacje opłacone, oczekujące na potwierdzenie, wpisane przez operatora
  dla powiązanego wędkarza, pozycje własnego zamówienia w toku (blokada do płatności — dziś nowe
  zamówienie konta zastępuje poprzednie, więc samo ze sobą kolidować nie powinno);
- definicja pokrywania się w modelu połówek doby: wyjazd z jednego pobytu i przyjazd na drugi tego
  samego dnia to nie kolizja (`dostepnosc.md`);
- czy istnieje uprawniony przypadek „drugie stanowisko obok dla osób towarzyszących" i jak go
  wtedy obsłużyć (wyjątek, rezerwacja przez operatora, osobny wariant zakupu);
- czy reguła obowiązuje też operatora w panelu (twarda odmowa, ostrzeżenie czy wyjątek z powodem,
  wzorem istniejących `*ReasonRequired`);
- dom reguły: jedno miejsce w ścieżce zapisu (`app/Services/Booking/**`), nowy powód
  w `BookingProblem` — nie warunek w widoku ani w komponencie Livewire;
- gdzie wędkarz dowiaduje się o odmowie: już w panelu zaznaczenia kalendarza i w konfiguratorze,
  a nie dopiero po „Dalej" (`strona-publiczna.md` §6, §12), oraz treść komunikatu z odsyłaczem
  do kolidującej rezerwacji w „Moje rezerwacje";
- ponowne sprawdzenie w chwili realizacji zamówienia (`paid`), bo między blokadą a płatnością
  operator może wpisać wędkarzowi rezerwację ręcznie (`zakup-online.md`).

**Warunek powrotu:** najbliższe zadanie na ścieżce zakupu online — to kandydat na `/create-task`,
nie pozycja czekająca na warunek zewnętrzny; najpóźniej przed uruchomieniem prawdziwego operatora
płatności, bo podwójny zakup oznacza wtedy realny zwrot pieniędzy.

## Wiersz kalendarza w konfiguratorze liczy się dla liczby łowiących kalendarza, nie konfiguratora

**Stan dziś:** kalendarz portalu rozpoznaje liczbę łowiących w zakresie swojego przełącznika
(`PortalCalendar::maxAnglers()`): największa pojemność `max_anglers` stanowisk w sprzedaży, a stanowisko
bez limitu podnosi granicę tylko do 2. Konfigurator rezerwacji przyjmuje obsadę do pojemności stanowiska
(`max_anglers ?? max_people`). Dla stanowiska bez `max_anglers` i obsady większej niż 2:

- wiersz tygodnia w konfiguratorze (`Orders\StayPurchaseCalendar`) liczy komórki i wybieralność dób jak
  dla 1 łowiącego — przy cenniku z warunkiem liczby łowiących (`PriceRule::anglers_count`, porównanie
  przez równość) doba z ceną dla obsady konfiguratora może być w wierszu niewybieralna i odwrotnie;
- „Zmień termin" otwiera kalendarz strony łowiska z 1 łowiącym zamiast z obsadą konfiguratora.

Kupić da się poprawnie — o cenie i sprzedawalności rozstrzyga `StayConfiguration` i zapis zamówienia;
rozjeżdża się tylko wygoda zmiany terminu w miejscu. Zauważone 2026-12-08 w przeglądzie zadania 080.

**Co:** jedna liczba łowiących dla konfiguratora i jego wiersza kalendarza, także ponad zakres
przełącznika kalendarza strony.

**Do ustalenia przy podjęciu:**
- zakres przełącznika łowiących dla stanowisk bez `max_anglers`: zostaje 1–2, sięga `max_people`,
  czy ma własną granicę — to decyzja o wyglądzie kalendarza strony łowiska, nie tylko konfiguratora;
- czy wiersz konfiguratora ma dostać obsadę wprost (poza przełącznikiem kalendarza), czy przez
  poszerzony zakres przełącznika;
- `PortalCalendar` stoi na ratchecie złożoności kognitywnej (klasa 123) — zmiana wymaga wydzielenia
  logiki, nie dołożenia gałęzi.

**Warunek powrotu:** pierwsze łowisko ze stanowiskiem bez limitu łowiących i cennikiem zależnym od
liczby łowiących albo najbliższe zadanie ruszające `PortalCalendar`.
