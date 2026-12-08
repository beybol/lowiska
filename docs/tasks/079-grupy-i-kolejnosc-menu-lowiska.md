# 079 — Grupy i kolejność menu łowiska (sub-nawigacja rekordu)

## Opis problemu

Sub-nawigacja jednego łowiska (`FisheryResource::getRecordSubNavigation()`) to dziś **płaska lista 16 pozycji**,
wspólna dla panelu administratora i właściciela. Pierwotna zasada kolejności („od tego, co operator ustawia najpierw
i najrzadziej zmienia, do tego, co dokłada w sezonie") rozjechała się, bo kolejne zadania wstawiały swoje ekrany
w miejscu, które akurat pasowało lokalnie („zaraz za Kalendarzem", „zaraz za Wędkarzami"…). Skutki:

- ekrany codziennej pracy (Kalendarz, Rezerwacje, Do kontaktu, Wędkarze, Pozwolenia wędkarzy) są wciśnięte między
  Cennik a Politykę zwrotu, a konfiguracja jest rozsiana przed nimi i za nimi;
- przy 16 pozycjach bez nagłówków listy nie da się przeskanować wzrokiem;
- plakietki mieszają dwa znaczenia: „wymaga działania" (Rezerwacje, Do kontaktu, Pozwolenia wędkarzy) i zwykłą
  liczbę rekordów (Stanowiska, Grupy stanowisk, Usługi dodatkowe, Pozwolenia długoterminowe) — wizualnie nie do
  odróżnienia, więc operator nie widzi, co jest pilne.

Kalendarz jest jednym z najczęściej używanych ekranów, a łowisko wchodzi w eksploatację (zakup online — etap 7 —
jest zaimplementowany), więc menu ma być ułożone przede wszystkim pod codzienną obsługę.

## Wymagania

- Sub-nawigacja łowiska dostaje **pozycję startową i trzy grupy z nagłówkami**, w tej kolejności:

  | Grupa (klucz tłumaczenia → PL) | Pozycje (strona) |
  |---|---|
  | *(bez grupy)* | Dane łowiska (`ManageFishery`) |
  | `Operations` → **Obsługa** | Kalendarz (`ManageCalendar`) · Rezerwacje (`ManageReservations`) · Pozwolenia wędkarzy (`ManagePermitPurchases`) · Do kontaktu (`ManageToContact`) · Wędkarze (`ManageAnglers`) · Blokady i ograniczenia (`ManageAvailabilityBlocks`) |
  | `Offer` → **Oferta** | Stanowiska (`ManagePositions`) · Grupy stanowisk (`ManagePositionGroups`) · Usługi dodatkowe (`ManageAdditionalServices`) · Pozwolenia długoterminowe (`ManageLongTermPermits`) |
  | `Sales terms` → **Warunki sprzedaży** | Sprzedaż i sezony (`ManageSaleSettings`) · Reguły sprzedaży (`ManageSaleRules`) · Cennik (`ManagePricing`) · Polityka zwrotu (`ManageRefundPolicy`) · Dokumenty (`ManageDocuments`) |

- **Ten sam układ w obu panelach** (`/admin` i `/owner`) — bez pozycji ani grup widocznych tylko w jednym z nich.
- **Plakietki zostają wyłącznie na pozycjach „wymagających działania"** w grupie Obsługa (Rezerwacje, Pozwolenia
  wędkarzy, Do kontaktu). Znikają z Blokad i ograniczeń (R269) oraz z pozycji grup Oferta i Warunki sprzedaży
  (Stanowiska, Grupy stanowisk, Usługi dodatkowe, Pozwolenia długoterminowe) — razem z ich `badgeFor()`
  i nadpisaniem `getNavigationItems()` (R270).
