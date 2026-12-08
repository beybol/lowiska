# 080 — Interakcja portalu na Livewire: zakres pobytu w kalendarzu, konfigurator na datach i definicja doby

## Opis problemu

Testy wersji demonstracyjnej etapu 7 (08.12.2026) pokazały, że rezerwacja przez wędkarza jest w praktyce nieużyteczna:

- **Kalendarz portalu nie pozwala wskazać zakresu.** Komórka to gotowy pobyt — najkrótszy sprzedawalny od tej doby
  (`SaleCalendar`), a „Rezerwuj" w dymku (`PortalCalendar::breakdown()`) przekazuje do konfiguratora `st` + `od` + `doby`
  tego pobytu. Wędkarz nie wybiera końca pobytu. Kalendarz panelu właściciela robi to dobrze: klik w przyjazd, klik
  w dzień wyjazdu, zaznaczenie widoczne na siatce, dymek z ceną całego zakresu i odmową (`ManageCalendar::selectCell()`,
  `resolveSelection()`).
- **Konfigurator operuje liczbą dób, nie datami.** Pole „Doby" przesuwa tylko koniec pobytu, bez widocznej zajętości
  dodanych dób; „Zmień termin" wraca na stronę łowiska w domyślnym tygodniu i gubi tydzień, stanowisko, obsadę, usługi
  i pozwolenie (`StayPurchaseController::calendarUrl()`).
- **Portal nie pokazuje definicji doby.** Panel pokazuje pobyt w modelu połówek (pasek od połowy dnia przyjazdu do
  połowy dnia wyjazdu, `rezerwacje.md` §2) i w dymku „przyjazd od 13:00, wyjazd do 13:00". Portal pokazuje kolumny
  dni z ceną „1 doba", dymek „Śr 9.12 → Cz 10.12" bez godzin, a konfigurator i dalsze ekrany zakupu — daty bez godzin.
  Wędkarz nie wie, od której do której ma stanowisko.
- **Mechanizm interakcji portalu nie udźwignie wymagań bez rosnącego kodu w przeglądarce.** ADR-022 (adres + podmiana
  fragmentu w `portal.js`) wymagałby ręcznego przeliczania konfiguratora na żywo i drugiej implementacji zaznaczania
  w wierszu kalendarza konfiguratora. Autor (08.12.2026) wybrał **jedną technologię interakcji w portalu — Livewire**.
- Drobniej: ta sama linia ceny nazywa się w dymku kalendarza „Łowiący × 1 doba", a w konfiguratorze „podstawowa".

## Wymagania

### 0. Livewire jako jedyny mechanizm interakcji portalu (zastępuje ADR-022)

- **Reguła — pełna treść w [ADR-038](../../adr/ADR-038-livewire-w-portalu.md) (R275); tutaj streszczenie:**
  - strona bez stanu zmienianego przez użytkownika — zwykły Blade, bez komponentu;
  - każdy element portalu ze stanem zmienianym przez użytkownika — komponent Livewire (w tym zadaniu: kalendarz strony
    łowiska i konfigurator rezerwacji; później koszyk i formularze z zależnymi polami);
  - stan wyboru w adresie, nazwy parametrów zależne od języka — jeden dom w `PortalRoutes`, podawane przez metodę
    `queryString()` komponentu (R276), linkowalny i zachowany przez przełącznik języka; właściwości niebędące wyborem
    użytkownika — `#[Locked]`; wszystko z adresu i z komponentu rozpoznawane jak dane od klienta przez te same klasy
    co dziś (`PortalCalendar`, `StayPurchaseState`), błędne wartości spadają do domyślnych;
  - przełączniki **i klikalne komórki** renderowane jako prawdziwe linki z adresem stanu po kliknięciu (`href`,
    `rel="nofollow"`), przechwytywane przez Livewire — bez skryptu i dla robota działają przeładowaniem; canonical
    bez parametrów (R287);
  - komponent nie trzyma modeli we właściwościach publicznych: identyfikator `#[Locked]`, rekord pobierany przy każdym
    żądaniu z zakresu widoczności (R278);
  - język żądań aktualizacji: `SetPortalLocale` jako trwałe middleware Livewire (R277);
  - usługi domenowe nie znają Livewire — komponent tylko woła wspólne usługi.
