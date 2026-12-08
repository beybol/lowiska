# 076 — Rezerwacja przez wędkarza

## Kontekst etapu 7 (wspólny dla zadań 073–078)

Wersja demonstracyjna sprzedaży online ([ROADMAPA.md](../../project/ROADMAPA.md), etap 7, zmiana kolejności z 07.12.2026):
**tylko staging**, **ścieżka szczęśliwa**, **atrapa płatności zawsze kończąca się sukcesem** (o kształcie prawdziwej
płatności), **bez zwrotów i anulacji**. Rezerwacja stanowiska i zakup pozwoleń w pełnym zakresie reguł etapu 4.
**Jedno zamówienie = jedno łowisko sprzedaży**; pozwolenie może obejmować kilka łowisk organizacji. Wędkarz bez
pozwolenia, który wybiera stanowisko z wymogiem, w tej samej transakcji wybiera pozwolenie spełniające wymóg.
Dane wymagane przez łowisko przy każdym zakupie online (rezerwacji i pozwoleniu) — z „Danych dodatkowych” konta (072). Etap 7 idzie po 066, 067, 068 i 072.

## Opis problemu

Rezerwacje zapisuje dziś wyłącznie operator albo administrator (`ReservationSource`: `operator`, `admin`; wartość
`online` czeka). Jedyna ścieżka zapisu (`ReservationBooking`, po refaktoryzacji 061) zna status posiadacza (064),
wymóg pozwolenia na stanowisku i limity (058), usługi z wymogiem (059) i cenę posiadacza (060). Potrzebny jest kanał
wędkarza, w którym rezerwacja powstaje z opłaconego zamówienia.

## Wymagania

- **Kanał wędkarza** w jedynej ścieżce zapisu: źródło `online`, **bez wyjątków operatora** (odmowa jest odmową), bez ceny
  uzgodnionej; te same reguły sprzedaży, dostępności, pojemności, usług i pozwoleń co dla operatora.
- **Pozwolenie z tego samego zamówienia** liczy się jako posiadane przy sprawdzeniu wymogu stanowiska, limitów i ceny
  posiadacza (decyzja autora, 07.12.2026); rezerwacja zapisuje to pozwolenie jako użyte.
- **Wycena przy zamówieniu i przy realizacji:** kwota zamówienia pochodzi z wyceny w chwili zamówienia; realizacja po
  płatności zapisuje rezerwację z zamrożonymi warunkami z chwili zamówienia (nie przelicza ceny).
- **Relacja z łowiskiem:** wędkarz z kontem bez relacji z łowiskiem — **realizacja opłaconego zamówienia** tworzy relację
  połączoną z kontem; dokumenty łowiska akceptuje na podsumowaniu (pierwsza interakcja, ADR-024 / 063; 077 R137);
  z relacją — bez ponownej akceptacji, chyba że zmieniła się wersja wymaganego dokumentu.
- **Dane wymagane przez łowisko** (072, R32): rezerwacja online wymaga danych dodatkowych z „Wymagań dla wędkarzy”
  — brakujące wędkarz uzupełnia w zakupie, pola udostępniają się łowisku.
- **Dokumenty:** wersje zaakceptowane przy zamówieniu zamrożone w warunkach; obowiązki informacyjne z tabeli „Co musi
  unieść koszyk”.
- **Status po płatności:** opłacona → potwierdzona (reguła z 047, źródło potwierdzenia `payment`); bez maila z prośbą
  o potwierdzenie.
- **Odmowy w trakcie zamówienia** (termin zajęty, limit, brak pozwolenia) z wyjaśnieniem dla wędkarza (G11).

### Projekt

- Makiety: [`makieta-073-zakup-online.html`](../../project/mockups/makieta-073-zakup-online.html) (portal) i [`makieta-078-sprzedaz-online-w-panelu.html`](../../project/mockups/makieta-078-sprzedaz-online-w-panelu.html) (panel, maile) — pytania 67–74 (rozstrzygnięte).

## Kryteria akceptacji

- [ ] Wędkarz rezerwuje stanowisko bez wymogu; po płatności rezerwacja `online`, potwierdzona, opłacona, w „Moich rezerwacjach”.
- [ ] Stanowisko z wymogiem: bez pozwolenia — odmowa; z pozwoleniem z tego samego zamówienia — rezerwacja po cenie posiadacza
      z zapisanym użytym pozwoleniem.
