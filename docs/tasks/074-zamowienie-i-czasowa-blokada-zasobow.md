# 074 — Zamówienie i czasowa blokada zasobów

## Kontekst etapu 7 (wspólny dla zadań 073–078)

Wersja demonstracyjna sprzedaży online ([ROADMAPA.md](../project/ROADMAPA.md), etap 7, zmiana kolejności z 07.12.2026):
**tylko staging**, **ścieżka szczęśliwa**, **atrapa płatności zawsze kończąca się sukcesem** (o kształcie prawdziwej
płatności), **bez zwrotów i anulacji**. Rezerwacja stanowiska i zakup pozwoleń w pełnym zakresie reguł etapu 4.
**Jedno zamówienie = jedno łowisko sprzedaży**; pozwolenie może obejmować kilka łowisk organizacji. Wędkarz bez
pozwolenia, który wybiera stanowisko z wymogiem, w tej samej transakcji wybiera pozwolenie spełniające wymóg.
Dane wymagane przez łowisko przy każdym zakupie online (rezerwacji i pozwoleniu) — z „Danych dodatkowych” konta (072). Etap 7 idzie po 066, 067, 068 i 072.

## Opis problemu

Zakup wędkarza składa się z jednej lub kilku pozycji (rezerwacja, pozwolenie) opłacanych razem. Od wyboru do opłacenia
mija czas, w którym termin może kupić ktoś inny albo operator wpisać rezerwację telefoniczną. Ustalenie z 24.09.2026:
**zamówienie blokuje zasoby** (stanowisko, egzemplarze usług, miejsce w limicie sprzedaży pozwolenia) na czas płatności,
także wobec operatora; brak płatności zwalnia blokadę.

## Wymagania

- **Zamówienie** (nowy byt): łowisko sprzedaży, konto wędkarza (i jego relacja z łowiskiem), pozycje, kwota, waluta,
  status (stany wg „Rozstrzygnięć”: `awaiting_payment` → `paid` / `expired` / `abandoned` / `failed`), termin blokady, wersje
  dokumentów zaakceptowane przy zamówieniu, dziennik zmian.
- **Pozycje:** rezerwacja (parametry pobytu i wynik wyceny) i pozwolenie (rodzaj, posiadacz albo dziecko, dane wymagane);
  **„wszystko albo nic”** — zamówienie opłaca się i realizuje w całości.
- **Jedno łowisko sprzedaży** na zamówienie (pozwolenie może obejmować kilka łowisk).
- **Blokada (ADR-036, opcja A):** sloty `reservation_slots` i egzemplarze `reservation_service_items` należą do pozycji
  zamówienia (nullable `reservation_id` + nullable `order_item_id`, dokładnie jedno ustawione); miejsce w limicie sprzedaży
  pozwolenia liczone razem z pozwoleniami oczekującymi i aktywnymi (062) oraz pozycjami zamówień z niewygasłą blokadą.
- **Realizacja (ADR-036, R1):** z zamrożonej migawki pozycji, w jednej transakcji `WriteTransaction::run()`, bez ponownej
  wyceny i bez ponownego sprawdzania reguł sprzedaży i limitów; przejęcie slotów przez rezerwację.
- **Wygasanie blokady (R114):** rozstrzyga czas — blokada po terminie nie liczy się przy odczycie zajętości; sprzątanie
  i zmiana stanu na `expired` w istniejącej komendzie `reservations:expire`, idempotentnie; płatność po wygaśnięciu
  blokady — ponowne założenie blokady pod blokadą wiersza; przy konflikcie zamówienie `failed` (w demo bez zwrotu).
- **Kalendarz operatora i publiczna dostępność:** zablokowany termin widoczny jako zajęty (sposób pokazania — makieta 074, R52–R54).
- **Operator** nie może wpisać rezerwacji na zablokowany termin (jedyna ścieżka zapisu rezerwacji, `dostepnosc.md` §6).

### Projekt

- Makieta: [`makieta-074-zamowienie-i-blokada.html`](../project/mockups/makieta-074-zamowienie-i-blokada.html) — pytania 52–59.

## Kryteria akceptacji

