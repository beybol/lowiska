# 058 — Wymóg pozwolenia na stanowisku i limity rezerwacji pozwolenia

## Opis problemu

Po zadaniach 056 i 057 łowisko definiuje **rodzaje** pozwoleń długookresowych, ale nie ma jak powiedzieć,
**co posiadanie pozwolenia zmienia w rezerwacjach** ([POZWOLENIA-DLUGOOKRESOWE.md](../../project/POZWOLENIA-DLUGOOKRESOWE.md)):
które stanowiska może zarezerwować tylko posiadacz pozwolenia i ile rezerwacji może mieć posiadacz.

Pierwsza wersja tego zadania (06.12.2026) przewidywała osobną stronę „Zasady pozwoleń” z globalnym wymogiem,
zastrzeżeniami stanowisk (lista włączająca albo wyłączająca) i limitami per łowisko. Po przeglądzie makiety autor
uprościł model (06.12.2026): **wymóg żyje na stanowisku, limity na rodzaju pozwolenia** — bez nowej zakładki.

## Wymagania

### Wymóg pozwolenia na stanowisku

- **Pole w formularzu stanowiska:** „Rezerwacja wymaga pozwolenia” — wielokrotny wybór rodzajów pozwoleń
  **obejmujących łowisko stanowiska** (zakres z 057). Pusta lista = stanowisko dostępne dla każdego (jak dziś).
  Niepusta = stanowisko może zarezerwować wyłącznie posiadacz **jednego z wybranych** pozwoleń.
- **Które pozwolenia są na liście wyboru** (R3, R4). Sezon liczy się względem dzisiejszej daty w strefie łowiska:
  - **bieżące** (sezon obejmuje dziś) i **aktywne** — normalnie;
  - **przyszłe** (sezon jeszcze się nie zaczął), aktywne i nieaktywne — z wyróżnieniem (dopisek z sezonem), żeby
    dało się przygotować stanowiska, zanim pozwolenie wejdzie do sprzedaży;
  - **przeszłe** (sezon się skończył) oraz **bieżące nieaktywne** — ukryte;
  - **wyjątek:** pozwolenie ukryte, które jest już przypisane do tego stanowiska, zostaje na liście z dopiskiem
    („zakończone” albo „nieaktywne”), żeby dało się je świadomie odpiąć. Zapis formularza niczego nie gubi po cichu.
    Nowego ukrytego pozwolenia dodać się nie da — reguła na wartościach odrzuca je także przy podmienionym stanie.
  - Pusta granica sezonu (`valid_from`/`valid_to` = `NULL`, dane sprzed wymagalności pól) = sezon otwarty z tej strony.
  - Ta sama lista opcji obowiązuje w akcji zbiorczej „Wymagaj pozwolenia” (bez wyjątku dla przypisanych — akcja
    tylko dokłada).
- **Bez globalnego wymogu** — „całe łowisko tylko dla posiadaczy” = wszystkie stanowiska z wymogiem.
- **Bez wyjątku dla pozwolenia dla dziecka** — każdy wybrany rodzaj spełnia wymóg (decyzja autora, 06.12.2026).
- **Nowa tabela `long_term_permit_position`** (stanowisko ↔ rodzaj pozwolenia) o znaczeniu „stanowisko wymaga
  jednego z tych pozwoleń”. Zadanie 057 usunęło tabelę o tej nazwie bez znaczenia — tu wraca **z nowym
  znaczeniem**, opisanym w ADR-031 (aktualizacja).
- **Reguła na wartościach:** wybrane pozwolenia obejmują łowisko stanowiska — także przy podmienionym stanie
  komponentu (`autoryzacja.md` §4, warstwa 4).
- **Pozwolenie, które przestaje obejmować łowisko** (zmiana zakresu, przejście łowiska do innej organizacji),
  przestaje być wymogiem stanowiska — odczyt je pomija, wiersz zostaje (jak zakres liczony w 057).
