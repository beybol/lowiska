# Zakup online — zamówienie, blokada terminu, płatność i realizacja

## W skrócie

Wędkarz z kontem kupuje online **pobyt na stanowisku, pozwolenia albo jedno i drugie naraz** — zawsze w jednym
łowisku. Wszystko, co wybrał, trafia do jednego **zamówienia**, które opłaca jedną płatnością.

- **Zamówienie powstaje, gdy wędkarz przechodzi do podsumowania.** W tej samej chwili system **blokuje** to, co
  wędkarz kupuje: stanowisko na wybrane doby, egzemplarze usług dodatkowych i miejsce w limicie sprzedaży pozwolenia.
  Blokada trwa **15 minut**.
- **Rozpoczęcie płatności przedłuża blokadę jeden raz, o kolejne 15 minut** — żeby termin nie przepadł w trakcie
  płacenia.
- **Przez ten czas nikt inny tego terminu nie kupi i nie zarezerwuje** — ani inny wędkarz, ani obsługa łowiska.
  Obsługa widzi w kalendarzu żółty pasek „Zakup online w toku · do 21:34” z numerem zamówienia, ale **bez danych
  wędkarza**; w portalu termin wygląda po prostu jak „Zajęte”.
- **„Zmień wybór”** zwalnia blokadę od razu. Nowe zamówienie tego samego konta zastępuje poprzednie — konto ma
  najwyżej jedno zamówienie w toku.
- **Brak płatności w terminie** — blokada przestaje obowiązywać z upływem czasu, a zamówienie wygasa. Wędkarz go
  więcej nie widzi; zostaje w historii administratora.
- **Zamówienie opłaca wyłącznie powiadomienie od operatora płatności.** „Przejdź do płatności” zakłada płatność
  i przenosi wędkarza na stronę operatora; operator osobno powiadamia system o wyniku i dopiero to powiadomienie
  oznacza zamówienie jako opłacone. Powrót wędkarza na stronę zamówienia niczego nie zmienia — pokazuje stan
  („płatność w toku”, „opłacone”). To samo powiadomienie przysłane drugi raz nie ma żadnego skutku.
- **Wersja demonstracyjna nie pobiera pieniędzy.** Zamiast operatora działa strona „Tryb demonstracyjny — płatność
  symulowana” z jednym przyciskiem „Zapłać”, który od razu wysyła takie samo powiadomienie, jakie wysłałby operator.
  Odbiorcą płatności jest zawsze firma łowiska. W panelach taka płatność ma znacznik „symulowana”. Na produkcji
  atrapy nie da się włączyć — bez umowy z operatorem zakup online jest tam po prostu niedostępny.
- **Opłacone zamówienie realizuje się w całości albo wcale.** Rezerwacja i pozwolenia powstają razem, na warunkach
  i w cenie **z chwili zamówienia** — późniejsza zmiana cennika niczego nie zmienia. Dopiero wtedy łowisko widzi
  rezerwację, pozwolenie i wędkarza.
- **Płatność, która przyszła po czasie:** jeśli termin jest nadal wolny, zamówienie realizuje się normalnie. Jeśli
  ktoś go w międzyczasie zajął, zamówienie kończy jako nieudane (zwrot pieniędzy obsługuje etap rozliczeń).

Cena, reguły pobytu, dostępność i uprawnienia z pozwoleń są sprawdzane **tak samo jak przy wpisie obsługi** —
z jedną różnicą: wędkarz nie ma wyjątków. Czego nie wolno sprzedać, tego online kupić się nie da.

## Stany zamówienia

```mermaid
stateDiagram-v2
    [*] --> Oczekuje: podsumowanie — zamówienie i blokada (15 min)
    Oczekuje --> Oczekuje: rozpoczęcie płatności (+15 min, raz)
    Oczekuje --> Opłacone: płatność — realizacja wszystkich pozycji
    Oczekuje --> Porzucone: „Zmień wybór” albo nowe zamówienie konta
    Oczekuje --> Wygasłe: minął termin blokady
    Oczekuje --> Nieudane: pozycji nie dało się zrealizować
    Wygasłe --> Opłacone: spóźniona płatność, termin nadal wolny
    Porzucone --> Opłacone: spóźniona płatność, termin nadal wolny
    Wygasłe --> Nieudane: spóźniona płatność, termin zajęty
    Porzucone --> Nieudane: spóźniona płatność, termin zajęty
    Opłacone --> [*]
    Nieudane --> [*]
```

## Od wyboru do rezerwacji