- [ ] Makieta zaakceptowana (08.12.2026).
- [ ] Konto ma najwyżej jedno zamówienie oczekujące; nowe porzuca poprzednie i zwalnia jego blokadę (test).
- [ ] Dwa równoległe zamówienia na ten sam termin — drugie odrzucone (blokada wiersza, test).
- [ ] Operator nie zapisze rezerwacji na termin zablokowany zamówieniem.
- [ ] Blokada wygasa po terminie i zwalnia stanowisko, usługi i miejsce w limicie pozwolenia.
- [ ] Opłacenie zamówienia realizuje wszystkie pozycje albo żadnej (test na niepowodzenie jednej pozycji).
- [ ] Zielony pełny pakiet testów (T3) i Pint.

## Zakres testów

- **Tier:** T3
- **Uruchamiamy:** `docker compose exec app php artisan test`
- **Uzasadnienie:** migracje, zmiana zajętości stanowisk (rdzeń dostępności), nowa polityka zasobu admina.

## Zakres wyłączeń

- Płatność (075), zapis rezerwacji i pozwolenia z zamówienia (076, 077), ekrany (wg 073).
- Zwroty, anulacja opłaconego zamówienia, zamówienie z kilku łowisk.

## Zmiany dokumentacji

- [ ] `docs/conventions/dostepnosc.md` §6 (zajętość), `rezerwacje.md`
- [ ] nowy plik konwencji `docs/conventions/zakup-online.md` (zamówienie, blokada, realizacja; 075 dopisuje płatność)
      + jeden wiersz w tabeli routingu `CLAUDE.md` (zgoda autora, 08.12.2026)
- [ ] `docs/adr/ADR-025-…`, `ADR-026-…` — „Aktualizacja”: slot może należeć do pozycji zamówienia; warunki zamrażane
      w chwili zamówienia
- [ ] `docs/processes/` — nowy proces „Zakup online”
- [ ] `docs/operations/obraz-produkcyjny.md` — `reservations:expire` wygasza też zamówienia (bez nowego Joba)
- [ ] `CLAUDE.md` — model domenowy; `CHANGELOG.md`

## Ograniczenia techniczne

- Po 073 (makieta). Pliki konwencji: `dostepnosc.md`, `rezerwacje.md`, `cennik.md`, `autoryzacja.md`.

## Rozstrzygnięcia

- **Jedno zamówienie = jedno łowisko sprzedaży; „wszystko albo nic”** (decyzja autora, 07.12.2026).
- Z makiety 073 (08.12.2026): **zamówienie i blokada powstają przy wejściu na podsumowanie**, blokada 15 min, rozpoczęta
  płatność przedłuża ją do wyniku, najwyżej o 15 min, „Zmień wybór” zwalnia (R37); **najwyżej jedna rezerwacja** +
  pozwolenia w zamówieniu (R43); **numer zamówienia** — rok + 6 losowych znaków, unikalny, bez możliwości oszacowania
  sprzedaży (R48); kwota z chwili zamówienia (R50).

Decyzje autora z 08.12.2026 po przeglądzie makiety 074:

- **Stany zamówienia:** `oczekuje na płatność` → `opłacone` / `wygasłe` / `porzucone` („Zmień wybór”, blokada zwolniona
  od razu) / `nieudane` (spóźniona płatność i konflikt). Stan „otwarte” odpada — zamówienie powstaje razem z blokadą.
- **R52 — blokada w kalendarzu operatora:** żółty kreskowany pasek „Zakup online w toku · do gg:mm” (model połówek),
  popover z numerem zamówienia i czasem blokady; bez danych wędkarza do opłacenia; pozycja w legendzie i na liście dnia.
- **R53 — operator nie zwalnia ani nie nadpisuje blokady;** odmowa bez wyjątku operatora, z czasem końca blokady.
  Nowy powód odmowy w słowniku (G11): „zablokowane przez zakup online” — osobny od „zajęte”.
- **R54 — portal:** blokada to „Zajęte”, bez odróżnienia i bez danych.
- **R55 — zakup online tylko w łowisku z włączoną publiczną dostępnością.**
- **R56 — zamówienia w panelach:** łowisko — numer i stan przy rezerwacji i pozwoleniu (bez listy w demo); admin — lista
  zamówień tylko do odczytu.
