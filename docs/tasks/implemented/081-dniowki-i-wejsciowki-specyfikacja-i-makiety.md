# 081 — Dniówki i wejściówki: specyfikacja i makiety

> **Specyfikacja etapu 8 obowiązuje w [`docs/project/DNIOWKI-I-WEJSCIOWKI.md`](../../project/DNIOWKI-I-WEJSCIOWKI.md)** (przeniesiona
> 08.12.2026). Ten plik zostaje zapisem przebiegu zadania: pytania do makiety, kandydaci na ADR, kryteria.

## Kontekst etapu 8 (wspólny dla zadań 081–087)

Etap 8 w [ROADMAPA.md](../../project/ROADMAPA.md). **To zadanie jest specyfikacją etapu i jedynym źródłem prawdy o jego
ustaleniach** (decyzja autora z 08.12.2026 — bez osobnego dokumentu w `docs/project/`, żeby reguły nie żyły w dwóch
miejscach). Składa się z: „Ustaleń autora" (rozmowa z 08.12.2026, z uzasadnieniami i odrzuconymi wariantami),
„Rozstrzygnięć" R1–R17, decyzji [ADR-039](../../adr/ADR-039-dniowka-i-wejsciowka-w-modelu-rezerwacji.md) i
[ADR-040](../../adr/ADR-040-dzien-w-warstwie-oferty-i-cennika.md), „Przepływów", „Mapy zmian" i
[makiety](../../project/mockups/makieta-081-dniowki-i-wejsciowki.html). Zadania 082–087 mają skrót; przy rozbieżności
wiąże ten plik.

## Opis problemu

Łowiska sprzedają wędkowanie dzienne — bez noclegu, także bez przypisanego miejsca. System zna dziś wyłącznie pobyt
liczony w dobach (np. 13:00–13:00) na konkretnym stanowisku: warstwa oferty i cennika mówi „doba" (`FishingDayCalendar`,
`StaySellability`, `StayOffer`, `StayPricing` — ADR-025 pkt 9), a rezerwacja zawsze ma stanowisko i slot (ADR-025 pkt 11).
`SlotType` ma jedną wartość (`fishing_day`) i jest przygotowany na nową jednostkę bez zmiany schematu.

Konsekwencje wskazane przez autora na starcie:
- kalendarz potrzebuje innej wizualizacji dnia — bez łamania komórki (bez modelu połówek);
- strata czasu łowiska: po dniówce (np. do 22:00) kolejny pobyt w dobach 13:00–13:00 może zacząć się dopiero
  następnego dnia o 13:00 — od 22:00 do 13:00 stanowisko stoi puste.

## Ustalenia autora (rozmowa 08.12.2026)

Numery w nawiasach to numery pytań z rozmowy — do odwołań.

### Model

