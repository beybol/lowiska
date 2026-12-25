# Konwencje: zakup online — zamówienie, blokada zasobów, realizacja

Obowiązuje przy zmianach w `app/Models/Order.php`, `app/Models/OrderItem.php`, `app/Services/Orders/**`,
`app/Services/Booking/StayHold.php`, `app/Services/Booking/BookingOccupancy.php`, `app/Services/Permits/PermitSalesCount.php`,
`app/Models/Concerns/OccupiesForReservationOrOrder.php`, `app/Filament/Resources/OrderResource*`, `config/orders.php`,
płatności (`app/Models/Payment.php`, `app/Models/PaymentEvent.php`, `app/Services/Payments/**`,
`OrderPaymentController`, `config/payments.php`, `resources/views/portal/order/**`), podsumowanie i zakup pozwolenia
w portalu (`OrderCheckout`, `OrderSummary`, `OrderSummaryController`, `PermitPurchaseController`,
`Orders/Fulfilment/**`), konfigurator rezerwacji (`StayPurchaseController`, `StayConfigurator`, `StayConfiguration`,
`StayPurchaseState`), potwierdzenie zakupu (`OrderConfirmation`, `OrderPaidMails`, `OrderPaidMail`, `OrderSoldMail`)
oraz w każdym miejscu, które czyta zajętość stanowiska, stan usług albo limit sprzedaży pozwoleń.

Zajętość i jedyna ścieżka zapisu rezerwacji — [`dostepnosc.md`](dostepnosc.md) §6. Sprzedaż pozwoleń —
[`pozwolenia-wedkarzy.md`](pozwolenia-wedkarzy.md) §2. Opis procesu — [`docs/processes/07-zakup-online.md`](../processes/07-zakup-online.md).

Zadania źródłowe: 073 (makieta ścieżki zakupu), 074, 075 (płatność), 077 (podsumowanie, zakup pozwolenia), 076 (rezerwacja przez wędkarza), 078 (potwierdzenie zakupu). Decyzje:
[ADR-036](../adr/ADR-036-zamowienie-blokada-i-realizacja.md) (blokada w tabelach zajętości, opcja A + R1),
[ADR-037](../adr/ADR-037-kontrakt-operatora-platnosci.md) (kontrakt operatora płatności, opcja A), ADR-025 (sloty),
ADR-026 (zamrożenie warunków).

---

## 1. Zamówienie

- **Zamówienie (`Order`) = jedno łowisko sprzedaży, jedno konto, pozycje (`OrderItem`) opłacane i realizowane razem**:
  najwyżej jedna rezerwacja i dowolnie wiele pozwoleń. Kwoty w groszach, waluta jak w `reservation_terms`.
  Rezerwacja to pobyt ALBO dzień — dniówka lub wejściówka (zadanie 086); `OrderRequest` odrzuca żądanie z obojgiem.
- **Zamówienie wskazuje KONTO (`user_id`), nie relację wędkarza z łowiskiem.** Relacja (`FisheryAngler`), rezerwacja
  i pozwolenie powstają dopiero przy realizacji — do opłacenia łowisko nie wie, kto kupuje. Pozycja po realizacji
  niesie `reservation_id` albo `permit_purchase_id`; tędy panele pokazują numer i stan zamówienia
  (`Reservation::orderItem()`, `PermitPurchase::orderItem()`, `OrderResource::referenceOf()`), z eager-loadem.
- **Pozycja niesie zamrożoną migawkę** (`OrderItem::$snapshot`, wersja `OrderItem::SNAPSHOT_VERSION`): dla rezerwacji —
  warunki w kształcie `reservation_terms` (`terms`), sloty (`slots`) i skład; dla pozwolenia — to, co zwraca
  `PermitSale::reserve()` (nazwa, okres, cena, zakres łowisk, dziecko). Pozycja DNIA (wersja 2, zadanie 086) to ta sama
  pozycja rezerwacji z kluczem `snapshot.day` (`kind`, `date`): `first_night_on` = dzień, `nights` = 1, przedział
  pozycji = godziny dnia, `terms` z `ReservationTermsSnapshot::buildDay()`, `slots` — jeden slot dniówki albo pusta lista
  wejściówki. Typ czyta się przez `OrderItem::dayKind()`; pozycja bez klucza `day` jest pobytem (wersja 1 też).
  **Realizacja pisze z migawki — bez ponownej
  wyceny i bez ponownego sprawdzania reguł sprzedaży** (ADR-026, aktualizacja).
- **Stany** (`OrderStatus`): `awaiting_payment` → `paid` | `expired` | `abandoned` | `failed`. Stany końcowe się nie
  zmieniają; wyjątek: spóźniona płatność zamówienia `expired`/`abandoned` (§4).
- **Numer** — `OrderNumber`: rok + `/` + 6 losowych znaków z alfabetu bez znaków mylących (`0/O`, `1/I/L`), unikalny;
  w adresie `/` zamienia się na `-` (`Order::routeNumber()`, `Order::findByRouteNumber()`). Numer nie zdradza liczby
  sprzedaży — nie zamieniaj go na licznik.
- ⚠️ **Zamówienia nie zapisuje się poza `App\Services\Orders`.** Stan i blokada zasobów zmieniają się razem; zapis
  z boku (zasób Filamenta, kontroler, test) zostawia blokadę bez zamówienia albo zamówienie bez blokady.
- **Kiedy zakup online jest dostępny** — jedna reguła dla rezerwacji i pozwoleń: `OnlineSale::availableIn()` (w środowisku
  działają płatności — `PaymentDrivers::enabled()`, §6; łowisko opublikowane i z firmą zweryfikowaną w Tpay — `CompanyVerification::allows()`,
  [`integracje.md`](integracje.md) §5). Łowisko nie ma (jeszcze) własnego
  przełącznika sprzedaży online, a środowisko nie ma osobnego przełącznika „zakup online” — rozstrzyga sterownik płatności.
  ⚠️ **Przełącznik „Pokazuj zajęte doby w portalu" (`public_availability_enabled`) nie jest warunkiem sprzedaży**
  (decyzja autora z 08.12.2026, odwraca 074 R55) — steruje wyłącznie pokazywaniem zajętości. Przy wyłączonym kalendarz
  i konfigurator zajętości nie zdradzają, a zajęty termin odrzuca zapis zamówienia neutralnym komunikatem (076 R230).
  Brzmienie odmowy zajętego terminu ma jeden dom — `StayConfiguration::occupiedNotice()`: „właśnie zajęty" tylko tam,
  gdzie wędkarz mógł widzieć termin jako wolny; bez pokazywanej zajętości — „nie jest dostępny".

