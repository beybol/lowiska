# Konwencje: dniówki i wejściówki — dzień łowiska, oferta i zapis

Obowiązuje przy zmianach w `app/Services/Day*.php` (`DaySaleWindow`, `DaySellability`, `DayPricing`, `DayOffer`,
`DayPassCounter`, `DayRates`), `app/Services/SaleOfferVerdict.php`, `app/Services/Booking/Day*.php`,
`app/Services/Permits/MostFavourablePermit.php` i `DayPermitEntitlement.php`, `App\Enums\ReservationKind` oraz w **każdym
miejscu, które pyta, czy dniówkę albo wejściówkę wolno sprzedać, za ile, albo ile wejściówek sprzedano**.

⚠️ Dzień to osobna warstwa obok doby (ADR-040), ale stoi na **tych samych klockach**: czas łowiska —
[`dostepnosc.md`](dostepnosc.md) §1, zajętość i jedna ścieżka zapisu — §2 i §6, cennik dób i granice warstw —
[`cennik.md`](cennik.md) §4–§5, pozwolenie w rezerwacji — [`pozwolenia-wedkarzy.md`](pozwolenia-wedkarzy.md) §6.
Ten plik niesie wyłącznie to, czym dzień się od doby różni.

Zadania źródłowe: 081–084. Specyfikacja etapu: [DNIOWKI-I-WEJSCIOWKI.md](../project/DNIOWKI-I-WEJSCIOWKI.md).
Uzasadnienia: [ADR-039](../adr/ADR-039-dniowka-i-wejsciowka-w-modelu-rezerwacji.md),
[ADR-040](../adr/ADR-040-dzien-w-warstwie-oferty-i-cennika.md), [ADR-025](../adr/ADR-025-zajetosc-stanowiska-jako-sloty-przedzialowe.md).

---

## 1. Model

- **Dniówka i wejściówka to rezerwacje** (`reservations.kind` — `ReservationKind`: `stay` / `day_ticket` / `day_pass`),
  nie osobny byt. **Termin dnia nie ma własnych kolumn:** `first_night_on` = data dnia, `nights` = 1, godziny dnia
  w `starts_at`/`ends_at`. ⚠️ Tam, gdzie „doba" znaczy dla dnia co innego (opis terminu, rozbicie ceny, limity pozwolenia),
  decyduje `kind`, nie `nights` — nie licz dób dnia.
- **Dniówka** zajmuje stanowisko jednym slotem `SlotType::DayTicket` na godziny dnia. **Wejściówka nie ma stanowiska
  (`position_id` = `null`) ani slotu** — nie dotyczą jej zajętość, pojemność i usługi stanowiska (wyjątek od ADR-025
  pkt 11). Każdy widok czytający `$reservation->position` musi znieść `null` (dymny test:
  `tests/Feature/DayReservationViewsSmokeTest.php`).
- Nazwy mają przedrostek `day_ticket` / `day_pass` / `day_sale_` — gołe `day_*` znaczy DOBĘ (082 R295).

## 2. Dzień łowiska

- **„Dzień łowiska" (`DaySaleWindow`) wyznacza wyłącznie `FishingDayCalendar::daySaleWindowOn()`** — godziny dnia
  (`day_sale_start_time`–`day_sale_end_time`, bez północy) w dacie, w strefie łowiska; `null` = łowisko bez godzin dnia.
  Godzinę graniczną w dacie dnia składa `daySaleCutoffOn()`. Drugi kod składający godziny dnia z datą jest defektem.
- **Okres sprzedaży dnia = okresy sprzedaży dób** (ustalenie 27) — `FishingDayCalendar::daySaleAvailability()`, ta sama
  implementacja zawierania i te same powody odmowy co doba (`salePeriodVerdict()`).
