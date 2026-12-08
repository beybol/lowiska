# 075 — Kontrakt operatora płatności i atrapa płatności

## Kontekst etapu 7 (wspólny dla zadań 073–078)

Wersja demonstracyjna sprzedaży online ([ROADMAPA.md](../../project/ROADMAPA.md), etap 7, zmiana kolejności z 07.12.2026):
**tylko staging**, **ścieżka szczęśliwa**, **atrapa płatności zawsze kończąca się sukcesem** (o kształcie prawdziwej
płatności), **bez zwrotów i anulacji**. Rezerwacja stanowiska i zakup pozwoleń w pełnym zakresie reguł etapu 4.
**Jedno zamówienie = jedno łowisko sprzedaży**; pozwolenie może obejmować kilka łowisk organizacji. Wędkarz bez
pozwolenia, który wybiera stanowisko z wymogiem, w tej samej transakcji wybiera pozwolenie spełniające wymóg.
Dane wymagane przez łowisko przy każdym zakupie online (rezerwacji i pozwoleniu) — z „Danych dodatkowych” konta (072). Etap 7 idzie po 066, 067, 068 i 072.

## Opis problemu

Umowy z operatorem płatności nie ma (etap 6, D7, TODO-2), a demo ma pokazać zakup do końca. Atrapa, która od razu
oznacza zamówienie jako opłacone, ukryłaby asynchroniczność prawdziwych płatności (przekierowanie, powrót klienta,
osobne powiadomienie, stany „w toku”, „odrzucona”, „porzucona”, powiadomienia zdublowane). Podłączenie operatora
wymagałoby wtedy przebudowy stanów zamówienia, a nie podmiany adaptera.

## Wymagania

- **Kontrakt operatora** (interfejs): rozpoczęcie płatności dla zamówienia (kwota, waluta, opis, adres powrotu) → adres
  przekierowania; obsługa powrotu klienta; obsługa powiadomienia od operatora (jedyne źródło prawdy o opłaceniu);
  odczyt statusu.
- **Płatność** (nowy byt): zamówienie, kwota, waluta, operator, identyfikator u operatora, status, klucz idempotencji,
  surowe powiadomienia (dziennik). W demo implementujemy wyłącznie ścieżkę `rozpoczęta` → `opłacona`; stany odmowy
  i porzucenia dochodzą z prawdziwym operatorem (etap 6) — kształt kontraktu ich nie wyklucza (R60).
- **Idempotencja:** powtórzone powiadomienie nie zmienia stanu drugi raz; powrót klienta nie zmienia stanu — tylko go
  odczytuje.
- **Atrapa — tylko sukces (R60):** „Przejdź do płatności” → strona atrapy w aplikacji (oznaczona „tryb demonstracyjny —
  płatność symulowana”, kwota, odbiorca, numer zamówienia) z jednym przyciskiem „Zapłać” → **od razu**, synchronicznie,
  wywołanie obsługi powiadomienia tym samym kodem co u prawdziwego operatora (bez kolejki, R61) → powrót na ekran
  potwierdzenia. Bez ponownych prób, odmowy i porzucenia (R62).
- **Konfiguracja (R65):** środowisko bez konfiguracji płatności działa w trybie demo (atrapa). **Wyjątek bezpieczeństwa:**
  przy `APP_ENV=production` atrapy nie da się włączyć — brak konfiguracji oznacza tam „płatności wyłączone” (zakup online
  niewidoczny w portalu), a jawne włączenie atrapy kończy start aplikacji błędem (wzorem bramek z `CLAUDE.md`).
- **Oznaczenie trybu demo (R66):** tylko w koszyku (podsumowanie zakupu) i na stronie atrapy — bez paska w portalu
  i panelach. Bez znacznika „demo” w koncie wędkarza i w mailach (R63).
- **Znacznik w danych:** płatność atrapy oznaczona jako symulowana — widoczne w panelu łowiska i admina.
- **Status płatności rezerwacji online** ustawia płatność; operator nie zmienia go ręcznie (R64).
- Opłacenie zamówienia wywołuje realizację pozycji (076, 077) przez jedno miejsce.

### Projekt

- Makieta: [`makieta-075-platnosc-i-atrapa.html`](../../project/mockups/makieta-075-platnosc-i-atrapa.html) — pytania 60–66 (rozstrzygnięte).