- **Akcje zbiorcze na liście stanowisk** (wzorzec „Przypnij usługę” / „Odepnij usługę” z 020):
  - „Wymagaj pozwolenia” — dokłada wybrane rodzaje do zaznaczonych stanowisk;
  - „Zdejmij wymóg pozwolenia” — usuwa wybrane rodzaje (albo wszystkie) z zaznaczonych stanowisk.
  Zaznaczenie wszystkich stanowisk na liście obsługuje „całe łowisko”.
- **Widoczność:** plakietka na liście stanowisk (nazwy wymaganych pozwoleń) i dopisek w nagłówku wiersza
  kalendarza podglądowego (019) — bez zmiany komórek ceny i dostępności.
- **Utrzymanie sezonowe:** nowe pozwolenie na kolejny sezon trzeba przypisać do stanowisk (ustalenie autora:
  w pierwszym roku i tak trzeba to zrobić; jeśli w kolejnych latach okaże się problemem — wrócimy do tego).
  Pomocą jest akcja zbiorcza.

### Limity rezerwacji na rodzaju pozwolenia

- **Dwa pola w formularzu rodzaju pozwolenia (057)**, każde opcjonalne (puste = brak limitu, `NULL`):
  - **najwyżej N aktywnych rezerwacji naraz** — liczba całkowita **1–99** (R5). „Aktywna” = status oczekująca
    albo potwierdzona **i pobyt jeszcze się nie zakończył** (`ends_at` w przyszłości); rezerwacja w toku liczy
    się do końca pobytu (R1);
  - **najwyżej X dób w miesiącu kalendarzowym** — liczba całkowita **1–31** (R5). Każda doba liczy się do
    miesiąca **dnia swojego rozpoczęcia** (`FishingDay::startsOn`) w strefie łowiska; pobyt na przełomie
    miesięcy dzieli się między oba (R2).
  - Definicje „aktywnej” i „doby w miesiącu” trafiają do podpowiedzi pól i do konwencji — licznik buduje 4.2.
- Limit liczy się **na pozwolenie** — przy pozwoleniu na kilka łowisk **łącznie dla wszystkich łowisk zakresu**
  (decyzja autora, 06.12.2026).
- Widoczne na liście pozwoleń (kolumna „Limit rezerwacji”, obok limitu sprzedaży).
- **Kolumna „Stanowiska” na liście pozwoleń** (R6) — liczba stanowisk, które wymagają danego pozwolenia,
  pobierana razem z listą (`withCount`, bez N+1). Pomoc przy przygotowaniu nowego sezonu (nowe pozwolenie
  z zerem stanowisk widać od razu).

### Granica z 4.2

- W systemie nie ma posiadaczy (zakup — etap 4.2), więc **sprawdzanie wymogu i limitów przy zakładaniu
  rezerwacji powstaje w 4.2**. Ustalenia dla 4.2, zapisane w założeniach i roadmapie:
  - rezerwacja zapisuje, **z którego pozwolenia skorzystano** (limit liczy się po tym zapisie);
  - przy kilku pasujących pozwoleniach system wybiera **pierwsze z wolnym limitem, przy równych — z wcześniejszym
    końcem ważności** (decyzja autora, 06.12.2026).
- To zadanie: konfiguracja, jedno miejsce odczytu („jakie pozwolenia wymaga stanowisko”, „jakie limity ma
  pozwolenie”) i obraz w panelu.
- **Reguły dotyczą wyłącznie nowych rezerwacji** (decyzja autora, 06.12.2026) — przypisanie wymogu do stanowiska
  nie tworzy kolizji konfiguracji (ADR-027) i nie zmienia istniejących rezerwacji.
- Publiczna dostępność w portalu bez zmian.

### Projekt formularza

- Makieta przed implementacją: [`makieta-058-ustawienia-pozwolen.html`](../../project/mockups/makieta-058-ustawienia-pozwolen.html)
  (wersja 2). Rozstrzygnięcia z przeglądu makiety wiążą tak samo jak treść zadania.

## Kryteria akceptacji

- [x] Makieta (wersja 2) zaakceptowana przez autora przed `/implement-task` (06.12.2026; lista opcji wg R3/R4,
      nie wg makiety).
- [ ] Operator wybiera wymagane pozwolenia w formularzu stanowiska; opcje = pozwolenia obejmujące łowisko,
      filtrowane po sezonie i aktywności wg R3/R4 (bieżące aktywne, przyszłe z wyróżnieniem, przypisane ukryte
      z dopiskiem).
