# 056 — Właściciel jako organizacja

## Opis problemu

Dziś właścicielem łowiska i firmy jest **konto użytkownika**: `fisheries.user_id` i `companies.user_id`
(niezmiennik z zadania 054: właściciel łowiska = właściciel jego firmy). Własność sprawdza się przez
`user_id` w ośmiu politykach (`FisheryPolicy`, `CompanyPolicy`, `PositionPolicy`, `PositionGroupPolicy`,
`AdditionalServicePolicy`, `AvailabilityBlockPolicy`, `LongTermPermitPolicy`, `ReservationPolicy`),
w `FisheryAccess`, w zakresach `forCurrentUser()` (`Fishery`, `Company`), w kreatorze łowiska
i w zasobach `FisheryResource`, `CompanyResource`.

Etap 4 (pozwolenia długookresowe, [ROADMAPA.md](../../project/ROADMAPA.md)) dokłada byty należące do
właściciela, a nie do jednego łowiska: rodzaj pozwolenia obejmujący kilka łowisk (zadanie 057,
ADR-031) i wędkarzy widocznych we wszystkich łowiskach właściciela (etap 4.2). Jednocześnie konto
jednej osoby nie powinno być właścicielem łowisk stowarzyszenia, którego zarząd się zmienia, a w
przyszłości właściciel da dostęp pracownikom. Każda tabela kluczowana `user_id` dodana teraz to
kolejne miejsce do migracji przy późniejszym refaktorze — dlatego właściciel jako osobny byt powstaje
przed zadaniami etapu 4, które go potrzebują ([ADR-030](../../adr/ADR-030-wlasciciel-jako-byt.md)).

## Wymagania

- **Nowy byt `Organization`** (właściciel łowisk) — dziś wyłącznie klucz techniczny, bez nazwy i bez UI.
  - Tabela `organizations` (identyfikator, znaczniki czasu).
  - Tabela członkostwa `organization_user` (`organization_id`, `user_id`, `role`), unikalna para.
    Jedyna dziś rola: `owner`. Pole roli istnieje, żeby pracownicy doszli później bez zmiany kluczy.
  - Użytkownik należy dziś do najwyżej jednej organizacji, a organizacja ma dokładnie jednego
    użytkownika z rolą `owner` — ale **tylko ścieżki tworzenia** zakładają jedną organizację; model
    danych i sprawdzenie dostępu działają dla wielu (R5).
  - Rola członkostwa to inne pojęcie niż rola Shielda `owner` (R4).
- **`organization_id` w `fisheries` i `companies`** zastępuje `user_id` jako klucz własności;
  kolumny `fisheries.user_id` i `companies.user_id` **znikają** razem z relacjami `Fishery::user()`,
  `Company::user()` i `User::companies()` (R3).
  - Niezmiennik z zadania 054 przechodzi na organizację: łowisko należy do organizacji swojej firmy.
    Reguła zostaje w haku modelu `Fishery` (jedno miejsce, każda ścieżka zapisu); propagacja przy
    zmianie właściciela firmy (`Company::booted()`) — analogicznie.
- **Jedno miejsce odpowiedzi na pytanie „czy użytkownik ma dostęp do organizacji”** — polityki,
  `FisheryAccess` i zakresy `forCurrentUser()` korzystają z niego zamiast porównywać `user_id`.
  Administrator (`is_admin`) zostaje poza zawężeniem jak dziś. Kształt — R6.
- **Kontrola duplikatu firmy** (`SharedFormComponents`, komunikaty „You have already entered the
  company.” / „…entered by another person”) porównuje organizację firmy z organizacjami użytkownika,
  nie `company->user`.
- **Tworzenie organizacji:**
  - operator zakładający pierwszą firmę (panel właściciela, `CreateCompany`) dostaje organizację,
    jeśli jej nie ma;
  - w panelu admina organizację łowiska wyznacza wybrana firma (spójnie z zadaniem 054);
  - w panelu admina pole „Owner” firmy zostaje listą kont z rolą `owner`; zapis ustawia
    `organization_id` na organizację wybranego konta, zakładając ją, gdy konto jej nie ma (R7);
  - wszystkie ścieżki korzystają z jednej usługi wyznaczającej organizację konta (R6).
