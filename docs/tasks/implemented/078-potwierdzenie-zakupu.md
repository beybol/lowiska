# 078 — Potwierdzenie zakupu online

## Kontekst etapu 7 (wspólny dla zadań 073–078)

Wersja demonstracyjna sprzedaży online ([ROADMAPA.md](../../project/ROADMAPA.md), etap 7, zmiana kolejności z 07.12.2026):
**tylko staging**, **ścieżka szczęśliwa**, **atrapa płatności zawsze kończąca się sukcesem** (o kształcie prawdziwej
płatności), **bez zwrotów i anulacji**. Rezerwacja stanowiska i zakup pozwoleń w pełnym zakresie reguł etapu 4.
**Jedno zamówienie = jedno łowisko sprzedaży**; pozwolenie może obejmować kilka łowisk organizacji. Wędkarz bez
pozwolenia, który wybiera stanowisko z wymogiem, w tej samej transakcji wybiera pozwolenie spełniające wymóg.
Dane wymagane przez łowisko przy każdym zakupie online (rezerwacji i pozwoleniu) — z „Danych dodatkowych” konta (072). Etap 7 idzie po 066, 067, 068 i 072.

## Opis problemu

Po opłaceniu zamówienia wędkarz i łowisko muszą się o tym dowiedzieć: wędkarz — co kupił i na jakich warunkach,
łowisko — że ma nową rezerwację albo nowego posiadacza pozwolenia (IDEA §4.5: potwierdzenie zakupu, nowa rezerwacja
u operatora).

## Wymagania

- **Ekran po płatności** (wg makiety 073): zakupione pozycje, kwota, stan „płatność w toku” do czasu powiadomienia
  (w demo powiadomienie przychodzi od razu — 075 R61),
  linki do „Moich rezerwacji” i „Moich pozwoleń”.
- **Mail do wędkarza** (wspólny szablon, 040; język konta, 066): zamówienie z pozycjami, terminy, rozbicie ceny, zasady
  zwrotu w brzmieniu z chwili zakupu, wersje dokumentów, dane łowiska; bez dopisku o płatności symulowanej (075 R63).
- **Powiadomienie łowiska:** mail na adres z sekcji „Kontakt” łowiska przy każdym opłaconym zamówieniu + panel (R68, R69).
- **Panel operatora:** rezerwacje i pozwolenia ze źródłem online wyróżnione na listach i w kalendarzu; filtr po źródle (R71);
  anulacja zablokowana (R72), edycja rezerwacji online — tylko uwagi (R73).

### Projekt

- Makiety: [`makieta-073-zakup-online.html`](../../project/mockups/makieta-073-zakup-online.html) (portal) i [`makieta-078-sprzedaz-online-w-panelu.html`](../../project/mockups/makieta-078-sprzedaz-online-w-panelu.html) (panel, maile) — pytania 67–74 (rozstrzygnięte).

## Kryteria akceptacji

- [ ] Mail do wędkarza wysłany raz, po powiadomieniu o płatności (nie po powrocie klienta), w języku konta.
- [ ] Ekran po płatności rozróżnia „opłacone” i „płatność w toku”.
- [ ] Operator widzi i filtruje sprzedaż online.
- [ ] Zielony pełny pakiet testów (T3) i Pint.

## Zakres testów

- **Tier:** T3 (podniesiony w `/review-task`, R149)
- **Uruchamiamy:** `docker compose exec app php artisan test`
- **Uzasadnienie:** ostatnie zadanie serii — pełny pakiet i tak musi przebiec; R72/R73 zmieniają rdzeń zapisu rezerwacji
  i pozwoleń.

## Zakres wyłączeń

- Przypomnienia przed przyjazdem (070), SMS i push.

## Zmiany dokumentacji

- [ ] `docs/conventions/integracje.md` — maile, `rezerwacje.md`, `pozwolenia-wedkarzy.md` §5, `zakup-online.md`,
      `panel-wlasciciela.md` (jeśli zmienia się układ list)
- [ ] `docs/processes/` — proces „Zakup online” (z 074) uzupełniony o potwierdzenie
- [ ] `CHANGELOG.md`

## Ograniczenia techniczne

- Po 074–077. Pliki konwencji: `integracje.md`, `rezerwacje.md`, `strona-publiczna.md`.

## Rozstrzygnięcia

Decyzje autora z 08.12.2026 po przeglądzie makiety 078 (wspólne dla 076–078):