## 2. Tworzenie zamówienia i blokada

- **Zamówienie powstaje razem z blokadą zasobów, w jednej transakcji** — `OrderPlacement::place(OrderRequest)`:
  stanowisko na doby pobytu, egzemplarze usług z limitem i miejsce w limicie sprzedaży pozwoleń, na
  `config('orders.hold_minutes')` minut.
- **Dzień w zamówieniu — `Orders\OrderDayItem::hold()`** (zadanie 086) przez `ReservationBooking::holdDay()` (te same
  reguły sprzedaży dnia co wpis operatora, kanał `Online`, bez wyjątków i bez usług): dniówka blokuje stanowisko JEDNYM
  slotem dnia (`SlotType::DayTicket`, `StayHold::placeDay()`), wejściówka nie blokuje niczego (bez limitu, wyłączenie
  etapu). `OrderPlacement` blokuje stanowisko dniówki tak samo jak stanowisko pobytu (`OrderRequest::position()`).
  ⚠️ Dni nie liczą się do limitów rezerwacji pozwolenia — `PermitLimits` pomija pozycje z `snapshot.day` (084-R9).
- **Limit nowych zamówień — `OrderPlacementLimit`** (R264): najwyżej `orders.limits.per_account_per_hour` (10) nowych
  zamówień na konto i `orders.limits.per_ip_per_hour` (30) na adres IP klienta (`OrderRequest::$ipAddress`, podaje go
  kontroler portalu) w oknie godzinowym. Liczy się wyłącznie zamówienie, które powstało; ponad limitem odmowa
  `OrderProblem::TooManyOrders` z komunikatem dla wędkarza. Limit jest miękki (sprawdzenie i zliczenie to dwa kroki).
- **Reguły sprzedaży mają jeden dom — te same ścieżki zapisu co wpis operatora:** pobyt sprawdza
  `ReservationBooking::hold()` (kroki 1–7 `prepare()`, kanał `Online`), pozwolenie — `PermitSale::reserve()`.
  `OrderPlacement` niczego nie sprawdza sam. ⚠️ Kanał wędkarza nie ma wyjątków operatora ani ceny uzgodnionej;
  `hold()` rzuca wyjątek programisty dla źródła, które je dopuszcza, a `OrderStayRequest` nie ma na nie pól.