- **Migracja danych:** jedna organizacja dla każdego użytkownika, który ma łowisko albo firmę;
  członkostwo z rolą `owner`; `organization_id` wypełnione w łowiskach i firmach (także usuniętych
  miękko).
  - Firma dostaje organizację swojego `companies.user_id`.
  - **Łowisko z firmą dostaje organizację firmy, nie swojego `fisheries.user_id`** — migracja domyka
    korektę danych, którą zadanie 054 wyłączyło ze swojego zakresu (R9). Łowisko bez firmy dostaje
    organizację swojego `fisheries.user_id`.
  - Migracja przed zmianą wypisuje (`Log`/wyjście konsoli) liczbę łowisk, których `user_id` różnił się
    od `user_id` firmy — autor widzi na stagingu, ile rekordów zmieniło właściciela.
- **`organization_id` jest `NOT NULL`** w `fisheries` i `companies`. Łowisko bez firmy (`company_id`
  `set null` po usunięciu firmy) zachowuje dotychczasową organizację — reguła R6 z zadania 054 w nowym
  kluczu (R10).
- **Dziennik zmian:** zmiana `organization_id` łowiska i firmy jest logowana (`dziennik-zmian.md`).
- Bez zmian zachowania widocznego dla użytkownika: operator widzi i edytuje dokładnie to, co dziś.

## Kryteria akceptacji

- [x] Każde łowisko i każda firma mają `organization_id`; po migracji operator widzi w panelu dokładnie
      te same łowiska, firmy i rekordy podrzędne co przed nią — z wyjątkiem łowisk niespójnych ze swoją
      firmą (`fisheries.user_id` ≠ `companies.user_id`), które trafiają do organizacji firmy (R9).
- [x] Wszystkie scenariusze `tests/Feature/FisheryOwnershipTest.php` (zadanie 054) przechodzą po
      przepisaniu asercji z `user_id` na `organization_id` — zachowanie z 054 się nie zmienia (R9).
- [x] Łowisko, którego firmę usunięto, zachowuje organizację i jest dalej widoczne dla jej operatora (R10).
- [x] Żadna polityka, `FisheryAccess` ani zakres `forCurrentUser()` nie porównuje już `fisheries.user_id`
      ani `companies.user_id`; sprawdzenie dostępu ma jeden dom.
- [x] Operator nie widzi ani nie edytuje łowisk, firm i rekordów podrzędnych innej organizacji
      (testy negatywne wg `autoryzacja.md` §4 — zepsuta bramka czerwieni test).
- [x] Hak modelu `Fishery` wyznacza `organization_id` z firmy; wartość przysłana od klienta nie ma wpływu.
- [x] Pierwsza firma operatora tworzy organizację; kolejne firmy trafiają do tej samej.
- [x] Łowisko utworzone przez admina dla firmy operatora jest widoczne dla tego operatora.
- [x] Admin wybierający w formularzu firmy konto bez organizacji zakłada mu organizację; konto
      z organizacją dostaje firmę w tej samej organizacji.
- [x] Kolumn `fisheries.user_id` i `companies.user_id` nie ma; `down` migracji odtwarza je
      z właściciela organizacji.
      Sprawdzone na bazie roboczej (migrate → rollback → migrate): `down()` odtwarza kolumny i klucze obce;
      łowisko poprawione przez korektę R9 wraca z właścicielem firmy, nie z dawnym `user_id` (świadomie).
- [x] Sprawdzenie dostępu nie robi zapytania na każdy wiersz tabeli (członkostwa pamiętane na
      instancji `User` — R6); tabele zasobów podrzędnych bez N+1.
- [x] PHPStan bez nowych wpisów w baseline.
- [x] Zielony pełny pakiet testów (T3) i Pint.

## Zakres testów

- **Tier:** T3
- **Uruchamiamy:** `docker compose exec app php artisan test`
- **Uzasadnienie:** zadanie zmienia migracje, wszystkie polityki właściciela i `User` — każdy z tych
  elementów jest wyzwalaczem T3 w `CLAUDE.md`. Szczególnie: `OwnerPanelTest`, `AdminPanelTest`,
  `FisheryOwnershipTest`, `FisheryAccessTest`, `ShieldPermissionNamesTest`.

## Zakres wyłączeń

- **Pracownicy** i zróżnicowane role w organizacji — tylko rola `owner`.
- **Nazwa organizacji i jakikolwiek ekran** organizacji (zasób Filamenta, profil) — bez zasobu nie
  powstaje też polityka (`autoryzacja.md` §5).