- **R67 — jeden mail do wędkarza na zamówienie,** ze wszystkimi pozycjami.
- **R68 — powiadomienie łowiska:** mail przy każdym opłaconym zamówieniu + panel; bez ustawień powiadomień w demo.
- **R69 — adres łowiska:** e-mail z sekcji „Kontakt”; brak — tylko panel.
- **R70 — treść maila do wędkarza:** kwoty pozycji (bez rozbicia na doby), zasady zwrotu w skrócie, wersje dokumentów
  jako linki; bez załączników.
- **R71 — sprzedaż online w panelu:** znacznik „online” na listach rezerwacji i pozwoleń, filtr „Źródło”, ikona 🛒 na
  pasku kalendarza.
- **R72 — anulacja przez operatora** rezerwacji i pozwolenia opłaconych online — zablokowana w demo, z wyjaśnieniem.
- **R73 — edycja rezerwacji online przez operatora:** tylko uwagi; termin, stanowisko, obsada i usługi zablokowane.
  Pełna edycja ze zmianą ceny (dopłata albo częściowy zwrot) — TODO-10.
- **R74 — zakup w łowisku z rekordem „dane od łowiska” na ten sam adres** łączy konto z tym rekordem (jak 067), bez
  drugiej relacji.

Rozstrzygnięcia z `/review-task` (08.12.2026):

- **R149 — tier T3** — ostatnie zadanie serii, zmiany w ścieżkach zapisu (R150).
- **R150 — R72/R73 to reguły domenowe w ścieżkach zapisu:** `ReservationBooking::cancel()`/`rebook()` i
  `PermitSale::cancel()` odmawiają dla źródła `online` z nowym powodem; panel ukrywa akcje i pokazuje wyjaśnienie.
  Poprawka kontaktu i uwag (`updateContact()`) zostaje.
- **R151 — maile wychodzą raz, po zatwierdzeniu transakcji realizacji**, z przejścia stanu zamówienia na `paid`;
  idempotentne powiadomienie nie wywoła ich drugi raz (bez znacznika wysłania). Błąd wysyłki nie cofa realizacji.
- **R152 — maile zakupu nie podlegają limitom próśb** (`AnglerLinking::recordSend()`) i ich nie zużywają.
- **R153 — język:** wędkarz — język konta (`MailLocale`); łowisko — domyślny portalu.
- **R154 — oba maile w `MailPreviews`;** linki do dokumentów przez `PortalRoutes::documentUrl()` do wersji z zamówienia.
- **R155 — numer i stan zamówienia w panelu** (R56) przez pozycję zamówienia, z eager-loadem na listach.
- **R156 — ekran potwierdzenia** rozbudowuje minimalną stronę stanu zamówienia z 075; „płatność w toku” tylko tam
  (073 R104); brak tej pozycji w „Moich rezerwacjach” (073 R100).

Decyzje implementacyjne (08.12.2026) — do potwierdzenia przez autora:

- **R235 — znacznik „online” bez nowej kolumny (decyzja implementacyjna — do potwierdzenia):** na liście rezerwacji
  „🛒 online · numer zamówienia” stoi pod płatnością w kolumnie statusu, na liście pozwoleń — pod statusem (konwencja
  „nie dokładaj kolumn — łącz w komórki”, `rezerwacje.md` §1). Filtr „Źródło” ma wszystkie trzy źródła (łowisko, admin,
  online). Wyjaśnienie braku „Anuluj”/„Zwrot” przy pozwoleniu — podpowiedź (tooltip) na statusie, bo pozwolenie nie ma
  strony szczegółów.
- **R236 — „tylko uwagi” w panelu (decyzja implementacyjna — do potwierdzenia):** dla rezerwacji online „Szybka edycja”
  staje się „Notatka wewnętrzna” (sam modal z notatką, zapis przez `updateContact()` z kontaktem relacji bez zmian);
  „Pełna edycja” i „Anuluj…” są ukryte, a `EditReservation` daje 404. Wyjaśnienie: sekcja „Zakup online” szczegółów
  i popover kalendarza. Kalendarz nie dostał nowej akcji (`ManageCalendar` ponad progiem złożoności).
