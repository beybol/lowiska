# 061 — Refaktoryzacja `ReservationBooking::write()`

## Opis problemu

`ReservationBooking::write()` to jedyna ścieżka zapisu rezerwacji (`dostepnosc.md` §6). Ma złożoność
kognitywną **95** przy progu 15, a cała klasa **168** przy progu 80. Obie wartości są zamrożone
w `phpstan-complexity-baseline.neon`. To najwyższy wynik w całym baseline'ie.

Metoda liczy około 310 linii i wykonuje po kolei osiem kroków: blokadę wierszy stanowisk, doby pobytu,
zajętość, pojemność, ofertę z wyjątkami operatora, cenę uzgodnioną, usługi z limitami i zapis.
Reguła przenoszenia wcześniejszych wyjątków z dopisaniem nowego powodu jest zapisana **dwa razy**:
dla reguły sprzedaży (krok 5) i dla usługi (krok 7), plus trzeci, uproszczony wariant dla ceny
uzgodnionej. To przypadek „drugiego literału" z `CLAUDE.md`.

Dlaczego teraz: zadanie 060 (opłata rezerwacyjna w zamrożonych warunkach) i etap 4.2 (status posiadacza
pozwolenia przy zapisie, egzekwowanie wymogu pozwolenia przy usłudze z 059) dokładają gałęzie właśnie
w tej metodzie. Bramka złożoności jest ratchetem, więc każda nowa gałąź czerwieni CI, a jedyną dozwoloną
naprawą jest uproszczenie kodu. Lepiej zrobić je osobno, bez zmiany zachowania, niż w trakcie zadania
funkcjonalnego.

## Wymagania

- **Zachowanie bez zmian.** Te same odmowy (`BookingOutcome`, `SaleUnavailabilityReason`,
  `BookingProblem`) w tej samej kolejności, te same wyjątki w `reservation_terms.exceptions`, ten sam
  wpis w dzienniku `terms_changed` i te same zapisy. To czysta refaktoryzacja.
- **Kolejność kroków pod transakcją bez zmian:** `lockForUpdate` na stanowiskach rosnąco po id →
  `FisheryReadCache::forget()` → `release()` przy zmianie warunków → nowa instancja
  `PositionAvailability` → … → blokada wierszy usług z limitem → zapis (`dostepnosc.md` §6, ADR-025,
  ADR-029).
- **Decyzje w osobnych klasach bez efektów ubocznych, zapisy na miejscu** (decyzja autora, 06.12.2026):
  - Przenoszenie i dopisywanie wyjątków operatora (reguła sprzedaży, blokada, usługa, cena uzgodniona)
    ma **jeden dom**. Dziś zduplikowane wątki kroków 5 i 7 korzystają z niego wspólnie (Rozstrzygnięcia, R3).
  - Wycena z wyjątkami (kroki 5 i 6: werdykt oferty → wyjątek albo odmowa → wycena wprost przez
    `StayPricing`) jest wydzielona.
  - Kontrola usług (krok 7, wyjątki dla usług niedostępnych) jest wydzielona. **Blokada wierszy usług
    z limitem i ponowne liczenie `ServiceStock` zostają pod tą samą transakcją, po blokadzie, w
    `ReservationBooking`.**
  - **Klasy decyzyjne zwracają wynik i nie rzucają `BookingRefused`** (R1). Wynik to obiekt wartości
    niosący albo odmowę (`BookingOutcome`), albo dane do zapisu (wyjątki, rozbicie ceny, brak ceny).
    `write()` zamienia odmowę na `refuseWith()`: jedno miejsce na krok, każde wyjście z zapisu widać
    w `write()`.
  - Zapisy (`Reservation`, `ReservationSlot`, `ReservationServiceItem`, `terms()`, dziennik) i blokady
    zostają **prywatnymi metodami `ReservationBooking`**. `tests/Unit/ReservationWritePathTest.php`
    przechodzi bez zmian (sprawdza nazwę pliku `ReservationBooking.php`, nie ścieżkę).
- **Podkatalog `app/Services/Booking/`, przestrzeń nazw `App\Services\Booking`** (R2). Trafiają tam
  nowe klasy decyzyjne i ich obiekty wyniku oraz przeniesione: `ReservationBooking`, `BookingOutcome`,
  `BookingRequest`, `BookingRefused`, `CancellationRequest`. Enum `BookingProblem` zostaje w
  `app/Enums`. Przeniesienie to zmiana przestrzeni nazw i importów, **bez zmiany nazw klas**.
  `ReservationTermsSnapshot` i `ServiceStock` zostają w `app/Services`.