```mermaid
flowchart TD
    A["Wędkarz: Dalej → podsumowanie"] --> B{"Zakup online dostępny<br/>w tym łowisku?"}
    B -- "nie" --> X1["Odmowa"]
    B -- "tak" --> C["Zamknięcie poprzedniego zamówienia konta<br/>(zwolnienie jego blokady)"]
    C --> D{"Reguły sprzedaży pobytu i pozwoleń<br/>(jak przy wpisie obsługi, bez wyjątków)"}
    D -- "odmowa" --> X2["Nic nie powstaje;<br/>poprzednie zamówienie zostaje"]
    D -- "zgoda" --> E["Zamówienie + blokada:<br/>stanowisko, usługi, limit pozwoleń"]
    E --> F{"Co robi wędkarz?"}
    F -- "Zmień wybór" --> G["Porzucone — blokada zwolniona"]
    F -- "nic" --> H["Po terminie: blokada nie obowiązuje,<br/>zamówienie wygasa"]
    F -- "Przejdź do płatności" --> I["Blokada przedłużona (raz);<br/>płatność rozpoczęta"]
    I --> I2["Strona operatora<br/>(demo: strona atrapy, „Zapłać”)"]
    I2 --> J{"Powiadomienie operatora:<br/>opłacona?"}
    I2 -. "powrót wędkarza:<br/>tylko odczyt stanu" .-> S["Strona stanu zamówienia"]
    J -- "powtórzone" --> J2["Wpis w dzienniku, bez skutku"]
    J -- "tak" --> K{"Blokada nadal trwa?"}
    K -- "tak" --> M["Realizacja: pozwolenia własne →<br/>pozwolenia dzieci → rezerwacja"]
    K -- "nie" --> L{"Termin i limit nadal wolne?"}
    L -- "tak" --> M
    L -- "nie" --> N["Nieudane"]
    M --> O{"Wszystkie pozycje<br/>zrealizowane?"}
    O -- "tak" --> P["Opłacone — łowisko widzi<br/>rezerwację, pozwolenie i wędkarza"]
    O -- "nie" --> N
```

## Dla zespołu

| Zdarzenie | Gdzie | Decyzja |
|---|---|---|
| Czy zakup online jest dostępny | `OnlineSale::availableIn()` | 073 R105, 074 R55, R127 |
| Zamówienie z blokadą | `OrderPlacement::place()` → `ReservationBooking::hold()`, `PermitSale::reserve()`, `StayHold::place()` | ADR-036 A, 074 R111–R113 |
| Blokada w zajętości | `reservation_slots` / `reservation_service_items` z `order_item_id`; odczyt przez `live()` | ADR-036, ADR-025 akt. |
| Limit pozwoleń z blokadami | `PermitSalesCount` | 074 R125 |
| „Zmień wybór”, rozpoczęcie płatności | `OrderLifecycle::abandon()`, `beginPayment()` | 073 R37, 074 R116 |
| Wygaszanie | `reservations:expire` → `OrderLifecycle::expire()` (co 5 min) | 074 R114 |
| Odmowa operatora na trzymanym terminie | `BookingOccupancy::refusal()` → `SaleUnavailabilityReason::HeldByOnlineOrder` | 074 R53, R124 |
| Realizacja | `OrderFulfilment::fulfil()` → `OrderItemFulfiller` z rejestru `OrderItemFulfillers` | ADR-036 R1, 074 R117–R120 |
| Pasek w kalendarzu operatora | `ReservationCalendar::holds()` → `ReservationCalendarHold` | 074 R52 |
| Lista i szczegóły zamówień admina (płatności, dziennik zdarzeń) | `OrderResource`, `ViewOrder`, `OrderPolicy` | 074 R56, R123, 075 |
| Czy w środowisku działają płatności, tryb demonstracyjny | `PaymentDrivers` (`PAYMENTS_DRIVER`), bramka startu `AppServiceProvider::assertPaymentDriverIsSafe()` | 075 R65 |
| „Przejdź do płatności” | `OrderPaymentController::start()` → `PaymentCheckout::begin()` → `PaymentDriver::start()` | ADR-037, 075 |
| Strona atrapy, „Zapłać” | `OrderPaymentController::demo()`, `demoPay()` → `FakePaymentDriver` | 075 R60–R62, R160 |
| Powiadomienie operatora (opłacenie) | `PaymentNotifications::handle()` → `OrderFulfilment::fulfil()` → zdarzenie `OrderPaid` | ADR-037, 075 R61 |
| Powrót wędkarza, stan zamówienia | `OrderPaymentController::status()`, `AnglerOrders::stage()` | 075 R163, 073 R104 |
| Status płatności rezerwacji online bez zmiany ręcznej | `Reservation::manualPaymentProblem()` → `ReservationBooking::setPaymentStatus()` | 075 R64 |

Realizatory pozycji (rezerwacja, pozwolenie) i ekrany zakupu w portalu dostarczają zadania 076 i 077, maile
i pełny ekran potwierdzenia — zadanie 078; do tego czasu opłacone zamówienie nie tworzy jeszcze rezerwacji ani
pozwolenia. Odmowa płatności, porzucenie, ponowna płatność i zwroty dochodzą z prawdziwym operatorem.

Konwencje: [`zakup-online.md`](../conventions/zakup-online.md), [`dostepnosc.md`](../conventions/dostepnosc.md) §6;
historia w kanale `orders` ([`dziennik-zmian.md`](../conventions/dziennik-zmian.md) §6).
