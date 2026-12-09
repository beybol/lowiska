
# 082 — Dniówki i wejściówki: konfiguracja łowiska

## Kontekst etapu 8 (wspólny dla zadań 082–087)

Specyfikacja etapu: [DNIOWKI-I-WEJSCIOWKI.md](../../project/DNIOWKI-I-WEJSCIOWKI.md) (ustalenia, rozstrzygnięcia R1–R17, przepływy, **mapa zmian** — wiersze tego zadania) i [makieta](../../project/mockups/makieta-081-dniowki-i-wejsciowki.html). W skrócie: **dniówka** to
rezerwacja nowego typu na jeden dzień na stanowisku (godziny dnia łowiska, np. 5:00–22:00, bez noclegu); **wejściówka**
to rezerwacja tego typu bez stanowiska — bez gwarancji miejsca i bez limitu. Cena za osobę (łowiący, towarzyszący), dwie
stawki; opłata rezerwacyjna opcjonalna i tylko przy dniówce ze stanowiskiem; posiadacz pozwolenia — wpływ wg rodzaju
pozwolenia (brak / tylko opłata rezerwacyjna / bez opłat), dniówki nie liczą się do limitów pozwolenia; stanowisko
„tylko dla posiadaczy" także dla dniówek. Sprzedaż w okresach sprzedaży dób; luki przy kolizji z dobami akceptowane
z obu stron; opcje: dniówki na wyznaczonych stanowiskach, horyzont sprzedaży (np. 48 h), godzina graniczna zakupu na
bieżący dzień. Potwierdzanie rezerwacji ręcznej jak dla dób. Kalendarz panelu i portalu — ta sama reguła kliku.

## Opis problemu

Łowisko nie ma dziś gdzie opisać sprzedaży dziennej: godzin dnia, tego, czy sprzedaje dniówki i wejściówki, na których
stanowiskach, z jakim wyprzedzeniem i z jaką opłatą rezerwacyjną za dniówkę.

## Wymagania

Numery R295–R306 odsyłają do „Rozstrzygnięć" tego zadania; R1–R17 — do specyfikacji etapu
([DNIOWKI-I-WEJSCIOWKI.md](../../project/DNIOWKI-I-WEJSCIOWKI.md)).

1. **Ekran „Sprzedaż i sezony" łowiska** (panel właściciela i admina) — nowa sekcja „Sprzedaż dzienna":
   - godziny dnia: początek i koniec, w strefie łowiska (R10, R299);
   - przełącznik „Sprzedaż dniówek" i osobny „Sprzedaż wejściówek";
   - przełącznik „Dniówki tylko na wyznaczonych stanowiskach" i — gdy włączony — wybór stanowisk (chipy, makieta A2;
     R296, R297);
   - wyprzedzenie sprzedaży dniówek i wejściówek w godzinach, jedno pole (R300);
   - godzina graniczna zakupu na bieżący dzień, jedna dla dniówki i wejściówki (R3, R301).
2. **Ekran „Cennik"** — w istniejącej sekcji „Opłata rezerwacyjna" drugie pole: opłata za dniówkę, puste = brak
   (R17, R298).
3. **Stanowiska** — flaga „sprzedaje dniówki" na stanowisku, ustawiana z trzech wejść jednym kodem zapisu: chipy na
   „Sprzedaż i sezony", pole w formularzu stanowiska, akcje zbiorcze „Sprzedawaj dniówki" / „Nie sprzedawaj dniówek"
   na liście stanowisk (R5, R296). Lista stanowisk pokazuje wyznaczenie.
4. **Walidacja i ostrzeżenia** wg R297 i R299.
5. **Dziennik zmian** dla nowych pól łowiska i flagi stanowiska (R304).
6. **Migracja**: kolumny `fisheries` i `positions` (R295).

## Kryteria akceptacji

- [ ] Operator ustawia i zapisuje na „Sprzedaż i sezony" wszystkie pola sekcji „Sprzedaż dzienna"; wartości wracają
  po odświeżeniu — w panelu właściciela i admina.