## Kryteria akceptacji

- [ ] Makieta zaakceptowana (08.12.2026).
- [ ] Start aplikacji z jawnie włączoną atrapą przy `APP_ENV=production` kończy się błędem; produkcja bez konfiguracji
      — płatności wyłączone, zakup online niewidoczny (testy).
- [ ] Środowisko nieprodukcyjne bez konfiguracji płatności — atrapa aktywna (test).
- [ ] „Zapłać” na atrapie → obsługa powiadomienia → zamówienie opłacone; powtórzone powiadomienie bez skutku; powrót
      niczego nie zmienia (testy).
- [ ] Oznaczenie trybu demo na stronie atrapy; brak w pozostałych miejscach (oznaczenie w koszyku — 077, R157).
- [ ] Operator nie zmienia ręcznie statusu płatności rezerwacji opłaconej online (test).
- [ ] Zielony pełny pakiet testów (T3) i Pint.

## Zakres testów

- **Tier:** T3
- **Uruchamiamy:** `docker compose exec app php artisan test`
- **Uzasadnienie:** migracje (płatność, dziennik powiadomień) — wyzwalacz T3; przegląd bezpieczeństwa (strona atrapy,
  bramka startu). Publicznego adresu powiadomień w demo nie ma (R158), `bootstrap/app.php` bez zmian.

## Zakres wyłączeń

- Prawdziwy operator, podział płatności (S1), zwroty, raporty i prowizja — etap 6.

## Zmiany dokumentacji

- [ ] `docs/conventions/zakup-online.md` (z 074) — sekcja płatności; wiersz routingu w `CLAUDE.md` z 074 obejmuje płatności
- [ ] `CLAUDE.md` — model domenowy (`Payment`)
- [ ] `docs/operations/obraz-produkcyjny.md` — konfiguracja sterownika płatności, zakaz atrapy na produkcji
- [ ] `CHANGELOG.md`

## Ograniczenia techniczne

- Po 074 (zamówienie). Niezmiennik S1 ([STATUS-PRAWNY-I-ROLA-FISHERYA.md](../../project/STATUS-PRAWNY-I-ROLA-FISHERYA.md)):
  kontrakt nie może zakładać, że środki przechodzą przez rachunek Fisherya.

## Rozstrzygnięcia

- **Atrapa zawsze sukces w demo, ale o kształcie prawdziwej płatności; tylko staging** (decyzja autora, 07.12.2026).

Decyzje autora z 08.12.2026 po przeglądzie makiety 075:

- **R60 — tylko scenariusz pozytywny:** bez symulacji odmowy i porzucenia — to praca do wyrzucenia przy prawdziwym
  operatorze.
- **R61 — powiadomienie atrapy od razu,** synchronicznie (w demo nie ma kolejek), tym samym kodem obsługi.
- **R62 — bez ponownej płatności** w demo.
- **R63 — bez znacznika „demo”** u wędkarza (konto, maile).
- **R64 — status płatności rezerwacji online** ustawia płatność; bez zmiany ręcznej przez operatora.
- **R65 — środowisko bez konfiguracji płatności działa w trybie demo;** na produkcji (`APP_ENV=production`) brak
  konfiguracji = płatności wyłączone, a jawna atrapa blokuje start (potwierdzone przez autora w `/review-task`,
  08.12.2026; staging ma `APP_ENV=staging` — bez zmian w `deploy.yml`).
- **R66 — bez paska trybu demo w portalu i panelach;** oznaczenie tylko w koszyku i na stronie atrapy.
- Płatność w panelach: łowisko — w sekcji „Zakup online” rezerwacji i pozwolenia (074 R56); admin — w szczegółach
  zamówienia, z dziennikiem zdarzeń.

Rozstrzygnięcia z `/review-task` (08.12.2026):

- **R157 — ADR-037: opcja A** (decyzja autora): własny interfejs sterownika (rozpocznij, obsłuż powrót — tylko odczyt,
  obsłuż powiadomienie — jedyne źródło prawdy, idempotentne, odczytaj status) i byt `Payment` 1:N do zamówienia; stany
  `started` / `paid` / `failed` / `abandoned` (demo: `started` → `paid`), dziennik surowych zdarzeń w osobnej tabeli,
  unikalność `(driver, identyfikator u operatora)`, odbiorca = firma łowiska sprzedaży (S1). Oznaczenie trybu demo
  w koszyku robi 077 (wspólne podsumowanie, 073 R109).