- **R237 — kolizja konfiguracji a rezerwacja online (decyzja implementacyjna — do potwierdzenia):** decyzja „anuluj”
  (także z „Zastosuj do wszystkich”) dla rezerwacji opłaconej online zapisuje się jako „zostaw” z jawnym wyjątkiem
  w warunkach; na ekranie decyzji opcja „anuluj” jest dla niej wyłączona z dopiskiem. Bez tego odmowa `cancel()`
  zostawiłaby rezerwację na zablokowanym terminie bez wpisu wyjątku.
- **R238 — kaskada z pozwolenia opiekuna (decyzja implementacyjna — do potwierdzenia):** anulacja albo zwrot (także
  rezygnacja wędkarza) pozwolenia opiekuna, która pociągnęłaby pozwolenie dziecka opłacone online, jest odmową
  `PermitSaleProblem::OnlineCancellation` — inaczej kaskada obchodziłaby R72.
- **R239 — słuchacz i adresat (decyzja implementacyjna — do potwierdzenia):** słuchacz `Orders\OrderPaidMails` jest
  rejestrowany jawnie w `AppServiceProvider` (poza `app/Listeners` — automatyczne wykrywanie nie zarejestruje go drugi
  raz). Mail do wędkarza idzie na adres KONTA, które złożyło zamówienie, jako wiadomość od łowiska (stopka z kontaktem
  łowiska). Mail do łowiska prowadzi do szczegółów rezerwacji w panelu, a dla zamówienia z samymi pozwoleniami — do
  „Pozwoleń wędkarzy”.
- **R240 — link do wersji dokumentu (decyzja implementacyjna — do potwierdzenia):** `PortalRoutes::documentUrl()`
  prowadzi do zakładki „Dokumenty” łowiska (albo strony dokumentu Fisherya), nie do konkretnej wersji — mail podaje więc
  link i datę wersji z zamówienia („wersja z 01.01.2027”), jak szczegóły rezerwacji w koncie. Adres trwały konkretnej
  wersji to osobna zmiana portalu.
- **R241 — ekran potwierdzenia (decyzja implementacyjna — do potwierdzenia):** nagłówek „{Stanowisko} jest Twoje” dla
  zamówienia z rezerwacją, „Dziękujemy — zamówienie opłacone” dla samych pozwoleń; pod nim „Opłacone {kwota}.
  Potwierdzenie wysłaliśmy na {adres konta}.”; oba linki („Moje rezerwacje”, „Moje pozwolenia”) zawsze, jak w makiecie.
- **R242 — zasada zwrotu pozwolenia w mailu (decyzja implementacyjna — do potwierdzenia):** mail powtarza brzmienie
  z podsumowania (077: „pozwolenie opłacone online może anulować wyłącznie łowisko, przed rozpoczęciem ważności”), choć
  w demo panel łowiska tej anulacji nie wykona (R72) — to zasada umowy, nie funkcja panelu; zmiana brzmienia to decyzja
  autora.
- **R243 — dwa nowe komponenty maili (decyzja implementacyjna — do potwierdzenia):** `x-mail.lines` (pozycje z kwotami
  i sumą) i `x-mail.link` (odnośnik w treści) — style tylko w komponentach (`integracje.md` §2).

Poprawki po przeglądzie implementacji serii 065–078 (08.12.2026):

- **R260 — każdy mail zakupu osłonięty w całości i osobno (poprawka po przeglądzie — decyzja do potwierdzenia)** `OrderPaidMails::safely()` obejmuje wczytanie zamówienia oraz — osobno — cały mail do wędkarza i cały mail do łowiska (budowa treści, adres panelu, wysyłka). Błąd to `report()`: nie cofa realizacji, nie wraca wyjątkiem do obsługi płatności i nie wstrzymuje drugiego maila.
- **R261 — kaskada z pozwolenia opiekuna nie obchodzi blokady zakupu online — pokryte testem (poprawka po przeglądzie — decyzja do potwierdzenia)** Bez zmiany kodu: anulacja, zwrot i rezygnacja wędkarza z pozwolenia opiekuna są odmawiane (`PermitSaleProblem::OnlineCancellation`), dopóki zależy od niego pozwolenie dziecka opłacone online (R238) — dopisany test.

## Powiązane ADR-y

- [ADR-036 — Zamówienie, czasowa blokada zasobów i realizacja po płatności](../../adr/ADR-036-zamowienie-blokada-i-realizacja.md)
- [ADR-037 — Kontrakt operatora płatności i stany płatności](../../adr/ADR-037-kontrakt-operatora-platnosci.md)
