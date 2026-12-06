# 057 — Rodzaje pozwoleń długookresowych

## Opis problemu

Pozwolenia długookresowe istnieją dziś wyłącznie jako niekompletna definicja oferty
(`long_term_permits`): opis (RichEditor, bez nazwy), daty ważności, cena, limit sprzedaży, aktywność,
**jedno łowisko** (`fishery_id`, 1:N). Do tego dwie tabele pośrednie bez ustalonego znaczenia:
`long_term_permit_position` (edytowana w formularzu stanowiska) i `additional_service_long_term_permit`
(bez relacji i UI).

Założenia ([POZWOLENIA-DLUGOOKRESOWE.md](../../project/POZWOLENIA-DLUGOOKRESOWE.md)) zmieniają ten byt:

- łowisko ma wiele rodzajów pozwoleń (np. na jedno jezioro, junior, z łódką RC);
- ważność wynika z **sezonu** rodzaju, nie z daty zakupu;
- pozwolenie może obejmować **kilka łowisk jednego właściciela**, także różnych firm — należy do
  właściciela, a definiuje się je z tego samego formularza (opcja „Obejmuje wiele łowisk”);
- pozwolenie daje wyłącznie status posiadacza; zastrzeżenia stanowisk, limity i ceny ustawia łowisko
  (kolejne zadania etapu 4.1), więc powiązanie stanowisko ↔ rodzaj pozwolenia traci sens.

To pierwsze zadanie etapu 4.1; buduje na organizacji z zadania 056.

## Wymagania

### Struktura ([ADR-031](../../adr/ADR-031-zakres-lowisk-pozwolenia-dlugookresowego.md), opcja C)

- `long_term_permits.organization_id` (właściciel) zamiast `fishery_id`.
- Tabela zakresu `fishery_long_term_permit` (`fishery_id`, `long_term_permit_id`, PK złożony, kaskada).
  Pozwolenie zwykłe ma jeden wiersz, pozwolenie na wiele łowisk kilka; bez osobnej flagi.
- **Niezmiennik:** każde łowisko zakresu należy do organizacji pozwolenia — reguła w `app/Rules/`,
  sprawdzana na wartościach (`autoryzacja.md` §4, warstwa 4), nie tylko przez zawężenie opcji.
- `Fishery::longTermPermits()` → `BelongsToMany` przez tabelę zakresu; relacja odwrotna na pozwoleniu.
- Polityka `LongTermPermitPolicy`: dostęp przez organizację pozwolenia (jeden dom z zadania 056:
  `$user->belongsToOrganization($permit->organization_id)`) zamiast `$record->fishery->organization_id`.
- **Organizację pozwolenia ustawia serwer**, nigdy formularz: przy tworzeniu — organizacja łowiska-kontekstu
  (R-B1); w edycji się nie zmienia.
- **Bramki dostępu dla relacji N:M** (`autoryzacja.md` §4 w nowym kształcie) — R-B1.
- **Migracja:** organizacja z łowiska wskazanego przez obecne `fishery_id`; jeden wiersz zakresu;
  usunięcie kolumny. Pozwolenia z `fishery_id = NULL` dostają organizację z dziennika zmian
  (ostatnia znana wartość `fishery_id`); te, których nie da się ustalić, opisuje raport migracji.

### Pola rodzaju pozwolenia

- **Nazwa** — nowe pole, wymagane, jednojęzyczne (D8).
- **Opis** — opcjonalny (dziś wymagany).
- **Sezon** — `valid_from` i `valid_to` wymagane, koniec nie wcześniej niż początek.
- **Cena** — wymagana. Model trzyma **liczbę** (cast dziesiętny); akcesor i mutator tekstowy
  (`getPriceAttribute()`/`setPriceAttribute()`) znikają, wyświetlanie przez `AmountFormatter` (R1).
- **Limit sprzedaży** — opcjonalny; **puste = bez limitu**, wartość wpisana od 1 wzwyż. Migracja zamienia
  `0` na `NULL`; podpowiedź „Wpisz 0…” znika (R5). Limit dotyczy pozwolenia łącznie, niezależnie od liczby
  łowisk w zakresie.
- **Pozwolenie dla dziecka** — flaga (w kodzie np. `is_for_child`): pozwolenie kupuje opiekun mający własne
  ważne pozwolenie i podaje imię i nazwisko dziecka. **Wiek i definicja dziecka nie są zapisane w systemie
  ani w interfejsie** — określa je regulamin łowiska i mogą się różnić między łowiskami. W tym zadaniu
  wyłącznie zapis i wyświetlenie; egzekwowanie — etap 4.2.
- **Aktywność** — jak dziś.

### Zakres łowisk w formularzu

