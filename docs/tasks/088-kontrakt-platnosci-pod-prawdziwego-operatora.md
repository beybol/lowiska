# 088 — Kontrakt płatności pod prawdziwego operatora

## Opis problemu

Operatorem płatności będzie **Tpay** (decyzja autora z 23.12.2026), w modelu marketplace. Kontrakt `PaymentDriver`
(zadanie 075, ADR-037) powstał z atrapą i w kilku miejscach nie wystarczy prawdziwemu operatorowi:

- **Podpis:** `notification()` dostaje tablicę, a podpis Tpay (`X-JWS-Signature`) obejmuje **surową treść żądania**.
  Z rozparsowanej tablicy nie da się jej odtworzyć.
- **Kwota:** `PaymentNotification` nie niesie kwoty ani waluty, więc `PaymentNotifications::handle()` nie może ich
  porównać z płatnością (znane ograniczenie, `zakup-online.md` §10).
- **Anulowanie:** zamówienie wygasłe albo porzucone u nas pozostaje do opłacenia u operatora.
- **Dane rozpoczęcia:** Tpay wymaga e-maila i nazwy płacącego, `PaymentRequest` ich nie ma.
- **Trwałość:** klucze obce kasują kaskadą zamówienia, płatności i dziennik zdarzeń — dokumenty rozliczeniowe — przy
  **trwałym** usunięciu łowiska. Panele usuwają łowisko tylko miękko, więc dziś grozi to przy usunięciu z konsoli albo
  w bazie. Po miękkim usunięciu panel admina nie pokazuje nazwy łowiska przy zamówieniu.
- **Dane osobowe:** `payment_events.payload` trzyma treść powiadomienia w oryginale, a ta zawiera e-mail płacącego.

Zadanie zmienia wyłącznie kontrakt, atrapę i dane. **Nie łączy się z Tpay** i nie zależy od konta testowego.

## Wymagania

### Kontrakt

- `PaymentDriver::notification()` i `PaymentNotifications::handle()` przyjmują **surową treść żądania** (string)
  i nagłówki (`array<string, string>`, nazwy małymi literami — normalizuje wołający). Sterownik najpierw sprawdza
  autentyczność, dopiero potem czyta treść.
- `PaymentNotification` niesie kwotę zapłaconą w groszach i walutę.
- `PaymentNotifications` porównuje kwotę i walutę z `payments.amount_cents` / `payments.currency` **pod blokadą wiersza
  płatności**. Niezgodność przy zgłoszeniu „opłacona": stan płatności bez zmian, zamówienie nieopłacone, wpis
  w dzienniku z `applied = false` i `report()` (po zatwierdzeniu transakcji, bez treści powiadomienia) — sprawa wymaga
  człowieka. Porównanie jest ścisłe, także dla nadpłaty; inne zgłaszane stany kwoty nie sprawdzają (R3).
- Zdarzenie zapisuje zgłoszoną kwotę i walutę w kolumnach `payment_events.amount_cents` / `currency` (nullable). Szczegóły
  zamówienia w `/admin` pokazują przy takim wpisie „niezgodna kwota" ze zgłoszoną kwotą, a nie „powtórzone — bez skutku" (R4).
- Nowa operacja `cancel(Payment)`: zamknięcie nieopłaconej płatności u operatora. Wynik rozróżnia „anulowana",
  „już opłacona" i „nie udało się — ponowić" (enum). Błąd sieci to „ponowić", nie wyjątek. Atrapa: płatność opłacona →
  „już opłacona", każda inna → „anulowana".
- `PaymentRequest` niesie dodatkowo: e-mail i nazwę płacącego, język i adres powrotu po błędzie.
  Źródła (R5): e-mail oraz imię i nazwisko z konta zamawiającego, bieżący język portalu, strona stanu zamówienia.
- Atrapa realizuje cały zmieniony kontrakt; ścieżka demo działa jak dziś.

### Dane

- Klucze `orders.fishery_id`, `payments.order_id` i `payment_events.payment_id` zmieniają się z kaskady na **odmowę
  usunięcia** (`restrictOnDelete`), dla każdego zamówienia, także nieopłaconego (R1). Miękkie usunięcie działa jak dziś.
- Panel admina (lista i szczegóły) pokazuje nazwę i strefę czasową łowiska usuniętego miękko. ⚠️ Służy do tego osobna
  relacja; `Order::fishery()` zostaje bez `withTrashed()`, bo czytają ją zakup, realizacja i linki do portalu (R2).
- `payment_events.payload` zapisuje tylko pola z **listy dozwolonej sterownika** (identyfikatory, kwoty, stan, daty),
  bez e-maila, nazwy płacącego i tokenów kart. Listę podaje sterownik (metoda kontraktu), a filtruje **jedno miejsce** —
  `PaymentNotifications` — więc nowy sterownik nie zapisze pól przez przeoczenie (R6). Podpis sprawdza się przed odfiltrowaniem.

## Kryteria akceptacji

- [x] Sterownik testowy z podpisem liczonym z surowej treści przyjmuje treść niezmienioną, a odrzuca zmienioną o jeden znak
- [x] Powiadomienie z inną kwotą albo walutą nie opłaca zamówienia i zostaje w dzienniku z `applied = false`;
      panel admina pokazuje niezgodność ze zgłoszoną kwotą, a nie „powtórzone"