- **Zajętość i blokady dnia pyta się `PositionAvailability`** (`occupancyReason()`, `heldUntil()`, `isBlocked()`
  przyjmują `DaySaleWindow`) — reguła przecięcia przedziałów jest jedna dla doby i dnia. Dlatego dniówka w dniu D sama
  wyklucza dobę kończącą się w D i zaczynającą w D, a doba wyklucza dniówkę; luki z obu stron są akceptowane (ustalenie 19a).
- ⚠️ **Znane ograniczenie (084-R5):** godziny zapisanej dniówki są zamrożone. Zmiana godzin dnia w ustawieniach łowiska
  zapisanych dniówek nie rusza i nie jest sprawdzana pod kątem kolizji — pytanie operatora o aktualizację to osobne
  zadanie po etapie 8.

## 3. Oferta dnia — sprzedawalność i cena

- **Jedyne wejście: `DayOffer`** (odpowiednik `StayOffer`) — dla panelu, portalu, zakupu online i ścieżki zapisu.
  Kolejność: wymóg pozwolenia stanowiska (dniówka, `PermitRequirement`) → sprzedawalność (`DaySellability`) → cena
  (`DayPricing`). Warstwa niczego nie liczy sama (ADR-015).
- **`DaySellability` — od przyczyny najtrwalszej:** przełącznik sprzedaży produktu (`DaySaleDisabled`), godziny dnia
  (`DaySaleHoursNotConfigured`); stanowisko dniówki wycofane albo niewyznaczone przy „tylko na wyznaczonych"
  (`DayTicketNotOnPosition`); okres sprzedaży; zamknięcie zakupu (`DaySaleClosed` — dzień się skończył albo, tylko dla
  dnia bieżącego, minęła godzina graniczna; granica domknięta); wyprzedzenie do POCZĄTKU dnia (`BeyondSaleHorizon`,
  granica domknięta, dzień rozpoczęty mieści się zawsze); dniówka — blokada sprzedaży i zajętość stanowiska.
  Pojemność sprawdza ścieżka zapisu, nie oferta.
- **Wyprzedzenie sprzedaży dnia wiąże WYŁĄCZNIE kanał wędkarza.** Operator i admin wpisują dniówkę i wejściówkę
  dowolnie daleko — bez odmowy, bez wyjątku z powodem i bez komunikatu w formularzu (`withHorizon: false` w `DayOffer`/
  `DaySellability`; zapis: `! source->allowsExceptions()`, podgląd panelu: `DayFormQuote`). Pozostałe reguły sprzedaży
  (okres, godzina graniczna, blokada) operator nadal przekracza wyjątkiem z powodem.
- **`DayPricing` — za osobę** (stawki z `DayRates`, 083): łowiący × stawka + towarzyszący × stawka + opłata rezerwacyjna
  (wyłącznie dniówka). Brak stawki łowiącego = brak ceny (`NoDayPrice`), stawka towarzyszącej pusta = 0 zł.
- **Ulga posiadacza dotyczy JEDNEGO łowiącego — posiadacza**, wg „Wpływu na dniówki" rodzaju pozwolenia
  (`DayHolderEffect`): `ReservationFeeOnly` — znika jego stawka łowiącego; `Waived` — jego stawka i opłata rezerwacyjna;
  `None` — pełna cena. Pozostali łowiący i osoby towarzyszące płacą. Cena posiadacza łowiska (`holder_price_mode`, 060)
  dnia nie obejmuje.
- **Werdykt dnia (`DayOfferVerdict`) i werdykt doby (`StayOfferVerdict`) mają wspólny interfejs `SaleOfferVerdict`**
  (084-R3): dostępne, powód odmowy, suma, rozbicie do pokazania (`priceExplanation()` → `StayPriceExplanation`). Ekran
  obsługujący oba typy pyta interfejs; pola doby (spoiwo, noc bez ceny) zostają w werdykcie doby.