- [ ] Zapis odrzuca pozwolenie spoza zakresu łowiska — także przy podmienionym stanie komponentu.
- [ ] Akcje zbiorcze dokładają i zdejmują wymóg na zaznaczonych stanowiskach (także wszystkich).
- [ ] Pozwolenie, które wypadło z zakresu łowiska, nie jest już wymogiem (bez utraty wiersza).
- [ ] Wymóg widoczny na liście stanowisk i w kalendarzu podglądowym; komórki kalendarza bez zmian.
- [ ] Limity w formularzu pozwolenia: puste = brak, N w 1–99, X w 1–31; podpowiedzi z definicjami R1/R2;
      widoczne na liście pozwoleń.
- [ ] Kolumna „Stanowiska” na liście pozwoleń, bez N+1.
- [ ] Akcje zbiorcze zapisują wyłącznie stanowiska łowiska, każde po autoryzacji polityką.
- [ ] Jedno miejsce odczytu wymogu stanowiska i limitów pozwolenia, z testami.
- [ ] Zmiany w dzienniku zmian (stanowisko: lista pozwoleń; pozwolenie: limity).
- [ ] Zielony pełny pakiet testów (T3) i Pint.

## Zakres testów

- **Tier:** T3
- **Uruchamiamy:** `docker compose exec app php artisan test`
- **Uzasadnienie:** migracje (tabela `long_term_permit_position`, kolumny limitów w `long_term_permits`) —
  wyzwalacz T3. Szczególnie: `PositionResourceTest`, `LongTermPermitResourceTest`, `SaleCalendarPageTest`,
  `OwnerPanelTest`.

## Zakres wyłączeń

- Sprawdzanie wymogu i limitów przy rezerwacji, zapis użytego pozwolenia, reguła doboru — etap 4.2.
- Globalny wymóg pozwolenia i lista wyłączająca — zastąpione wymogiem na stanowisku (decyzja autora).
- Wymóg „dowolne pozwolenie” niezależny od sezonu — odłożony do czasu, aż coroczne przypisywanie okaże się problemem.
- Limity per łowisko — zastąpione limitami na pozwoleniu.
- Opłata rezerwacyjna i cena posiadacza — zadanie 060; usługi wymagające pozwolenia — zadanie 059.

## Zmiany dokumentacji

- [ ] `docs/conventions/konfiguracja-lowiska.md` §8 (stanowiska) i §11 (pozwolenia) — wymóg na stanowisku, limity
      z definicjami R1/R2, lista opcji R3/R4. ⚠️ Punkt §11 „Pozwolenie nie jest powiązane ze stanowiskami — dawne
      `long_term_permit_position` usunięto…” **przepisać**, nie dopisywać obok korekty.
- [ ] `docs/adr/ADR-031-…` — aktualizacja: `long_term_permit_position` wraca z nowym znaczeniem
- [ ] `docs/conventions/dziennik-zmian.md` — nowe pola
- [ ] `docs/project/POZWOLENIA-DLUGOOKRESOWE.md` — zrobione przy definicji zadania (06.12.2026); przy implementacji
      dopisać definicje R1 („aktywna rezerwacja”) i R2 („doba w miesiącu”) w ustaleniach dla 4.2
- [ ] `CHANGELOG.md` — wpis w changelogu

## Ograniczenia techniczne

- Pliki konwencji do przeczytania przed edycją: `konfiguracja-lowiska.md` (§8, §11), `autoryzacja.md` §4,
  `dostepnosc.md`, `panel-wlasciciela.md`, `dziennik-zmian.md`.
- Akcje zbiorcze — wzorzec `PositionResource::pinServiceBulkAction()` / `unpinServiceBulkAction()`;
  reguła na wartościach jak w `PositionResource::groups`.
- **Lista opcji ma jeden dom** (R3/R4) — ta sama metoda zasila formularz, akcję zbiorczą i regułę na
  wartościach; drugi zapis warunku sezonu to defekt (`CLAUDE.md`, „Logika ma jeden dom”).