- [ ] Kanał wędkarza nie przyjmuje wyjątków operatora ani ceny uzgodnionej (test negatywny przez podmieniony stan).
- [ ] Pierwsza rezerwacja w łowisku tworzy relację połączoną z kontem z akceptacją dokumentów łowiska.
- [ ] Zielony pełny pakiet testów (T3) i Pint.

## Zakres testów

- **Tier:** T3
- **Uruchamiamy:** `docker compose exec app php artisan test`
- **Uzasadnienie:** jedyna ścieżka zapisu rezerwacji, wycena, zamrożone warunki, relacja wędkarza — każda ścieżka sprzedaży.

## Zakres wyłączeń

- Anulacja i zwrot rezerwacji online; zmiana rezerwacji przez wędkarza.
- Odmowa przy niedostępnej usłudze obowiązkowej poza tym, co już robi ścieżka zapisu.

## Zmiany dokumentacji

- [ ] `docs/conventions/rezerwacje.md`, `dostepnosc.md` §6, `cennik.md`, `strona-publiczna.md` (konfigurator),
      `pozwolenia-wedkarzy.md` §6 (pozwolenie przyszłe), `zakup-online.md`
- [ ] `docs/processes/02-tworzenie-rezerwacji.md`
- [ ] `CHANGELOG.md`

## Ograniczenia techniczne

- Po 073, 074, 075 i 077 (pozwolenie w tym samym zamówieniu, wspólne podsumowanie — R141). Pliki konwencji: `zakup-online.md`, `rezerwacje.md`, `dostepnosc.md`,
  `cennik.md`, `autoryzacja.md`, `strona-publiczna.md`.
- Bramka złożoności (ratchet) — nowe gałęzie w zrefaktoryzowanym kształcie z 061.

## Rozstrzygnięcia

- **Pozwolenie z tego samego zamówienia liczy się jako posiadane** (decyzja autora, 07.12.2026).
- Z makiety 073 (08.12.2026): cena z zamówienia obowiązuje mimo zmiany cennika (R50); horyzont i przedsprzedaż — te same
  reguły co kalendarz portalu (R51); posiadacz — pozwolenie dobiera system wg reguły 058 (R39); wyczerpany limit —
  odmowa bez propozycji innego pozwolenia (R40); usługa z wymogiem bez pozwolenia — zablokowana do wyboru pozwolenia
  (R41); telefon wymagany (R44).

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

- **R141 — 076 po 077, zakres ekranów** (decyzja autora, 073 R109): przycisk „Rezerwuj” w kalendarzu (R49), konfigurator
  (stan w adresie, R36), pozycja rezerwacji w zamówieniu, dobór pozwolenia w konfiguratorze (usługa z 077). Podsumowanie,
  logowanie w trakcie i relacja przy realizacji pochodzą z 077.
- **R142 — rezygnacja z rezerwacji opłaconej online zablokowana w demo** (decyzja autora, 073 R110): w koncie brak
  przycisku, `AnglerLinking::resign()` i ścieżka z konta odmawiają dla źródła `online`; tekst odsyła do łowiska.
- **R143 — realizacja z migawki** (ADR-036 R1): nowa metoda w `ReservationBooking` przejmuje sloty pozycji i zapisuje
  rezerwację z zamrożonymi warunkami, bez ponownej wyceny i bez ponownego sprawdzania reguł sprzedaży. Reguły kanału
  (bez wyjątków operatora, bez ceny uzgodnionej) sprawdzane przy tworzeniu zamówienia.
- **R144 — po realizacji:** rezerwacja `confirmed`, `paid`, `confirmation_source = payment`, `created_by` = konto wędkarza,
  bez maila z prośbą o potwierdzenie.
- **R145 — wycena „jak posiadacz” z pozwoleniem kupowanym w zamówieniu:** `PermitEntitlements` dostaje jawny parametr
  „pozwolenie przyszłe” (rodzaj z pozycji zamówienia) — reguła zostaje w jednym miejscu, konfigurator niczego nie liczy sam.
- **R146 — zmiana wyboru po zalogowaniu** (wędkarz okazuje się posiadaczem — pozwolenie znika z koszyka) z komunikatem,
  jak w makiecie 073 §2.