- **Rozbicie ceny dnia składa `StayPriceExplanation::ofDay()`** — te same nazwy składników co pobyt (`componentLabel()`),
  ulga posiadacza jako linia ujemna (`dayHolderLabel()`). **Opis terminu dnia — `StayDescription::forDay()` /
  `ofReservation()`**: „pt 11.12.2026 od 5:00 do 22:00 · Dniówka" (zapisany dzień — z zamrożonych chwil).

## 4. Pozwolenie w dniu

- **Co pozwolenia dają w dniu, ustala `PermitEntitlements::forDay()`** — kandydaci jak dla doby (aktywne i WPŁACONE —
  opłacone albo płatne na miejscu, zadanie 087; nie „dla dziecka", obejmujące łowisko), ważne w tym dniu. Nieopłacone
  pozwolenie nie daje ulgi. Dniówka na stanowisku z wymogiem przyjmuje wyłącznie wymagane rodzaje (odmowa
  `PermitHoldersOnly`, a gdy wymagany rodzaj jest, tylko nieopłacony — `PermitUnpaid`; wyjątek operatora z powodem →
  rezerwacja bez pozwolenia i bez ulgi). Wejściówka — bez
  wymogu (084-R7). Rodzaj kupowany w tym samym zamówieniu wchodzi, gdy żadne posiadane nie pasuje.
- **Spośród pasujących — NAJKORZYSTNIEJSZE dla wędkarza, wybierane WYŁĄCZNIE przez `MostFavourablePermit`** (084-R6):
  największa ulga wg `DayHolderEffect::benefit()` (porządek niezależny od kwot), przy równych — wcześniejszy koniec
  ważności, potem starsze. Wycena i zapis nie porównują ulg same. Użyte pozwolenie zapisuje się w rezerwacji
  (`permit_purchase_id`, `terms.permit`).
- **Dni nie zużywają limitów pozwolenia** (084-R9): `PermitLimits` liczy wyłącznie rezerwacje `kind = stay`; dlatego
  `forDay()` nie blokuje wierszy pozwoleń.

## 5. Zapis

- **Dzień zapisuje ta sama jedyna ścieżka:** `ReservationBooking::bookDay()` (kanał operatora i wędkarza) i `holdDay()`
  (blokada zasobów pozycji zamówienia), w transakcji i z obsługą odmowy `ReservationBooking`. Kroki i zapis wykonuje
  `Booking\DayBooking` — wydzielony, bo `ReservationBooking` jest na granicy progu złożoności. Kolejność kroków jest
  niezmiennikiem: blokada wiersza stanowiska i świeże łowisko → dzień łowiska → zajętość WPROST (przed ofertą) →
  pojemność (`BookingCapacity`, wspólna z pobytem) → pozwolenie → oferta z wyjątkami (`DayBookingPricing`) → rezerwacja,
  slot dniówki, warunki.
- **Wyjątki operatora jak przy pobycie** (`BookingExceptions`): reguła sprzedaży dnia i wymóg pozwolenia — z powodem;
  brak ceny — cena uzgodniona z powodem; zajętości i pojemności nie przekracza nikt. Kanał wędkarza nie zapisuje wyjątków.
- **Stan początkowy (`BookingStatus::initial()`) wspólny z pobytem:** termin potwierdzenia = oczekująca (to samo okno
  co doba, ustalenie 28), bez niego — potwierdzona. Wygaszanie, potwierdzanie i anulacja — bez zmian (`expire()`,
  `confirm()`, `cancel()` działają na każdym typie).
- **Zamrożone warunki dnia — `ReservationTermsSnapshot::buildDay()`** (`SCHEMA_VERSION` 4): blok `day` (typ, data, chwile
  początku i końca), rozbicie ceny dnia (`dayBreakdown()`: linie osób, opłata, wpływ pozwolenia, ulga, suma — bez `nights`),
  bez usług; wejściówka bez `position_snapshot`. Polityka zwrotu dnia: progi dni łowiska zamrożone w `refund_policy`
  (`RefundPolicy::forDays()`; brak progów = bez zwrotu — [`cennik.md`](cennik.md) §8). Granica „dzień się zaczął,
  odwołania już nie ma" przy anulacji zapisanej rezerwacji dnia to jej ZAMROŻONY `starts_at` (`BookingRefund` →
  `RefundPolicy::forCancellation(..., $startsAt)`), nie bieżące godziny łowiska — zmiana godzin po zakupie jej nie przesuwa.