- Kalendarz portalu (033/038/046) przepisany na komponent; z `portal.js` znika podmiana fragmentu, nagłówek
  `X-Portal-Fragment` i `Vary` oraz obsługa dymka komórki (R284) — zostają zakładki i galeria. Zachowanie
  z dotychczasowych testów portalu (filtry, łowiący, tydzień, telefon, zajętość bez danych, pakiety, legenda)
  przeniesione na testy komponentu — bez osobnego etapu „ta sama funkcja na nowej technologii" (decyzja autora: obecny
  mechanizm i tak jest zmieniany).
- Konfigurator (076) jako komponent Livewire — przeliczanie na żywo; POST „Dalej" (tworzenie zamówienia), wejście do
  logowania i reguła R229 (stan inny niż rozpoznany nie tworzy zamówienia) zostają po stronie serwera bez zmian znaczenia.
- Skrypt Livewire (z Alpine) trafia wyłącznie na strony portalu z komponentem — przez wstrzykiwanie automatyczne, nie
  bezwarunkowo z układu (ADR-038, reguła 7); styl portalu bez Filamenta (ADR-020 bez zmian).
  Natychmiastowy ślad kliku jak w panelu (`data-loading`, kształt przyszłego zaznaczenia).

### A. Wspólne usługi (portal i panel)

- **Reguła zaznaczania zakresu ma jeden dom** — `App\Services\StayRangeSelection` (R280), z której korzystają
  `ManageCalendar` i kalendarz portalu. Reguła jak dziś w panelu: klik bez zaznaczenia → przyjazd; klik w późniejszy
  dzień tego samego wiersza → wyjazd, zaznaczenie sięga najwyżej do pierwszej doby niedostępnej; klik w dzień wyjazdu
  wydłuża o dobę; klik we wcześniejszy dzień przesuwa przyjazd; klik w dzień przyjazdu czyści. Usługa nie zna widoku
  ani Livewire — dostaje stan (stanowisko, pierwsza i ostatnia doba), klik, długość pierwszego zaznaczenia (panel: 1,
  portal: najkrótszy sprzedawalny pobyt) i „czy doba jest wybieralna", zwraca nowy stan.
  „Wybieralna" w panelu pochodzi z `ReservationCalendar`, w portalu z `SaleCalendar` (definicja — R282) — reguła jest
  wspólna, źródło dostępności zostaje po stronie kalendarza.