- Etykiety pozycji **bez zmian** — w szczególności „Pozwolenia długoterminowe" i „Rezerwacje" (ta ostatnia obejmuje
  także zamówienia online; osobnej pozycji „Zamówienia" nie dodajemy).
- Nazwy grup jako klucze tłumaczeń po angielsku, z tłumaczeniem PL (aplikacja wielojęzyczna od startu).
- **`MANUAL.md` opisuje nowe menu** (R271, R272):
  - §1 „Wprowadzenie" — nowy akapit o układzie menu łowiska: „Dane łowiska" na górze i trzy grupy (Obsługa — codzienna
    praca; Oferta — co sprzedajesz; Warunki sprzedaży — na jakich zasadach), z listą pozycji każdej grupy, oraz
    znaczenie plakietki: liczba przy pozycji = sprawy wymagające działania (Rezerwacje, Pozwolenia wędkarzy,
    Do kontaktu);
  - §2 „Kolejność wprowadzania danych" — zostaje kolejnością pierwszej konfiguracji (nie kolejnością menu), ale
    przy krokach wskazuje grupę menu, w której leży pozycja, i zdanie, że po konfiguracji codzienna praca toczy się
    w grupie „Obsługa";
  - §15 — odwołania do położenia przepisane na grupę: „Rezerwacje… stoi zaraz za Kalendarzem" (w. ~629), „Wędkarze…
    (za Rezerwacjami i Do kontaktu)" (w. ~704), „Do kontaktu… (zaraz za Rezerwacjami)" (w. ~760); §12 „Pozwolenia
    wędkarzy w menu łowiska" — wskazanie grupy „Obsługa";
  - numeracja i kolejność rozdziałów **bez zmian** (odnośniki `#3-dane-łowiska` itd. muszą działać); nowy układ
    menu opisuje akapit w §1, nie przestawianie rozdziałów;
  - po zmianie `grep -n "zaraz za\|za „" MANUAL.md` nie zwraca odwołań do położenia pozycji menu łowiska (wpis „Zamówienia… za „Łowiskami”” w §17 dotyczy menu admina i zostaje).
- Kolejność i grupy mają nadal **jedno źródło** w `getRecordSubNavigation()` (dziś: „kolejność jest tu jedyną
  definicją kolejności w interfejsie") — przypisanie grupy nie może się rozjechać z listą.

## Kryteria akceptacji

- [ ] W obu panelach sub-nawigacja łowiska pokazuje pozycję „Dane łowiska", a pod nią grupy Obsługa → Oferta →
      Warunki sprzedaży z nagłówkami i pozycjami w kolejności z tabeli wyżej (PL i EN).
- [ ] Test funkcjonalny sprawdza kolejność i przynależność do grup pozycji sub-nawigacji, osobno dla panelu
      administratora i właściciela.
- [ ] Plakietki Rezerwacji, Pozwoleń wędkarzy i Do kontaktu działają jak dotąd; Blokady i ograniczenia, Stanowiska,
      Grupy stanowisk, Usługi dodatkowe i Pozwolenia długoterminowe nie mają plakietki — testy dotychczas sprawdzające ich liczniki
      (`OwnerPanelTest`, `LongTermPermitResourceTest`) zaktualizowane do nowego stanu.
- [ ] Sub-nawigacja (z grupami) nadal jest na KAŻDEJ stronie rekordu, także na formularzu edycji łowiska.
- [ ] `MANUAL.md` zaktualizowany wg wymagań: akapit o grupach menu i plakietkach w §1, grupy przy krokach §2,
      odwołania do położenia w §12 i §15 przepisane na grupy; numeracja rozdziałów i odnośniki bez zmian.
- [ ] Zielone testy z zakresu T2 (niżej); `vendor/bin/pint` bez zmian.
- [ ] Pełny pakiet testów **odroczony** na koniec sesji (`/review-implementation`, Krok 1) — tier niższy niż T3.

## Zakres testów

- **Tier:** T2 — zależności
- **Uruchamiamy:** `docker compose exec app php artisan test --filter="FisherySubNavigation|OwnerPanelTest|AdminPanelTest|LongTermPermitResourceTest|ReservationPanelTest|PermitPurchaseTest|FisheryAnglersPageTest|RefundPolicyPageTest"`
- **Uzasadnienie:** zmiana dotyka `FisheryResource` i stron łowiska (grupa, plakietki), na których opierają się testy
  paneli i testy plakietek poszczególnych sekcji — to kontrakt używany w wielu miejscach, więc T1 za mało. Nie dotyka
  wyzwalaczy T3 (providery paneli, polityki, `User`, migracje, konfiguracja testów).

## Zakres wyłączeń

- Zmiana etykiet pozycji (w tym „Pozwolenia długoterminowe" → inna nazwa) — świadomie odrzucona.
- Osobna pozycja „Zamówienia" w sub-nawigacji — zamówienia żyją w „Rezerwacjach".
- Różnice menu między panelem administratora a właściciela (np. grupa rozliczeń dla admina).
- Zwijane grupy, ikony grup, zmiana pozycji sub-nawigacji (`Start` zostaje).
- Nawigacja główna paneli (grupy zasobów w `AdminPanelProvider`) — poza zakresem.
- Zmiana logiki liczenia plakietek, które zostają.

## Zmiany dokumentacji

- [ ] `docs/conventions/panel-wlasciciela.md` §2 — PRZEPISAĆ zasadę kolejności („od konfiguracji do sezonu")
      na nową: pozycja startowa + grupy Obsługa / Oferta / Warunki sprzedaży, Obsługa na górze, wewnątrz grup
      konfiguracyjnych kolejność zależności; reguła plakietek (tylko pozycje wymagające działania). Uaktualnić też
      opis przy `getRecordSubNavigation()` w kodzie.
- [ ] `docs/conventions/rezerwacje.md` — §1 (pozycje „Rezerwacje" i „Do kontaktu" — „Do kontaktu" stoi teraz za
      „Pozwoleniami wędkarzy") i opis `ManageAnglers` (pozycja za „Do kontaktu").
- [ ] `docs/conventions/pozwolenia-wedkarzy.md` — pozycja „Pozwoleń wędkarzy" (dziś „zaraz za Wędkarzami").
- [ ] `docs/conventions/konfiguracja-lowiska.md` — pozycje stron ustawień („reguły za sezonami", „Kalendarz za
      Cennikiem", rodzaje pozwoleń „na samym końcu") — przepisać na grupy.
- [ ] `docs/processes/<proces>.md` — nie dotyczy (kolejność menu nie jest opisanym procesem); sprawdzić, czy żaden
      opis nie odwołuje się do pozycji w menu.
- [ ] `MANUAL.md` — §1 (akapit o układzie menu i plakietkach), §2 (grupy przy krokach), §12 i §15 (odwołania do
      położenia pozycji) — szczegóły w `## Wymagania` (R271, R272).
- [ ] `README.md` — nie dotyczy.
- [ ] `CLAUDE.md` — nie dotyczy (niezmiennik powierzchni idzie do `docs/conventions/`).
- [ ] `CHANGELOG.md` — wpis w changelogu (skill `changelog`).

## Ograniczenia techniczne

- Filament 5, sub-nawigacja rekordu w pozycji `Start`. Grupowanie ma iść mechanizmem frameworka (grupa nawigacji
  strony / `NavigationGroup` w wyniku `getRecordSubNavigation()`), bez własnego CSS-u na klasy `fi-*`
  (`panel-wlasciciela.md` §1).
- Widok bocznej sub-nawigacji Filamenta 5 renderuje nagłówki grup (`page/sub-navigation/sidebar.blade.php` →
  `x-filament-panels::sidebar.group`) — sprawdzone w `/review-task` (R268).
- Plakietki: strony nadpisują `getNavigationItems(array $urlParameters)` i liczą z `badgeFor()`
  (`panel-wlasciciela.md` §2) — zdjęcie plakietki nie może zepsuć tego wzorca na pozycjach, które ją zachowują.
- Adresy i przekierowania stron składa się po klasie strony (`FisheryNavigation::fisheryHubUrl()`), więc
  przestawienie kolejności nie wymaga zmian w przekierowaniach.

## Rozstrzygnięcia

Rozstrzygnięcia z `/review-task` (08.12.2026):

- **R268 — grupę przypisuje `getRecordSubNavigation()`, nie strona.** Lista ma postać „grupa → klasy stron", a grupa
  trafia na pozycje wygenerowane przez `generateNavigationItems()` (`NavigationItem::group()`, etykieta przez `__()`).
  Strony NIE dostają statycznego `$navigationGroup` — to byłoby drugie źródło przypisania, które może rozjechać się
  z listą. Filament 5 renderuje nagłówki grup w bocznej sub-nawigacji (sprawdzone w `vendor/`).
- **R269 — plakietka „Blokad i ograniczeń" znika** (decyzja autora): liczba aktywnych blokad jest informacją, nie
  sprawą do załatwienia; plakietka w sub-nawigacji łowiska znaczy zawsze „wymaga działania", bez wyjątków.
- **R270 — `badgeFor()` i nadpisanie `getNavigationItems()` stron tracących plakietkę są usuwane** (Blokady
  i ograniczenia, Stanowiska, Grupy stanowisk, Usługi dodatkowe, Pozwolenia długoterminowe): poza nawigacją używają
  ich wyłącznie testy (`OwnerPanelTest`, `LongTermPermitResourceTest`). Testy liczników tych stron są usuwane albo
  zamieniane na asercję braku plakietki na pozycji nawigacji — wartość liczb (np. „rodzaje obejmujące łowisko" z 058)
  pokrywają testy list.
- **R271 — `MANUAL.md` w zakresie zmian dokumentacji:** instrukcja wskazuje położenie pozycji w menu („zaraz za
  Kalendarzem" itd.), więc po zmianie kłamałaby operatorowi.
- **R272 — zmiany w `MANUAL.md` są wymaganiem i kryterium akceptacji, nie tylko pozycją dokumentacji** (decyzja
  autora): opis menu w §1, grupy przy krokach §2, odwołania w §12/§15; rozdziały zostają w obecnej numeracji
  i kolejności, żeby odnośniki działały — instrukcja ma przewodnikową kolejność konfiguracji, menu ma kolejność pracy.

Rozstrzygnięcia z `/implement-task` (08.12.2026):

- **R273 — układ żyje w publicznej `FisheryResource::recordSubNavigationGroups()`** (klucz tłumaczenia grupy, pusty =
  bez grupy → klasy stron), a `getRecordSubNavigation()` tylko generuje pozycje i nadaje im grupę. Zestaw stron bez
  zmian względem stanu sprzed zadania — te same 16 klas (decyzja implementacyjna — do potwierdzenia).
- **R274 — administrator w `FisherySubNavigationTest` dostaje jawnie `view_any` stanowisk, usług i rodzajów pozwoleń**
  (helper `fullAdmin()` w teście): `createSuperAdmin()` z `tests/TestCase.php` tych uprawnień nie nadaje, więc bez nich
  admin w teście nie widzi trzech pozycji grupy „Oferta”. Na środowiskach uprawnienia nadaje `admins:sync`. Zmiana
  `TestCase.php` byłaby wyzwalaczem T3 — świadomie pominięta (decyzja implementacyjna — do potwierdzenia).


## Powiązane ADR-y

- 

## Otwarte pytania (do `/review-task`)

Rozstrzygnięte w `/review-task`: pytanie 1 → R269, pytanie 2 → R270.