- [ ] Opłata rezerwacyjna za dniówkę zapisuje się na „Cennik"; puste pole = brak opłaty.
- [ ] Wyznaczenie stanowisk działa z trzech wejść (chipy, formularz stanowiska, akcje zbiorcze) i daje ten sam stan;
  stanowisko spoza łowiska wysłane z chipów jest odrzucane regułą na wartościach, a zapis bez uprawnienia `update`
  do stanowiska — odmową.
- [ ] Wyłączenie „tylko na wyznaczonych" nie zdejmuje flag stanowisk; ponowne włączenie przywraca wybór (R297).
- [ ] Walidacja wg R299; ostrzeżenie po zapisie przy włączonym „tylko na wyznaczonych" bez żadnego stanowiska (R297).
- [ ] Dziennik zmian: wpis łowiska z nowymi polami; po jednym wpisie na każde stanowisko, którego flaga się zmieniła.
- [ ] Kreator łowiska nie dostaje pól dnia; nowe łowisko ma sprzedaż dzienną wyłączoną, nowe stanowisko jest
  niewyznaczone (R303, R297).
- [ ] Testy formularzy, walidacji, akcji zbiorczych, reguły na wartościach i autoryzacji.
- [ ] Zielony pełny pakiet testów (T3), Pint, PHPStan bez nowych błędów i bez wzrostu złożoności kognitywnej.

## Zakres testów

- **Tier:** T3
- **Uruchamiamy:** `docker compose exec app php artisan test`
- **Uzasadnienie:** migracja (nowe kolumny `fisheries` i `positions`) — wyzwalacz T3 z `CLAUDE.md`. Punktowo w trakcie
  pracy: `docker compose exec app php artisan test --filter="SaleSettingsPageTest|FisheryPricingTabTest|ActivityLoggingTest"`
  plus testy stanowisk i ich akcji zbiorczych.

## Zakres wyłączeń

- Stawki dzienne i „wpływ na dniówki" w rodzaju pozwolenia (083).
- Sprzedawalność dnia, wyprzedzenie i godzina graniczna w działaniu, zapis dniówek i wejściówek (084) — 082 tylko
  zapisuje ustawienia i opisuje je w podpowiedziach pól.
- Ekrany kalendarzy (085, 086) i zakup online (087).
- Pytanie o aktualizację przyszłych dniówek przy zmianie godzin dnia (ADR-025 pkt 10) — w 082 dniówek jeszcze nie ma
  (R305).
- Nowa wartość `SaleMode` i przełącznik sprzedaży dób (łowisko wyłącznie z dniówkami) — R302.

## Zmiany dokumentacji

- [ ] `docs/conventions/konfiguracja-lowiska.md` §6 — sekcja „Sprzedaż dzienna" na „Sprzedaż i sezony"; opłata
  dniówki na „Cennik" (jedno pytanie na ekran); §8 — flaga stanowiska, trzy wejścia i jeden kod zapisu, flagi
  „uśpione" przy wyłączonym przełączniku.
- [ ] `docs/conventions/dostepnosc.md` §1 — pola dnia poza kreatorem; `day_start_time` / `FishingDay` znaczą dobę,
  ustawienia dnia mają przedrostek `day_sale_` (R295). Definicja i liczenie dnia — dopiero 084.
- [ ] `docs/conventions/dziennik-zmian.md` — bez zmian, jeśli kolumny logują się same (R304); dopisz wyłącznie przy
  odstępstwie.
- [ ] `MANUAL.md` — §4 „Sprzedaż i sezony" (sekcja „Sprzedaż dzienna"), §6 „Cennik" (opłata za dniówkę), §9
  „Stanowiska" (wyznaczanie stanowisk z dniówkami) — R306.
