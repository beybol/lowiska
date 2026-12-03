# 054 — Właściciel łowiska podąża za właścicielem firmy

## Opis problemu

Na stagingu admin nie może utworzyć łowiska w `/admin/fisheries/create`. Flare (projekt Łowiska staging,
błąd #9527406, 29.10.2026, 4 wystąpienia) zgłasza:

```
SQLSTATE[HY000]: General error: 1364 Field 'name' doesn't have a default value
(SQL: insert into `companies` (`user_id`, `updated_at`, `created_at`) values (2, …))
CreateFishery::handleRecordCreation, CreateFishery.php:227
```

Przyczyny są trzy i są ze sobą powiązane:

1. **`CreateFishery::handleRecordCreation()` nie rozróżnia paneli.** Formularz w panelu admina jest płaski
   (`parent::form()`, z `company_id` z pełnej listy firm), ale zapis zawsze liczy `$wantsNewCompany`
   z `ownerHasCompanies()`, czyli z firm **zalogowanego** użytkownika. Admin bez własnych firm trafia
   w gałąź „nowa firma” i kod wstawia pusty rekord `Company`. Admin, który ma własną firmę, zapisałby
   łowisko, ale wybrana firma by przepadła.
2. **Łowisko utworzone przez admina byłoby niewidoczne dla operatora.** Własność łowiska wyznacza
   `fisheries.user_id`: `Fishery::forCurrentUser()`, `FisheryAccess`, `FisheryPolicy`. W formularzu admina
   `user_id` to zablokowane pole „Fishery entered by” z wartością domyślną `auth()->id()`, czyli id admina,
   a nie operatora, do którego należy wybrana firma.
3. **Admin nie może przypisać firmy operatorowi.** W `CompanyResource` pole „Company entered by” jest
   zablokowane, a `CreateCompany::mutateFormDataBeforeCreate()` zawsze ustawia `user_id` na zalogowanego
   użytkownika. Firma założona przez admina należy więc do admina i nie da się jej przepiąć.

Żaden test nie obejmuje tworzenia łowiska z panelu admina. Wszystkie testy `CreateFishery` biegną
w panelu właściciela.

## Wymagania

- **Niezmiennik: `fisheries.user_id` = `companies.user_id` firmy łowiska.** Właściciel łowiska to zawsze
  właściciel jego firmy.
  - Reguła żyje w **modelu `Fishery`**: hak `static::saving` w `Fishery::booted()`, obok istniejącego
    `creating` (R5). Działa na każdej ścieżce zapisu: admin, kreator właściciela, seedery, fabryki, kod.
  - Wartość pochodzi z firmy odczytanej z bazy po `company_id`. `user_id` przysłany od klienta nie ma
    wpływu na wynik.
  - Łowisko bez firmy (`company_id = NULL`, np. po usunięciu firmy, bo FK ma `set null`) zachowuje
    swój dotychczasowy `user_id` (R6).
- **Zmiana firmy łowiska** (admin w edycji) zmienia `fisheries.user_id` na właściciela nowej firmy.
- **Zmiana właściciela firmy** (`companies.user_id`) przepina `user_id` wszystkich łowisk tej firmy,
  **łącznie z usuniętymi miękko** (R3).
  - Hak `static::updated` w `Company::booted()`, gdy zmienił się `user_id` (R5). `Company` dostaje relację
    `fisheries()` z generykami (`@return HasMany<Fishery, $this>`).
  - Przepięcie idzie przez modele (`save()` na każdym łowisku), nie przez masowy `UPDATE`, żeby każda
    zmiana trafiła do dziennika `LogsActivity` łowiska.
  - Status weryfikacji firmy (`is_verified`) się nie zmienia (R4).
- **Tworzenie łowiska przez admina** (`/admin/fisheries/create`): admin wybiera **dowolną** firmę
  (dzisiejsza pełna lista w `FisheryResource::companyField()`) i łowisko zapisuje się przy niej.
  W panelu admina nie powstaje żadna nowa firma. Gałąź „nowa firma” w `handleRecordCreation()` działa
  wyłącznie w kreatorze panelu właściciela.
- **Admin wybiera właściciela firmy** w `CompanyResource` (tworzenie i edycja):
  - pole `user_id` jest edytowalne dla admina, **wymagane i bez wartości domyślnej** (R2);
  - lista obejmuje wyłącznie użytkowników z rolą `owner`, z wyszukiwaniem po nazwie i e-mailu (R1).
    Zadanie nie nadaje ról;
  - w panelu właściciela pole pozostaje ukryte, a firma należy do zalogowanego operatora, jak dziś;
  - `CreateCompany::mutateFormDataBeforeCreate()` ustawia `user_id` na zalogowanego użytkownika
    **tylko w panelu właściciela**.
- **Pole właściciela w formularzu łowiska** (panel admina) jest tylko do odczytu: w tworzeniu ukryte,
  bo właściciel wynika z wybranej firmy, a w edycji zablokowane i pokazuje bieżącego właściciela (R7).
  Znika wartość domyślna `auth()->id()`.
- **Podpisy pól:** „Fishery entered by” (formularz `FisheryResource` i wpis w `ManageFishery`) oraz
  „Company entered by” (`CompanyResource`) zmieniają się na **„Owner”** (PL: „Właściciel”). Klucze
  w `lang/*.json` trzeba poprawić.
  - Informacja „kto faktycznie wprowadził rekord” **nie dostaje nowej kolumny**. Odtwarza się ją
    z dziennika: `causer` wpisu `created` (`Fishery` i `Company` mają `LogsActivity`
    z `logOnly($this->fillable)`, a `user_id` i `company_id` są w `$fillable`).
- **Łowisko utworzone przez admina dla firmy operatora jest widoczne dla tego operatora** w `/owner`:
  pojawia się na liście i polityka pozwala je otworzyć.
- **Fabryki** (R8): `FisheryFactory::forUser($user)` zakłada łowisko przy firmie należącej do `$user`
  (`Company::factory()->forUser($user)`), a domyślna definicja wyprowadza `user_id` z firmy. Inaczej
  reguła z modelu przepisze właściciela łowisk z fabryki na właściciela przypadkowej firmy.

## Kryteria akceptacji

- [ ] Admin bez własnej firmy tworzy w `/admin` łowisko dla firmy innego użytkownika. Zapis się udaje,
      łowisko ma wybrane `company_id`, a `user_id` jest równy `company.user_id`. Nie powstaje nowy rekord
      `Company`.
- [ ] Operator, właściciel tej firmy, widzi to łowisko na liście w `/owner` i może otworzyć jego stronę
      zarządzania.
- [ ] Zmiana firmy łowiska przez admina zmienia `fisheries.user_id` na właściciela nowej firmy, a dziennik
      łowiska zawiera tę zmianę.
- [ ] Zmiana właściciela firmy przez admina przepina `user_id` wszystkich jej łowisk, także usuniętych
      miękko, a dziennik każdego z nich zawiera tę zmianę. `is_verified` firmy się nie zmienia.
- [ ] `user_id` przysłany w danych formularza łowiska, różny od `company.user_id`, zostaje zignorowany.
- [ ] Lista właścicieli w formularzu firmy (admin) zawiera tylko użytkowników z rolą `owner`. Zapis bez
      wybranego właściciela kończy się błędem walidacji.
- [ ] Kreator właściciela działa bez zmian: nowa firma i łowisko należą do zalogowanego operatora,
      a wybór istniejącej firmy zapisuje łowisko przy niej.
- [ ] Podpisy „Owner”/„Właściciel” są w formularzu łowiska, na stronie `ManageFishery` i w formularzu firmy.
- [ ] Testy z sekcji „Zakres testów” są zielone. **Pełny pakiet jest odroczony** na koniec sesji
      (`/review-implementation`, Krok 1).
- [ ] `vendor/bin/pint` bez zmian i PHPStan bez nowych wpisów w baseline.

## Zakres testów

- **Tier:** T2 — zależności
- **Uruchamiamy:** `docker compose exec app php artisan test --filter="FisheryOwnershipTest|FisheryWizardTest|FisheryWizardEntryPointsTest|FisheryAccessTest|AdminPanelTest|OwnerPanelTest"`
- **Uzasadnienie:** zmiana rusza kontrakt „kto jest właścicielem łowiska”, na którym stoi widoczność w panelu
  właściciela (`FisheryAccess`, `forCurrentUser`, polityki), więc oprócz nowego testu
  (`FisheryOwnershipTest`, nazwa robocza) uruchamiamy testy kreatora, dostępu do łowisk i granic paneli.
  Nie ma wyzwalaczy T3: nie zmieniamy `User`, polityk, ról Shielda, providerów paneli ani migracji.
  ⚠️ **Świadomie przyjęte ryzyko** (decyzja autora przy `/review-task`): zmiana `FisheryFactory`
  (R8) leży pod ok. 120 wywołaniami w testach. Pęknięcia poza filtrem wyjdą dopiero w pełnym pakiecie
  na koniec sesji.

## Zakres wyłączeń

- **Korekta istniejących danych** (łowiska z `fisheries.user_id` ≠ `companies.user_id`, np. na stagingu):
  autor wykonuje ją ręcznie, poza zadaniem. Zadanie nie zawiera migracji danych.
- Nowa kolumna „kto wprowadził”: zastępuje ją dziennik zmian.
- Zakładanie nowej firmy przez admina z poziomu formularza łowiska. Admin zakłada firmę w `CompanyResource`,
  a potem tworzy dla niej łowisko.
- Nadawanie ról z formularza firmy. Lista właścicieli obejmuje tylko konta, które rolę `owner` już mają.
- Zmiany polityk i zakresów (`FisheryPolicy`, `forCurrentUser`, `FisheryAccess`). Własność nadal wyznacza
  `fisheries.user_id`, zmienia się tylko sposób jego ustalania.

## Zmiany dokumentacji

- [ ] `docs/conventions/autoryzacja.md` — niezmiennik: właściciel łowiska = właściciel firmy (`fisheries.user_id`
      liczone w `Fishery::booted()` z `companies.user_id`, przepinane przy zmianie właściciela firmy).
      Nie ustawiaj `user_id` łowiska ręcznie, bo i tak zostanie nadpisany.
- [ ] `docs/conventions/panel-admina.md` — admin wybiera właściciela firmy (tylko rola `owner`); tworzenie
      łowiska w `/admin` nie zakłada firmy; pole właściciela łowiska tylko do odczytu.
- [ ] `docs/conventions/dziennik-zmian.md` — „kto wprowadził” odtwarzane z `causer` wpisu `created`; przepięcie
      łowisk idzie przez modele, żeby trafiło do dziennika.
- [ ] `docs/conventions/panel-wlasciciela.md` — sprawdzić, czy opis kreatora (gałąź „nowa firma”) wymaga
      doprecyzowania.
- [ ] `CHANGELOG.md` — wpis w changelogu (naprawa tworzenia łowiska przez admina, wybór właściciela firmy).

## Ograniczenia techniczne

- Laravel 13, Filament 5, PHP 8.4. Konwencje do przeczytania przed implementacją: `panel-admina.md`,
  `panel-wlasciciela.md`, `autoryzacja.md`, `dziennik-zmian.md`.
- Pola `disabled()` w Filamencie nie są dehydratowane. Wartości `user_id` nie wolno opierać na stanie
  formularza łowiska; źródłem jest firma z bazy.
- `company_id` w formularzu to dane od klienta. W panelu właściciela musi nadal być zawężone do firm
  zalogowanego operatora (`companyField()`, walidacja), żeby operator nie przypisał łowiska do cudzej firmy,
  a przez to cudzemu właścicielowi. Po tym zadaniu taka podmiana dawałaby łowisko obcemu właścicielowi,
  więc test podmiany `company_id` w kreatorze na cudzą firmę jest obowiązkowy.
- Warunek gałęzi „nowa firma” w `handleRecordCreation()` to decyzja o przepływie kreatora, więc pyta
  `FisheryAccess::isOwnerPanel()` (`autoryzacja.md` §4: `isOwnerPanel()` służy do gałęzi kreatora,
  zawężenie danych pyta `! isAdminPanel()`).
- Hak `saving` w `Fishery` nie zależy od panelu ani od `auth()`, więc działa też w kolejce, konsoli i seederach.

## Rozstrzygnięcia

*Ustalone przy `/review-task` 30.10.2026.*

- **R1: lista właścicieli firmy (admin) to wyłącznie użytkownicy z rolą `owner`**, z wyszukiwaniem po nazwie
  i e-mailu. Każda ścieżka rejestracji już nadaje tę rolę, więc lista obejmuje praktycznie wszystkich
  zarejestrowanych, a zadanie nie wprowadza nadawania ról z nowego miejsca (decyzja autora).
- **R2: właściciel firmy zakładanej przez admina jest wymagany i nie ma wartości domyślnej.** Wartość
  domyślna „zalogowany admin” odtwarzałaby błąd, który to zadanie naprawia (rozstrzygnięcie przeglądu).
- **R3: zmiana właściciela firmy przepina też łowiska usunięte miękko.** Niezmiennik obowiązuje bez wyjątków,
  a przywrócone łowisko nie wraca do poprzedniego właściciela (decyzja autora).
- **R4: `is_verified` firmy nie zmienia się przy zmianie właściciela.** Weryfikacja dotyczy firmy (danych,
  rachunku), nie osoby, a admin może ją wyłączyć ręcznie w tym samym formularzu (decyzja autora).
- **R5: reguła jako haki w `booted()` modeli** (`Fishery::saving`, `Company::updated`), nie jako observer.
  Projekt nie ma katalogu `app/Observers`, a hooki w `booted()` to istniejący wzorzec (`Fishery`, `User`
  i siedem innych modeli) (rozstrzygnięcie przeglądu).
- **R6: łowisko bez firmy zachowuje dotychczasowy `user_id`.** `company_id` jest nullable z `set null`,
  więc usunięcie firmy nie może zabrać łowiska właścicielowi (rozstrzygnięcie przeglądu).
- **R7: pole właściciela łowiska w panelu admina jest tylko informacyjne:** w tworzeniu ukryte, w edycji
  zablokowane. Właściciel wynika z firmy, więc edytowalne pole kłamałoby (rozstrzygnięcie przeglądu).
- **R8: `FisheryFactory::forUser()` zakłada firmę tego samego użytkownika, a definicja domyślna wyprowadza
  `user_id` z firmy.** Bez tego hak z R5 przepisze łowiska testowe na właściciela przypadkowej firmy
  (rozstrzygnięcie przeglądu).
- **Tier zostaje T2** mimo zmiany fabryki: decyzja autora, ryzyko opisane w „Zakresie testów”.

## Powiązane ADR-y

- Brak. Sprawdzony kandydat: „własność łowiska jako kolumna synchronizowana z firmą”. Zasięg poza zadaniem
  i uzasadnienie wartne zapamiętania są spełnione, ale koszt odwrócenia nie: hak można zdjąć bez migracji
  danych, a kolumna i polityki zostają bez zmian. Niezmiennik trafia do `autoryzacja.md`.