- **Wędkarze widoczni we wszystkich łowiskach organizacji** — etap 4.2 (aktualizacja ADR-024).
- **Rodzaje pozwoleń** — zadanie 057 (to ono dodaje `organization_id` w pozwoleniach).
- Przenoszenie łowiska lub firmy między organizacjami z poziomu UI (poza przepięciem przez zmianę
  „Owner” firmy w `/admin` — R7).
- **Przełączanie bieżącej organizacji** i należenie do wielu organizacji w UI (R5) — dziś zakres
  widoczności to wszystkie organizacje użytkownika, czyli w praktyce jedna.

## Zmiany dokumentacji

- [x] `docs/conventions/autoryzacja.md` — własność przez organizację; jeden dom sprawdzenia dostępu;
      aktualizacja wzorca polityk („porównaj `user_id`” → dostęp do organizacji); niezmiennik z 054
      przepisany na `organization_id`, nie dopisany obok (R9)
- [x] `docs/conventions/panel-wlasciciela.md` — niezmiennik właściciela łowiska i firmy
- [x] `docs/conventions/panel-admina.md` — pole „Owner” firmy wyznacza organizację (R7); „Owner”
      łowiska pokazywany z organizacji
- [x] `docs/conventions/dziennik-zmian.md` — logowane `organization_id`
- [x] `CLAUDE.md` — `Organization` w modelu domenowym
- [x] `docs/adr/ADR-030-wlasciciel-jako-byt.md` — sekcja Decyzja (autor)
- [x] `CHANGELOG.md` — wpis tylko jeśli powstanie zmiana widoczna dla użytkownika

## Ograniczenia techniczne

- **Zależność od zadania 054** — rozstrzygnięta (R1): kod 054 jest już w repozytorium (hak `saving`
  w `Fishery`, hak `updated` w `Company`, pole „Owner” w formularzu firmy); 056 przepina go
  z `user_id` na `organization_id`.
- Migracja musi być odwracalna albo jawnie opisać, czemu nie jest.
- Pliki konwencji do przeczytania przed edycją: `autoryzacja.md`, `panel-wlasciciela.md`,
  `panel-admina.md`, `dziennik-zmian.md`.

Otwarte pytania z założenia zadania zamknięte w `## Rozstrzygnięcia` (R3–R5).

## Rozstrzygnięcia

- **Nazwa bytu: `Organization`** (decyzja autora, 03.12.2026) — `Owner` kolidowałby z panelem `/owner`
  i rolą Shielda `owner`.
- **Organizacja nie ma dziś nazwy ani UI** (decyzja autora, 03.12.2026) — nazwa dojdzie razem z pracownikami.
- **R1 — Zadanie 054 jest zrealizowane w kodzie** (review, 03.12.2026) — commit `f9dce68` „T054”
  zawiera hak `saving` w `Fishery`, propagację w `Company::booted()`, rozgałęzienie paneli w
  `CreateFishery`/`CreateCompany`, pole „Owner”, `FisheryOwnershipTest` (15 scenariuszy), konwencje
  i wpis w `CHANGELOG.md`. 054 nie trzeba robić wcześniej ani wchłaniać; 056 **zastępuje mechanizm**
  (klucz `user_id` → `organization_id`), zachowując zachowanie 054. Odhaczenie i przeniesienie pliku 054
  do `implemented/` należy do autora.
- **R2 — Podpisy „Owner”/„Właściciel” w UI zostają** (review, 03.12.2026) — pokazują konto z rolą
  `owner` w organizacji (formularz łowiska tylko do odczytu, `ManageFishery`, formularz i tabela
  firmy); zachowanie widoczne dla użytkownika się nie zmienia.
- **R3 — `fisheries.user_id` i `companies.user_id` usuwamy** (decyzja autora, 03.12.2026) — własność ma
  jedno źródło prawdy; „kto wprowadził” odtwarza się z `causer` wpisu `created` w dzienniku (zadanie 054).
  `down` migracji odtwarza kolumny z członka organizacji z rolą `owner`.
- **R4 — Rola Shielda i rola członkostwa to dwa pojęcia** (decyzja autora, 03.12.2026) — Shield mówi,
  co wolno robić w panelu, członkostwo — czyje dane. Polityki sprawdzają oba warunki:
  `hasRole('owner')` **i** dostęp do organizacji rekordu.
