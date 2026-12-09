# 086 — Dniówki i wejściówki: portal — kalendarz i zakup online

> **Połączone z dawnym zadaniem 087** (decyzja autora w `/review-task 086`, 08.12.2026): kalendarz portalu i zakup online
> dniówki i wejściówki w jednym zadaniu — bez stanu pośredniego, w którym przyciski zakupu nie mają dokąd prowadzić.

## Kontekst etapu 8 (wspólny dla zadań 081–086)

Specyfikacja etapu: [DNIOWKI-I-WEJSCIOWKI.md](../../project/DNIOWKI-I-WEJSCIOWKI.md) (ustalenia, rozstrzygnięcia R1–R17, przepływy, **mapa zmian** — wiersze tego zadania (także dawne „087")) i [makieta](../../project/mockups/makieta-081-dniowki-i-wejsciowki.html). W skrócie: **dniówka** to
rezerwacja nowego typu na jeden dzień na stanowisku (godziny dnia łowiska, np. 5:00–22:00, bez noclegu); **wejściówka**
to rezerwacja tego typu bez stanowiska — bez gwarancji miejsca i bez limitu. Cena za osobę (łowiący, towarzyszący), dwie
stawki; opłata rezerwacyjna opcjonalna i tylko przy dniówce ze stanowiskiem; posiadacz pozwolenia — wpływ wg rodzaju
pozwolenia (brak / tylko opłata rezerwacyjna / bez opłat), dniówki nie liczą się do limitów pozwolenia; stanowisko
„tylko dla posiadaczy" także dla dniówek. Sprzedaż w okresach sprzedaży dób; luki przy kolizji z dobami akceptowane
z obu stron; opcje: dniówki na wyznaczonych stanowiskach, horyzont sprzedaży (np. 48 h), godzina graniczna zakupu na
bieżący dzień. Potwierdzanie rezerwacji ręcznej jak dla dób. Kalendarz panelu i portalu — ta sama reguła kliku.

## Opis problemu

Wędkarz w portalu musi zobaczyć dniówki w kalendarzu, wybrać dniówkę, dobę albo wejściówkę i kupić dzień online na tej
samej ścieżce co pobyt (zamówienie, blokada, płatność, realizacja, potwierdzenie).

## Wymagania

### A. Kalendarz portalu (dawne 086)

- Dniówka (zajętość) jako prostokąt na całą komórkę — tylko przy publicznej dostępności, bez danych rezerwacji (046).
- **Pierwszy klik** w łowisku z dniówkami: zaznaczony cały dzień i okno z „Kup dniówkę" i „Zarezerwuj dobę" (jedna doba
  od godziny doby klikniętego dnia do następnego; przy niesprzedawalnej jednej dobie — najkrótszy sprzedawalny pobyt, R1);
  każdy przycisk z ceną; „Kup dniówkę" wyłączony z powodem, gdy dniówki nie da się kupić (R2). Klik w kolejny dzień:
  zaznaczanie w połówkach i okno „Rezerwuj" jak dziś (080). W łowisku bez dniówek — bez zmian.
- 086 **włącza** w portalu tryb „pierwszy klik = dzień" (`StayRangeSelection`, 085-R9), do tej pory w portalu wyłączony.
- Komórka: cena doby i „dzień N zł" (R12); luka = brak ceny (R11).
- **Nad kalendarzem:** jeden przycisk „Kup wejściówkę" (przy włączonej sprzedaży wejściówek) i liczba wejściówek na dzień
  (suma osób, 084-R8). Przycisk otwiera **osobny mały komponent Livewire** (086-R2): mały kalendarz dni z okresów
  sprzedaży, bez dni poza wyprzedzeniem i bez dnia bieżącego po godzinie granicznej (R4), dwa pola osób (R13). Bez
  skryptu przycisk jest zwykłym linkiem do strony zakupu wejściówki (sekcja B), która ma ten sam wybór dnia.
- Telefon: pasek nad listą stanowisk doby z „Kup wejściówkę" i licznikiem (R9); karta stanowiska z dwoma przyciskami.
- Komponenty Livewire wg ADR-038; parametr adresu zaznaczonego dnia w `PortalRoutes::CALENDAR_PARAMS` (086-R8).

### B. Zakup online (dawne 087)

- **Konfigurator dnia — osobna para klas** obok `StayConfigurator` / `StayPurchase` (086-R5, ADR-040): dniówka (stanowisko,
  dzień, obsada, usługi, pozwolenie przy stanowisku „tylko dla posiadaczy" — jak 076) i wejściówka (dzień, łowiący,
  towarzyszący, stały tekst „gdzie łowisz", R15); cena na żywo, opis terminu z godzinami dnia. Wspólne klocki z zakupem
  pobytu (pozwolenie z tego samego zamówienia, dane wymagane, logowanie w trakcie, R229 „stan inny niż rozpoznany nie
  tworzy zamówienia") — wydzielone, nie skopiowane.
- **Nowe adresy** (086-R6): `/pl/dniowka/{łowisko}` i `/pl/wejsciowka/{łowisko}`, `/en/day-ticket/{fishery}`
  i `/en/day-pass/{fishery}` — jeden dom w `PortalRoutes` (wzorem `STAY_PURCHASE_PAGE`), rejestrowane przed trasami
  regionu i łowiska, sprawdzić `PortalSlugs::RESERVED`.
- **Zamówienie:** pozycja dnia z typem i migawką (`OrderItem::SNAPSHOT_VERSION` 1 → 2, 086-R9); blokada slotu dla
  dniówki (`StayHold`), wejściówka bez blokady; realizacja przez `ReservationBooking::fulfil()` (084) kanałem `online`.
- Potwierdzenie, `OrderPaidMail`, `OrderSoldMail`, „Moje rezerwacje" — typ i godziny dnia; wejściówka bez stanowiska.
- Licznik wejściówek liczy wejściówkę dopiero po opłaceniu (R7, 084-R8).

### C. Polityka zwrotu dla dni (086-R4, R7)

- **Osobna polityka zwrotu dla dniówek i wejściówek** — ten sam mechanizm progów co polityka dób (021: godziny przed
  początkiem → % zwrotu), osobny zestaw na ekranie „Polityka zwrotu" łowiska (`ManageRefundPolicy`). Progi liczone od
  początku dnia.
- **Brak ustawionej polityki dni = bez zwrotu** (086-R7) — łowisko ustawia ją świadomie; ekran i podsumowanie zakupu
  mówią to wprost.
- Zamrożenie w warunkach rezerwacji i w migawce zamówienia jak dla dób (ADR-026); podsumowanie i mail pokazują zasady
  zwrotu dnia.

## Kryteria akceptacji

- [ ] Testy komponentów: pierwszy klik (dniówka + doba), drugi klik (pobyt), łowisko bez dniówek bez zmian, okno
      wejściówki, licznik, prywatność zajętości.
- [ ] Wędkarz kupuje dniówkę i wejściówkę, „płaci" atrapą, widzi zakup w „Moich rezerwacjach"; operator w kalendarzu.
- [ ] Odmowy: stanowisko zajęte, po godzinie granicznej, poza wyprzedzeniem, bez pozwolenia na stanowisku z wymogiem,
      brak ceny (083-R3).
- [ ] Polityka zwrotu dni: ustawiona — progi od początku dnia; pusta — „bez zwrotu" w podsumowaniu i mailu.
- [ ] Bez skryptu: „Kup wejściówkę" to link do strony zakupu wejściówki; strony zakupu działają formularzem GET.
- [ ] Zielone testy własne zadania (nowe i zmienione klasy) i Pint; pełny pakiet — w kroku 1 `/review-implementation` po pakiecie etapu 8.

## Zakres testów

- **Tier:** brak — **tylko testy własne zadania** (decyzja autora, 09.12.2026): klasy testów utworzone albo zmienione
  w tym zadaniu, bez T2 i bez T3 na końcu zadania.
- **Uruchamiamy:** `docker compose exec app php artisan test --parallel --filter="DayTicket|DayPass"` — filtr obejmuje nowe
  klasy (nazywaj je z `DayTicket` / `DayPass` w nazwie); **dopisz do filtra każdą istniejącą klasę testu, którą zadanie
  zmieniło** (lista z diffu `tests/`). Plus `docker compose exec app vendor/bin/pint`.
- **Tryb równoległy obowiązkowy:** każdy proces na własnym schemacie `lowiska_test_test_{N}` (`docs/operations/docker.md`).
  ⚠️ Nie uruchamiaj testów równocześnie w dwóch sesjach — przebiegi używają tych samych schematów i czyszczą sobie bazę.
- **Pełny pakiet** biegnie wyłącznie w kroku 1 `/review-implementation` po pakiecie zadań etapu 8 — tam wychodzą
  regresje w innych częściach aplikacji. `/implement-task` raportuje, że pełnego pakietu nie uruchomił, z odwołaniem do
  tej decyzji.
- **Uzasadnienie:** jak w 085; świadomy wyjątek od listy wyzwalaczy T3 w `CLAUDE.md` (migracja polityki zwrotu dni) — migrację i tak wykonują testy własne zadania przez `RefreshDatabase`.

## Zakres wyłączeń

- Prawdziwy operator płatności, zwroty i anulacje online (jak w etapie 7).
- Pole łowiska „gdzie łowisz z wejściówką" (R15 — stały tekst).

## Zmiany dokumentacji

- [ ] `docs/conventions/strona-publiczna.md` §6, §12
- [ ] `docs/conventions/zakup-online.md` (§1–§4, §7–§9)
- [ ] `docs/conventions/konfiguracja-lowiska.md` §9 — polityka zwrotu dni
- [ ] `docs/conventions/cennik.md` §8 — polityka zwrotu dni
- [ ] `docs/conventions/rezerwacje.md`
- [ ] `docs/processes/07-zakup-online.md`
- [ ] `docs/project/DNIOWKI-I-WEJSCIOWKI.md` — tylko jeśli implementacja zmieni regułę etapu
- [ ] `CHANGELOG.md` — wpis w changelogu

## Ograniczenia techniczne

- Pliki konwencji: `strona-publiczna.md`, `zakup-online.md`, `dostepnosc.md`, `cennik.md`, `rezerwacje.md`,
  `konfiguracja-lowiska.md`, `integracje.md`, `autoryzacja.md`.
- Po 084 i 085. `PortalCalendar` (`stayBars()` = 20) i `StayPurchase` — nie dokładać gałęzi; logika dnia w nowych klasach.
- ⚠️ Zadanie jest duże (kalendarz + zakup + polityka zwrotu). Przed `/implement-task` sprawdź, czy rozstrzygnięcia
  086-R5/R6 nadal pasują do klas powstałych w 084 (konfigurator dnia budowany na werdykcie dnia z 084-R3).

## Rozstrzygnięcia

- Z 081 (08.12.2026): „Zarezerwuj dobę" → najkrótszy sprzedawalny pobyt (R1); „Kup dniówkę" wyłączony z powodem (R2);
  okno wejściówki wyłącza dni spoza okresów, poza wyprzedzeniem i dziś po godzinie granicznej (R4), dwa pola osób (R13);
  telefon jak makieta P5 (R9); luka = brak ceny (R11); komórka: cena doby i „dzień N zł" (R12).
- Z 081 (dawne 087): „gdzie łowisz z wejściówką" — stały tekst (R15); ulga posiadacza przy wejściówce (R14); licznik
  liczy wejściówkę dopiero po opłaceniu (R7).

Z `/review-task 086` (08.12.2026). 086-R1…R7 to odpowiedzi autora; R8–R9 wynikają z konwencji i kodu.

- **086-R1 — 086 i 087 połączone** w jedno zadanie — bez stanu pośredniego z przyciskami zakupu bez celu.
- **086-R2 — okno „Kup wejściówkę" to osobny mały komponent Livewire** obok `FisheryCalendar`; bez skryptu — link do
  strony zakupu wejściówki.
- **086-R3 — testy T3** (decyzja autora).
- **086-R4 — osobna polityka zwrotu dla dni** (dniówki i wejściówki).
- **086-R5 — konfigurator dnia: osobna para klas** obok `StayConfigurator` / `StayPurchase` (ADR-040); wspólne klocki
  zakupu wydzielone, nie skopiowane.
- **086-R6 — nowe adresy** zakupu dniówki i wejściówki (PL `dniowka`, `wejsciowka`; EN `day-ticket`, `day-pass`).
- **086-R7 — polityka zwrotu dni: progi jak w 021, brak ustawionej = bez zwrotu.**
- **086-R8 — zaznaczony dzień w adresie kalendarza:** nowy klucz w `PortalRoutes::CALENDAR_PARAMS` (np. `dniowka=1` /
  `day-ticket=1` obok `st` i `od`) — stan linkowalny jak zaznaczenie pobytu (ADR-038); okno wejściówki nie trafia do
  adresu kalendarza (jego wybór niesie adres strony zakupu).
- **086-R9 — migawka pozycji zamówienia:** `OrderItem::SNAPSHOT_VERSION` 1 → 2 (typ, godziny dnia, polityka zwrotu dnia;
  rozstrzyga pytanie odłożone w 084-R10).
- **086-R10 — testy: tylko własne zadania, bez tieru** (decyzja autora, 09.12.2026) — zastępuje 086-R3; świadomy wyjątek od wyzwalacza T3 „migracje” z `CLAUDE.md`; pełny pakiet wyłącznie w przeglądzie pakietu.

## Powiązane ADR-y

- [ADR-039](../../adr/ADR-039-dniowka-i-wejsciowka-w-modelu-rezerwacji.md), [ADR-040](../../adr/ADR-040-dzien-w-warstwie-oferty-i-cennika.md)
- [ADR-036 — Zamówienie, czasowa blokada zasobów i realizacja po płatności](../../adr/ADR-036-zamowienie-blokada-i-realizacja.md)
- [ADR-038 — Livewire w portalu](../../adr/ADR-038-livewire-w-portalu.md)
- [ADR-026 — Zamrożenie warunków rezerwacji](../../adr/ADR-026-zamrozenie-warunkow-rezerwacji.md)