- Przełącznik **„Obejmuje wiele łowisk”**: wyłączony — zakresem jest łowisko, z którego tworzymy;
  włączony — wielokrotny wybór spośród łowisk organizacji.
- **Łowisko, z którego edytujemy, jest zawsze zaznaczone i nie da się go odznaczyć.** Inne łowisko
  odpina się z formularza otwartego z tego łowiska, które ma zostać w zakresie.
- Wyłączenie przełącznika przy kilku łowiskach w zakresie zostawia w zakresie tylko bieżące łowisko,
  **po potwierdzeniu** („Ograniczyć pozwolenie do tego łowiska?”; anulowanie zostawia przełącznik
  włączony) — R6, pytanie 2 makiety.
- **Z formularza nie da się odpiąć wszystkich łowisk** — zakres jest zawsze niepusty.
- Pozwolenie na wiele łowisk jest widoczne i edytowalne z każdego objętego łowiska, bez dodatkowych
  komunikatów.

### Pusty zakres

- Pusty zakres może powstać **wyłącznie przez usunięcie łowiska**. Pozwolenie bez żadnego (nieusuniętego)
  łowiska w zakresie staje się nieaktywne i nie pokazuje się na listach łowisk.
- **Stan liczony, nie zapisywany** (R3): wiersze zakresu zostają przy miękkim usunięciu łowiska; „zakres”
  to łowiska nieusunięte, a „pozwolenie bez zakresu” wyznacza zakres zapytań modelu (jeden dom).
  `is_active` się nie zmienia — po przywróceniu łowiska pozwolenie wraca w stanie sprzed usunięcia.
  Bez haka przy usuwaniu łowiska.

### Listy i panele

- Sub-nawigacja łowiska (`ManageLongTermPermits`) pokazuje wszystkie pozwolenia obejmujące łowisko,
  także te na wiele łowisk; kolumny: nazwa, sezon, cena, limit, „dla dziecka”, zakres (nazwy łowisk), aktywność.
  Plakietka liczy aktywne pozwolenia obejmujące łowisko.
- **Aktywność wyłącznie ręczna** — pozwolenie z sezonem w przeszłości nie wyszarza się samo (R4).
  Kolejność list: aktywne przed nieaktywnymi, potem początek sezonu malejąco, potem nazwa.
- Zasób admina `LongTermPermitResource` — ta sama lista z kolumną zakresu; eager-load relacji.
  Przy tworzeniu administrator **najpierw wybiera łowisko** — wyznacza ono organizację i listę łowisk
  dostępnych w zakresie; w edycji żadne łowisko nie jest zablokowane, ale zakres jest niepusty i w obrębie
  organizacji. **Bez filtra listy po łowisku** (R7).

### Powiązania

- **`long_term_permit_position` — do usunięcia** razem z polem w `PositionResource` i relacją
  `Position::longTermPermits()` (zastrzeżenie stanowisk dotyczy dowolnego pozwolenia i powstaje w zadaniu
  ustawień pozwoleń łowiska). **Przypisania przepadają bez zapisu** (R2); `down()` odtwarza pustą tabelę.
- **`additional_service_long_term_permit` — bez zmian** (G13); znaczenie nada zadanie o usługach
  wymagających pozwolenia.

### Projekt formularza

- Makieta formularza i listy przed implementacją:
  [`makieta-057-rodzaje-pozwolen.html`](../../project/mockups/makieta-057-rodzaje-pozwolen.html) —
  **zaakceptowana** (R8). Jej trzy pytania otwarte rozstrzygają R4, R6, R7.

### Dziennik zmian

- Nowe pola (`name`, `is_for_child`, `organization_id`) trafiają do dziennika przez `$fillable`.
- **Zmiana zakresu łowisk loguje się jawnie** — relacja N:M nie zostawia wpisu sama
  (`dziennik-zmian.md` §4): wpis `updated` na pozwoleniu z `old`/`attributes` pod kluczem `fisheries`
  (lista ID), tylko gdy zakres się zmienił, w tym samym miejscu co zapis relacji.

## Kryteria akceptacji

- [x] Makieta zaakceptowana przez autora przed `/implement-task` (03.12.2026, R8).
- [x] Pozwolenie zwykłe i pozwolenie na wiele łowisk tworzy się z tego samego formularza; oba widać
      w każdym objętym łowisku.
- [x] Zakres nie może zawierać łowiska innej organizacji — także przy podmienionym stanie komponentu
      (test negatywny).
- [x] Formularz nie pozwala zapisać pustego zakresu; bieżącego łowiska nie da się odznaczyć — także
      przy podmienionym stanie komponentu (reguła po stronie serwera).