- **Pozwolenie kupowane w tym samym zamówieniu liczy się w pobycie jak posiadane** („pozwolenie przyszłe", zadanie 076):
  `OrderPlacement` przekazuje do `hold()` rodzaje z pozycji pozwoleń WŁASNYCH (nie „dla dziecka") tego zamówienia,
  a regułę rozstrzyga `PermitEntitlements` ([`pozwolenia-wedkarzy.md`](pozwolenia-wedkarzy.md) §6). Dobrany rodzaj
  trafia do migawki pozycji rezerwacji jako `snapshot.future_permit_id` (obok `permit_purchase_id` posiadacza).
  ⚠️ `BookingRequest` tego nie niesie — wpis operatora nie zna pozwolenia przyszłego.
- **Reguły między pozycjami jednego zamówienia** (zadanie 077): `OrderPlacement` przekazuje do `PermitSale::reserve()`
  pozycje już przyjęte do TEGO zamówienia (`Permits\SameOrderPermits`) — pozwolenie opiekuna kupowane w zamówieniu
  uzasadnia pozwolenie dziecka, a ten sam rodzaj drugi raz dla tej samej osoby (albo tego samego dziecka) jest odmową.
  ⚠️ Dwie kolejności naraz: **blokady** wierszy rodzajów zakłada się z góry, rosnąco po id; **reguły** sprawdza się
  w kolejności realizacji — pozwolenia własne przed pozwoleniami dzieci. Nie sortuj reguł po id i nie blokuj w kolejności
  reguł.
- **Blokada to wiersze w tabelach zajętości** (ADR-036 A): `reservation_slots` i `reservation_service_items` należą
  do rezerwacji ALBO do pozycji zamówienia (`reservation_id` / `order_item_id`, dokładnie jedno — ograniczenie CHECK
  `<tabela>_single_owner`) i niosą kopię terminu blokady (`hold_expires_at`), żeby odczyt zajętości nie łączył tabel.
  Miejsce w limicie pozwoleń trzyma sama pozycja zamówienia (bez osobnego wiersza) — liczy je `PermitSalesCount`.
- ⚠️ **Wiersze blokady pisze wyłącznie `StayHold`** (`place`, `extend`, `release`, `purgeExpired`, `transfer` /
  `takeOver`, `retake`) — obok `ReservationBooking` jedyny dozwolony pisarz tabel zajętości (`tests/Unit/ReservationWritePathTest.php`).
- **O zajętości decyduje CZAS, nie harmonogram** (R114): blokada po terminie nie zajmuje niczego — każdy odczyt
  filtruje przez `live()` / `isLive()` z traita `OccupiesForReservationOrOrder`, a zamówienie przez `Order::holding()`
  / `isHolding()`. ⚠️ Zapytanie o `reservation_slots` albo `reservation_service_items` bez `live()` liczy wygasłe
  blokady jako zajętość — to defekt. Ścieżka zapisu dodatkowo USUWA wygasłe wiersze blokad pod blokadą wiersza
  stanowiska (`StayHold::purgeExpired()` w `ReservationBooking::lockedPosition()`), bo `unique(position_id, starts_at)`
  nie zna czasu.
- **Konto ma najwyżej jedno zamówienie oczekujące** (R113): nowe zamówienie zamyka poprzednie (`abandoned`, a po
  terminie `expired`) i zwalnia jego blokadę w tej samej transakcji; odmowa nowego wycofuje także to zamknięcie.
  ⚠️ `OrderLifecycle::closePendingOf()` blokuje stanowiska zamykanych zamówień RAZEM ze stanowiskiem nowego pobytu,
  jednym zapytaniem rosnąco po id, PRZED zwolnieniem blokad — usuwanie wierszy blokady bez blokady stanowiska
  zakleszcza się z równoległym zapisem na tym stanowisku.
- ⚠️ **Kolejność blokad wierszy** (jedna dla tworzenia i realizacji, zgodna z zapisem operatora — inaczej zakleszczenia):
  konto → zamówienia konta / wiersz zamówienia → stanowiska rosnąco po id → rodzaje pozwoleń rosnąco po id → zakupy
  pozwoleń rosnąco po id → dalej jak w `ReservationBooking` i `PermitSale`. `OrderPlacement::lockResources()` zakłada
  blokady stanowiska i rodzajów PRZED sprawdzeniem pobytu — pobyt z pozwoleniem przyszłym czyta limity rodzaju już pod
  jego blokadą. Gdy zamówienie niesie pozwolenie dla dziecka, `lockGuardianPermits()` blokuje z góry, jednym
  zapytaniem, pozwolenia-kandydatów pobytu i pozwolenia opiekuna uzasadniające zakup — inaczej usługi pobytu
  i pozwolenie opiekuna blokowałyby się w dwóch kolejnościach.
- ⚠️ **„Teraz” czyta się PO założeniu blokad** (`OrderPlacement::write()`, `OrderLifecycle::beginPayment()`,
  `OrderFulfilment::fulfil()`): chwila odczytana przed czekaniem na blokadę uznaje za żywą blokadę, którą poprzednik
  zdążył już zwolnić albo przejąć.
- **Limity rodzaju pozwolenia liczą także pobyty trzymane przez zamówienia w toku** (`PermitLimits`,
  [`pozwolenia-wedkarzy.md`](pozwolenia-wedkarzy.md) §6) — inaczej dwa równoległe zakupy przekraczają limit „naraz”.
- **Wszystkie transakcje przez `WriteTransaction::run()`**, nigdy `DB::transaction()` (`tests/Unit/WriteTransactionTest.php`
  obejmuje `app/Services/Orders`). Metody wołane wewnątrz cudzej transakcji (`ReservationBooking::hold()`,
  `PermitSale::reserve()`, `OrderLifecycle::closePendingOf()`, `StayHold::*`) własnej nie otwierają.
- **Uprawnienia z pozwolenia w chwili zamówienia** daje wyłącznie relacja POŁĄCZONA z kontem w tym łowisku albo
  w łowisku tej samej organizacji (`OrderPlacement::relationOf()`); konto bez relacji kupuje jak wędkarz nieznany.
  Nie dopasowuj relacji po adresie e-mail.

## 3. Cykl życia blokady

- **`OrderLifecycle`** — każda metoda blokuje wiersz zamówienia i sama sprawdza termin:
  - `abandon()` — „Zmień wybór”: `abandoned`, blokada zwolniona od razu;
  - `beginPayment()` — rozpoczęcie płatności przedłuża blokadę **jeden raz**, o `config('orders.payment_extension_minutes')`
    od pierwotnego terminu (`hold_extended_at`); po terminie blokady płatności się nie zaczyna (`OrderProblem::HoldExpired`);
    blokuje wiersz stanowiska przed `StayHold::extend()` (kolejność zamówienie → stanowisko), a pobyt, którego
    wierszy blokady już nie ma (`extend()` zwraca 0), to ta sama odmowa `HoldExpired`;
    zapisuje też wersje dokumentów zaakceptowane na podsumowaniu (`orders.documents`, §7);
  - `expire()` — `expired` i usunięcie wierszy blokady; idempotentne.
- **Dzień po terminie blokady** (zadanie 086): `StayHold::retake()` dla dniówki odtwarza slot dnia z migawki pod blokadą
  stanowiska i sprawdza zajętość okna dnia (`PositionAvailability::occupancyReason()`); wejściówka nie ma czego
  odtwarzać.
- **Wygasza `reservations:expire`** (ta sama komenda i ten sam harmonogram co niepotwierdzone rezerwacje, bez nowego
  Joba) — to sprzątanie i zmiana stanu dla dziennika; zajętość zwolnił już czas.
- **Operator nie rezerwuje terminu trzymanego przez zakup online i nie ma na to wyjątku** (R53): odmowa
  `SaleUnavailabilityReason::HeldByOnlineOrder` z godziną zwolnienia (`BookingOutcome::$heldUntil`, strefa łowiska).
  Rozstrzyga `BookingOccupancy::refusal()` — rezerwacja jako powód ma pierwszeństwo przed blokadą.
  `SaleUnavailabilityReason::isOccupancy()` łączy oba powody tam, gdzie liczy się samo „zajęte” (portal, formularz).
- **Co widać:** kalendarz operatora — osobny pasek blokady z numerem zamówienia i terminem, bez danych wędkarza i bez
  akcji ([`rezerwacje.md`](rezerwacje.md) §2); portal — „Zajęte”, nie do odróżnienia od rezerwacji; formularz
  pozwolenia operatora — „N sprzedanych” oraz „M w zakupie online w toku (do gg:mm)” (`PermitSalesCount::heldLabel()`).
- **Wykrywanie kolizji konfiguracji (ADR-027) pomija blokady** — dotyczy wyłącznie rezerwacji.

## 4. Realizacja opłaconego zamówienia

- **Realizuje wyłącznie `OrderFulfilment::fulfil(Order)`** — woła ją obsługa wyniku płatności. Jedna transakcja:
  blokada zamówienia → blokady stanowiska i rodzajów pozwoleń → (po terminie blokady) ponowne założenie blokady →
  realizacja pozycji w kolejności **pozwolenia własne → pozwolenia dzieci → rezerwacja** → stan `paid`.
  Idempotentna: zamówienie już opłacone zwraca sukces bez zmian.
- **Kontrakt pozycji:** `Fulfilment\OrderItemFulfiller::fulfil(OrderItem, Order)`; realizator rodzaju rejestruje się
  w `Fulfilment\OrderItemFulfillers` (singleton, `register(OrderItemKind, klasa|instancja)`). Gwarancje wołającego
  i obowiązki realizatora są spisane w docblocku interfejsu — to on jest źródłem prawdy. Najważniejsze: zapis z migawki
  przez jedyną ścieżkę zapisu bytu, bez własnej transakcji; pozycja rezerwacji przejmuje sloty przez
  `StayHold::takeOver()`; realizator ustawia `reservation_id` / `permit_purchase_id` na pozycji i
  `fishery_angler_id` na zamówieniu; odmowa to `OrderItemRefused`.
  ⚠️ Brak zarejestrowanego realizatora to `LogicException`, nie cicha „realizacja”. Realizatory rejestruje
  `AppServiceProvider::boot()`: pozwolenie — `Fulfilment\PermitItemFulfiller` (zadanie 077), rezerwacja —
  `Fulfilment\ReservationItemFulfiller` (zadanie 076).
- **Rezerwację z zamówienia zapisuje `ReservationBooking::fulfil()`** z migawki pozycji — bez ponownej wyceny i bez
  ponownego sprawdzania reguł sprzedaży (ADR-036 R1): `confirmed`, `Paid`, `confirmation_source = payment`, źródło
  `online`, `created_by` = konto kupującego, sloty i egzemplarze usług przejęte przez `StayHold::takeOver()`, warunki
  z `snapshot.terms`. ⚠️ `takeOver()` porównuje liczbę przejętych slotów z `snapshot.slots` — mniej to
  `OrderItemRefused` (blokadę utracono), nigdy rezerwacja bez kompletu dób. W chwili realizacji powstają wyłącznie `contact_snapshot` (dane relacji) i `permit` (zakup
  posiadacza z migawki albo zakup zrealizowany z pozycji pozwolenia TEGO zamówienia o rodzaju `future_permit_id` —
  dlatego pozwolenia realizują się przed rezerwacją). Brak takiego zakupu to `OrderItemRefused`. Metoda nie przyjmuje
  żadnych parametrów wyjątków ani ceny. Bez maila z prośbą o potwierdzenie.
- **Dzień realizuje ten sam `ReservationItemFulfiller` i ta sama `ReservationBooking::fulfil()`** (zadanie 086): typ
  rezerwacji i godziny z migawki; wejściówka nie ma stanowiska (pozycja dniówki bez stanowiska i wejściówka ze
  stanowiskiem to `OrderItemRefused`). Licznik wejściówek (`DayPassCounter`) czyta wyłącznie rezerwacje, więc wejściówka
  w zamówieniu liczy się dopiero po zapłacie (R7).
- **Relację wędkarza z łowiskiem daje wyłącznie `Fulfilment\PurchaseRelation::for(Order)`** — wspólna dla realizatorów
  obu rodzajów pozycji; ustawia też `orders.fishery_angler_id`. Kolejność: relacja zapisana już na zamówieniu → relacja
  konta w łowisku sprzedaży (niepołączona łączy się ponownie) → relacja BEZ konta na adres konta (także odrzucona
  propozycja z 067; tylko konto z potwierdzonym adresem, adres równy dokładnie) → nowa relacja z danymi konta. Każda
  kończy jako `linked` przez `AnglerLinking::linkFromPurchase()` (osoba w organizacji, udostępnienie danych wymaganych —
  072); oczekujące wpisy operatora NIE potwierdzają się same. Realizator nie tworzy relacji po swojemu.
- **Pozwolenie z zamówienia zapisuje `PermitSale::issue()`** z migawki pozycji: `Active`, płatność „opłacone” (zadanie
  087 — operator jej nie zmienia, `PermitPurchase::manualPaymentProblem()`), źródło `online`,
  `confirmation_source = payment`, numer nadawany w tej chwili (bez dziur po porzuconych koszykach), `created_by` = konto
  kupującego, kopia danych posiadacza z konta; bez maila z prośbą o potwierdzenie i bez tokenu zarządzania
  ([`pozwolenia-wedkarzy.md`](pozwolenia-wedkarzy.md) §2).
- **„Wszystko albo nic”** (R118): odmowa którejkolwiek pozycji wycofuje całą transakcję, a zamówienie przechodzi
  w `failed` (z `failure_reason`) w osobnej transakcji. Nie realizuj pozycji pojedynczo.
- **Spóźniona płatność** (R117) — po terminie blokady albo dla zamówienia `expired`/`abandoned`: `StayHold::retake()`
  i `PermitSalesCount` sprawdzają pod blokadami, czy zasoby są nadal wolne; wolne → realizacja jak zwykle, zajęte →
  `failed` (`OrderProblem::ResourcesTaken`). Zwrot pieniędzy nie należy do tej warstwy.
- **Maile i inne skutki poza bazą wysyła wołający po zatwierdzeniu transakcji**, nie realizator — słuchacz zdarzenia
  `OrderPaid` (§9).

## 5. Panele i dziennik

- **Zasób „Zamówienia” (`OrderResource`) — wyłącznie `/admin`, wyłącznie odczyt.** Polityka `OrderPolicy`:
  `view_any:order` i `view:order`; metody zapisu zwracają `false` bez pytania o uprawnienie
  ([`autoryzacja.md`](autoryzacja.md) §5). Po wdrożeniu nowe uprawnienia nadaje `admins:sync`. Lista pokazuje także
  zamówienia wygasłe, porzucone i nieudane, których wędkarz i łowisko nie widzą.
  Szczegóły zamówienia (`ViewOrder`) — pozycje, płatności i dziennik zdarzeń płatności — bez akcji nagłówka.
- **Dziennik zmian zamówień — kanał `orders`, wyłączony z czyszczenia** ([`dziennik-zmian.md`](dziennik-zmian.md) §6).

## 6. Płatność

- **Płatność (`Payment`) to jedna próba zapłaty za zamówienie u operatora** — relacja 1:N do zamówienia (ADR-037 A).
  Stany (`PaymentState`): `started` → `paid` | `failed` | `abandoned`; wersja demonstracyjna przechodzi wyłącznie
  `started` → `paid`. ⚠️ `PaymentState` to nie `PaymentStatus` — tamten opisuje status płatności REZERWACJI w panelu.
- **Odbiorcą środków jest firma łowiska sprzedaży** (`payments.company_id` i nazwa z chwili płatności) — niezmiennik S1:
  nic w kontrakcie nie zakłada, że pieniądze przechodzą przez rachunek Fisherya.
- **Kontrakt operatora — `Payments\PaymentDriver`**, pięć operacji: `start()` (→ identyfikator u operatora i adres
  przekierowania), `stateOnReturn()` (powrót klienta — tylko odczyt), `notification()` (sprawdza i normalizuje
  powiadomienie), `status()` (odczyt u operatora), `cancel()` (zamknięcie nieopłaconej płatności → `PaymentCancellation`:
  anulowana, już opłacona, ponów; błąd sieci to „ponów”, nie wyjątek). Sterownik TŁUMACZY i niczego nie zapisuje w bazie; nowy operator
  to nowa klasa sterownika i wpis w `PaymentDrivers::DRIVERS` — bez zmian stanów zamówienia.
- ⚠️ **Zamówienie opłaca WYŁĄCZNIE obsługa powiadomienia — `PaymentNotifications::handle()`**, ten sam kod dla atrapy
  i dla operatora: blokada wiersza płatności wskazanej parą `(driver, provider_reference)` (indeks unikalny), zmiana
  stanu tylko ze `started`, wpis w dzienniku, po zatwierdzeniu `OrderFulfilment::fulfil()`. **Powrót klienta niczego
  nie zmienia** — strona stanu zamówienia czyta bazę. Nie dopisuj „oznacz jako opłacone” w kontrolerze powrotu,
  w panelu ani w komendzie.
- ⚠️ **Powiadomienie to SUROWA treść żądania (string) i nagłówki o nazwach małymi literami** — podpis operatora obejmuje
  treść bajt w bajt, więc nie przekazuj rozparsowanej tablicy. Sterownik najpierw sprawdza podpis, potem czyta treść. Oba parametry
  mają `#[SensitiveParameter]` w każdym sterowniku, tak samo rozparsowana treść (`PaymentNotification::$payload`) — bez tego
  dane płacącego wychodzą w zgłoszeniach błędów. Nowy parametr albo metoda, która je przyjmuje, dostaje go również.
- **Kwota i waluta** z powiadomienia „opłacona” są porównywane z płatnością ściśle, pod blokadą jej wiersza
  (`Payment::matchesAmount()`). Niezgodność — także nadpłata — nie opłaca zamówienia: wpis z `applied = false`,
  `report(PaymentAmountMismatch)` i „niezgodna kwota” w szczegółach zamówienia admina.
- **Idempotencja:** powtórzone powiadomienie zostawia wpis w dzienniku (`applied = false`) i nie zmienia stanu;
  realizacja jest wołana ponownie (jest idempotentna — domyka zamówienie po awarii między zapisem płatności
  a realizacją). Powiadomienie o nieznanej płatności trafia do dziennika bez płatności; odrzucone przez sterownik
  (`InvalidPaymentNotification`) nie zostawia śladu.
- **Dziennik zdarzeń — `payment_events`**, tylko dopisywany: rozpoczęcie i każde powiadomienie.
  Logika czyta znormalizowane `reported_status`, `amount_cents` i `currency`, nigdy `payload`.
- ⚠️ **`payload` bez danych płacącego:** `PaymentNotifications` zapisuje tylko klucze z listy dozwolonej sterownika
  (`PaymentDriver::journalFields()`) i tylko wartości proste. Nie dopisuj do listy e-maila, nazwy płacącego ani tokenów
  kart; dziennik nie ma retencji ani czyszczenia.
- ⚠️ **Zapis płatności jest dokumentem rozliczeniowym:** klucze zamówienie → łowisko, płatność → zamówienie i zdarzenie →
  płatność odmawiają usunięcia (`restrictOnDelete`). Nie wracaj do kaskady. Łowisko usuwa się miękko; jego nazwę
  i strefę pokazuje panelowi admina `Order::fisheryWithTrashed()`. Zakup, realizacja i portal czytają `Order::fishery()`,
  które dla usuniętego łowiska jest puste — nie dodawaj tam `withTrashed()`.
- ⚠️ **Portal zaczyna płatność WYŁĄCZNIE przez `OrderCheckout::pay()`** (§7) — to ono woła `PaymentCheckout::begin()`
  po sprawdzeniu warunków podsumowania. Kontroler nie woła `begin()` bezpośrednio.
- **Rozpoczęcie płatności ma jedno wejście — `PaymentCheckout::begin(Order, ?array $documents)`**: firma nadal zweryfikowana (`CompanyVerification::allows()`) →
  `OrderLifecycle::beginPayment()` (przedłużenie blokady, wersje dokumentów) → płatność `started` pod blokadą wiersza
  zamówienia → `PaymentDriver::start()` POZA transakcją → zapis identyfikatora i adresu przekierowania. Powtórzone
  wywołanie zwraca rozpoczętą płatność (klucz idempotencji `payments.idempotency_key`); ponownej płatności w wersji
  demonstracyjnej nie ma. ⚠️ Sprawdzenie zamówienia, przedłużenie blokady i wiersz płatności to JEDNA transakcja pod
  blokadą wiersza zamówienia. Zamówienie, które ma już płatność `paid` (opłacone, a realizacja nie zdążyła), nie
  dostaje drugiej płatności: `begin()` domyka realizację przez `PaymentNotifications::resume()` i zwraca
  `PaymentCheckoutOutcome::alreadyPaid()` — kontroler prowadzi na stronę stanu. Trasa: `POST /pl/zamowienie/{numer}/platnosc` (`OrderPaymentController::start`).
- **Skutki poza bazą po opłaceniu — zdarzenie `App\Events\OrderPaid`**, rozgłaszane raz, po zatwierdzeniu realizacji,
  nigdy przy powtórzonym powiadomieniu i nigdy dla zamówienia nieudanego. Maile o zakupie podpinają się tutaj (§9).
- **Który sterownik działa — wyłącznie `PaymentDrivers`** (`config('payments.driver')`, zmienna `PAYMENTS_DRIVER`):
  pusta wartość w środowisku z listy dozwolonej `PaymentDrivers::FAKE_ENVIRONMENTS` (`local`, `testing`, `staging`,
  dokładne porównanie) = tryb demonstracyjny (atrapa `fake`), pusta wartość w KAŻDYM innym środowisku = płatności
  wyłączone (zakup online niedostępny) — także przy literówce w `APP_ENV` (`prod`, `Production`). ⚠️ **Atrapa wyłącznie
  na liście dozwolonej — dwie warstwy naraz, jedna stała:** bramka startu `AppServiceProvider::assertPaymentDriverIsSafe()`
  (jawne `fake` poza listą i nieznana nazwa sterownika przerywają start) oraz `PaymentDrivers::resolve()`, które atrapy
  poza listą nie zwraca. Nie osłabiaj żadnej z nich i nie zamieniaj listy dozwolonej na warunek „≠ production” (R263).
- **Atrapa (`FakePaymentDriver`)** — tylko „Zapłać”, bez odmowy i porzucenia. Strona atrapy
  (`/pl/zamowienie/{numer}/platnosc-demo`) istnieje tylko w trybie demonstracyjnym (inaczej 404), dla zamówienia
  czekającego na płatność z rozpoczętą płatnością; po terminie blokady pokazuje komunikat zamiast przycisku. „Zapłać”
  (POST z CSRF) od razu, synchronicznie woła `PaymentNotifications::handle()`. ⚠️ **Publicznego adresu powiadomień
  nie ma** — powstaje z prawdziwym operatorem, razem ze sprawdzaniem podpisu w sterowniku; niepodpisany adres
  oznaczający zamówienie jako opłacone byłby luką.
- **„Płatność symulowana” wynika ze sterownika** (`Payment::isSimulated()`), bez osobnej flagi. Znacznik jest DANĄ
  w panelach (`Order::paymentSummary()`: sekcja „Zakup online” rezerwacji, kolumna „Zakup online” pozwoleń, lista
  i szczegóły zamówień admina z dziennikiem zdarzeń). Oznaczenie TRYBU demonstracyjnego (`PaymentDrivers::isDemo()`)
  pokazują wyłącznie strona atrapy i podsumowanie zakupu — bez paska w portalu i panelach, bez znacznika w koncie
  wędkarza i w mailach.
- **Strony zamówienia w portalu** ([`strona-publiczna.md`](strona-publiczna.md) §12): `auth`, `two_factor`, bez cache;
  numer zamówienia z adresu szuka wyłącznie `AnglerOrders::find()` (zakres konta, cudze → 404). Etap dla wędkarza
  liczy `AnglerOrders::stage()` — o wygaśnięciu rozstrzyga czas, nie stan.
- **Status płatności rezerwacji z zakupu online ustawia płatność** — operator go nie zmienia
  ([`rezerwacje.md`](rezerwacje.md) §1, `Reservation::manualPaymentProblem()`).
- **`Payment` i `PaymentEvent` nie mają polityk ani zasobów Filamenta** — autoryzują się przez zamówienie
  ([`autoryzacja.md`](autoryzacja.md) §5). Zapis wyłącznie przez `App\Services\Payments`, transakcje przez
  `WriteTransaction::run()`.

## 7. Podsumowanie zamówienia i zakup pozwolenia w portalu (zadanie 077)

- **Jeden ekran podsumowania dla zamówienia z rezerwacją, z pozwoleniem i z obojgiem** —
  `OrderSummaryController::show()`, widok `portal/order/summary.blade.php`. Pozycje i zasady zwrotu układa
  `OrderSummary` WYŁĄCZNIE z zamrożonych migawek pozycji (pozycja rezerwacji — przez `AnglerReservationView::priceLines()` na
  warunkach z `snapshot.terms`); niczego nie wycenia. Nowy rodzaj pozycji to nowa gałąź w `OrderSummary`, nie nowy ekran.
  Pozycja dnia ma tytuł „Dniówka · stanowisko" albo „Wejściówka", rozbicie z `StayPriceExplanation::ofDay()` i zasady
  zwrotu dni (`RefundPolicy::lines(…, day: true)` — brak progów brzmi „bez zwrotu", [`cennik.md`](cennik.md) §8).
  Powrót „Zmień wybór" prowadzi do konfiguratora tego, co było w zamówieniu — `OrderSummary::configuratorUrl()`.
- ⚠️ **Warunki przejścia do płatności mają jeden dom — `OrderCheckout`** i sprawdza je SERWER w `pay()`: telefon
  w koncie, dane dodatkowe wymagane przez łowisko sprzedaży (`AnglerDataSharing::missingForPurchase()`), akceptacja
  wymaganych dokumentów łowiska i Fisherya, których bieżącej wersji konto nie zaakceptowało
  (`ConsentRegistry::hasAccepted()`). Ekran czyta te same metody (`documentsToAccept()`, `missingData()`,
  `needsPhone()`) — formularz jest podpowiedzią, bezpośredni POST bez kompletu wraca na podsumowanie z komunikatami
  i niczego nie zaczyna.
- **Akceptacje zapisują się w chwili „Przejdź do płatności”** — `ConsentRegistry::recordDocuments()` z kontekstem
  `Purchase`, BEZ relacji wędkarza (ta powstaje przy realizacji). `orders.documents` niesie wersje dokumentów
  WYMAGANYCH do zakupu — czyli dokładnie tych, które konto zaakceptowało (teraz albo wcześniej, w bieżącej wersji):
  dokumenty łowiska pod rodzajem, Fisherya pod `platform_<rodzaj>` (`OrderCheckout::documentVersions()`). Dokument
  niewymagany, którego nikt nie akceptował, do zamówienia i do potwierdzenia zakupu nie trafia.
- **Braki uzupełnia osobny zapis** (`details()`): telefon, numer karty i zdjęcie trafiają od razu do KONTA wędkarza
  (`AnglerDataSharing`), przyjmowane są wyłącznie pola, których dziś brakuje. Łowisko dostaje je dopiero przy realizacji.
- **GET niczego nie zmienia.** Podsumowanie istnieje tylko dla etapu `AnglerOrders::STAGE_AWAITING`; każdy inny etap
  przekierowuje na stronę stanu. Termin blokady: godzina w strefie łowiska + `meta refresh` po terminie — bez skryptu.
  „Zmień wybór” to POST → `OrderLifecycle::abandon()`.
- **Zakup samego pozwolenia** — `PermitPurchaseController`: strona wyboru (GET, publiczna, stan w adresie — ADR-038),
  wejście do logowania z powrotem na ten adres (`url.intended` składany z rozpoznanego stanu, nigdy przepisany
  z żądania) i POST tworzący zamówienie przez `OrderPlacement::place()`. Rodzaj z adresu i z formularza szuka wyłącznie
  `Permits\PermitOffer` (oferta łowiska); odmowa reguł sprzedaży wraca komunikatem `OrderOutcome::message()`.
- **Zakup wymaga `auth`, `verified`, `two_factor`** — na POST zamówienia, na podsumowaniu i jego zapisach oraz na POST
  płatności; strona wyboru i strona stanu ich nie wymagają.

## 8. Konfigurator rezerwacji w portalu (zadania 076, 080)

- **Podgląd liczy `Orders\StayConfigurator::configure()`**, wynik niesie `StayConfiguration`, a stan wyboru —
  `StayPurchaseState` (kształt danych z adresu i z formularza). Konfigurator **niczego nie rozstrzyga sam**:
  sprzedawalność i cena z `StayOffer`, uprawnienia z `PermitEntitlements` (wybrane pozwolenie idzie jako
  `purchasing`), lista pozwoleń z `PermitsForStay`. ⚠️ Wynik to podpowiedź dla ekranu — zamówienie sprawdza wszystko
  od nowa pod blokadami; nie przekazuj do `OrderPlacement` niczego poza `stayRequest()` i `permitRequests()`.
- **Pozwolenia:** posiadaczowi pozwolenie dobiera system i ekran pokazuje które; lista do kupienia pojawia się tylko
  przy odmowie `PermitHoldersOnly` / `PermitNotCoveringStay` (jedyne pasujące zaznaczone); wyczerpany limit
  posiadacza to odmowa bez listy. Uprawnienia daje wyłącznie relacja połączona z kontem (§2) — gość i konto bez
  relacji widzą listę, a gdy po zalogowaniu wędkarz okaże się posiadaczem, pozwolenie z adresu wypada z zamówienia
  z komunikatem (`StayConfiguration::$dropped`).
- **Stan znormalizowany** (`StayConfiguration::$state`): obsada przycięta do pojemności, usługi tylko wybieralne
  (`StayConfigurator::canChoose()` — usługa z wymogiem pozwolenia jest widoczna z powodem i odblokowuje ją wybór
  pozwolenia), pozwolenie tylko to, które wejdzie do zamówienia. ⚠️ POST „Dalej" ze stanem innym niż znormalizowany
  NIE tworzy zamówienia — wraca na konfigurator z komunikatem, żeby wędkarz zobaczył nową cenę przed blokadą.
- **Ekran:** `StayPurchaseController` (`show` — GET publiczny, niczego nie zapisuje; `signIn`; `store` — `auth`,
  `verified`, `two_factor`) osadza komponent `Livewire\Portal\StayPurchase` ([ADR-038](../adr/ADR-038-livewire-w-portalu.md),
  reguły komponentów: [`strona-publiczna.md`](strona-publiczna.md) §6). Komponent trzyma stan ROZPOZNANY
  (`StayConfiguration::$state`) i przelicza podgląd po każdej zmianie dat, obsady, usług i pozwolenia — tą samą
  `StayConfigurator::configure()`, co wejście pod adres. ⚠️ **Komponent nie tworzy zamówienia**: robi to wyłącznie
  POST „Dalej", który liczy wszystko od nowa. Stanowisko zniknęło ze sprzedaży albo stan przestał być rozpoznawalny
  w trakcie → powrót do kalendarza, jak dla złego adresu. Bez skryptu widok jest formularzem GET („Przelicz cenę").
- **Termin: „Przyjazd" i „Wyjazd" (daty), nie liczba dób.** Zmiana przyjazdu PRZESUWA pobyt (liczba dób zostaje),
  zmiana wyjazdu zmienia liczbę dób; data niepełna, miniona albo wyjazd nie po przyjeździe niczego nie zmienia.
  Pole „Wyjazd" ma `min` (dzień po przyjeździe) i **nie ma `max`** — najdłuższy pobyt zależy od pakietu,
  przedsprzedaży i końca sezonu, więc `max` w widoku byłby drugim domem tej reguły; odmowę daje `StayOffer`.
  Model zamówienia zostaje na pierwszej dobie i liczbie dób: wyjazd przelicza `StayPurchaseState::nightsUntil()`
  (jedno miejsce — adres `do`/`to` i pole formularza), a `toQuery()` go nie emituje. Wyjazd dalszy niż
  `MAX_NIGHTS` daje najdłuższy pobyt i komunikat o przesuniętej dacie (`StayConfiguration::longestStayNotice()`) —
  o granicy strony, nie o regule sprzedaży: najdłuższy pobyt łowiska zna tylko `StayOffer`.
  ⚠️ **Daty przelicza `StayPurchase::applyDates()` — raz na żądanie, po wszystkich aktualizacjach, przyjazd przed
  wyjazdem.** Haki `updated*` tylko notują zmianę: jedno żądanie potrafi nieść oba pola, a wynik nie może zależeć
  od kolejności, w jakiej Livewire je przypisuje. Bez skryptu formularz wysyła OBIE daty, więc pobyt jest taki, jak
  stoi w polach — zmiana samego przyjazdu zmienia tam liczbę dób zamiast przesuwać pobyt (świadoma różnica).
- **Wiersz tygodnia stanowiska — `Orders\StayPurchaseCalendar`**: `PortalCalendar` zawężony do jednego stanowiska,
  z tym samym widokiem częściowym i tą samą regułą kliku co kalendarz strony łowiska. Różnica jedna: klik w dzień
  przyjazdu nie zdejmuje pobytu (konfigurator zawsze ma termin). Termin zmienia się w miejscu — obsada, usługi
  i pozwolenie zostają, o ile nadal są rozpoznawane. Linki dni niosą stan konfiguratora, nie kalendarza: obsada
  większa niż zakres przełącznika łowiących w kalendarzu (stanowisko bez `max_anglers`) w wierszu nie ginie.
  ⚠️ Wybieralność dób liczy się wtedy dla liczby łowiących KALENDARZA, więc przy cenniku z warunkiem `anglers_count`
  wiersz może odbiegać od wyceny konfiguratora — znane ograniczenie (`TODO.md`); rozstrzyga `StayConfiguration`.
- **Rozbicie ceny** na doby składa `AnglerReservationView::priceLines()` z kształtu
  `ReservationTermsSnapshot::breakdown()` / `services()` — ten sam, co na podsumowaniu i w „Moich rezerwacjach"; nazwy
  składników z `StayPriceExplanation` ([`cennik.md`](cennik.md) §5). Odmowa zajętości brzmi dla wędkarza jednakowo dla
  rezerwacji i blokady.
- **Wejście i powroty:** „Rezerwuj" w panelu zaznaczenia kalendarza daje `OnlineSale::stayUrl()` z zaznaczonym
  zakresem (bez zakupu online przycisku nie ma); „Zmień termin" wraca do kalendarza z zaznaczeniem; „Zmień wybór"
  i „Sprawdź termin ponownie" dla zamówienia z rezerwacją wracają do konfiguratora ze stanem odtworzonym z pozycji
  (`OrderSummary::configuratorState()`). Adresy: [`strona-publiczna.md`](strona-publiczna.md) §12.

- **Konfigurator dnia — osobna para `Orders\DayConfigurator` / `DayConfiguration`** ze stanem `DayPurchaseState`
  (zadanie 086, 086-R5), ekran `DayPurchaseController` + `Livewire\Portal\DayPurchase` na tych samych zasadach co
  pobyt (GET niczego nie zapisuje, POST „Dalej" liczy od nowa i ze stanem innym niż znormalizowany wraca z komunikatem —
  `PurchaseNotices`, wspólne z pobytem). Sprzedawalność i cena z `DayOffer` (tryb zajętości jak w portalu), uprawnienia
  z `PermitEntitlements::forDay()`; lista pozwoleń do kupienia tylko przy dniówce na stanowisku dla posiadaczy. Termin
  to jedno pole daty, obsada przycięta do stanowiska; do zamówienia idą wyłącznie `dayRequest()` i `permitRequests()`.
  Dniówka nie ma usług dodatkowych (ścieżka zapisu dnia ich nie zna). ⚠️ Nie dokładaj gałęzi dnia do `StayConfigurator`
  ani `StayPurchase` — wspólne bloki ekranu to widoki `portal.order.partials.*`.

## 9. Potwierdzenie zakupu (zadanie 078)

- **Treść potwierdzenia ma jeden dom — `Orders\OrderConfirmation`** (ekran potwierdzenia, mail do wędkarza, mail do
  łowiska): pozycje z `OrderSummary::lines()` bez rozbicia na doby (R70) plus numer i stan tego, co powstało przy
  realizacji, zasady zwrotu z `OrderSummary::refundRules()` (brzmienie z chwili zakupu), wersje dokumentów z
  `orders.documents` przez `PortalRoutes::documentUrl()` z datą wersji (R154). Wołający ładuje
  `OrderConfirmation::RELATIONS` z góry (R155).
- **Pobyt w pozycji zamówienia opisuje `StayDescription::ofOrderItem()`** — przyjazd i wyjazd z godzinami
  („śr 13.05.2026 od 15:00 → pt 15.05.2026 do 15:00 · 2 doby") na podsumowaniu, ekranie potwierdzenia i w obu mailach.
  ⚠️ **Z ZAPISANEGO przedziału pozycji (`starts_at` / `ends_at`), nigdy z bieżących godzin doby łowiska** — po zmianie
  ustawień łowiska kupiony pobyt ma zostać przy swoich godzinach (ADR-026). Zwykły test tego nie złapie; pilnuje
  `OrderConfirmationTest`, który przestawia dobę po zakupie. Reguła opisu: [`dostepnosc.md`](dostepnosc.md) §1.
  Pozycję dnia opisuje ten sam `ofOrderItem()` jako dzień z godzinami i typem („śr 13.05.2026 od 5:00 do 22:00 · Dniówka"), bez dób.
- **Maile wysyła wyłącznie słuchacz `Orders\OrderPaidMails`** zdarzenia `OrderPaid`, rejestrowany jawnie w
  `AppServiceProvider` (poza `app/Listeners`, żeby wykrywanie słuchaczy nie zarejestrowało go drugi raz). Wychodzą
  **raz** — z przejścia zamówienia na `paid` (R151); powtórzone powiadomienie i powrót klienta ich nie wywołują, więc
  nie ma znacznika wysłania. Synchronicznie (bez kolejki w demo). Każdy mail — razem z budowaniem treści
  i renderowaniem widoku, nie tylko wysyłka — idzie osobno przez `OrderPaidMails::safely()`: błąd to `report()`, bez
  cofania realizacji, bez błędu na ekranie wędkarza i bez wstrzymania drugiego maila.
  ⚠️ Nie wysyłaj maili zakupu z realizatora, z kontrolera powrotu ani z `PaymentNotifications`.
- **Do wędkarza — `OrderPaidMail`** (jeden na zamówienie, R67): adres i język KONTA (`MailLocale::forUser()`, R153),
  wiadomość od łowiska (stopka z kontaktem), bez załączników i bez znacznika „symulowana” (075 R63).
- **Do łowiska — `OrderSoldMail`** (R68, R69): adres z sekcji „Kontakt” (`fisheries.email`), brak adresu = tylko panel;
  wiadomość OD portalu, język domyślny portalu; link do szczegółów rezerwacji albo do „Pozwoleń wędkarzy” w panelu.
- **Maile zakupu nie podlegają limitom próśb** `AnglerLinking::recordSend()` i ich nie zużywają (R152).
- **Łowisko nie anuluje zakupu online i nie zmienia jego warunków** (R72, R73, R150) — reguły w ścieżkach zapisu:
  `Reservation::operatorChangeProblem()` (`ReservationBooking::cancel()` / `rebook()`, `BookingProblem::OnlinePurchaseLocked`)
  i `PermitSale::cancel()` (`PermitSaleProblem::OnlineCancellation`, także kaskadą z pozwolenia opiekuna). Uwagi zmienia
  `updateContact()`. Ekrany: [`rezerwacje.md`](rezerwacje.md) §1, [`pozwolenia-wedkarzy.md`](pozwolenia-wedkarzy.md) §5.

## 10. Znane ograniczenia

- **Zapłata zgłoszona dla płatności już zamkniętej** (`failed`, `abandoned`) zostaje tylko w dzienniku — stan zmienia
  się wyłącznie ze `started`. ⚠️ Do rozwiązania razem z wywoływaniem `cancel()` i ponowną płatnością (zadanie 091).
- **Łowisko bez waluty** sprzedaje w trybie demonstracyjnym (atrapa zgłasza pustą walutę), a u prawdziwego operatora
  płatność nie zostanie opłacona — warunek waluty dla zakupu online powstaje ze sterownikiem operatora (zadanie 090).