- [ ] `CHANGELOG.md` — wpis w `[unreleased]` (skill `changelog`).
- [ ] `docs/project/DNIOWKI-I-WEJSCIOWKI.md` — wg reguły „Jak zmieniać ten plik": R295 (przedrostek nazw pól dnia),
  R298 (opłata dniówki na „Cennik") i R300 (wyprzedzenie do początku dnia) jako rozstrzygnięcia etapu z datą
  i numerem zadania; wiersz `fisheries` mapy zmian bez opłaty dniówki, opłata dopisana do wiersza cennika.

## Ograniczenia techniczne

- Pliki konwencji: `konfiguracja-lowiska.md`, `panel-wlasciciela.md`, `dziennik-zmian.md`, `dostepnosc.md`,
  `autoryzacja.md` §4 (reguła na wartościach pola wielokrotnego wyboru).
- Specyfikacja etapu wiąże: [DNIOWKI-I-WEJSCIOWKI.md](../../project/DNIOWKI-I-WEJSCIOWKI.md) — ustalenia, R1–R17, mapa
  zmian.
- ⚠️ `PositionResource::form()` jest na ratchecie złożoności kognitywnej (17) — pole flagi w osobnej metodzie, bez
  wzrostu wartości.
- ⚠️ Ekran „Cennik" (`ManagePricing`) zmienia także 083 (stawki dzienne) — przy równoległej implementacji obu zadań
  uzgodnić kolejność zmian w tym pliku.

## Na start `/review-task 082` (sesja bez kontekstu rozmowy z 08.12.2026)

Przeczytaj przed oceną zadania:
1. [Specyfikacja etapu — DNIOWKI-I-WEJSCIOWKI.md](../../project/DNIOWKI-I-WEJSCIOWKI.md) — „Ustalenia autora",
   „Rozstrzygnięcia z przeglądu makiety" R1–R17, „Przepływy" i **„Mapa zmian" — wiersze z „082" w kolumnie „Zad."**.
2. [ADR-039](../../adr/ADR-039-dniowka-i-wejsciowka-w-modelu-rezerwacji.md) i [ADR-040](../../adr/ADR-040-dzien-w-warstwie-oferty-i-cennika.md) — przyjęte, opcja A.
3. [Makieta](../../project/mockups/makieta-081-dniowki-i-wejsciowki.html) — sekcje A2, P1 (nagłówek z zasadami).
4. Pliki konwencji z kolumny „Konwencje" mapy zmian.

Otwarte pytania znane ze specyfikacji — **rozstrzygnięte w `/review-task 082` (08.12.2026)**:
1. Gdzie żyją ustawienia dnia → kolumny `fisheries` (R295).
2. Wyznaczanie stanowisk → flaga stanowiska; chipy, formularz stanowiska i akcje zbiorcze (R296, R297).
3. Walidacja zależna i łowisko bez okresów sprzedaży → R299.
4. Zmiana godzin dnia a zapisane dniówki → obowiązek 084 (R305).

## Rozstrzygnięcia

- Ze specyfikacji etapu (08.12.2026): godzina graniczna jedna dla dniówki i wejściówki (R3); wyznaczone **stanowiska**, nie grupy,
  z akcjami zbiorczymi (R5); walidacja godzin dnia: koniec po początku, bez północy (R10); **osobna kwota** opłaty
  rezerwacyjnej dniówki (R17).

Z `/review-task 082` (08.12.2026). R295–R299, R300, R297 i R306 to odpowiedzi autora; pozostałe wynikają z ADR-ów,
konwencji i kodu. Numeracja kontynuuje globalną (080 kończy się na R294), żeby nie myliła się z R1–R17 specyfikacji.

- **R295 — ustawienia dnia to kolumny `fisheries`**, jak wszystkie dzisiejsze ustawienia sprzedaży łowiska (doba,
  reguły pobytu, opłaty, rezerwacje); osobne tabele mają tylko dane wielowierszowe (okresy, święta, cennik, blokady).
  ⚠️ **Nazwy z przedrostkiem `day_sale_` / `day_ticket_` / `day_pass_`**, nigdy gołe `day_*`: `day_start_time`,
  `day_end_time` i `FishingDay` znaczą DOBĘ. Propozycja: `day_sale_start_time`, `day_sale_end_time` (TIME, nullable),
  `day_ticket_sale_enabled`, `day_pass_sale_enabled`, `day_ticket_selected_positions_only` (bool, domyślnie `false`),
  `day_sale_horizon_hours` (nullable), `day_sale_cutoff_time` (TIME, nullable), `day_ticket_reservation_fee`
  (decimal jak `reservation_fee`, nullable); na stanowisku `sells_day_tickets` (bool, domyślnie `false`). Dokładne
  nazwy może zmienić implementacja; wiąże zasada przedrostka.
- **R296 — wyznaczanie stanowisk: flaga na stanowisku, trzy wejścia, jeden kod zapisu.**
  - Wejścia: chipy w sekcji „Sprzedaż dzienna" (jak makieta A2, widoczne przy włączonym „tylko na wyznaczonych"),
    pole w formularzu stanowiska i akcje zbiorcze „Sprzedawaj dniówki" / „Nie sprzedawaj dniówek" na liście stanowisk
    (wzorem wymogu pozwolenia, 058). Wszystkie trzy wołają jedną klasę zapisu w `app/Services/`, która autoryzuje
    jawnie `update` na każdym zmienianym stanowisku i zapisuje przez model (wpisy w dzienniku — R304).
  - Chipy: stanowiska łowiska w porządku naturalnym nazw (`Position::orderByName()`); wycofane z dopiskiem.
    ⚠️ Wartość pola wielokrotnego wyboru to dane od klienta — **reguła na wartościach** przyjmuje wyłącznie stanowiska
    tego łowiska (`autoryzacja.md` §4, warstwa 4); zawężenie opcji nie jest walidacją.
  - Lista stanowisk pokazuje wyznaczenie (kolumna z plakietką), z eager-loadem, jeśli wymaga relacji.