- **Dniówka = rezerwacja nowego typu** (slot „dzień"), w istniejącym modelu rezerwacji (17).
- **Wejściówka = rezerwacja tego samego typu bez stanowiska** — „zdjąć wymaganie przypisania do stanowiska" (17).
- **Odrzucone: wejściówka jako osobny byt.** Autor: „zupełnie nowy model i nowa gałąź" — dublowałby zamówienie,
  potwierdzanie, „Moje rezerwacje" i panel, a różni się od dniówki tylko brakiem stanowiska.
- Konsekwencja do zapisania w ADR-ze: wejściówka nie ma slotu ani stanowiska, więc nie dotyczą jej zajętość,
  pojemność stanowiska i usługi stanowiska; ADR-025 pkt 11 („jedna rezerwacja = jedno stanowisko") dostaje wyjątek.

### Dzień i sprzedaż

- **Godziny dnia — jedna definicja na łowisko** (np. 5:00–22:00), osobna od doby (20).
- **Sprzedaż w tych samych okresach sprzedaży co doby** (27).
- **Horyzont sprzedaży dniówek** — ustawienie „maks. X h wyprzedzenia" (np. 48 h: dziś można kupić na jutro
  i pojutrze) (19c).
- **Godzina graniczna** — parametr łowiska: do której godziny w ciągu dnia można kupić wejściówkę na ten dzień (22, pkt 7).
- **Dniówki tylko na wyznaczonych stanowiskach** — opcja łowiska (19b).

### Ceny

- **Za osobę — „główna oś rozliczenia"**: łowiący i osoba towarzysząca (21).
- **Dwie stawki:** dniówka ze stanowiskiem i wejściówka (ustalenie wyjściowe).
- **Na start bez dopłat i bez przedsprzedaży** (21).
- **Opłata rezerwacyjna — opcja łowiska, wyłącznie przy dniówce ze stanowiskiem**; wejściówka jej nie ma, bo niczego
  nie rezerwuje (21, 26).

### Pozwolenia długookresowe

- **Wpływ na dniówki — opcja w rodzaju pozwolenia:** brak wpływu (pełna cena) / tylko opłata rezerwacyjna / bez opłat (25).
  Ustalenie wyjściowe autora: „jeśli mam pozwolenie długoterminowe, to płacę tylko opłatę rezerwacyjną, jeśli jest
  włączona, ale w definicji pozwoleń powinna być opcja wpływu na dniówki".
- **Dniówki nie liczą się do limitów pozwolenia** (aktywne rezerwacje, doby w miesiącu) (25).
- **Stanowisko „tylko dla posiadaczy pozwoleń" jest tylko dla nich także przy dniówce** (24).

### Wejściówki

- **Bez gwarancji miejsca i bez limitu — na początek** (18). Algorytm dostępności z puli stanowisk (liczba stanowisk
  − rezerwacje − sprzedane wejściówki) i limit dzienny — odłożone; autor dopuszcza je w przyszłości.
- **Liczba sprzedanych na dzień = suma wszystkich osób z zakupów** (łowiący i towarzyszący): jeden wędkarz kupił
  dla 1 osoby, drugi dla 3 → 4 (29, 32).

### Kolizje z dobami

- **Godzimy się na luki w obie strony** (19a): dniówka w dniu D wyklucza dobę kończącą się w D (rano) i zaczynającą się
  w D (po południu). Reguła kolizji przedziałów (ADR-025 pkt 3) robi to sama.
- Złagodzenie przez opcje łowiska: wyznaczone stanowiska (19b) i horyzont sprzedaży dniówek (19c).

### Potwierdzanie

- **Dniówka i wejściówka wpisane ręcznie wymagają potwierdzenia w tym samym oknie co rezerwacja ręczna**, gdy łowisko
  ma włączone „wymagaj potwierdzenia" (28). W przyszłości (płatności) — także opłaty, jeśli operator albo administrator
  nie oznaczył rezerwacji jako zapłaconej.

### Kalendarz — panel i portal, ta sama reguła (33)

- **Dniówka jako prostokąt na całą komórkę, bez ukosów** — zapis autora `/..../ [] /..../` (pkt 6). Dniówka zawsze
  koliduje z dobą kończącą się i zaczynającą tego samego dnia, więc w jej komórce nie ma połówek dób; luki to prawa
  połówka dnia przed i lewa połówka dnia po.
- **Pierwszy klik w łowisku sprzedającym dniówki:** zaznacza cały dzień i otwiera okno z dwoma przyciskami:
  **„Kup dniówkę"** (zakup dniówki) i **„Zarezerwuj dobę"** (jedna doba od godziny początku doby klikniętego dnia
  do tej godziny dnia następnego) (29, 34).
- **Klik w kolejny dzień** (gdy wędkarz zignoruje okno): okno zostaje, jego treść zmienia się na „Rezerwuj" (jak dziś),
  a zaznaczenie przechodzi w tryb połówkowy (pobyt w dobach, reguła z 080) (29).
- **Łowisko bez dniówek — bez zmian:** pierwszy klik = najkrótszy sprzedawalny pobyt (080) (34).
- **Wejściówka — jeden przycisk „Kup wejściówkę" nad kalendarzem** (nie w komórkach), tylko gdy sprzedaż wejściówek
  jest włączona w ustawieniach łowiska (29, 30). Klik otwiera **proste okienko: mały kalendarz i pole liczby osób**;
  dostępne dni = dni w okresach sprzedaży (31 — autor uprościł wcześniejszy pomysł z „dniami wolnymi w całości").
- **Nad kalendarzem — liczba wejściówek sprzedanych na dany dzień** (bez listy kupujących) (pkt 6).

### Poza tym zadaniem

- Zwroty, maile, „Moje rezerwacje", listy w panelu — rozstrzygane w zadaniach 084–087 (pkt 8).

## Przepływy

Wspólne dla trzech typów rezerwacji (doba, dniówka, wejściówka) — różnice w nawiasach.

1. **Wpis operatora** (panel, 085): kalendarz — pierwszy klik w dzień → „+ Dniówka…" / „+ Doba…" (najkrótszy
   sprzedawalny pobyt, R1); „+ Wejściówka" nad kalendarzem albo typ w „Nowa rezerwacja" (R8) → formularz z danymi
   wędkarza jak przy dobie → jedyna ścieżka zapisu `ReservationBooking` (wyjątki operatora jak dziś) → rezerwacja
   `pending`, gdy łowisko wymaga potwierdzenia (to samo okno i mail co dla doby, 28), w przeciwnym razie `confirmed`.
2. **Zakup online dniówki** (portal, 086 → 087): kalendarz — pierwszy klik → okno → „Kup dniówkę" → konfigurator
   jednego dnia (obsada, usługi, pozwolenie przy stanowisku „tylko dla posiadaczy" — jak 076) → logowanie →
   podsumowanie: zamówienie i blokada slotu dnia (`StayHold`, ADR-036) → płatność (atrapa) → realizacja
   (`ReservationBooking::fulfil()` z migawki, `confirmed`, `Paid`) → potwierdzenie, maile, „Moje rezerwacje".
3. **Zakup online wejściówki** (portal, 086 → 087): „Kup wejściówkę" → okno z małym kalendarzem i liczbą osób (R4,
   R13) → konfigurator / podsumowanie → zamówienie **bez blokady** (wejściówka niczego nie zajmuje) → płatność →
   realizacja → licznik dnia rośnie dopiero teraz (R7).
4. **Potwierdzanie i wygasanie** — bez zmian względem doby (045, 049): link w mailu, „Potwierdź" w koncie, wygaśnięcie
   po oknie; dotyczy także dniówki i wejściówki wpisanych ręcznie (28).

## Mapa zmian — co zmienia się w istniejących miejscach

Punkt wyjścia dla zadań 082–087. Kolumna „Konwencje" — pliki do przeczytania przed zmianą i do aktualizacji po niej.

| Miejsce dziś | Zmiana | Zad. | Konwencje |
|---|---|---|---|
| `fisheries` (ustawienia doby), `ManageSaleSettings` | sekcja „Sprzedaż dzienna": godziny dnia, przełączniki dniówek i wejściówek, wyprzedzenie w godzinach, godzina graniczna (R3), opłata rezerwacyjna dniówki — przełącznik i osobna kwota (R17); walidacja godzin (R10) | 082 | `konfiguracja-lowiska.md` §6–7, `dostepnosc.md` §1, `dziennik-zmian.md` |
| `positions` / ekran stanowisk | wyznaczenie stanowisk z dniówkami + akcje zbiorcze (R5) | 082 | `konfiguracja-lowiska.md` §8 |
| cennik łowiska (ekran cennika), `PriceRule` | jedna para stawek dziennych na łowisko — osobno od cennika regułowego (R6, ADR-040) | 083 | `cennik.md` |
| `LongTermPermit` (rodzaj pozwolenia) | „Wpływ na dniówki": brak / tylko opłata / bez opłat — także dla wejściówki (R14); poza limitami pozwolenia (25) | 083 | `konfiguracja-lowiska.md` §11, `pozwolenia-wedkarzy.md` §6 |
| zakładka „Cennik" w portalu | stawki dzienne, gdy łowisko sprzedaje dni | 083 | `strona-publiczna.md` §5 |
| `reservations`, `reservation_slots`, `SlotType` | typ rezerwacji, `position_id` nullable dla wejściówki, `SlotType::Day` (ADR-039) | 084 | `dostepnosc.md` §6, `rezerwacje.md` |
| `FishingDayCalendar`, `FishingDay` | „dzień łowiska" (przedział godzin dnia) obok doby — jedyny dom liczenia dnia | 084 | `dostepnosc.md` §1 |
| `PositionAvailability`, `BookingOccupancy` | zajętość z typem slotu: dniówka koliduje z dobami (luki z obu stron) — wspólny klocek obu warstw (ADR-040) | 084 | `dostepnosc.md` §2, §6 |
| nowa warstwa oferty dnia (obok `StaySellability`, `StayPricing`, `StayOffer`) | sprzedawalność dnia (okresy sprzedaży dób, wyprzedzenie, godzina graniczna, przełączniki, wyznaczone stanowiska, wymóg pozwolenia stanowiska, pojemność) i wycena za osobę z ulgą posiadacza; werdykt w kształcie werdyktu doby (ADR-040) | 084 | `cennik.md` §5, `dostepnosc.md` §4 |
| `ReservationBooking` + klasy decyzyjne w `app/Services/Booking/` | zapis dniówki i wejściówki: reguły warunkowane typem w jednym miejscu; wejściówka bez slotów, pojemności i usług stanowiska; `hold()` i `fulfil()` dla dnia | 084 | `dostepnosc.md` §6 |
| `ReservationTermsSnapshot`, `ReservationTerms::SCHEMA_VERSION` | typ i godziny dnia w zamrożonych warunkach | 084 | `cennik.md` §5 |
| `StayDescription`, `StayPriceExplanation` | opis dnia („pt 11.12.2026 od 5:00 do 22:00") i rozbicie ceny dnia — jeden format dla wszystkich ekranów | 084 | `dostepnosc.md` §1, `cennik.md` §5 |
| licznik wejściówek (nowy) | suma osób z wejściówek wpisanych i opłaconych na dzień (R7, 32) | 084 | `rezerwacje.md` |
| `StayRangeSelection` (wspólna reguła kliku) | stan początkowy „dzień" w łowisku z dniówkami; drugi klik → połówki (29, 33, 34) | 085 | `rezerwacje.md` §2, `strona-publiczna.md` §6 |
| `ManageCalendar`, `ReservationCalendar*`, `CalendarBarShape` | prostokąt dniówki, licznik i „+ Wejściówka", okno listy wejściówek dnia (R16), popover pierwszego kliku | 085 | `rezerwacje.md` §2, `panel-wlasciciela.md` |
| `ReservationResource`, `ReservationFormSchema`, `ReservationFormQuote`, `ManageReservations` | typ w formularzu i na liście (filtr), formularz bez stanowiska dla wejściówki (R8) | 085 | `rezerwacje.md` §1 |
| maile o rezerwacji (`resources/views/emails/reservation-*`) | typ i godziny dnia | 085 | `integracje.md` §2 |
| `PortalCalendar`, `PortalCalendarSelection`, `PortalSelectionPanel`, `SaleCalendar*`, komponent `FisheryCalendar` | komórka z ceną doby i „dzień N zł" (R12), prostokąt dniówki (prywatność 046), okno „Kup dniówkę / Zarezerwuj dobę" (R1, R2), licznik i „Kup wejściówkę" z oknem (R4, R13), telefon (R9) | 086 | `strona-publiczna.md` §6, §9 |
| `StayConfigurator`, `StayPurchaseState`, komponent `StayPurchase`, `StayPurchaseController` | konfigurator jednego dnia (dniówka, wejściówka), stały tekst „gdzie łowisz" (R15) | 087 | `zakup-online.md` §8, `strona-publiczna.md` §12 |
| `OrderPlacement`, `OrderItem` (migawka), `StayHold`, `Fulfilment\ReservationItemFulfiller` | pozycja dnia: blokada slotu dla dniówki, bez blokady dla wejściówki; realizacja z migawki | 087 | `zakup-online.md` §1–4 |
| `OrderSummary`, `OrderConfirmation`, `OrderPaidMail`, `OrderSoldMail`, „Moje rezerwacje" (`AnglerReservationView`) | typ i godziny dnia, wejściówka bez stanowiska | 087 | `zakup-online.md` §7, §9, `strona-publiczna.md` §11 |
| ADR-025 | pkt 9 i 11 zaktualizowane (dzień — ADR-040; wejściówka bez stanowiska — ADR-039) | 081 | — |

## Wymagania

1. **Specyfikacja etapu 8 w tym pliku** (decyzja autora z 08.12.2026 — bez osobnego dokumentu): ustalenia, przepływy
   (wpis operatora dniówki i wejściówki, zakup online dniówki i wejściówki, potwierdzanie) i mapa zmian w istniejących
   miejscach (oferta, cennik, zajętość, zapis, zamówienie, maile, „Moje rezerwacje", panel, portal).
2. **Makiety HTML** (zgodne z faktycznym układem i stylami aplikacji — wzorem `makieta-073`, `makieta-078`):
   - **Portal — kalendarz:** dniówka (prostokąt) obok pasków dób z lukami; nad siatką „Kup wejściówkę" i liczba
     wejściówek na dzień; okno pierwszego kliku („Kup dniówkę" / „Zarezerwuj dobę", z cenami i godzinami); okno po
     kliku w kolejny dzień („Rezerwuj", zaznaczenie w połówkach); okno wejściówki (mały kalendarz, liczba osób);
     wersja na telefon.
   - **Portal — zakup:** konfigurator dniówki i wejściówki, podsumowanie, potwierdzenie.
   - **Panel właściciela — kalendarz:** te same stany co w portalu (dniówka, licznik i przycisk wejściówki, okno
     pierwszego kliku), z danymi rezerwacji; szczegóły dniówki i wejściówki.
   - **Panel — konfiguracja:** ustawienia sprzedaży dziennej (082), stawki dzienne i „wpływ na dniówki" w rodzaju
     pozwolenia (083).
   - **Panel — listy:** rezerwacje z typem (doba / dniówka / wejściówka).
3. Pytania do makiet — numerowane, w makiecie i w sekcji „Pytania do makiet" niżej; odpowiedzi trafią do
   „Rozstrzygnięć" przy `/review-task`.

## Kryteria akceptacji

- [x] Ustalenia z rozmowy zapisane w tym pliku (sekcja „Ustalenia autora").
- [x] Makiety portalu i panelu w `docs/project/mockups/makieta-081-dniowki-i-wejsciowki.html`, obejrzane w przeglądarce (komputer i telefon).
- [x] `/review-task 081`: odpowiedzi na pytania do makiet w „Rozstrzygnięciach", ADR-y z pustą sekcją „Decyzja".
- [x] Specyfikacja etapu 8 w tym pliku po rozstrzygnięciach (przepływy, mapa zmian); ADR-025 zaktualizowany.
- [x] Zadania 082–087 zaktualizowane o rozstrzygnięcia.

## Zakres testów

- **Tier:** T1
- **Uruchamiamy:** brak — zadanie zmienia wyłącznie `docs/**` (specyfikacja, makiety HTML, ADR-y).
- **Uzasadnienie:** bez kodu wykonywalnego.

## Zakres wyłączeń

- Implementacja (082–087).
- Limity wejściówek, gwarancja miejsca, algorytm dostępności z puli stanowisk.
- Dopłaty i przedsprzedaż dniówek.
- Sloty półdniowe, dzień przechodzący przez północ.

## Zmiany dokumentacji

- [x] specyfikacja etapu 8 — w tym pliku (przepływy, mapa zmian)
- [x] `docs/project/mockups/` — makieta etapu 8
- [x] `docs/adr/` — ADR-039, ADR-040; aktualizacja ADR-025 (pkt 9 i 11)
- [x] `docs/project/ROADMAPA.md` — etap 8 (stan)
- [x] `docs/tasks/082`–`087` — rozstrzygnięcia

## Ograniczenia techniczne

- Makiety odpowiadają faktycznemu układowi: panel właściciela — górne menu + podnawigacja łowiska w grupach (079);
  portal — style „Głębia" (`portal.css`), kalendarz w modelu połówek (080), komponenty Livewire (ADR-038).
- Prywatność (046): portal pokazuje dniówkę jak zajętość — bez danych rezerwującego; liczba wejściówek bez kupujących.

## Pytania do makiet (do `/review-task`)

1. **„Zarezerwuj dobę", gdy jedna doba nie jest sprzedawalna** (minimalny pobyt, pakiet, zajęta następna doba) —
   przycisk z odmową i powodem, czy najkrótszy sprzedawalny pobyt (jak pierwszy klik w łowisku bez dniówek)?
2. **„Kup dniówkę", gdy dniówki nie da się sprzedać** w tym dniu (poza horyzontem, po godzinie granicznej, stanowisko
   niewyznaczone, zajęte rano/wieczorem przez dobę) — przycisk wyłączony z powodem czy ukryty?
3. **Godzina graniczna** — ustalona dla wejściówki; czy obowiązuje też dniówkę ze stanowiskiem?
4. **Okno wejściówki** — dni z okresów sprzedaży (31); czy dodatkowo wyłączamy dni poza horyzontem (19c) i dzień
   bieżący po godzinie granicznej?
5. **Wyznaczone stanowiska** (19b) — wybór po stanowiskach czy po grupach stanowisk?
6. **Stawki dzienne** — jedna para na łowisko czy zależna od okresu sprzedaży (jak stawki dób)?
7. **Licznik wejściówek** — czy liczy zamówienia w trakcie płatności (blokada), czy tylko opłacone i wpisane?
8. **Panel — wpis wejściówki:** przycisk nad kalendarzem jak w portalu, czy także na liście rezerwacji
   („Nowa wejściówka")? Kto jest „wędkarzem" wejściówki wpisanej operatorsko (wymagane imię i telefon jak przy dobie)?
9. **Telefon (portal):** gdzie stoi „Kup wejściówkę" i licznik przy pasku dób i karcie stanowiska?
10. **Dzień a doba w tym samym łowisku** — czy godziny dnia mogą wychodzić poza dobę (np. dzień 5:00–22:00 przy dobie
    15:00–12:00), czy walidacja wymaga czegoś więcej poza „dzień nie przechodzi przez północ"?

Nowe z makiety ([`makieta-081-dniowki-i-wejsciowki.html`](../../project/mockups/makieta-081-dniowki-i-wejsciowki.html), sekcje w nawiasach):

11. Oznaczać „straconą" połówkę dnia (luka po kolizji z dniówką) kreskowaniem, czy wystarczy brak ceny? (P1)
12. Komórka w łowisku z dniówkami — cena doby i „dzień 80 zł", czy tylko jedna z nich? (P1)
13. Okno wejściówki — jedno pole „liczba osób" czy dwa (łowiący / towarzyszący — cena jest osobna)? (P3)
14. Ulga posiadacza pozwolenia także przy wejściówce (ta sama opcja „wpływ na dniówki")? (P4)
15. „Gdzie łowisz z wejściówką" — stały tekst czy pole łowiska do uzupełnienia? (P4)
16. Lista wejściówek dnia w panelu — okno po kliknięciu licznika czy lista rezerwacji z filtrem? (A1)
17. Opłata rezerwacyjna przy dniówce — ta sama kwota co dla doby, czy osobna? (A2)

## Kandydaci na ADR (dla `/review-task`)

1. **Dniówka i wejściówka w modelu rezerwacji** — typ rezerwacji; wejściówka bez stanowiska i bez slotu; które reguły
   rezerwacji jej nie dotyczą; wyjątek od ADR-025 pkt 11. Alternatywa odrzucona przez autora: osobny byt.
2. **Druga jednostka sprzedaży w warstwie oferty i cennika** („schemat slotów łowiska", ADR-025 pkt 9) — jak
   `StayOffer`, `StayPricing`, `StaySellability` i `FishingDayCalendar` poznają dzień obok doby.

## Przekazanie do kolejnych sesji

081 jest zrealizowane. Kolejne zadania etapu 8 przechodzą `/review-task` i `/implement-task` w osobnych sesjach,
bez kontekstu rozmowy z 08.12.2026 — wszystko, co z niej wynika, jest w tym pliku, w ADR-039/040 i w makiecie.

1. Kolejność: `/review-task 082` i `/review-task 083` (mogą iść równolegle) → implementacja obu → `/review-task 084`
   → … → 087. Pełny pakiet testów (T3) w każdym zadaniu 082–087.
2. Każde zadanie 082–087 ma sekcję „Na start `/review-task`" — co przeczytać i jakie pytania są już znane.
3. Nowe ustalenie, które zmienia regułę etapu (nie tylko jedno zadanie), dopisz **tutaj** (Ustalenia albo
   Rozstrzygnięcia z datą) i w mapie zmian — inaczej zadania zaczną się rozjeżdżać.

## Rozstrzygnięcia

Z `/review-task` (08.12.2026) — odpowiedzi autora na pytania do makiet (numeracja jak wyżej). Wiążą 082–087.

- **R1 — „Zarezerwuj dobę", gdy jedna doba nie jest sprzedawalna:** przycisk proponuje najkrótszy sprzedawalny pobyt
  (np. „Zarezerwuj 2 doby") — jak pierwszy klik w łowisku bez dniówek; odmowa z powodem tylko, gdy od tego dnia nie da
  się sprzedać żadnego pobytu.
- **R2 — „Kup dniówkę", gdy dniówki nie da się kupić:** przycisk wyłączony, pod nim krótki powód (poza wyprzedzeniem,
  po godzinie granicznej, stanowisko bez dniówek, kolizja z pobytem).
- **R3 — godzina graniczna** zakupu na bieżący dzień — jedna dla dniówki i wejściówki.
- **R4 — okno wejściówki** wyłącza dni spoza okresów sprzedaży, poza wyprzedzeniem i dzień bieżący po godzinie granicznej
  — nie pokazuje dnia, którego zakup zostałby odrzucony.
- **R5 — wyznaczone stanowiska** — wybór stanowisk (z akcjami zbiorczymi jak wymóg pozwolenia, 058), nie grup.
- **R6 — stawki dzienne** — jedna para na łowisko (dniówka, wejściówka × łowiący, towarzyszący); bez zależności od okresu.
- **R7 — licznik wejściówek** — tylko wejściówki wpisane i opłacone; zamówienia w trakcie płatności się nie liczą.
- **R8 — wpis wejściówki przez operatora** — „+ Wejściówka" nad kalendarzem i typ w „Nowa rezerwacja"; dane wędkarza
  jak przy dobie (imię i telefon wymagane).
- **R9 — telefon** — „Kup wejściówkę" i licznik dnia w pasku nad listą stanowisk wybranej doby (makieta P5).
- **R10 — walidacja godzin dnia** — koniec po początku, bez przechodzenia przez północ; bez ostrzeżeń o lukach.
- **R11 — luka po kolizji z dniówką** — brak ceny w komórce; bez kreskowania (zarezerwowane dla blokad łowiska).
- **R12 — komórka kalendarza** w łowisku z dniówkami — cena doby i „dzień N zł" (makieta P1).
- **R13 — okno wejściówki** — dwa pola: łowiący i osoby towarzyszące (cena jest osobna).
- **R14 — ulga posiadacza przy wejściówce** — ta sama opcja „wpływ na dniówki" co przy dniówce; wejściówka nie ma
  opłaty rezerwacyjnej, więc „tylko opłata rezerwacyjna" daje 0 zł za łowiącego.
- **R15 — „gdzie łowisz z wejściówką"** — stały tekst na start („nie gwarantuje miejsca — łowisz na wolnym stanowisku");
  pole łowiska, jeśli okaże się potrzebne, w osobnym zadaniu.
- **R16 — lista wejściówek dnia w panelu** — okno po kliknięciu licznika (makieta A1).
- **R17 — opłata rezerwacyjna dniówki — osobna kwota** (decyzja autora, wbrew rekomendacji „ta sama co doba"): nowe pole
  łowiska obok przełącznika „opłata rezerwacyjna przy dniówce"; makieta A2 poprawiona.

## Powiązane ADR-y

- [ADR-039 — Dniówka i wejściówka w modelu rezerwacji](../../adr/ADR-039-dniowka-i-wejsciowka-w-modelu-rezerwacji.md) — przyjęty, opcja A
- [ADR-040 — Dzień jako druga jednostka sprzedaży w warstwie oferty i cennika](../../adr/ADR-040-dzien-w-warstwie-oferty-i-cennika.md) — przyjęty, opcja A
- [ADR-025 — Zajętość stanowiska jako sloty przedziałowe](../../adr/ADR-025-zajetosc-stanowiska-jako-sloty-przedzialowe.md)
- [ADR-036 — Zamówienie, czasowa blokada zasobów i realizacja po płatności](../../adr/ADR-036-zamowienie-blokada-i-realizacja.md)
- [ADR-038 — Livewire w portalu](../../adr/ADR-038-livewire-w-portalu.md)