- **R147 — wymagania jak w 077:** `auth`, `verified`, `two_factor`, telefon (R44); R74 jak 077 R138.
- **R148 — kryterium testowe „kanał nie przyjmuje wyjątków operatora”** sprawdzane na tworzeniu zamówienia (tam zapada
  odmowa), a realizacja nie przyjmuje żadnych parametrów wyjątków z zewnątrz.

Decyzje implementacyjne (08.12.2026) — do potwierdzenia przez autora:

- **R221 — adres konfiguratora (decyzja implementacyjna — do potwierdzenia):** `/pl/rezerwuj/{slug}` i `/en/book/{slug}`
  (nie `rezerwacja/…` — ten segment zajmują strony tokenowe); parametry `st`/`pos`, `od`/`from`, `doby`/`nights`,
  `lowiacych`/`anglers`, `towarzyszacych`/`companions`, `uslugi[id]`/`services[id]`, `pozwolenie`/`permit`. Wejście do
  logowania: `…/zaloguj` / `…/sign-in`, jak w zakupie pozwolenia.
- **R222 — konfigurator bez skryptu (decyzja implementacyjna — do potwierdzenia):** zwykły formularz GET z przyciskiem
  „Przelicz cenę” (liczba dób, obsada, usługi, pozwolenie jako pola formularza); termin zmienia się w kalendarzu („Zmień
  termin”). Przeliczanie na żywo to ewentualne stopniowe ulepszenie w `portal.js`, poza zakresem.
- **R223 — cena przed wyborem pozwolenia (decyzja implementacyjna — do potwierdzenia):** na stanowisku z wymogiem, gdy
  pasuje więcej niż jeden rodzaj i żaden nie jest wybrany, konfigurator nie pokazuje ceny ani „Dalej” — pokazuje prośbę
  o wybór. Nie ma zdania „bez pozwolenia kosztowałby…”, bo bez pozwolenia tego stanowiska nie da się zarezerwować.
- **R224 — pozwolenie przyszłe ustępuje posiadanemu (decyzja implementacyjna — do potwierdzenia):** rodzaj kupowany
  w zamówieniu liczy się dopiero, gdy żadne posiadane pozwolenie nie zostało dobrane; posiadacz z wyczerpanym limitem
  na stanowisku z wymogiem dostaje odmowę także wtedy, gdy dokłada inny rodzaj (R40). Limity nowego pozwolenia liczą
  się od zera (pobyt dłuższy niż limit dób w miesiącu → odmowa `PermitLimitReached`).
- **R225 — parametr pozwolenia przyszłego (decyzja implementacyjna — do potwierdzenia):** `PermitEntitlements::resolve(…,
  purchasing: [rodzaje])` i czwarty argument `ReservationBooking::hold()`; `BookingRequest` go nie niesie, więc wpis
  operatora (`book()`/`rebook()`) nie zna pozwolenia przyszłego. Wynik niesie rodzaj w `PermitEntitlement::$future`.
- **R226 — migawka pozycji (decyzja implementacyjna — do potwierdzenia):** pozycja rezerwacji zapisuje
  `snapshot.future_permit_id`; klucz jest opcjonalny, więc `OrderItem::SNAPSHOT_VERSION` zostaje bez zmian. Realizator
  wskazuje zakup zrealizowany z pozycji pozwolenia TEGO zamówienia o tym rodzaju (nie „dla dziecka”); brak → odmowa
  pozycji i całe zamówienie `failed`.
- **R227 — kontakt w warunkach rezerwacji (decyzja implementacyjna — do potwierdzenia):** `reservation_terms.contact_snapshot`
  i `permit` powstają w chwili realizacji (relacja wędkarza i zakup pozwolenia istnieją dopiero wtedy); cena, rozbicie,
  usługi, dokumenty i polityka zwrotu pochodzą bez zmian z migawki zamówienia.
- **R228 — kolejność blokad przy tworzeniu zamówienia (decyzja implementacyjna — do potwierdzenia):** `OrderPlacement`
  blokuje stanowisko, potem rodzaje pozwoleń (rosnąco po id), a dopiero potem sprawdza pobyt — tak jak realizacja
  (`OrderFulfilment`); wcześniej rodzaje były blokowane po sprawdzeniu pobytu.