- **R297 — przełącznik „Dniówki tylko na wyznaczonych stanowiskach" jest kolumną łowiska.**
  - Wyłączony = dniówki na każdym stanowisku w sprzedaży. **Flagi stanowisk zostają** („uśpione", jak wymóg
    pozwolenia, który przestał obejmować łowisko) i wracają po ponownym włączeniu — wyłączenie niczego nie czyści.
  - Włączony bez żadnego wyznaczonego stanowiska = dniówki nie sprzedają się nigdzie; po zapisie **ostrzeżenie**, nie
    błąd (operator porządkuje konfigurację w dowolnej kolejności, `konfiguracja-lowiska.md` §7).
  - Nowe stanowisko jest niewyznaczone (`false`).
  - Przełącznik i chipy są widoczne przy włączonej sprzedaży dniówek; wyłączenie sprzedaży dniówek nie czyści ani
    przełącznika, ani flag.
- **R298 — opłata rezerwacyjna dniówki na ekranie „Cennik", jedna kwota.** Drugie pole w istniejącej sekcji
  „Opłata rezerwacyjna" obok kwoty za dobę; puste = brak opłaty. **Bez kolumny przełącznika** — stan wynika z kwoty
  (`konfiguracja-lowiska.md` §6: osobnej kolumny `*_enabled` dla stanu z danych nie ma). Opis sekcji mówi o obu
  kwotach; wejściówka nigdy nie ma opłaty (specyfikacja, „Ceny"). Ekran „Sprzedaż i sezony" odpowiada na pytanie KIEDY, ceny
  są na „Cennik" (tam 083 dokłada stawki dzienne). **Odbiega od makiety A2 i od wiersza `fisheries` w mapie zmian
  specyfikacji** (przełącznik i kwota na „Sprzedaż i sezony") — decyzja autora z 08.12.2026; specyfikację poprawia
  pozycja w „Zmianach dokumentacji".
- **R299 — walidacja sekcji „Sprzedaż dzienna".**
  - Początek i koniec dnia **wymagane, gdy włączona jest sprzedaż dniówek albo wejściówek**; bez sprzedaży dziennej
    mogą zostać puste.
  - Koniec po początku, bez przechodzenia przez północ (R10) — błąd walidacji. Godziny dnia nie zależą od godzin
    doby; bez ostrzeżeń o lukach (R10).
  - Wyprzedzenie i godzina graniczna opcjonalne — puste = bez ograniczenia.
  - Godzina graniczna **po** końcu dnia — błąd walidacji (oba pola są w tej samej sekcji, więc argument „kolejności
    porządkowania" nie działa). Równa końcowi — dozwolona; przed początkiem dnia — dozwolona (zakup na dziś tylko
    przed jego rozpoczęciem).
  - Łowisko bez okresów sprzedaży — bez ostrzeżenia: okresy są na tym samym ekranie, a doby też tego nie ostrzegają.
  - Wyłączenie przełączników sprzedaży nie czyści pozostałych pól sekcji.
- **R300 — wyprzedzenie liczone do POCZĄTKU dnia.** Dzień jest w sprzedaży, gdy jego początek wypada najpóźniej
  X godzin od teraz (granica domknięta, porównanie momentów w strefie łowiska). Przy 48 h i dniu 5:00–22:00: o 9:00
  da się kupić jutro i pojutrze, o 4:00 rano jeszcze nie pojutrze. Dzień już rozpoczęty mieści się zawsze — ogranicza
  go godzina graniczna. Jedno wyprzedzenie dla dniówki i wejściówki. Pole: liczba całkowita **1–8760** (rok);
  podpowiedź: „Dzień, który zaczyna się najpóźniej za tyle godzin, jest jeszcze w sprzedaży. Puste — bez
  ograniczenia." Regułę liczy 084.
- **R301 — godzina graniczna** dotyczy wyłącznie dnia bieżącego: zakup na dziś jest możliwy do tej godziny (w strefie
  łowiska); puste = do końca dnia. Liczy 084.
- **R302 — `sale_mode` bez zmian.** Doba zostaje trybem sprzedaży, dzień to osobna warstwa (ADR-040) włączana
  przełącznikami; nie dopisuj wartości do `SaleMode`. Łowisko wyłącznie z dniówkami (bez sprzedaży dób) — poza
  etapem; doby bez stawek i tak się nie sprzedają.
- **R303 — pola dnia poza `FisheryResource::fisheryDetailComponents()`**, jak pola doby (`dostepnosc.md` §1): łowisko
  powstaje niesprzedające, przełączniki domyślnie wyłączone.
- **R304 — dziennik zmian bez jawnych wpisów.** Nowe kolumny łowiska i flaga stanowiska są wypełnialne, więc logują
  się same (`dziennik-zmian.md` §3). Zapis flagi z chipów i akcji zbiorczych idzie przez `save()` na każdym
  stanowisku — nigdy masowy `UPDATE`, który ominąłby dziennik — i daje po jednym wpisie na zmienione stanowisko
  (`konfiguracja-lowiska.md` §8).
- **R305 — zmiana godzin dnia a zapisane dniówki** (ADR-025 pkt 10): w 082 dniówek nie ma, więc 082 nie dodaje pytania
  o aktualizację przyszłych. Obowiązek przechodzi do 084 (jego otwarte pytanie 6). Podpowiedź pól godzin w 082 mówi
  tylko, że godziny dotyczą dni sprzedawanych od zapisu.
- **R306 — dokumentacja użytkownika: każde zadanie etapu opisuje swoją część.** 082 dopisuje do `MANUAL.md` (§4, §6,
  §9) i do `CHANGELOG.md` `[unreleased]`; kolejne zadania dokładają swoje. Etap wychodzi w jednym wydaniu.

## Powiązane ADR-y

- [ADR-039](../../adr/ADR-039-dniowka-i-wejsciowka-w-modelu-rezerwacji.md), [ADR-040](../../adr/ADR-040-dzien-w-warstwie-oferty-i-cennika.md) (ze specyfikacji etapu) (dniówka w modelu rezerwacji; druga jednostka sprzedaży)
- [ADR-025](../../adr/ADR-025-zajetosc-stanowiska-jako-sloty-przedzialowe.md) — pkt 10 (zmiana godzin a zapisane terminy, R305)
- [ADR-006](../../adr/ADR-006-natywne-komponenty-filamenta-zamiast-recznych-przeplywow.md) — strony ustawień łowiska