- **Dziennik zmian relacji jawnie** — `sync()`/`attach()`/`detach()` nie logują się same
  (`dziennik-zmian.md` §4): wpis `updated` na stanowisku ze zbiorem przed/po, tylko przy zmianie; także
  z akcji zbiorczych (wzorzec `AdditionalServiceSync::pin()`/`unpin()`).
- **Eager-load wymogu** na liście stanowisk (plakietka) i w nagłówkach wierszy kalendarza podglądowego —
  bez zapytania per stanowisko.
- Pivot `long_term_permit_position` nie ma własnego zasobu — autoryzuje się przez stanowisko
  (`autoryzacja.md` §5); usunięcie stanowiska albo pozwolenia kasuje wiersze (FK `cascade`).

## Rozstrzygnięcia

- **Wymóg na stanowisku z listą rodzajów; bez globalnego wymogu i bez osobnej strony** (decyzja autora, 06.12.2026).
- **Akcja zbiorcza na stanowiskach — wszystkich lub wybranych** (decyzja autora, 06.12.2026).
- **Limity na rodzaju pozwolenia, łącznie dla zakresu** (decyzja autora, 06.12.2026).
- **Bez wyjątku dla pozwolenia dla dziecka** (decyzja autora, 06.12.2026).
- **Coroczne przypisanie nowych pozwoleń do stanowisk akceptowane** (decyzja autora, 06.12.2026).
- **Reguły dotyczą tylko nowych rezerwacji, bez kolizji konfiguracji** (decyzja autora, 06.12.2026).
- **Dla 4.2: rezerwacja zapisuje użyte pozwolenie; dobór — pierwsze z wolnym limitem, przy równych
  z wcześniejszym końcem ważności** (decyzja autora, 06.12.2026).

Z przeglądu `/review-task` (06.12.2026):

- **R1. „Aktywna rezerwacja” dla limitu N = oczekująca albo potwierdzona, której pobyt się nie zakończył**
  (`ends_at` w przyszłości). Rezerwacja w toku liczy się do końca pobytu, a zakończone nie zjadają limitu „naraz”.
- **R2. Doba liczy się do miesiąca dnia swojego rozpoczęcia** (`FishingDay::startsOn`, strefa łowiska) — spójnie
  z tym, jak system nazywa dobę; długi pobyt pod koniec miesiąca nie omija limitu.
- **R3. Lista wyboru pozwoleń stanowiska filtruje po sezonie i aktywności:** bieżące aktywne normalnie, przyszłe
  (aktywne i nieaktywne) z wyróżnieniem, przeszłe i bieżące nieaktywne ukryte (decyzja autora). Przyszłe zostają
  widoczne, bo wtedy przygotowuje się sezon; pozwolenie wyłączone w trakcie sezonu nie ma być nowym wymogiem.
  Pusta granica sezonu = sezon otwarty z tej strony. Odstępstwo od makiety (wersja 2), która pokazywała wszystkie
  nieaktywne wyszarzone.
- **R4. Pozwolenie ukryte wg R3, ale już przypisane do stanowiska, zostaje na liście z dopiskiem** („zakończone”
  / „nieaktywne”) — decyzja autora dla przeszłych, rozciągnięta przy przeglądzie na bieżące nieaktywne, bo
  problem jest ten sam: ukrycie przypisanej opcji gubiłoby ją po cichu przy zapisie albo nie dało jej odpiąć.
- **R5. Progi limitów: N od 1 do 99, X od 1 do 31.** Miesiąc nie ma więcej niż 31 dób; 99 odrzuca literówki.
- **R6. Kolumna „Stanowiska” na liście pozwoleń — w zakresie** (licznik przez `withCount`).
- **R7. Bez nowego ADR-a.** Znaczenie `long_term_permit_position` opisuje już aktualizacja ADR-031 z 06.12.2026;
  R1–R6 to definicje, progi i widoczność, odwracalne bez migracji danych.

## Powiązane ADR-y

- [ADR-031 — Rodzaj pozwolenia z zakresem łowisk](../../adr/ADR-031-zakres-lowisk-pozwolenia-dlugookresowego.md) — do aktualizacji