- **Opis doby i pobytu ma jeden dom** — `App\Services\StayDescription` (R280): przyjazd (dzień + godzina) i wyjazd
  (dzień + godzina) sformatowane w strefie łowiska, z liczbą dób. **Dwa źródła chwil, jeden format (R281):** zakres
  jeszcze niezapisany (dymek zaznaczenia w panelu — dziś składany w widoku, panel zaznaczenia w portalu, konfigurator)
  bierze je z `FishingDayCalendar::dayStartingOn()`; pobyt zapisany (podsumowanie zamówienia, ekran potwierdzenia, mail
  do wędkarza i do łowiska, „Moje rezerwacje" — lista i szczegóły) — z `starts_at` / `ends_at` pozycji zamówienia
  albo rezerwacji, nigdy z bieżących godzin doby łowiska.
- **Kształt paska zaznaczenia** — `CalendarBarShape` (już wspólny); zaznaczenie w portalu w modelu połówek, jak w panelu.
- **Wycena zakresu** — z warstwy oferty (`StayOffer`), bez nowej reguły w portalu (`strona-publiczna.md` §1), w tym
  samym trybie zajętości co siatka (R289). Składnik ceny nazywa się tak samo w panelu zaznaczenia, konfiguratorze,
  podsumowaniu i „Moich rezerwacjach" — brzmienie z `StayPriceExplanation` (R290).
- Wydzielenie z `ManageCalendar` i `PortalCalendar` **zmniejsza** ich złożoność — żadna z nich nie może urosnąć ponad
  wartość z `phpstan-complexity-baseline.neon`.

### B. Kalendarz portalu (komputer i telefon)

- Okno zostaje **7 dni** (decyzja autora); zaznaczenie przeżywa zmianę tygodnia, więc pobyt przez dwa tygodnie da się
  wskazać.
- **Pierwszy klik zaznacza najkrótszy sprzedawalny pobyt od tej doby** (pakiet, minimalny pobyt — decyzja autora),
  dalej reguła z A. Klik w dobę ze środka pakietu („zacznij pt 12.06") zaznacza pakiet od jego pierwszej doby; klik
  w dobę niewybieralną niczego nie zaznacza (R283).
- Zaznaczenie rysowane paskiem w modelu połówek; **panel zaznaczenia**: przyjazd z godziną → wyjazd z godziną, liczba dób,
  rozbicie ceny całego zakresu, odmowa z powodem dla wędkarza (maks. pobyt, pakiet, zajęta doba w środku, przedsprzedaż),
  przycisk „Rezerwuj" z dokładnym zakresem (tylko przy `OnlineSale::stayUrl()`), zamknięcie ✕.
  **Na komputerze to dymek przy zaznaczeniu, jak w panelu właściciela (R285)**; na telefonie — pas przyklejony do dołu.
- **Dymek ceny po najechaniu na komórkę znika (R284).** Komórka pokazuje cenę i długość („z dopłatą" zostaje);
  rozbicie i „Rezerwuj" są wyłącznie w panelu zaznaczenia.
- Kolumna = dzień kalendarzowy z dwiema połowami, jak w panelu: zajętość i zaznaczenie od połowy dnia przyjazdu do połowy
  dnia wyjazdu; legenda mówi wprost „doba 13:00–13:00" — z tej samej wartości co pozycja „Doba" wyciągu zasad
  (`FisheryRulesSummary`).
- **Telefon (R286):** dotknięcie stanowiska na liście doby to pierwszy klik (stanowisko, wybrana doba) i otwiera kartę
  z **wierszem tygodnia tego stanowiska** (7 dni, model połówek, paski zajętości i zaznaczenia, ‹ › tygodnia). Dni
  w wierszu dotyka się według reguły z A. Panel zaznaczenia przyklejony do dołu. Wiersz to ten sam widok częściowy co
  w konfiguratorze (C).
- **Stan zaznaczenia w adresie (R279):** `st` / `pos` — ID stanowiska, `od` / `from` — pierwsza doba, `doby` / `nights` —
  liczba dób (te same nazwy co w konfiguratorze, w `PortalRoutes::CALENDAR_PARAMS`). `st` + `od` bez `doby` to pierwszy
  klik. Błędne wartości i stanowisko spoza widocznych wierszy spadają do braku zaznaczenia (R288). `doba` / `night`
  zostaje jako doba oglądana na telefonie.

### C. Konfigurator i dalsze ekrany zakupu

- Zamiast pola „Doby" — **„Przyjazd" i „Wyjazd" (daty)** z godzinami doby i wyliczoną liczbą dób pod spodem. Pole
  „Wyjazd" ma `min` = dzień po przyjeździe i **nie ma** `max` — za długi pobyt to odmowa z warstwy oferty (R291).
- Nad formularzem **wiersz kalendarza tego stanowiska** z tym samym zaznaczaniem co w B — termin zmienia się w miejscu,
  obsada, usługi i pozwolenie zostają.
- **Przeliczanie na żywo** po zmianie dat, obsady, usług i pozwolenia (Livewire; decyzja autora — zmienia R222 zadania 076).
  Bez skryptu formularz zostaje formularzem GET z przyciskiem „Przelicz cenę" w `<noscript>` (R292).
- Wiersz kalendarza w konfiguratorze korzysta z tego samego widoku częściowego i tej samej obsługi zaznaczenia co
  kalendarz strony łowiska (karta stanowiska na telefonie, R286) — bez drugiej implementacji.
- **Zmiana stanowiska = nowy zakup** (decyzja autora): w konfiguratorze nie ma wyboru stanowiska.
- „Zmień termin" wraca do kalendarza z tygodniem pierwszej doby, stanowiskiem, liczbą łowiących i zaznaczeniem. Osoby
  towarzyszące, usługi i pozwolenie nie wracają do kalendarza — wybór stamtąd to nowy zakup (R293).
- Model zamówienia bez zmian: `StayPurchaseState`, `OrderPlacement`, migawka i realizacja zostają na `od` + `doby`.
  Dzień wyjazdu to wyłącznie parametr WEJŚCIOWY (`do` / `to`): `StayPurchaseState` przelicza go na `doby`, a `toQuery()`
  nigdy go nie emituje (R279). Stare adresy z `doby` (R231 „Zmień wybór", „Sprawdź termin ponownie") działają.
- Podsumowanie, ekran potwierdzenia, maile `OrderPaidMail` / `OrderSoldMail` i „Moje rezerwacje" pokazują pobyt
  opisem z A („śr 9.12.2026 od 13:00 → pt 11.12.2026 do 13:00 · 2 doby").

## Kryteria akceptacji

- [ ] Wędkarz zaznacza w kalendarzu portalu pobyt pt → wt (przez granicę tygodnia) i przechodzi do konfiguratora z tym zakresem.
- [ ] Pierwszy klik w dobę pakietu — także ze środka pakietu — zaznacza cały pakiet; klik dalej w wierszu wydłuża pobyt
      do pierwszej doby niewybieralnej; klik w dobę niewybieralną niczego nie zaznacza (R282, R283).
- [ ] Panel zaznaczenia (dymek przy zaznaczeniu na komputerze, pas u dołu na telefonie) i konfigurator pokazują przyjazd
      i wyjazd z godzinami doby łowiska; komórka kalendarza nie ma dymka ceny po najechaniu (R284, R285).
- [ ] Na telefonie dotknięcie stanowiska otwiera kartę z wierszem tygodnia, w którym da się wydłużyć i skrócić pobyt (R286).
- [ ] Konfigurator zmienia przyjazd i wyjazd datami albo w wierszu kalendarza, cena przelicza się bez przycisku,
      obsada / usługi / pozwolenie zostają; „Zmień termin" wraca do kalendarza ze stanem. Bez skryptu działa formularz
      GET z „Przelicz cenę", a adres z dniem wyjazdu daje tę samą liczbę dób (R279, R292).
- [ ] Podsumowanie, potwierdzenie, oba maile i „Moje rezerwacje" pokazują pobyt z godzinami — z zapisanego przedziału,
      także po zmianie godzin doby łowiska (R281).
- [ ] Panel właściciela zaznacza tak jak przed zadaniem (testy `ManageCalendar` bez zmian zachowania), na wspólnej usłudze.
- [ ] Kalendarz strony łowiska i konfigurator są komponentami Livewire; `portal.js` nie ma podmiany fragmentu ani
      obsługi dymka komórki; linki przełączników i klikalnych komórek mają `href` z parametrami i działają bez skryptu
      (test odpowiedzi GET, R287).
- [ ] Komponenty odrzucają podmienione właściwości zablokowane i błędne wartości z adresu; łowisko wycofane z publikacji
      między żądaniami przestaje odpowiadać (testy `Livewire::test`, R278).
- [ ] Komponent na stronie `/en/…` po akcji renderuje się po angielsku (R277).
- [ ] Łowisko z wyłączoną publiczną dostępnością: zaznaczenie i wycena zakresu nie ujawniają zajętości (R289).
- [ ] Składnik ceny ma jedno brzmienie w panelu zaznaczenia, konfiguratorze, podsumowaniu i „Moich rezerwacjach" (R290).
- [ ] Testy wspólnej usługi zaznaczania (wszystkie przypadki kliku) i opisu doby (strefa łowiska, doba inna niż 13:00,
      oba źródła chwil).
- [ ] `MANUAL.md` opisuje nową ścieżkę rezerwacji wędkarza (R294).
- [ ] Bramka złożoności zielona bez podnoszenia wpisów baseline'u; Pint.
- [ ] Testy w zakresie z sekcji „Zakres testów".

## Zakres testów

- **Tier:** T3
- **Uruchamiamy:** `docker compose exec app php artisan test`
- **Uzasadnienie:** zmiana kontraktu kalendarza panelu i portalu, konfiguratora (wejście do `OrderPlacement`), adresów
  portalu (`PortalRoutes`, `routes/**`), maili zakupu i „Moich rezerwacji" — dotyka każdej ścieżki sprzedaży; zmiana mechanizmu
  interakcji całego portalu (układ, skrypty, kalendarz) — T3 bez alternatywy.

## Zakres wyłączeń

- Zmiana stanowiska w konfiguratorze (nowy zakup).
- Okno 2 tygodni w portalu.
- Kopiowanie komponentu kalendarza panelu do portalu — portal ma własny komponent na `SaleCalendar` (cena, pakiety,
  przedsprzedaż) i bez danych rezerwacji (046); wspólne są usługi, nie komponent.
- Przenoszenie na Livewire innych stron portalu (konto, zakup pozwolenia, podsumowanie) — reguła z ADR-a obowiązuje
  przy ich następnej zmianie interakcji.
- Zmiany modelu zamówienia, migawki i realizacji (`od` + `doby` zostaje).
- Zmiana rezerwacji przez wędkarza po zakupie.

## Zmiany dokumentacji

- [ ] `docs/conventions/strona-publiczna.md` — §6 (zaznaczanie, model połówek, doba w nagłówku), §12 (konfigurator na datach, „Zmień termin")
- [ ] `docs/conventions/zakup-online.md` — §8 (konfigurator, przeliczanie na żywo, wyjazd → doby), §9 (opis pobytu w potwierdzeniu i mailach)
- [ ] `docs/conventions/rezerwacje.md` — §2 (wspólna usługa zaznaczania, opis doby)
- [ ] `docs/conventions/dostepnosc.md` — jeśli opis doby ląduje obok `FishingDayCalendar`
- [ ] `docs/processes/02-tworzenie-rezerwacji.md` — kanał wędkarza: wybór zakresu
- [ ] `docs/processes/07-zakup-online.md` — wejście z kalendarza (zaznaczenie zakresu zamiast „Rezerwuj" przy cenie),
      konfigurator na datach, mapa kodu (`PortalCalendar::breakdown()` → nowe miejsca)
- [ ] `MANUAL.md` — sekcja „Sprzedaż online" w rozdziale 15: wędkarz zaznacza pobyt w kalendarzu i klika „Rezerwuj"
      w panelu zaznaczenia, nie „w podpowiedzi z ceną"; pobyt w mailach i u wędkarza z godzinami doby (R294)
- [ ] ADR-022 ze statusem „superseded by ADR-038" + odsyłacz do [ADR-038](../../adr/ADR-038-livewire-w-portalu.md)
      (ADR-038 jest już przyjęty)
- [ ] `docs/conventions/strona-publiczna.md` — §4 (skrypty w układzie portalu), §6 przepisany pod komponent (bez podmiany fragmentu i `Vary`)
- [ ] `docs/conventions/autoryzacja.md` / `CLAUDE.md` — tylko jeśli reguła „właściwości komponentu na stronie anonimowej" wymaga wpisu ogólnego
- [ ] `CHANGELOG.md` — wpis w changelogu

## Ograniczenia techniczne

- Pliki konwencji: `strona-publiczna.md`, `zakup-online.md`, `rezerwacje.md`, `dostepnosc.md`, `cennik.md`, `integracje.md` (maile).
- `PortalCalendar`, `ManageCalendar` i `ReservationBooking` są ponad progiem złożoności — logikę wydzielać, nie dokładać gałęzi.
- Portal niczego nie liczy (`strona-publiczna.md` §1) — wycena i sprzedawalność wyłącznie z warstwy oferty.
- Prywatność zajętości (046): pasek „Zajęte" bez danych rezerwacji, także w wierszu kalendarza w konfiguratorze.
- Livewire 4 jest już zależnością (Filament) — użycie w portalu nie zmienia `composer.json`. Komponenty portalu poza
  `resources/views/components/` i `app/Filament/` (`strona-publiczna.md` §4), np. `app/Livewire/Portal/` i
  `resources/views/livewire/portal/` + `@source` w `portal.css`.
- Ciasteczka: Livewire nie może dokładać nowych ciasteczek poza sesją i `XSRF-TOKEN` (strona „Pliki cookie", brak banera).

## Otwarte pytania (dla `/review-task`) — zamknięte 08.12.2026

1. ADR zastępujący ADR-022 → [ADR-038](../../adr/ADR-038-livewire-w-portalu.md), decyzja autora: opcja B (R275).
2. Nazwy i miejsce wspólnych klas → R280.
3. Nazwy parametrów zaznaczenia → R279.
4. Ograniczenie pola „Wyjazd" → R291.

## Rozstrzygnięcia

- Decyzje autora z 08.12.2026: pierwszy klik = najkrótszy sprzedawalny pobyt; okno portalu 7 dni; wspólna usługa
  i spójne mechanizmy w panelu i portalu (wariant „wspólny mechanizm, nie kopia komponentu"); zmiana stanowiska = nowy
  zakup; przeliczanie konfiguratora na żywo (zmienia 076 R222); jedno zadanie.
- Decyzje autora z 08.12.2026 (cd.): **jedna technologia interakcji w portalu — Livewire** (wariant A), zamiast podziału
  „kalendarz na adresie, konfigurator na Livewire", który dawałby dwie implementacje zaznaczania; zmiana mechanizmu
  w tym samym zadaniu, bez osobnego etapu przepisania (obecny mechanizm i tak nie spełnia wymagań, a dwa zadania to
  podwójny przegląd i elementy do natychmiastowego usunięcia); tier T3.

Rozstrzygnięcia z `/review-task` (08.12.2026). R284–R286 to odpowiedzi autora na pytania przeglądu; pozostałe wynikają
z kodu i konwencji.

- **R275 — mechanizm interakcji opisuje [ADR-038](../../adr/ADR-038-livewire-w-portalu.md); sekcja „0" wymagań jest jego
  streszczeniem.** Decyzja spełnia trzy warunki ADR (zasięg na przyszłe elementy portalu, koszt odwrócenia, pytanie
  „dlaczego jednak Livewire"). Autor wpisał decyzję 08.12.2026: opcja B.
- **R276 — nazwy parametrów adresu podaje metoda `queryString()` komponentu, nie atrybut `#[Url(as: …)]`.** Nazwa
  w atrybucie jest stałą, a nazwy zależą od języka (`PortalRoutes`); Livewire 4.4.11 obsługuje `queryString()`
  (sprawdzone w `vendor`, `SupportQueryString`).
- **R277 — język żądań aktualizacji: `SetPortalLocale` jako trwałe middleware Livewire**
  (`Livewire::addPersistentMiddleware()` w `AppServiceProvider`). Trasa aktualizacji Livewire nie należy do grupy tras
  portalu, więc bez tego strona `/en/…` po pierwszym kliknięciu renderowałaby się po polsku. Jedna implementacja języka
  zamiast drugiej w komponencie.
- **R278 — komponent nie trzyma modeli we właściwościach publicznych.** Identyfikator łowiska (w konfiguratorze także
  stanowiska) jest `#[Locked]`; rekord pobiera się przy każdym żądaniu z tego samego zakresu co dziś kontroler:
  `Fishery::published()` na stronie łowiska (dziś prywatna `PortalController::publishedFishery()` — wyszukiwanie ma
  zostać jednym miejscem wspólnym dla kontrolera i komponentu) i `OnlineSale::fisheryBySlug()` w konfiguratorze.
  Przy pierwszym renderze komponent dostaje przez `mount()` łowisko wczytane przez `PortalFisheryPage::load()`
  i wyciąg zasad strony — rzeczy wspólne liczą się raz na stronę, jak dziś (`strona-publiczna.md` §6); przy żądaniu
  aktualizacji wczytuje je sam. Stan rozpoznają `PortalCalendar` i `StayPurchaseState` — komponent nie ma własnej
  walidacji.
- **R279 — jeden słownik zaznaczenia w kalendarzu i w konfiguratorze: `st` / `pos` (ID stanowiska), `od` / `from`,
  `doby` / `nights`.** Zamówienie, `StayPurchaseState`, „Zmień wybór" i adres powrotu po logowaniu już mówią
  `od` + `doby`; druga postać tego samego (dzień wyjazdu) wymagałaby przeliczeń na każdej granicy i reguły na konflikt.
  Dzień wyjazdu jest tylko parametrem wejściowym konfiguratora (`do` / `to`) — potrzebuje go formularz bez skryptu.
  ⚠️ `st` w kalendarzu zmienia znaczenie: dziś niesie ETYKIETĘ stanowiska (karta na telefonie), po zadaniu — ID
  stanowiska zaznaczenia. Stary adres z etykietą spada do braku zaznaczenia.
- **R280 — wspólne klasy: `App\Services\StayRangeSelection` (reguła kliku; niezmienna wartość: stanowisko, pierwsza
  i ostatnia doba) i `App\Services\StayDescription` (opis pobytu).** Płasko w `app/Services/`, jak `ReservationCalendar*`
  i `Stay*`; bez nowego podkatalogu.
- **R281 — opis pobytu ma dwa źródła chwil i jeden format.** Zakres niezapisany: `FishingDayCalendar`. Pobyt zapisany:
  `starts_at` / `ends_at` pozycji zamówienia albo rezerwacji. ⚠️ Opis zapisanego pobytu z bieżących godzin doby
  zmieniałby historię po zmianie ustawień łowiska (ADR-026) — a zwykły test tego nie złapie, stąd osobne kryterium.
- **R282 — „doba wybieralna" w portalu to doba, której wędkarz nie widzi jako niedostępnej.** Wybieralna: komórka
  sprzedawalna, „zacznij wcześniej" i odmowa dotycząca POBYTU (minimalny i maksymalny pobyt, pakiet, przedsprzedaż,
  pozwolenie). Niewybieralna: przeszłość, „Zajęte" (wyłącznie przy pokazywanej zajętości), blokada łowiska, poza
  okresem sprzedaży i horyzontem, stanowisko wycofane, brak ceny, brak konfiguracji doby. Podział powodów na „doby"
  i „pobytu" ma jeden dom — metodę w `SaleUnavailabilityReason` (enum już tak je grupuje w opisie), nie warunek
  w widoku. Dzień z zajętą drugą połową jest poprawnym dniem WYJAZDU, jak w panelu. Ostateczną odpowiedź o zakresie
  daje `StayOffer` — obcięcie zaznaczenia to wygoda, nie reguła sprzedaży.
- **R283 — pierwszy klik:** komórka sprzedawalna → jej najkrótszy pobyt; komórka „zacznij wcześniej" → pakiet od
  `startEarlierOn` (pierwsza doba może leżeć w poprzednim tygodniu); komórka niewybieralna → nic. W adresie pierwszy
  klik to `st` + `od` bez `doby` — długość dobiera warstwa oferty przy rozpoznaniu stanu.
- **R284 — dymek ceny po najechaniu na komórkę znika (decyzja autora).** Rozbicie widać po kliknięciu, w panelu
  zaznaczenia; z `portal.js` wypada `placeTip` i kontrakt `data-calendar-tip`. Widok częściowy rozbicia
  (`calendar-breakdown`) przechodzi do panelu zaznaczenia.
- **R285 — panel zaznaczenia na komputerze to dymek przy zaznaczeniu, jak w panelu właściciela (decyzja autora).**
  Dymek zaczepia się o widoczną część paska zaznaczenia; gdy w widocznym tygodniu nie ma żadnej doby pobytu
  (zaznaczenie przeżyło zmianę tygodnia), zaczepia się o etykietę wiersza tego stanowiska — panel nie znika razem
  z paskiem. Siatka nie ma kontenera z `overflow`, więc dymek pozycjonuje się w niej bez przypinania do okna.
  Na telefonie panel jest pasem przyklejonym do dołu; treść obu to jeden widok częściowy.
- **R286 — telefon: wiersz tygodnia w karcie stanowiska (decyzja autora).** Zastępuje dzisiejszą kartę z rozbiciem
  ceny jednej doby. Wiersz jest tym samym widokiem częściowym co wiersz kalendarza w konfiguratorze, więc musi mieścić
  się w szerokości telefonu (dzień i stan, bez ceny w komórce).
- **R287 — klikalna komórka jest linkiem z adresem stanu PO kliknięciu** (`href`, `rel="nofollow"`,
  `wire:click.prevent`). Po usunięciu dymka z „Rezerwuj" to jedyna droga do rezerwacji bez skryptu. Adres wylicza
  `StayRangeSelection` (czysta funkcja); wybieralność dób wiersza zaznaczenia liczy się RAZ na render, także dla dób
  sprzed widocznego tygodnia — nie na komórkę.
- **R288 — zaznaczenie stanowiska, którego nie ma wśród widocznych wierszy, spada do braku zaznaczenia** (filtr grupy
  albo cechy, pojemność mniejsza niż liczba łowiących, stanowisko wycofane). Jedna reguła dla błędnego i dla
  niewidocznego stanu.
- **R289 — wycena zakresu w panelu zaznaczenia liczy się w tym samym trybie zajętości co siatka**
  (`PortalCalendar::showsOccupancy()`). Przy wyłączonej publicznej dostępności zajęta doba jest wybieralna i nie daje
  odmowy — inaczej zajętość przeciekałaby przez panel (046). Konfigurator działa tylko przy włączonej dostępności
  (`OnlineSale::availableIn()`), więc jego wiersz zawsze pokazuje „Zajęte".
- **R290 — jedno brzmienie składnika ceny, wzorcem jest `StayPriceExplanation`** („Łowiący", „Osoba towarzysząca",
  nazwa dopłaty, opłata rezerwacyjna, zniżka posiadacza). `AnglerReservationView::priceLines()` zachowuje kształt
  „doba po dobie" — zmienia się nazwa składnika, nie układ.
- **R291 — pole „Wyjazd" ma `min` (dzień po przyjeździe), nie ma `max`.** Maksymalny pobyt zależy od pakietu,
  przedsprzedaży i końca sezonu; `max` w widoku byłoby drugim domem tej reguły (`strona-publiczna.md` §1). Odmowa
  z `StayOffer` po wyborze wystarczy.
- **R292 — konfigurator bez skryptu zostaje formularzem GET** z przyciskiem „Przelicz cenę" w `<noscript>`. Portal
  działa bez skryptu na każdej stronie; tutaj kosztuje to jeden parametr wejściowy (R279).
- **R293 — „Zmień termin" przenosi do kalendarza tydzień pierwszej doby, stanowisko, liczbę łowiących i zaznaczenie.**
  Osoby towarzyszące, usługi i pozwolenie zostają w konfiguratorze: termin zmienia się tam w miejscu, a wyjście do
  kalendarza służy zmianie stanowiska, czyli nowemu zakupowi.
- **R294 — `MANUAL.md` wchodzi do zmian dokumentacji i do kryteriów akceptacji.** Rozdział 15 opisuje ścieżkę wędkarza
  słowami „przycisk »Rezerwuj« w podpowiedzi z ceną", która po R284 przestaje istnieć (ta sama zasada co 079 R272).

## Powiązane ADR-y

- [ADR-038 — Livewire jako mechanizm interakcji portalu wędkarza](../../adr/ADR-038-livewire-w-portalu.md) — decyzja
  autora: opcja B (08.12.2026)
- [ADR-022 — Mechanizm interakcji portalu wędkarza](../../adr/ADR-022-mechanizm-interakcji-portalu.md) — zastępowany przez ADR-038
- [ADR-026 — Zamrożenie warunków rezerwacji](../../adr/ADR-026-zamrozenie-warunkow-rezerwacji.md) — opis zapisanego pobytu (R281)
- [ADR-020 — Tailwind portalu i potok zasobów](../../adr/ADR-020-tailwind-portalu-i-potok-zasobow.md)
- [ADR-036 — Zamówienie, czasowa blokada zasobów i realizacja po płatności](../../adr/ADR-036-zamowienie-blokada-i-realizacja.md)