- **R158 — brak publicznego adresu powiadomień w demo:** atrapa woła obsługę powiadomienia wewnętrznie; endpoint
  powstaje z prawdziwym operatorem w etapie 6.
- **R159 — bramka startu w `AppServiceProvider`**, wzorem `assertUploadDiskIsSafe()` (czysta funkcja, test jednostkowy).
- **R160 — strona atrapy:** `auth`, `two_factor`, tylko właściciel zamówienia w stanie `awaiting_payment`; „Zapłać” to POST
  z CSRF; po terminie blokady komunikat zamiast przycisku.
- **R161 — „symulowana”** wynika ze sterownika (`fake`), bez osobnej flagi.
- **R162 — R64:** `ReservationBooking::setPaymentStatus()` odmawia dla rezerwacji ze źródłem `online`; akcja w panelu
  ukryta. Test na rezerwacji z fabryki (076 jeszcze nie istnieje).
- **R163 — ekran powrotu:** 075 buduje minimalną stronę stanu zamówienia; treść uzupełnia 078.
- **R164 — kolejność serii:** po 075 idzie 077, potem 076 (073 R109).

Rozstrzygnięcia z `/implement-task` (08.12.2026):

- **R199 — konfiguracja sterownika: zmienna `PAYMENTS_DRIVER` (`config/payments.php`); nieznana nazwa sterownika
  przerywa start w KAŻDYM środowisku (decyzja implementacyjna — do potwierdzenia).** Literówka nie może po cichu
  wyłączyć zakupu online. Zakaz atrapy na produkcji ma dwie warstwy: bramkę startu i `PaymentDrivers::resolve()`,
  które atrapy na produkcji nie zwraca także wtedy, gdy bramka nie zadziałała.
- **R200 — przełącznik `ONLINE_SALE_ENABLED` z 074 (R193) usunięty (decyzja implementacyjna — do potwierdzenia):**
  „środowisko ma włączone płatności” = działa sterownik płatności. Skutek: lokalnie i na stagingu
  `OnlineSale::availableIn()` jest prawdą dla każdego opublikowanego łowiska z publiczną dostępnością i firmą — bez
  osobnego wyłącznika zakupu online poza produkcją.
- **R201 — adresy stron zamówienia (decyzja implementacyjna — do potwierdzenia):** `/pl/zamowienie/{numer}` (stan
  i adres powrotu), `POST /pl/zamowienie/{numer}/platnosc` („Przejdź do płatności”), `/pl/zamowienie/{numer}/platnosc-demo`
  (atrapa; POST = „Zapłać”); po angielsku `/en/order/{numer}`, `…/payment`, `…/demo-payment`. Dom: `PortalRoutes::ORDER_PAGES`.
- **R202 — akcja „Przejdź do płatności” (`OrderPaymentController::start`) w 075 nie sprawdza akceptacji dokumentów ani
  danych wymaganych (decyzja implementacyjna — do potwierdzenia).** Podsumowanie buduje zadanie 077 i to ono dokłada
  te warunki PRZED `PaymentCheckout::begin($order, $documents)` — w tej akcji albo we własnej, która ją zastąpi. Do
  tego czasu portal nie tworzy zamówień, więc akcja nie ma czego opłacić.
- **R203 — punkt podpięcia skutków poza bazą: zdarzenie `App\Events\OrderPaid` (decyzja implementacyjna — do
  potwierdzenia).** Rozgłaszane raz, po zatwierdzeniu realizacji; nie przy powtórzonym powiadomieniu i nie dla
  zamówienia nieudanego. Maile zadania 078 podpinają się jako słuchacz.
- **R204 — powtórzone powiadomienie wywołuje realizację ponownie (decyzja implementacyjna — do potwierdzenia):**
  realizacja jest idempotentna, a powtórzenie domyka zamówienie, gdyby awaria przerwała je między zapisem płatności
  a realizacją. Stan płatności zmienia się tylko ze `started`; powiadomienie o nieznanej płatności trafia do dziennika
  bez płatności; odrzucone przez sterownik nie zostawia śladu.