- [x] Usunięcie ostatniego łowiska zakresu dezaktywuje pozwolenie i ukrywa je z list.
- [x] Migracja przenosi istniejące pozwolenia bez utraty; wiersze `additional_service_long_term_permit`
      przeżywają migrację (G13).
      _Baza robocza `lowiska` (03.12.2026): migrate → rollback → migrate; oba pozwolenia z organizacją, nazwą
      i jednym łowiskiem w zakresie; `down()` odtwarza `fishery_id`, a `long_term_permit_position` wraca pusta (R2)._
- [x] `long_term_permit_position` i pole w formularzu stanowiska nie istnieją.
- [x] Listy bez N+1 (eager-load zakresu i organizacji).
- [x] Pozwolenie, którego wszystkie łowiska usunięto miękko, znika z list i plakietek; po przywróceniu
      łowiska wraca z niezmienionym `is_active` (R3).
- [x] Łowisko-kontekst spoza zakresu edytowanego pozwolenia albo cudze łowisko w `?fishery` daje 404,
      także w żądaniu zapisu (R-B1, test negatywny).
- [x] Zmiana zakresu zostawia wpis w dzienniku pozwolenia; zapis bez zmiany zakresu — nie.
- [x] Cena zapisana jako liczba i wyświetlana przez `AmountFormatter` w obu językach (R1); puste pole
      limitu zapisuje `NULL`, `0` jest odrzucane (R5).
- [x] Zielony pełny pakiet testów (T3) i Pint.

## Zakres testów

- **Tier:** T3
- **Uruchamiamy:** `docker compose exec app php artisan test`
- **Uzasadnienie:** migracje i zmiana `LongTermPermitPolicy` są wyzwalaczami T3. Szczególnie:
  `LongTermPermitResourceTest`, `OwnerPanelTest`, `AdminPanelTest`, `PositionGroupTest`,
  `AdditionalServiceConfigurationTest`, `ShieldPermissionNamesTest`.

## Zakres wyłączeń

- Zakup pozwolenia, posiadacze, zamrożony zakres w zakupie, kolizje przy zmniejszeniu zakresu po
  sprzedaży — etap 4.2 (dziś nie ma sprzedanych pozwoleń, więc kolizji nie ma czego chronić).
- Ustawienia pozwoleń łowiska (wymóg pozwolenia, zastrzeżone stanowiska, limit rezerwacji), opłata
  rezerwacyjna i cena posiadacza, usługi wymagające pozwolenia — kolejne zadania etapu 4.1.
- Dodatkowe warunki zakupu (karta wędkarska, zdjęcie) — do doprecyzowania w założeniach.
- Pozwolenia w portalu wędkarza.
- Pozwolenia dobowe bez stanowiska.

## Zmiany dokumentacji

- [x] `docs/conventions/konfiguracja-lowiska.md` — rodzaje pozwoleń: zakres łowisk, niezmienniki zakresu
- [x] `docs/conventions/panel-wlasciciela.md` / `panel-admina.md` — lista pozwoleń, formularz
- [x] `docs/conventions/autoryzacja.md` — `long_term_permit_id` znika z listy zastosowań reguły; nowa reguła zakresu;
      §4 — bramki zasobu bez `fishery_id` (R-B1): zawężenie po organizacji, łowisko-kontekst, reguła zakresu
- [x] `docs/conventions/dziennik-zmian.md` — nowe pola i zakres w dzienniku
- [x] `docs/project/POZWOLENIA-DLUGOOKRESOWE.md` — bez zmian: zadanie nie zmieniło założeń, doprecyzowania są w rozstrzygnięciach
- [x] `docs/adr/ADR-031-…` — sekcja Decyzja (autor)
- [x] `CHANGELOG.md` — wpis w changelogu

## Ograniczenia techniczne

- **Zależy od zadania 056** (organizacja).
- Pliki konwencji do przeczytania przed edycją: `konfiguracja-lowiska.md`, `panel-wlasciciela.md`,
  `panel-admina.md`, `autoryzacja.md`, `dziennik-zmian.md`, `cennik.md` (format ceny).
- Strony łowiska delegują tabelę i formularz do `LongTermPermitResource` (jedna definicja — wzorzec
  `ManageLongTermPermits`); akcje wiersza jako pełne strony, nie modale (bramki z `autoryzacja.md` §4).

Otwarte pytania zadania i makiety zamknięte w `## Rozstrzygnięcia` (R1–R8).

## Rozstrzygnięcia

- **Nazwa pozwolenia jest jednojęzyczna** — decyzja D8 (`DECYZJE-I-TODO-BIZNESOWE.md` §6): treści
  wpisywane przez operatora nie są tłumaczone; dwujęzyczny jest wyłącznie interfejs.
