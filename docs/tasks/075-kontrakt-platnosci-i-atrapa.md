# 075 — Kontrakt operatora płatności i atrapa płatności

## Kontekst etapu 7 (wspólny dla zadań 073–078)

Wersja demonstracyjna sprzedaży online ([ROADMAPA.md](../project/ROADMAPA.md), etap 7, zmiana kolejności z 07.12.2026):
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

- Makieta: [`makieta-075-platnosc-i-atrapa.html`](../project/mockups/makieta-075-platnosc-i-atrapa.html) — pytania 60–66 (rozstrzygnięte).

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

- Po 074 (zamówienie). Niezmiennik S1 ([STATUS-PRAWNY-I-ROLA-FISHERYA.md](../project/STATUS-PRAWNY-I-ROLA-FISHERYA.md)):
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

## Powiązane ADR-y

- [ADR-036 — Zamówienie, czasowa blokada zasobów i realizacja po płatności](../adr/ADR-036-zamowienie-blokada-i-realizacja.md)
- [ADR-037 — Kontrakt operatora płatności i stany płatności](../adr/ADR-037-kontrakt-operatora-platnosci.md)