- **R205 — płatność w panelach (decyzja implementacyjna — do potwierdzenia):** szczegóły rezerwacji dostały osobną
  sekcję „Zakup online” (wpis „Zamówienie” z 074 przeniesiony tam z sekcji „Rezerwacja”); pozwolenie nie ma strony
  szczegółów, więc płatność jest pod numerem zamówienia w kolumnie „Zakup online” listy (domyślnie ukrytej, jak w 074);
  admin: kolumna „Płatność” na liście i nowa strona szczegółów zamówienia (tylko odczyt) z dziennikiem zdarzeń
  i surową treścią. Przy okazji nagłówek kolumny numeru zamówienia („Liczba”) poprawiony na „Numer zamówienia”.
- **R206 — akcja zbiorcza „Status płatności” pomija rezerwacje z zakupu online bez osobnego komunikatu (decyzja
  implementacyjna — do potwierdzenia)** — tak jak dotąd pomijała nieaktywne.
- **R207 — strona stanu zamówienia (decyzja implementacyjna — do potwierdzenia):** „płatność w toku” odświeża się co
  5 s i ma odnośnik „Przejdź do płatności” do TEJ SAMEJ rozpoczętej płatności (to nie ponowna płatność z R62);
  zamówienie po terminie blokady pokazuje „Minął czas na płatność” także przed zmianą stanu przez harmonogram.
  Po terminie blokady „Zapłać” na stronie atrapy niczego nie opłaca.
- **R208 — `Payment` bez wpisów w dzienniku zmian (decyzja implementacyjna — do potwierdzenia):** śladem płatności
  jest tabela `payment_events`; stan zamówienia nadal loguje kanał `orders`.

Poprawki po przeglądzie implementacji serii 065–078 (08.12.2026):

- **R255 — zamówienie z płatnością opłaconą nie dostaje drugiej płatności (poprawka po przeglądzie — decyzja do potwierdzenia)** `PaymentCheckout::begin()` sprawdza zamówienie, przedłuża blokadę i tworzy płatność w JEDNEJ transakcji pod blokadą wiersza zamówienia. Gdy płatność `paid` już istnieje (zapłacono, realizacja nie zdążyła), `begin()` domyka realizację przez `PaymentNotifications::resume()` i zwraca `PaymentCheckoutOutcome::alreadyPaid()` — wędkarz trafia na stronę stanu, nie do operatora.
- **R256 — historia płatności usuwana kaskadą z łowiskiem — ograniczenie przyjęte do czasu prawdziwego operatora (poprawka po przeglądzie — decyzja do potwierdzenia)** Bez migracji w tej poprawce. Zapisane jako znane ograniczenie w `docs/conventions/zakup-online.md` §10: przed podłączeniem prawdziwego operatora płatności kaskadę `orders` → `payments` → `payment_events` po usunięciu łowiska trzeba zdjąć.

Poprawki po przeglądzie bezpieczeństwa (08.12.2026):

- **R263 — atrapa płatności wyłącznie na liście dozwolonych środowisk (poprawka po przeglądzie bezpieczeństwa — decyzja do potwierdzenia)** Uzupełnia R65 (bez zmiany jego treści): zamiast „poza produkcją” obowiązuje lista `PaymentDrivers::FAKE_ENVIRONMENTS` = `local`, `testing`, `staging` (dokładne porównanie, także wielkości liter). Każde inne `APP_ENV` (`production`, ale też `prod`, `Production`, literówka) bez sterownika = płatności wyłączone; jawne `PAYMENTS_DRIVER=fake` poza listą przerywa start (`AppServiceProvider::assertPaymentDriverIsSafe()` czyta tę samą stałą). Komunikat bramki: „Fake payment driver is not allowed in the '<env>' environment…”.

## Powiązane ADR-y

- [ADR-036 — Zamówienie, czasowa blokada zasobów i realizacja po płatności](../../adr/ADR-036-zamowienie-blokada-i-realizacja.md)
- [ADR-037 — Kontrakt operatora płatności i stany płatności](../../adr/ADR-037-kontrakt-operatora-platnosci.md)
