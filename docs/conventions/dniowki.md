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

- **Co pozwolenia dają w dniu, ustala `PermitEntitlements::forDay()`** — kandydaci jak dla doby (aktywne, nie „dla
  dziecka", obejmujące łowisko), ważne w tym dniu. Dniówka na stanowisku z wymogiem przyjmuje wyłącznie wymagane rodzaje
  (odmowa `PermitHoldersOnly`, wyjątek operatora z powodem → rezerwacja bez pozwolenia i bez ulgi). Wejściówka — bez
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
  bez usług; wejściówka bez `position_snapshot`. Polityka zwrotu dnia: pusta (= bez zwrotu przy rezygnacji wędkarza) do
  czasu polityki dni z 086.
- ⚠️ **Zmiany warunków dnia jeszcze nie ma:** `BookingChange` (ścieżka `rebook()`) odrzuca rezerwację dnia wyjątkiem —
  przeliczyłaby ją jako doby. Usług dodatkowych dnia ścieżka zapisu nie przyjmuje.
- **Realizacja zamówienia (`fulfil()`) bierze typ z zamrożonych warunków pozycji** (`ReservationKind::ofTerms()`);
  migawkę pozycji dnia definiuje 086.

## 6. Licznik wejściówek

- **`DayPassCounter`** — suma osób (łowiący + towarzyszący) z rezerwacji `day_pass` danego dnia, nieanulowanych
  i niewygasłych (także oczekujących). Czyta wyłącznie rezerwacje, więc zakup online liczy się po opłaceniu (R7).
  `between()` daje liczby dzień po dniu jednym zapytaniem — dla siatek kalendarza. Licznik niczego nie blokuje
  (wejściówki bez limitu).
