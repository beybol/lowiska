# 084 — Dniówki i wejściówki: model, oferta i ścieżka zapisu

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

Konfiguracja (082) i ceny (083) nic nie dają, dopóki rdzeń nie umie zapisać dniówki i wejściówki, sprawdzić jej
sprzedawalności, wycenić jej i pogodzić z dobami. To warstwa, z której korzystają panel (085), portal (086) i zakup
online (086).

## Wymagania

- **Model** (ADR-039, 084-R1, R2): `ReservationKind` (`Stay` / `DayTicket` / `DayPass`); slot `SlotType::DayTicket` na czas
  dnia łowiska; wejściówka bez stanowiska i bez slotu; bez nowych kolumn terminu.
- **Sprzedawalność dnia:** okresy sprzedaży dób, horyzont, godzina graniczna, przełączniki sprzedaży, stanowiska
  wyznaczone, wymóg pozwolenia stanowiska („tylko dla posiadaczy" — także dla dniówek), pojemność stanowiska (dniówka).
- **Wycena:** stawki za osobę z 083; opłata rezerwacyjna tylko przy dniówce ze stanowiskiem, gdy włączona; wpływ
  pozwolenia posiadacza (brak / tylko opłata / bez opłat); bez wpływu na limity pozwolenia.
- **Kolizje:** dniówka D koliduje z dobą kończącą się i zaczynającą D (reguła przedziałów ADR-025, luki akceptowane);
  wejściówka nie zajmuje niczego.
- **Jedyna ścieżka zapisu** (`ReservationBooking`) zapisuje dniówki i wejściówki kanałem operatora i online; zamrożone
  warunki (ADR-026) z typem i godzinami dnia; potwierdzanie rezerwacji ręcznej w tym samym oknie co doby.
- **Licznik wejściówek na dzień** — suma wszystkich osób (łowiący + towarzyszący) z żywych rezerwacji typu wejściówka.
- **Najkorzystniejsze pozwolenie** — osobna klasa wielokrotnego użytku w `app/Services/Permits/` (084-R6).
- **Dymny test istniejących widoków** z dniówką i wejściówką (084-R4).
- Wyjaśnienie ceny (`StayPriceExplanation`) i opis terminu (opis doby z 080) znają dzień.

## Kryteria akceptacji

- [ ] Testy sprzedawalności, wyceny (z posiadaczem w trzech wariantach), kolizji w obie strony i licznika wejściówek.
- [ ] Ścieżka zapisu zapisuje dniówkę i wejściówkę i odmawia przy kolizji, wymogu pozwolenia, pojemności.
- [ ] Bramka złożoności bez podnoszenia baseline'u (`ReservationBooking` jest ponad progiem — logika w nowych klasach).
- [ ] Zielony pełny pakiet testów (T3) i Pint.

## Zakres testów

- **Tier:** T3
- **Uruchamiamy:** `docker compose exec app php artisan test --parallel`
- **Tryb równoległy obowiązkowy** (decyzja autora, 08.12.2026): każdy proces na własnym schemacie `lowiska_test_test_{N}`
  (`docs/operations/docker.md`). ⚠️ Nie uruchamiaj pakietu równocześnie w dwóch sesjach — oba przebiegi używają tych
  samych schematów `lowiska_test_test_{N}` i nawzajem czyszczą sobie bazę.
- **Uzasadnienie:** migracja, jedyna ścieżka zapisu rezerwacji, warstwa oferty i cennika — każda ścieżka sprzedaży.

## Zakres wyłączeń

- Ekrany (085, 086). Sloty półdniowe. Limity wejściówek.

## Zmiany dokumentacji

- [ ] `docs/conventions/dostepnosc.md`, `cennik.md`, `rezerwacje.md`, `pozwolenia-wedkarzy.md`
- [ ] `docs/processes/02-tworzenie-rezerwacji.md` — typy rezerwacji
- [ ] `docs/project/DNIOWKI-I-WEJSCIOWKI.md` — tylko jeśli implementacja zmieni regułę etapu
- [ ] `CHANGELOG.md` — wpis w changelogu

## Ograniczenia techniczne

- Pliki konwencji: `dostepnosc.md`, `cennik.md`, `rezerwacje.md`, `pozwolenia-wedkarzy.md`, `zakup-online.md`.
- Po 082 i 083; wg ADR-ów z 081.

## Na start `/review-task 084` (sesja bez kontekstu rozmowy z 08.12.2026)

Przeczytaj przed oceną zadania:
1. [Specyfikacja etapu — DNIOWKI-I-WEJSCIOWKI.md](../../project/DNIOWKI-I-WEJSCIOWKI.md) — „Ustalenia autora", „Rozstrzygnięcia" R1–R17,
   „Przepływy" i **„Mapa zmian" — wiersze z kolumną „084"**. Przebieg ustaleń i pytania do makiety —
   [zadanie 081](081-dniowki-i-wejsciowki-specyfikacja-i-makiety.md).
2. [ADR-039](../../adr/ADR-039-dniowka-i-wejsciowka-w-modelu-rezerwacji.md) i [ADR-040](../../adr/ADR-040-dzien-w-warstwie-oferty-i-cennika.md) — przyjęte, opcja A.
3. [Makieta](../../project/mockups/makieta-081-dniowki-i-wejsciowki.html) — sekcje P1, P2, P4.
4. Pliki konwencji z kolumny „Konwencje" mapy zmian.

Otwarte pytania znane z 081 — **rozstrzygnięte w `/review-task 084`** (084-R1…R11 niżej):
1. Pola dnia w `reservations` (ADR-039): `first_night_on`/`nights` = dzień/1 czy nowe, neutralne kolumny? Nazwy enuma typu (`kind`: stay/day/day_pass?).
2. Kształt werdyktu dnia (ADR-040: „w kształcie werdyktu doby") — wspólny interfejs z `StayOfferVerdict` czy osobna klasa z tym samym kontraktem?
3. Które wspólne klocki wydzielić najpierw (okresy sprzedaży, zajętość z typem slotu, wymóg pozwolenia, posiadacz) i jak zabezpieczyć, że nie zostaną skopiowane (test architektury?).
4. Test „żaden widok nie pada na wejściówce" (ADR-039) — w 084 jako kontrakt modelu, czy rozłożony na 085–087?
5. Zamrożone warunki dnia: podbicie `ReservationTerms::SCHEMA_VERSION` i `OrderItem::SNAPSHOT_VERSION`?
6. Zmiana godzin dnia a zapisane dniówki (ADR-025 pkt 10 / ADR-027) — zakres w 084 czy osobne zadanie?
7. Posiadacz kilku pozwoleń o różnym „Wpływie na dniówki" (083) — wpływ pozwolenia dobranego przez `PermitEntitlements`
   wg reguły 058 (jedno użyte pozwolenie zapisane w rezerwacji, jak przy dobie) czy najkorzystniejszy dla wędkarza?

## Rozstrzygnięcia

- Z 081 (08.12.2026): model wg ADR-039, warstwa oferty dnia wg ADR-040; licznik wejściówek tylko z wpisanych
  i opłaconych (R7); godzina graniczna wspólna (R3); ulga posiadacza przy wejściówce (R14); opłata rezerwacyjna dniówki
  osobną kwotą (R17).

Z `/review-task 084` (08.12.2026). 084-R1, R3, R4, R5 i R6 to odpowiedzi autora; pozostałe wynikają z ADR-ów, 082 R295,
specyfikacji i kodu.

- **084-R1 — bez nowych kolumn terminu.** Dniówka i wejściówka: `first_night_on` = data dnia, `nights` = 1, godziny dnia
  w `starts_at`/`ends_at` (zamrożone przy zapisie, ADR-026). Typ rezerwacji mówi, jak czytać pola — 107 miejsc czytających
  `first_night_on`/`nights` zostaje bez zmian; tam, gdzie znaczenie „doby" jest błędne dla dnia (opis terminu, rozbicie
  ceny, liczenie dób do limitów), decyduje typ.
- **084-R2 — nazwy wg zasady przedrostka (082 R295):** enum `ReservationKind` — `Stay` (`stay`, domyślny dla istniejących),
  `DayTicket` (`day_ticket`, dniówka), `DayPass` (`day_pass`, wejściówka); typ slotu dniówki — `SlotType::DayTicket`
  (`day_ticket`), nie gołe `Day` z ADR-039 (gołe `day_*` znaczy dobę). Dokładne nazwy klas może zmienić implementacja;
  wiąże zasada przedrostka.
- **084-R3 — werdykt dnia: wspólny interfejs.** Nowa klasa werdyktu dnia i mały interfejs (dostępne / powód odmowy /
  rozbicie ceny), który implementuje też `StayOfferVerdict` — ekrany 085 i 086 obsługują oba jednym kodem. Pola
  specyficzne dla doby (spoiwo, noc bez ceny) zostają tylko w werdykcie doby.
- **084-R4 — dymny test istniejących widoków w 084:** lista i szczegóły rezerwacji, kalendarz panelu, „Moje rezerwacje",
  maile o rezerwacji — z wejściówką (bez stanowiska) i dniówką z fabryki nic nie pada (ADR-039). Nowe ekrany testują
  085 i 086.
- **084-R5 — zmiana godzin dnia a zapisane dniówki — osobne zadanie po etapie 8** (wpis w roadmapie). W 084: dniówka ma
  zamrożone godziny; zmiana ustawień łowiska jej nie rusza i nie jest sprawdzana pod kątem kolizji — znane ograniczenie,
  zapisane w `dostepnosc.md`.
- **084-R6 — ulga posiadacza w cenie dnia: najkorzystniejsze pozwolenie dla wędkarza** (spośród ważnych w tym dniu
  i spełniających wymóg stanowiska), zapisane w rezerwacji jako użyte. ⚠️ **Wybór najkorzystniejszego pozwolenia to
  osobna, wielokrotnego użytku klasa w `app/Services/Permits/`** (decyzja autora) — jedno miejsce reguły „które pozwolenie
  daje wędkarzowi największą ulgę", z którego korzysta wycena dnia i z którego mogą skorzystać inne miejsca (np. doba,
  gdyby reguła 058 miała się zmienić); wycena dnia i ścieżka zapisu nie porównują ulg same. Dniówki nie zużywają limitów,
  więc wybór niczego wędkarzowi nie zabiera.