- ⚠️ **Zmiany warunków dnia jeszcze nie ma:** `BookingChange` (ścieżka `rebook()`) odrzuca rezerwację dnia wyjątkiem —
  przeliczyłaby ją jako doby. Usług dodatkowych dnia ścieżka zapisu nie przyjmuje.
- **Realizacja zamówienia (`fulfil()`) bierze typ z zamrożonych warunków pozycji** (`ReservationKind::ofTerms()`);
  migawkę pozycji dnia (`OrderItem::SNAPSHOT_VERSION` 2, `snapshot.day`) opisuje [`zakup-online.md`](zakup-online.md) §1.

## 6. Licznik wejściówek

- **`DayPassCounter`** — suma osób (łowiący + towarzyszący) z rezerwacji `day_pass` danego dnia, nieanulowanych
  i niewygasłych (także oczekujących). Czyta wyłącznie rezerwacje, więc zakup online liczy się po opłaceniu (R7).
  `between()` daje liczby dzień po dniu jednym zapytaniem — dla siatek kalendarza. Licznik niczego nie blokuje
  (wejściówki bez limitu).

## 7. Panel właściciela — kalendarz, formularz, lista (zadanie 085)

- **Dniówka w kalendarzu to prostokąt na całą komórkę dnia, bez ukosów** (`ReservationCalendarBar::dayTicket()`,
  `$day`, `span` = 1, `coversNight()` zawsze `false`); wejściówka nie ma paska — siatka czyta wyłącznie rezerwacje
  ze stanowiskiem. Zajętość komórek wokół dniówki to zwykła reguła przecięcia (§2): dniówka w D zajmuje dobę D−1
  i D, a luki z obu stron zostają puste.
- **Komórka niesie dwa niezależne pytania:** wolna doba (`isSelectable()`) i wolny dzień łowiska (`dayFree`,
  `isDaySelectable()` — `PositionAvailability::occupancyReason()` na `DaySaleWindow`, tylko w łowisku z dniówkami).
  To różne przedziały: dniówka nazajutrz zajmuje dobę od dziś, ale nie dzisiejszy dzień — wtedy komórka jest
  klikalna wyłącznie po dniówkę, a popover mówi, że doba jest zajęta. ⚠️ Nie wyprowadzaj wolnego dnia z połówek
  (`occupied`/`morningOccupied`): połowa zajęta przez dniówkę sąsiedniego dnia nie mówi nic o dniu bieżącym.
- **Reguła kliku w trybie dnia** (`StayRangeSelection::click(..., dayMode:, dayFree:)`, 085-R9): w łowisku sprzedającym
  dniówki pierwszy klik zaznacza cały dzień (`$day`), gdy wolna jest doba ALBO sam dzień; klik w późniejszy dzień
  przechodzi w połówki — tylko od dnia z wolną dobą (inaczej zaczyna od nowa). Portal włącza ten sam tryb
  (zadanie 086, [`strona-publiczna.md`](strona-publiczna.md) §6). Panel: `ManageCalendar::$selDay`.
- **Popover zaznaczonego dnia** składa `CalendarSelectionPanel` (nie `ManageCalendar`): „+ Dniówka…" z godzinami dnia,
  ceną za łowiącego i odmową (`DayFormQuote`; zajętość — twarda, bez przycisku) oraz „+ Doba…" od godziny doby tego
  dnia — gdy jedna doba nie jest sprzedawalna, najkrótszy sprzedawalny pobyt z komórki oferty (R1); doba zajęta — bez
  przycisku. „Zablokuj…" i „Pełny formularz →" (z `kind` w adresie) zostają. Etykiety, nagłówek i wartości szybkiego
  formularza dla trzech typów: `CalendarQuickBook` (argument `kind` akcji `quickBook` — dane od klienta).