- **Cel liczbowy:** żadna metoda `ReservationBooking` ani nowych klas nie przekracza progu 15. Wpis
  `write()` znika z `phpstan-complexity-baseline.neon`. Wpis klasy `ReservationBooking` zostaje
  **obniżony do faktycznej wartości** po zmianie. Nie jest wymagane zejście poniżej 80.
- Komentarze z numeracją kroków i odsyłaczami (`047, C2`, ADR-y, `dostepnosc.md`) przechodzą razem
  z kodem do nowych miejsc. Nie wolno ich gubić.

## Kryteria akceptacji

- [x] `write()` i każda wydzielona z niego metoda albo klasa ma złożoność kognitywną ≤ 15.
- [x] Wpis `ReservationBooking::write()` usunięty z `phpstan-complexity-baseline.neon`, wpis klasy
      obniżony do nowej wartości. `docker compose exec app vendor/bin/phpstan analyse` jest zielony
      (bez nowych błędów i bez „not matched").
- [x] Reguła przenoszenia i dopisywania wyjątków operatora istnieje w jednym miejscu.
- [x] Klasy decyzyjne nie rzucają `BookingRefused`. Każde `refuseWith()` jest w `ReservationBooking`.
- [x] `ReservationBooking`, `BookingOutcome`, `BookingRequest`, `BookingRefused`, `CancellationRequest`
      i nowe klasy leżą w `app/Services/Booking/` (`App\Services\Booking`). W `app/` i `tests/` nie zostało
      żadne odwołanie do starej przestrzeni nazw (`grep -rn "App\\\\Services\\\\\(ReservationBooking\|BookingOutcome\|BookingRequest\|BookingRefused\|CancellationRequest\)\b" app tests` pusty).
- [x] Ścieżka `app/Services/ReservationBooking.php` w `phpstan-complexity-baseline.neon` wskazuje
      `app/Services/Booking/ReservationBooking.php`. `phpstan-baseline.neon` nie zawiera dziś wpisów
      przenoszonych klas, więc nie wymaga zmian.
- [x] Zapisy slotów, egzemplarzy usług i warunków istnieją wyłącznie w `ReservationBooking.php`
      (`ReservationWritePathTest` zielony bez modyfikacji).
- [x] Testy z zakresu T2 przechodzą **bez zmian w asercjach**. Nowe testy jednostkowe wydzielonych klas
      decyzyjnych są dozwolone.
- [x] `docker compose exec app vendor/bin/pint` bez zmian.
- [ ] Pełny pakiet testów **odroczony** na koniec sesji (`/review-implementation`, Krok 1), razem
      z testami mutacyjnymi `ReservationBooking` i nowych klas. Wynik mutacji nie może spaść poniżej
      wyniku sprzed zmiany.

## Zakres testów

- **Tier:** T2
- **Uruchamiamy:** `docker compose exec app php artisan test --filter="ReservationBookingTest|ReservationWritePathTest|ReservationServicesTest|ReservationActivityLogTest|ReservationExpiryTest|ReservationReviewFixesTest|ConfigurationCollisionTest|ReservationPanelTest|ReservationCalendarTest|FisheryAnglersPageTest|AnglerSuggestionTest|AnglerLinkingTest|SaleCalendarPageTest|Booking"`
  (`Booking` łapie testy jednostkowe nowych klas decyzyjnych, jeśli powstaną z prefiksem `Booking*`).
- **Uzasadnienie:** zmiana wnętrza jedynej ścieżki zapisu i przestrzeni nazw jej kontraktu (`book()`,
  `rebook()`, `cancel()`, `BookingOutcome`, `CancellationRequest`). Wołają go formularz rezerwacji, akcje
  rezerwacji, kalendarz (szybka rezerwacja), kolizje konfiguracji, wiązanie wędkarza i wygasanie. Stąd
  testy wołających. Żaden wyzwalacz T3 nie występuje: brak migracji, polityk, providerów i `User`.
  Migracja `create_reservations_tables` wspomina `ReservationBooking` tylko w komentarzu, po nazwie klasy,
  która się nie zmienia, więc jej nie ruszamy. Pełny pakiet jest odroczony do `/review-implementation`.
  Jest on też jedyną pełną kontrolą przeniesienia przestrzeni nazw, bo T2 nie obejmie każdego pliku
  z importem. Uzupełnia go PHPStan, który wychwyci każdy nierozwiązany import w `app/`.

## Zakres wyłączeń

- Zmiany zachowania, nowe powody odmowy i nowe rodzaje wyjątków.
- Zejście klasy `ReservationBooking` poniżej progu 80 (decyzja autora, 06.12.2026).
- Pozostałe wpisy baseline'u złożoności, w tym `StayPricing::breakdown()`, które ma być pierwszym krokiem
  zadania 060, oraz `ManageCalendar`, `PortalCalendar` i `ConfigurationCollisionService::apply()`.
- Metody `ReservationBooking` inne niż `write()` (`cancel()`, `expire()`, `confirm()`…), chyba że
  korzystają z wydzielonej reguły wyjątków.
- Zmiana schematu `reservation_terms` i `ReservationTerms::SCHEMA_VERSION`.
- Zmiana nazw przenoszonych klas i przenoszenie innych klas z `app/Services` (R2). Komentarze w modelach
  i w migracji wspominają `ReservationBooking` po nazwie, która się nie zmienia, więc zostają.

## Zmiany dokumentacji

- [x] `docs/conventions/dostepnosc.md`:
  - nagłówek „Obowiązuje przy zmianach w…" i odsyłacz w §6: ścieżka `app/Services/Booking/` zamiast
    `app/Services/ReservationBooking.php`;
  - §6: jedno zdanie, że decyzje ścieżki zapisu żyją w klasach `app/Services/Booking/` bez efektów ubocznych
    i bez `BookingRefused`, a **zapisy, blokady i odmowy wyłącznie w `ReservationBooking`**, ze
    wskazaniem domu reguły wyjątków.
- [x] `docs/conventions/rezerwacje.md`: nagłówek zakresu (`app/Services/Reservation*` → dopisać, że
      ścieżka zapisu w `app/Services/Booking/` należy do `dostepnosc.md` §6). Odsyłacze do metod
      `ReservationBooking::…` zostają, bo nazwa klasy się nie zmienia.
- [x] `docs/processes/02-tworzenie-rezerwacji.md`: tabela „Dla zespołu", wiersze „Jedyna ścieżka zapisu"
      i „Wyjątki operatora" wskazują nowe klasy. `03-cykl-zycia-rezerwacji.md` i
      `04-kolizje-zmian-konfiguracji.md` tylko wtedy, gdy podają ścieżkę pliku, a nie samą nazwę klasy.
- [x] `README.md`: bez zmian.
- [x] `CLAUDE.md`: tabela „Konwencje powierzchni", wiersz `dostepnosc.md`: dopisać `app/Services/Booking/**`.
      Wiersz `rezerwacje.md` (`app/Services/Reservation*`) już nie łapie `ReservationBooking`, więc
      uzupełnić go o odsyłacz „rdzeń zapisu → `dostepnosc.md` §6", który już tam jest. Akapit
      o złożoności: `ReservationBooking` zostaje na liście klas ponad progiem.
- [x] `CHANGELOG.md`: **bez wpisu** (R4).

## Ograniczenia techniczne

- Ratchet baseline'u złożoności: wpisy się zmniejsza albo usuwa, **nie wolno ich podbijać ani
  regenerować hurtem** (`CLAUDE.md`, sekcja o CI).
- Wszystkie kroki `write()` wykonują się wewnątrz `attempt()` → `DB::transaction`. Wydzielone klasy nie
  otwierają własnych transakcji i nie zakładają blokad.
- Odmowy idą przez wyjątek `BookingRefused` (`refuseWith()`), który `attempt()` zamienia na
  `BookingOutcome`. Wycofanie zwolnionych slotów przy `rebook()` zależy od tego, że odmowa przerywa
  transakcję. Rzuca go wyłącznie `ReservationBooking` (R1).
- Kolejność odmów musi zostać ta sama co dziś. Zwłaszcza w kroku 5 brak powodu wyjątku sprawdza się
  **przed** wyceną wprost, a brak ceny (`$unpriced`) zgłasza się dopiero w kroku 6 i tylko wtedy, gdy nie
  podano ceny uzgodnionej. Wynik kroku 5 musi więc przenosić „brak ceny" do kroku 6, zamiast odmawiać
  od razu.
- PHP 8.4, Laravel 13, relacje z generykami, Larastan poziom 5.

## Rozstrzygnięcia

- **R1. Klasy decyzyjne zwracają wynik, nie rzucają `BookingRefused`** (decyzja autora, 06.12.2026).
  Oba warianty mieszczą `write()` w progu 15, więc liczba nie rozstrzyga. Rozstrzyga czytelność: każde
  wyjście z zapisu widać w `write()`, `BookingRefused` zostaje wewnętrzny dla `ReservationBooking`
  (jego sens to wycofanie transakcji), a klasy decyzyjne nie wiedzą o transakcji i da się je testować
  bez łapania wyjątków. Ceną jest mały obiekt wyniku na krok.
- **R2. Podkatalog `app/Services/Booking/` z przeniesieniem kontraktu i `ReservationBooking`** (decyzja
  autora, 06.12.2026; zakres zadania rozszerzony świadomie). Przenosimy `ReservationBooking`,
  `BookingOutcome`, `BookingRequest`, `BookingRefused` i `CancellationRequest`, żeby cała ścieżka zapisu
  leżała w jednym miejscu. `BookingProblem` zostaje w `app/Enums` jak pozostałe enumy.
  `ReservationTermsSnapshot` i `ServiceStock` zostają w `app/Services`, bo używa ich też kod poza zapisem
  (kalendarz, wyjaśnienia warunków). Nazwy nowych klas wybiera implementacja z prefiksem `Booking*`, na
  przykład `BookingExceptions`, `BookingPricing`, `BookingServiceCheck`.
- **R3. Jedna reguła wyjątków operatora, różnice jako parametry.** Klasa reguły ma trzy operacje:
  (a) wybierz wcześniejsze wyjątki pasujące do warunku, (b) wymagaj powodu, gdy nie ma ani podanego
  powodu, ani nic do przeniesienia, ani „pokrycia", (c) dopisz nowy wyjątek z podanym powodem, jeśli nie
  powtarza powodu przeniesionego. Różnice zachowane dokładnie tak jak dziś:
  - krok 5 (`SaleRule` / `SaleBlocked`) dopasowuje po rodzaju **i** regule (`rule`) z pominięciem wyjątków
    z `block_id`; „pokrycie" daje istniejący wyjątek `SaleBlocked` z `block_id`, tylko dla rodzaju
    `SaleBlocked`; szczegóły to `rule` i `night`;
  - krok 7 (`Service`) dopasowuje po rodzaju i `service_id`, bez „pokrycia"; szczegóły to `service_id`,
    `service` i `causes`;
  - cena uzgodniona (`AgreedPrice`) przy niezmienionej kwocie bez nowego powodu **przenosi wszystkie**
    wyjątki tego rodzaju, a w przeciwnym razie dopisuje nowy, bez porównania z przeniesionymi; szczegóły
    to `computed_total_cents` i `agreed_total_cents`;
  - filtr startowy („co przechodzi bez zmian": rodzaje spoza czterech powyższych oraz każdy wyjątek
    z `block_id`) również trafia do tej klasy.

  Uzasadnienie: jedna reguła zamiast trzech kopii, przy zachowaniu różnic sprawdzanych przez istniejące
  testy (`047, C2`).
- **R4. `CHANGELOG.md` bez wpisu.** Skill `changelog` (pkt 4 „Co pomijać") wyklucza wewnętrzne
  refaktoryzacje bez wpływu na użytkownika.
- **R5. ADR nie powstaje.** R1–R3 wiążą tylko kod tego zadania i odwraca się je bez migracji danych.
  Niezmiennik „zapisy, blokady i odmowy wyłącznie w `ReservationBooking`" trafia do `dostepnosc.md` §6
  jako doprecyzowanie istniejącej reguły z ADR-025 pkt 4, a nie jako nowa decyzja.

## Powiązane ADR-y

- Brak nowych (R5). Obowiązują bez zmian: [ADR-025](../../adr/ADR-025-zajetosc-stanowiska-jako-sloty-przedzialowe.md)
  pkt 4 (jedna ścieżka zapisu), [ADR-026](../../adr/ADR-026-zamrozenie-warunkow-rezerwacji.md) (zamrożone
  warunki, wyjątki operatora), [ADR-027](../../adr/ADR-027-kolizje-konfiguracji-z-rezerwacjami.md) pkt 7
  (wyjątki z kolizji, `block_id`) i [ADR-029](../../adr/ADR-029-pamiec-odczytow-dostepnosci-na-zadanie.md)
  (świeży odczyt pod blokadą).