- [x] Powtórzone powiadomienie działa jak dziś: bez zmiany stanu i bez drugiego maila
- [x] `payment_events.payload` nie zawiera pól spoza listy dozwolonej
- [x] Baza odmawia trwałego usunięcia łowiska z zamówieniem; łowisko bez zamówień nadal da się usunąć trwale
- [x] Po miękkim usunięciu łowiska lista i szczegóły zamówienia w `/admin` otwierają się i pokazują jego nazwę
- [x] Atrapa zwraca z `cancel()` „już opłacona" dla płatności opłaconej i „anulowana" dla rozpoczętej; baza bez zmian
- [x] Żądanie rozpoczęcia niesie e-mail, imię i nazwisko, język i adres powrotu po błędzie
- [x] Zakup w trybie demonstracyjnym działa od podsumowania do potwierdzenia
- [x] Testy klas zmienionych zielone; pełny pakiet **odroczony** do przeglądu pakietu (`/review-implementation`)

## Zakres testów

- **Tier:** T3 (zadanie zawiera migrację), wykonanie pełnego pakietu odroczone do przeglądu pakietu zadań etapu 6
- **Uruchamiamy:** `docker compose exec app php artisan test --filter="OrderPaymentTest|PaymentDriverGuardTest|OrderFulfilmentTest|OrderPaymentPanelsTest|OrderPanelsTest|OrderConfirmationTest|OrderReviewFixesTest|PermitPaymentTest|WriteTransactionTest|PaymentContractTest"`
- **Uzasadnienie:** zmiana kontraktu dotyka obsługi płatności, realizacji zamówienia i paneli; migracja jest wyzwalaczem T3.
  `PaymentContractTest` powstaje w tym zadaniu.

## Zakres wyłączeń

- Sterownik Tpay, publiczny adres powiadomień i biblioteka operatora — zadanie 090.
- Weryfikacja firmy w Tpay i bramka publikacji — zadanie 089.
- Wywoływanie `cancel()` przy wygaśnięciu i porzuceniu, uzgadnianie, ponowna płatność — zadanie 091.
- Zapłata zgłoszona dla płatności już zamkniętej (`failed`, `abandoned`) — dziś zostaje tylko w dzienniku; zadanie 091.
- Warunek waluty łowiska dla zakupu online (Tpay rozlicza PLN) — zadanie 090.
- Blokowanie miękkiego usunięcia łowiska z trwającymi zamówieniami albo rezerwacjami.
- **Zwroty** — zadanie 092. Kształt operacji zależy od tego, jak Tpay dzieli zwrot między łowisko i prowizję (D7).

## Zmiany dokumentacji

- [x] `docs/adr/ADR-037-kontrakt-operatora-platnosci.md` — sekcja „Aktualizacja": surowa treść, kwota, piąta operacja, lista dozwolona pól,
      odmowa usunięcia zamiast kaskady
- [x] `docs/conventions/zakup-online.md` — §6 (kontrakt, dziennik), §10 (zdjąć załatwione ograniczenia)
- [x] `docs/processes/07-zakup-online.md` — niezgodna kwota
- [x] `docs/project/ROADMAPA.md` — etap 6: operator wybrany, lista zadań
- [x] `CHANGELOG.md` — wpis w changelogu

## Ograniczenia techniczne

- Pliki konwencji: `zakup-online.md`, `integracje.md`, `panel-admina.md`.
- Transakcje wyłącznie przez `WriteTransaction::run()`; wywołania operatora poza transakcją.
- `cancel()` tłumaczy odpowiedź operatora i niczego nie zapisuje w bazie — jak pozostałe operacje sterownika.

## Rozstrzygnięcia

Decyzje autora z 24.12.2026:

- **088-R1 — trwałego usunięcia łowiska z zamówieniem odmawia baza** (`restrictOnDelete`), niezależnie od stanu zamówienia.
  Warunku „tylko opłacone" klucz obcy nie wyrazi, a aplikacja i tak usuwa łowiska wyłącznie miękko.
- **088-R6 — dziennik od razu bez danych osobowych**, bez retencji i czyszczenia; pełną treść w razie sporu ma operator.

Ustalenia z przeglądu zadania (24.12.2026):

- **088-R2 — osobna relacja do łowiska z usuniętymi, tylko dla panelu admina.** `withTrashed()` na `Order::fishery()`
  zmieniłoby po cichu zakup i realizację: zamówienie usuniętego łowiska dałoby się opłacić i zrealizować.
- **088-R3 — porównanie kwoty i waluty jest ścisłe.** `payments.currency` to kod (`PLN`) i bywa `null` (łowisko bez
  waluty). Atrapa zgłasza kwotę i walutę swojej płatności, więc `null` zgadza się z `null` i demo działa; prawdziwy
  operator zawsze poda walutę, więc płatność bez waluty nie zostanie opłacona.
- **088-R4 — zgłoszona kwota w kolumnach zdarzenia**, bo logika i panel nie czytają `payload` (`zakup-online.md` §6),
  a bez niej niezgodność wyglądałaby w panelu jak powtórzenie.
- **088-R5 — po błędzie klient wraca na stronę stanu zamówienia**, tak jak po sukcesie. Osobne pole zostaje w kontrakcie,
  żeby 091 mogło zmienić cel bez zmiany sterownika.
- **088-R7 — sterownik z podpisem istnieje tylko w testach** (`tests/Support/`) i trafia do `handle()` wprost; nie dopisuje się
  go do `PaymentDrivers::DRIVERS`.
- **088-R8 — bez nowego ADR-a:** zmiany rozszerzają decyzję z ADR-037 (opcja A), więc trafiają do jego „Aktualizacji".

## Powiązane ADR-y

- [ADR-037 — Kontrakt operatora płatności](../adr/ADR-037-kontrakt-operatora-platnosci.md) — do aktualizacji
- [ADR-036 — Zamówienie, blokada i realizacja](../adr/ADR-036-zamowienie-blokada-i-realizacja.md)