- **Cena dniówki w komórce** („dzień 60 zł" pod szarą ceną doby, `data-cell-day-price`) — ta sama klasa co w portalu,
  `DayTicketCellPrice`: dzień nieminiony, który `DaySellability` sprzedaje (panel: z zajętością, bez wyprzedzenia), kwota
  z `DayPricing` dla jednego łowiącego. ⚠️ Nie składaj napisu ceny dnia drugi raz w widoku ani w kolejnym kalendarzu.
- **Wiersz „Wejściówki" nad siatką** (`ReservationCalendarDayPasses`, liczby z `DayPassCounter::between()`): widoczny przy
  włączonej sprzedaży wejściówek albo gdy w oknie są wejściówki (R3). Klik w liczbę otwiera listę wejściówek dnia
  (akcja `dayPasses`, tylko to łowisko; data nieczytelna = pusta lista; lista niesie dane kontaktowe, więc akcja
  wymaga JAWNIE `viewAny` na rezerwacjach, nie tylko wglądu w łowisko). „+ Wejściówka" — wyłącznie przy włączonej
  sprzedaży. Liczby wiersza i cenę dniówki w komórce podaje `ReservationCalendar` (`dayPasses()`, `dayTicketPrices()`),
  w portalu — `PortalDayTickets::passCounts()`; widok niczego nie liczy.
- **Formularz to jeden `ReservationFormSchema` z polem typu** (R2, R5); pola zależne od typu składa
  `ReservationKindFields`, podgląd oferty dnia — `DayFormQuote`, zapis dnia — `ReservationFormSubmission::bookDay()`
  (`ReservationBooking::bookDay()`). Pole typu pokazuje tylko typy, które łowisko sprzedaje, i znika przy jednym typie
  oraz przy edycji; typ spoza sprzedaży (także z adresu `?kind=`) odpada.
- **Wyprzedzenie sprzedaży dnia nie obowiązuje w panelu** — formularz nie pokazuje odmowy ani pola powodu (§3).
- **Rezerwacji dnia operator nie edytuje** (do czasu zmiany warunków dnia, §5): „Szybka edycja" daje tylko uwagi
  wewnętrzne (`ReservationActions::noteOnly()`), „Pełna edycja" jest ukryta, a `EditReservation` odpowiada 404.
- **Lista rezerwacji** ma kolumnę „Typ" (plakietka) i filtr typu; wejściówka pokazuje „—" w kolumnie stanowiska.
  **Maile** — te same szablony: wiersz „Typ" na górze szczegółów i „Termin" z godzinami dnia (`ReservationMailDetails`).

## 8. Portal i zakup online (zadanie 086)

- **Kalendarz portalu** — tryb dnia, okno „Kup dniówkę" / „Zarezerwuj dobę", cena dnia w komórce, prostokąt dniówki
  i okno „Kup wejściówkę": [`strona-publiczna.md`](strona-publiczna.md) §6. Pytania o dzień idą przez `DaySellability`
  i `DayOffer` (tryb zajętości jak siatka: `includeOccupancy` = publiczna dostępność); nowe klasy portalu
  (`PortalDayTickets`, `PortalDayPanel`, `DayPassDays`) niczego nie liczą same.
- **Zakup online dnia** — konfigurator `DayConfigurator`, pozycja zamówienia dnia, blokada slotu dniówki, realizacja:
  [`zakup-online.md`](zakup-online.md) §1–§4, §8. Kanał wędkarza: wyprzedzenie obowiązuje, wyjątków nie ma.
- **Wejściówka kupiona online liczy się w `DayPassCounter` dopiero po zapłacie** (§6) — zamówienie w toku niczego
  nie blokuje i nie jest liczone.