- **R5 — Wiele organizacji na użytkownika to kierunek docelowy** (decyzja autora, 03.12.2026: w
  przyszłości użytkownik będzie należał do kilku organizacji i przełączał się między nimi). Dlatego:
  w bazie unikalna jest tylko para (`organization_id`, `user_id`), **bez** unikalnego `user_id`;
  sprawdzenie dostępu i zakresy `forCurrentUser()` filtrują po **zbiorze** organizacji użytkownika
  (`whereIn`), nie po „jego jednej organizacji”; założenie „jedna organizacja” żyje wyłącznie w usłudze
  wyznaczającej organizację przy tworzeniu (R6). Przełącznik bieżącej organizacji (np. tenancy
  Filamenta) jest poza zakresem — przy jego wprowadzeniu zakresy zawężą się do organizacji bieżącej
  w tym samym jednym domu, bez zmiany kluczy.
- **R6 — Kształt „jednego domu”** (review, 03.12.2026):
  - `User::organizations()` — `BelongsToMany<Organization, $this>` z pivotem `role`;
  - `User::organizationIds(): array<int>` — pamiętane na instancji (bez zapytania na każdy wiersz
    tabeli, w której polityka pyta o rekord) — oraz `User::belongsToOrganization(?int $id): bool`;
    polityki, `FisheryAccess` i oba `forCurrentUser()` korzystają wyłącznie z nich;
  - `Organization::ROLE_OWNER = 'owner'` — jedyny literał roli członkostwa;
  - usługa `app/Services/OrganizationProvisioner` (`forOwner(User): Organization` — zwraca jedyną
    organizację konta albo zakłada nową z członkostwem `owner`), wołana z `CreateCompany`,
    z kreatora łowiska (gałąź „nowa firma”) i z formularza firmy w `/admin`.
- **R7 — Admin wybiera konto, nie organizację** (decyzja autora, 03.12.2026) — pole „Owner” firmy
  w `/admin` nie jest kolumną modelu (`dehydrated(false)` albo mapowanie w `mutateFormData*`),
  w edycji wypełnia się właścicielem organizacji; zapis przechodzi przez `OrganizationProvisioner`.
  Zmiana konta przepina firmę do innej organizacji, a hak `Company` przepina jej łowiska (także
  usunięte miękko) — jak w zadaniu 054.
- **R8 — Fabryki zachowują API `forUser(User)`** (review, 03.12.2026) — `FisheryFactory::forUser()`
  i `CompanyFactory::forUser()` wyznaczają organizację konta przez `OrganizationProvisioner`, żeby
  istniejące testy zmieniały się minimalnie; domyślny stan fabryki zakłada nową organizację.
- **R9 — Co z zadania 054 przechodzi do 056** (review, 03.12.2026):
  - **korekta danych** wyłączona z 054 („łowiska z `fisheries.user_id` ≠ `companies.user_id`”) staje się
    częścią migracji 056 — łowisko z firmą dziedziczy organizację firmy; ręczna korekta na stagingu
    przestaje być potrzebna;
  - **hak `Fishery::saving`** przechodzi na `organization_id` (warunek `isDirty(['company_id',
    'organization_id'])`), **hak `Company::updated`** reaguje na zmianę `organization_id` — przepięcie
    dalej przez `save()` na każdym łowisku, także usuniętym miękko, żeby trafiło do dziennika;
  - **`FisheryOwnershipTest`** jest testem regresji 056: scenariusze zostają, zmieniają się asercje
    (porównanie organizacji zamiast `user_id`); test „łowisko bez firmy zachowuje właściciela” sprawdza
    organizację;
  - **niezmienniki zapisane przez 054** w `autoryzacja.md`, `panel-admina.md`, `dziennik-zmian.md`
    i `panel-wlasciciela.md` są **przepisywane** na organizację, nie uzupełniane obok (zasada
    z `CLAUDE.md`).
- **R10 — `organization_id` w łowiskach i firmach jest `NOT NULL`** (review, 03.12.2026) — każdy rekord ma
  właściciela; łowisko bez firmy zachowuje organizację (odpowiednik R6 z 054).


## Powiązane ADR-y

- [ADR-030 — Właściciel jako byt](../../adr/ADR-030-wlasciciel-jako-byt.md) — decyzja: opcja B
