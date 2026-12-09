# 085 — Dniówki i wejściówki: panel właściciela

## Kontekst etapu 8 (wspólny dla zadań 081–086)

Specyfikacja etapu: [DNIOWKI-I-WEJSCIOWKI.md](../../project/DNIOWKI-I-WEJSCIOWKI.md) (ustalenia, rozstrzygnięcia R1–R17, przepływy, **mapa zmian** — wiersze tego zadania) i [makieta](../../project/mockups/makieta-081-dniowki-i-wejsciowki.html). W skrócie: **dniówka** to
rezerwacja nowego typu na jeden dzień na stanowisku (godziny dnia łowiska, np. 5:00–22:00, bez noclegu); **wejściówka**
to rezerwacja tego typu bez stanowiska — bez gwarancji miejsca i bez limitu. Cena za osobę (łowiący, towarzyszący), dwie
stawki; opłata rezerwacyjna opcjonalna i tylko przy dniówce ze stanowiskiem; posiadacz pozwolenia — wpływ wg rodzaju
pozwolenia (brak / tylko opłata rezerwacyjna / bez opłat), dniówki nie liczą się do limitów pozwolenia; stanowisko
„tylko dla posiadaczy" także dla dniówek. Sprzedaż w okresach sprzedaży dób; luki przy kolizji z dobami akceptowane
z obu stron; opcje: dniówki na wyznaczonych stanowiskach, horyzont sprzedaży (np. 48 h), godzina graniczna zakupu na
bieżący dzień. Potwierdzanie rezerwacji ręcznej jak dla dób. Kalendarz panelu i portalu — ta sama reguła kliku.

## Opis problemu

Operator musi widzieć dniówki i wejściówki w kalendarzu i móc je wpisywać tak jak doby.

## Wymagania

- **Kalendarz „Rezerwacje":** dniówka jako prostokąt na całą komórkę (bez ukosów), obok pasków dób z lukami; nad siatką
  wiersz „Wejściówki" z liczbą osób na dzień — widoczny, gdy sprzedaż wejściówek jest włączona **albo** w oknie są
  wejściówki (085-R3); klik w liczbę otwiera okno z listą wejściówek dnia (R16); przycisk „+ Wejściówka" tylko przy
  włączonej sprzedaży.
- **Reguła kliku** (wspólna usługa zaznaczania z 080, ta sama w portalu): w łowisku z dniówkami pierwszy klik zaznacza
  cały dzień — popover z „Dniówka" i „Doba" (jedna doba od godziny doby klikniętego dnia); klik w kolejny dzień
  przechodzi w zaznaczanie w połówkach jak dziś. W łowisku bez dniówek — bez zmian.
- **Popover pierwszego kliku** (łowisko z dniówkami): „+ Dniówka…" i „+ Doba…" otwierają szybki formularz z ustawionym
  typem; „+ Doba…" przy niesprzedawalnej jednej dobie — najkrótszy sprzedawalny pobyt (R1); „Zablokuj…" i „Pełny
  formularz →" (z typem w adresie) zostają (085-R1).
- **Wpis operatora** dniówki i wejściówki (szybki i pełny formularz) — **jeden `ReservationFormSchema` z polem typu**,
  sekcje zależne od typu wydzielone do małych klas (085-R2); typ w „Nowa rezerwacja" (R8); wyjątki operatora jak dla dób,
  potwierdzanie.
- Listy rezerwacji: typ rezerwacji (kolumna / filtr), szczegóły z godzinami dnia; maile o rezerwacji z typem.

## Kryteria akceptacji

- [ ] Operator wpisuje dniówkę i wejściówkę z kalendarza; dniówka widoczna jako prostokąt, licznik wejściówek rośnie.
- [ ] Reguła kliku działa jak w specyfikacji; w łowisku bez dniówek zachowanie bez zmian (istniejące testy kalendarza).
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
- **Uzasadnienie:** pełny pakiet trwa ponad 20 min także z `--parallel`, a w praktyce testy na końcu zadania nie wykrywały poprawek; całościowe sprawdzenie robi przegląd pakietu.

## Zakres wyłączeń

- Portal (086).

## Zmiany dokumentacji

- [ ] `docs/conventions/rezerwacje.md` §2 — dniówka w kalendarzu, reguła kliku
- [ ] `docs/conventions/panel-wlasciciela.md`
- [ ] `CHANGELOG.md` — wpis w changelogu

## Ograniczenia techniczne

- Pliki konwencji: `rezerwacje.md`, `panel-wlasciciela.md`, `konfiguracja-lowiska.md`, `integracje.md` (maile).
- `ManageCalendar` ponad progiem złożoności — logikę wydzielać. Po 084.

## Na start `/review-task 085` (sesja bez kontekstu rozmowy z 08.12.2026)

Przeczytaj przed oceną zadania:
1. [Specyfikacja etapu — DNIOWKI-I-WEJSCIOWKI.md](../../project/DNIOWKI-I-WEJSCIOWKI.md) — „Ustalenia autora", „Rozstrzygnięcia" R1–R17,
   „Przepływy" i **„Mapa zmian" — wiersze z kolumną „085"**. Przebieg ustaleń i pytania do makiety —
   [zadanie 081](081-dniowki-i-wejsciowki-specyfikacja-i-makiety.md).