- **Jedno zadanie obejmuje strukturę i formularz** (decyzja autora, 03.12.2026) — formularz zmienia się
  raz, z jedną makietą i jednym przeglądem.
- **Flaga nazywa się „Pozwolenie dla dziecka”, bez granicy wieku w interfejsie** (decyzja autora, 03.12.2026) —
  wiek i definicję dziecka określa regulamin łowiska.
- **Bieżące łowisko jest zawsze w zakresie i nie da się go odznaczyć** (decyzja autora, 03.12.2026) —
  zastępuje wcześniejsze ustalenie „usunięcie bieżącego łowiska po potwierdzeniu”.
- **Pusty zakres tylko po usunięciu łowiska; pozwolenie wtedy nieaktywne i ukryte** (decyzja autora,
  03.12.2026).
- **R1 — Cena jako liczba, formatowanie przez `AmountFormatter`** (decyzja autora, 03.12.2026) — formularz
  i lista powstają od nowa, a zakup (4.2) będzie liczył na tej wartości; tekst sformatowany w modelu byłby
  pułapką.
- **R2 — Przypisania z `long_term_permit_position` przepadają bez zapisu** (decyzja autora, 03.12.2026) —
  produkcji nie ma, a zastrzeżenia stanowisk definiuje od nowa zadanie ustawień pozwoleń łowiska.
- **R3 — Pusty zakres liczony, odwracalny** (decyzja autora, 03.12.2026) — wiersze zakresu przeżywają
  miękkie usunięcie łowiska, „bez zakresu” wyznacza zapytanie, `is_active` nietknięte; jedna reguła bez haka.
- **R4 — Aktywność wyłącznie ręczna; sezon w przeszłości nie wyszarza** (decyzja autora, 03.12.2026) —
  sprzedaż po sezonie rozstrzygnie zakup (4.2); kolejność list z makiety. Cykliczne wygaszanie po końcu sezonu — pozycja w `TODO.md` („Cykliczne wygaszanie obiektów…”), poza tym zadaniem.
- **R5 — Puste pole limitu = bez limitu; minimum 1; migracja `0` → `NULL`** (decyzja autora, 03.12.2026) —
  zero przestaje mieć dwa znaczenia.
- **R6 — Wyłączenie przełącznika przy kilku łowiskach — z potwierdzeniem** (decyzja autora, 03.12.2026).
- **R7 — Admin: najpierw łowisko przy tworzeniu; bez filtra listy po łowisku** (decyzja autora, 03.12.2026) —
  organizacja nie ma nazwy, więc filtr „po właścicielu” nie miałby czego pokazać.
- **R8 — Makieta zaakceptowana** (decyzja autora, 03.12.2026) — wiąże razem z R1–R7.
- **R-B1 — Bramki dostępu dla zakresu N:M** (review, 03.12.2026). Trzy warstwy z `autoryzacja.md` §4
  zakładają kolumnę `fishery_id`, której pozwolenie już nie ma — w nowym kształcie:
  1. **Zawężenie zapytania zasobu**: `LongTermPermit::forCurrentUser()` po `organization_id` (zbiór
     organizacji konta, `User::organizationIds()`), poza panelem admina — zamiast `scopeToOwnedFisheries()`.
  2. **Łowisko-kontekst** (`?fishery`) — dane od klienta: na tworzeniu i edycji przechodzi przez
     `FisheryAccess::assertFisheryAccessOrAbort()`; w edycji musi dodatkowo należeć do **bieżącego**
     zakresu pozwolenia, inaczej 404. W panelu właściciela kontekst jest obowiązkowy; w `/admin` — tylko
     przy tworzeniu (wybór łowiska, R7).
  3. **Bramka przy zapisie, bezstanowa**: kontekst ląduje w polu `Hidden` i jest weryfikowany PONOWNIE
     w `mutateFormDataBeforeCreate`/`BeforeSave` (żądanie Livewire nie niesie `?fishery`); organizacja
     pozwolenia przy tworzeniu = organizacja zweryfikowanego kontekstu.
  4. **Reguła na wartościach zakresu** (`app/Rules/`, np. `FisheriesBelongToOrganization`): każde ID
     należy do organizacji pozwolenia, zbiór niepusty, zawiera łowisko-kontekst, gdy jest — sprawdzana
     po stronie serwera także przy podmienionym stanie komponentu (warstwa 4 z §4).

## Powiązane ADR-y

- [ADR-031 — Rodzaj pozwolenia z zakresem łowisk](../../adr/ADR-031-zakres-lowisk-pozwolenia-dlugookresowego.md) — decyzja: opcja C
- [ADR-030 — Właściciel jako byt](../../adr/ADR-030-wlasciciel-jako-byt.md) — zależność