- **084-R7 — posiadacz przy wejściówce** (bez stanowiska): ważne w tym dniu pozwolenie obejmujące łowisko, bez wymogu
  stanowiska; `PermitEntitlements` dostaje wariant bez stanowiska (dziś `resolve()` wymaga `Position`).
- **084-R8 — licznik wejściówek** — suma osób (łowiący + towarzyszący) z rezerwacji typu wejściówka na dany dzień,
  które nie są anulowane ani wygasłe (także czekające na potwierdzenie — „wpisane"); zakup online tworzy rezerwację
  dopiero po opłaceniu, więc zamówienia w toku się nie liczą (R7).
- **084-R9 — limity pozwolenia** (`PermitLimits`, aktywne rezerwacje i doby w miesiącu) liczą wyłącznie rezerwacje typu
  `Stay` — dniówki i wejściówki pomijają (ustalenie 25).
- **084-R10 — wersje migawek:** `ReservationTerms::SCHEMA_VERSION` 3 → 4 (typ i godziny dnia w warunkach — konwencja
  `cennik.md` §5); `OrderItem::SNAPSHOT_VERSION` — decyzja w 086 (086-R9: 1 → 2), gdzie powstaje pozycja zamówienia dnia.
- **084-R11 — wspólne klocki obu warstw (ADR-040) — wydzielone, nie skopiowane:** okresy sprzedaży (zawieranie dnia
  w okresie liczy `FishingDayCalendar`), zajętość (`PositionAvailability` z typem slotu), wymóg pozwolenia stanowiska
  (`PermitRequirement`), status posiadacza (`PermitEntitlements`). Bez testu architektury; pilnuje przegląd implementacji.


## Powiązane ADR-y

- [ADR-039](../../adr/ADR-039-dniowka-i-wejsciowka-w-modelu-rezerwacji.md), [ADR-040](../../adr/ADR-040-dzien-w-warstwie-oferty-i-cennika.md) (z 081); [ADR-025](../../adr/ADR-025-zajetosc-stanowiska-jako-sloty-przedzialowe.md), [ADR-026](../../adr/ADR-026-zamrozenie-warunkow-rezerwacji.md)