2. [ADR-039](../../adr/ADR-039-dniowka-i-wejsciowka-w-modelu-rezerwacji.md) i [ADR-040](../../adr/ADR-040-dzien-w-warstwie-oferty-i-cennika.md) — przyjęte, opcja A.
3. [Makieta](../../project/mockups/makieta-081-dniowki-i-wejsciowki.html) — sekcje A1, A4.
4. Pliki konwencji z kolumny „Konwencje" mapy zmian.

Otwarte pytania znane z 081 — **rozstrzygnięte w `/review-task 085`** (085-R1, R2, R7, R8 niżej):
1. Popover pierwszego kliku w panelu: przyciski „+ Dniówka…" / „+ Doba…" otwierają szybki formularz (jak dziś „Zarezerwuj…"), a „Zablokuj…" i „Pełny formularz →" zostają?
2. Formularz wejściówki w Filamencie: osobny schemat czy `ReservationFormSchema` z polami zależnymi od typu (bez stanowiska, bez usług)?
3. Treść maili o rezerwacji dla dniówki i wejściówki (temat, opis terminu) — wspólne komponenty (`integracje.md` §2).
4. Bramka złożoności: `ManageCalendar` jest ponad progiem — co wydzielić przed dołożeniem stanu „dzień"?

## Rozstrzygnięcia

- Reguła kliku wspólna dla panelu i portalu (decyzja autora, 08.12.2026).
- Z 081 (08.12.2026): wpis wejściówki — „+ Wejściówka" nad kalendarzem i typ w „Nowa rezerwacja", dane jak przy dobie
  (R8); lista wejściówek dnia w oknie po kliknięciu licznika (R16); luka bez kreskowania (R11); „+ Doba…" przy
  niesprzedawalnej jednej dobie proponuje najkrótszy pobyt (R1).

Z `/review-task 085` (08.12.2026). 085-R1…R4 to odpowiedzi autora; R5–R9 wynikają z konwencji, specyfikacji i kodu.

- **085-R1 — popover pierwszego kliku:** „+ Dniówka…" / „+ Doba…" → szybki formularz z typem (jak dziś „Zarezerwuj…"),
  „Zablokuj…" i „Pełny formularz →" zostają; pełny formularz dostaje typ w adresie.
- **085-R2 — jeden schemat formularza z polem typu**; sekcje zależne od typu (termin dnia; przy wejściówce brak
  stanowiska i usług stanowiska) w małych klasach, żeby `ReservationFormSchema` (674 linie) nie rósł.
- **085-R3 — wiersz „Wejściówki" w kalendarzu panelu** — widoczny przy włączonej sprzedaży wejściówek albo gdy w oknie
  są wejściówki (sprzedane przed wyłączeniem); „+ Wejściówka" tylko przy włączonej sprzedaży.
- **085-R4 — testy T2** z odroczonym T3 na koniec pakietu etapu 8.
- **085-R5 — „Nowa rezerwacja" (R8):** wybór typu (Doba / Dniówka / Wejściówka) na górze formularza, tylko typy
  sprzedawane przez łowisko; w łowisku bez dni — bez pola. Wejściówka: data (domyślnie dziś), łowiący, towarzyszący,
  dane wędkarza jak przy dobie.
- **085-R6 — listy rezerwacji:** kolumna „Typ" (plakietka) i filtr typu (makieta A4); przy wejściówce stanowisko „—";
  termin dnia z godzinami dnia (opis z 084). Eager-load bez zmian.
- **085-R7 — maile o rezerwacji** (prośba o potwierdzenie, anulacja, wygaśnięcie) — **te same szablony**, termin z opisu
  dnia (084, `StayDescription`), typ w nagłówku treści („Dniówka", „Wejściówka"); bez nowych maili (`integracje.md` §2).
- **085-R8 — złożoność:** stan „dzień" w zaznaczeniu — w `StayRangeSelection` (wspólna reguła, 080); prostokąty dniówek
  i licznik wejściówek — w nowych klasach obok `ReservationCalendar` (jego `grid()` ma 23 przy progu 15 — nie dokładać
  gałęzi); popover pierwszego kliku — logika poza `ManageCalendar`, wzorem `PortalSelectionPanel`. Żaden wpis
  w `phpstan-complexity-baseline.neon` nie rośnie.
- **085-R9 — tryb „pierwszy klik = dzień" włącza wołający:** `StayRangeSelection` dostaje tryb dnia jako parametr;
  panel włącza go w 085 (łowisko sprzedające dniówki), portal przekazuje „wyłączony" aż do 086 — dzięki temu portal
  między 085 a 086 działa jak dziś, a reguła zostaje jedna. Testy zaznaczania portalu są w zakresie T2 (portal bez
  zmian zachowania).
- **085-R10 — testy: tylko własne zadania, bez tieru** (decyzja autora, 09.12.2026) — zastępuje 085-R4; pełny pakiet wyłącznie w przeglądzie pakietu.

## Powiązane ADR-y

- [ADR-039](../../adr/ADR-039-dniowka-i-wejsciowka-w-modelu-rezerwacji.md), [ADR-040](../../adr/ADR-040-dzien-w-warstwie-oferty-i-cennika.md) (z 081)