- **R57 — wygasłe i porzucone zamówienia** niewidoczne dla wędkarza; zostają w dzienniku i na liście admina.
- **R58 — długość blokady** w konfiguracji aplikacji, bez ekranu; domyślnie 15 + 15 min.
- **R59 — blokada jako rodzaj slotu zajętości** w tej samej mechanice co rezerwacje (ADR-025) — rozstrzygnięte w ADR-036 (A + R1).

Rozstrzygnięcia z `/review-task` (08.12.2026):

- **R111 — ADR-036: opcja A + R1** (decyzja autora). Relacja z łowiskiem, rezerwacja i pozwolenie powstają dopiero
  przy realizacji; numer pozwolenia nadawany przy realizacji. Kolejność w transakcji realizacji: pozwolenie własne →
  pozwolenia dzieci → rezerwacja ze wskazaniem nowego pozwolenia. Kolejność blokad wierszy: stanowisko → rodzaj
  pozwolenia → pozwolenia-kandydaci → relacja → organizacja.
- **R112 — pułapka `ServiceStock::remaining()`:** filtr `where('reservation_id', '!=', $x)` gubi wiersze z `NULL`
  (blokady) — przepisać tak, by blokady zamówień zawsze się liczyły.
- **R113 — jedno oczekujące zamówienie na konto** (decyzja autora): nowe zamówienie porzuca poprzednie (`abandoned`)
  i zwalnia jego blokadę w tej samej transakcji.
- **R114 — wygasanie rozstrzyga czas** (decyzja autora): blokada po terminie nie liczy się przy odczycie zajętości ani
  limitu, a ścieżka zapisu usuwa ją pod blokadą wiersza stanowiska. Istniejąca komenda `reservations:expire`
  (już uruchamiana przez Job na stagingu) dodatkowo zmienia stan przeterminowanych zamówień na `expired` i zwalnia ich
  sloty. Bez nowej komendy i bez nowego Joba w GCP.
- **R115 — nazwy stanów w kodzie:** `awaiting_payment`, `paid`, `expired`, `abandoned`, `failed`.
- **R116 — przedłużenie:** rozpoczęcie płatności ustawia termin na pierwotny + 15 min; wartości w `config()` (R58).
- **R117 — spóźnione powiadomienie po wygaśnięciu:** ponowne założenie blokady pod blokadą wiersza; wolne → realizacja
  po cenie z zamówienia; konflikt → `failed`, płatność zostaje `paid`, wpis w dzienniku.
- **R118 — odmowa przy realizacji wycofuje całość;** zamówienie → `failed`. Test „wszystko albo nic” przez kontrakt
  realizacji pozycji z zaślepką (076 i 077 jeszcze nie istnieją).
- **R119 — realizację otwiera `WriteTransaction::run()`**, nigdy `DB::transaction()` (`dostepnosc.md` §6).
- **R120 — pozycja zamówienia** dostaje po realizacji `reservation_id` albo `permit_purchase_id` — tędy panel pokazuje
  numer i stan zamówienia (R56), z eager-loadem.
- **R121 — kwoty** w groszach (int), waluta jak w `reservation_terms`.
- **R122 — dziennik:** osobny kanał `orders`, bez czyszczenia.
- **R123 — zasób admina „Zamówienia”** tylko w `/admin`, tylko odczyt, własna polityka i uprawnienia Shielda
  (`ShieldPermissionNamesTest`); raport implementacji przypomina o `admins:sync` po wdrożeniu.
- **R124 — nowy powód odmowy** w `SaleUnavailabilityReason` (R53), sprawdzany tam, gdzie `Occupied`; operator nie ma
  dla niego wyjątku.
- **R125 — limit sprzedaży w formularzu operatora** pokazuje „N sprzedanych + M w zakupie online”.
- **R126 — wykrywanie kolizji konfiguracji** (ADR-027) pomija blokady zamówień.
- **R127 — sprzedaż online bez przełącznika w łowisku** (073 R105); warunek w jednej usłudze.

## Powiązane ADR-y

- [ADR-025 — Zajętość stanowiska jako sloty przedziałowe](../adr/ADR-025-zajetosc-stanowiska-jako-sloty-przedzialowe.md)
- [ADR-026 — Zamrożenie warunków rezerwacji](../adr/ADR-026-zamrozenie-warunkow-rezerwacji.md)
- [ADR-036 — Zamówienie, czasowa blokada zasobów i realizacja po płatności](../adr/ADR-036-zamowienie-blokada-i-realizacja.md)