- **R229 — „Dalej” ze stanem innym niż rozpoznany (decyzja implementacyjna — do potwierdzenia):** gdy serwer rozpozna
  inny wybór niż wysłany (pozwolenie wypadło, usługa zajęta, obsada ponad pojemność), zamówienie NIE powstaje — wędkarz
  wraca na konfigurator z komunikatem i nową ceną, a „Dalej” klika ponownie.
- **R230 — odmowa zajętości słowami dla wędkarza (decyzja implementacyjna — do potwierdzenia):** termin zajęty przez
  rezerwację i przez zakup innej osoby daje jeden neutralny komunikat („Ten termin został właśnie zajęty…”), zgodnie
  z 074 R54; pozostałe odmowy — etykiety ze słownika odmów.
- **R231 — „Zmień wybór” i „Sprawdź termin ponownie” (decyzja implementacyjna — do potwierdzenia):** dla zamówienia
  z rezerwacją prowadzą do konfiguratora z wyborem odtworzonym z pozycji (pobyt, obsada, usługi nieobowiązkowe,
  pozwolenie), nie na stronę łowiska.
- **R232 — odmowa rezygnacji (decyzja implementacyjna — do potwierdzenia):** nowy powód `BookingProblem::OnlineResignation`
  („Rezerwacja została opłacona online. Aby z niej zrezygnować, skontaktuj się z łowiskiem.”); w szczegółach rezerwacji
  w koncie tekst zastępuje przycisk „Zrezygnuj”.
- **R233 — przycisk „Rezerwuj” w dymku (decyzja implementacyjna — do potwierdzenia):** link w rozbiciu ceny (dymek na
  komputerze, karta stanowiska na telefonie) tylko tam, gdzie działa zakup online; dymek dostał „mostek” CSS nad
  odstępem i zostaje otwarty przy fokusie na linku, żeby dało się do niego dojechać kursorem i klawiaturą.
- **R234 — konto bez relacji z łowiskiem jest osobą nieznaną (decyzja implementacyjna — do potwierdzenia):** uprawnienia
  z pozwoleń w konfiguratorze daje wyłącznie relacja połączona z kontem (jak w `OrderPlacement::relationOf()`); gość
  i konto bez relacji widzą listę pozwoleń do kupienia.

Poprawki po przeglądzie implementacji serii 065–078 (08.12.2026):

- **R257 — odmowa z limitu WYBRANEGO pozwolenia to komunikat z nazwą rodzaju, nie „wybierz pozwolenie” (poprawka po przeglądzie — decyzja do potwierdzenia)** `StayConfiguration::needsPermitChoice()` jest prawdą tylko wtedy, gdy wybór usunie odmowę: nic nie jest wybrane albo odmowa to `PermitHoldersOnly` / `PermitNotCoveringStay`. Pobyt dłuższy niż limit jedynego (zaznaczonego) rodzaju pokazuje odmowę limitu — na ekranie i po POST.
- **R258 — limity pozwolenia liczą pobyty trzymane przez zamówienia w toku (poprawka po przeglądzie — decyzja do potwierdzenia)** `PermitLimits::count()` dolicza pozycje rezerwacji zamówień `holding()` z `snapshot.permit_purchase_id` tego pozwolenia — limit zajmuje blokada, nie dopiero opłacenie. Podgląd konfiguratora pomija zamówienia własnego konta (`excludingOrdersOfUserId`), bo „Dalej” i tak je zamknie (R113); wpis operatora i zapis zamówienia liczą wszystkie.

## Powiązane ADR-y

- [ADR-024](../../adr/ADR-024-wedkarz-jako-tozsamosc-globalna-i-relacja-z-lowiskiem.md), [ADR-026](../../adr/ADR-026-zamrozenie-warunkow-rezerwacji.md), [ADR-033](../../adr/ADR-033-posiadacz-pozwolenia-wedkarza.md)
- [ADR-028](../../adr/ADR-028-zapis-zgod-i-dokumenty-platformy.md)
- [ADR-036 — Zamówienie, czasowa blokada zasobów i realizacja po płatności](../../adr/ADR-036-zamowienie-blokada-i-realizacja.md)
