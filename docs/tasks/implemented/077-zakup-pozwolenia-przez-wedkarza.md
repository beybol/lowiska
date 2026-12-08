# 077 — Zakup pozwolenia przez wędkarza

## Kontekst etapu 7 (wspólny dla zadań 073–078)

Wersja demonstracyjna sprzedaży online ([ROADMAPA.md](../../project/ROADMAPA.md), etap 7, zmiana kolejności z 07.12.2026):
**tylko staging**, **ścieżka szczęśliwa**, **atrapa płatności zawsze kończąca się sukcesem** (o kształcie prawdziwej
płatności), **bez zwrotów i anulacji**. Rezerwacja stanowiska i zakup pozwoleń w pełnym zakresie reguł etapu 4.
**Jedno zamówienie = jedno łowisko sprzedaży**; pozwolenie może obejmować kilka łowisk organizacji. Wędkarz bez
pozwolenia, który wybiera stanowisko z wymogiem, w tej samej transakcji wybiera pozwolenie spełniające wymóg.
Dane wymagane przez łowisko przy każdym zakupie online (rezerwacji i pozwoleniu) — z „Danych dodatkowych” konta (072). Etap 7 idzie po 066, 067, 068 i 072.

## Opis problemu

Pozwolenia wpisuje dziś operator (062, `PermitSale`): limit sprzedaży, jedno pozwolenie danego rodzaju na osobę,
brak wpisu po sezonie, pozwolenie dla dziecka z pozwoleniem opiekuna, zamrożenie nazwy, sezonu, ceny i zakresu.
Wędkarz ma kupować pozwolenie sam — osobno albo razem z rezerwacją stanowiska, które go wymaga.

## Wymagania

- **Kanał wędkarza** w sprzedaży pozwolenia (`PermitSale`): źródło online, te same reguły co dla operatora, bez ceny
  uzgodnionej; pozwolenie **aktywne po opłaceniu zamówienia** (bez maila z prośbą o potwierdzenie — wędkarz działa sam).
- **Oferta w portalu:** aktywne rodzaje pozwoleń łowiska w sprzedaży (miejsce prezentacji z makiety 073), z ceną, sezonem,
  zakresem łowisk, informacją „ostatnie sztuki” (R46 z 073).
- **Pozwolenie dla dziecka:** kupuje opiekun z własnym ważnym pozwoleniem obejmującym łowisko (albo kupowanym w tym samym
  zamówieniu — R42 z 073); imię i nazwisko dziecka.
- **Dane wymagane** przez łowisko sprzedaży (072, „Wymagania dla wędkarzy”): brakujące — uzupełnienie w zakupie, zapis w koncie, kopia zamrożona
  przy pozwoleniu.
- **Dobór pozwolenia do rezerwacji:** dla stanowiska z wymogiem — lista rodzajów spełniających wymóg (`PositionPermitRequirement`),
  tylko te, które wędkarz może kupić (sezon obejmuje pobyt, limit sprzedaży, jedno na osobę); wybór dodaje pozycję do zamówienia.
- **Miejsce w limicie sprzedaży** zajęte na czas blokady zamówienia (074).
- **Łowisko sprzedaży** = łowisko, w którym wędkarz kupuje; zakres pozwolenia może obejmować więcej łowisk organizacji.

### Projekt

- Makiety: [`makieta-073-zakup-online.html`](../../project/mockups/makieta-073-zakup-online.html) (portal) i [`makieta-078-sprzedaz-online-w-panelu.html`](../../project/mockups/makieta-078-sprzedaz-online-w-panelu.html) (panel, maile) — pytania 67–74 (rozstrzygnięte).

## Kryteria akceptacji

- [ ] Wędkarz kupuje pozwolenie samodzielnie; po płatności aktywne, w „Moich pozwoleniach”, widoczne u operatora (źródło online).
- [ ] Reguły z 062 obowiązują w kanale wędkarza (limit, jedno na osobę, sezon, dziecko) — testy odmów.
- [ ] Brak danych wymaganych blokuje zakup do czasu uzupełnienia; dane zamrożone przy pozwoleniu.
- [ ] Usługa doboru pozwolenia do stanowiska zwraca wyłącznie rodzaje spełniające wymóg i możliwe do kupienia (test;
      ekran doboru w konfiguratorze buduje 076).
- [ ] Wspólny ekran podsumowania: dane wymagane, obowiązki informacyjne, dokumenty, telefon, licznik blokady,
      „Przejdź do płatności”; oznaczenie trybu demo w koszyku (przeniesione z 075).
- [ ] Zielony pełny pakiet testów (T3) i Pint.

## Zakres testów

- **Tier:** T3
- **Uruchamiamy:** `docker compose exec app php artisan test`
- **Uzasadnienie:** zmiana sprzedaży pozwoleń (wspólna z kanałem operatora), strony portalu, nowe trasy zakupu; możliwe
  migracje (kopia danych przy realizacji) — przy nocnym przebiegu T3 zostaje.

## Zakres wyłączeń

- Rezygnacja i zwrot pozwolenia kupionego online.
- Rozszerzanie posiadanego pozwolenia / dopłaty.

## Zmiany dokumentacji

- [ ] `docs/conventions/konfiguracja-lowiska.md` §11, `pozwolenia-wedkarzy.md`, `strona-publiczna.md` (ścieżka zakupu),
      `zakup-online.md` (podsumowanie, relacja przy realizacji)
- [ ] `docs/project/POZWOLENIA-DLUGOOKRESOWE.md`
- [ ] `CHANGELOG.md`

## Ograniczenia techniczne

- Po 073, 074, 075 i 072; **przed 076** (R128). Pliki konwencji: `zakup-online.md`, konwencja pozwoleń wędkarzy, `konfiguracja-lowiska.md`, `autoryzacja.md`,
  `strona-publiczna.md`.

## Rozstrzygnięcia

- **Wybór pozwolenia spełniającego wymóg w tej samej transakcji co rezerwacja** (decyzja autora, 07.12.2026).
- **Dane wymagane z „Danych dodatkowych” konta (072)** (decyzja autora, 07.12.2026).
- Z makiety 073 (08.12.2026): oferta w nowej zakładce „Pozwolenia” strony łowiska (R35); pozwolenie dla dziecka
  i pozwolenie opiekuna w jednym zamówieniu — dozwolone (R42); „ostatnie sztuki” przy ≤ 5 pozostałych, bez liczby (R46);
  przedsprzedaż sezonu dozwolona, jeśli rodzaj w sprzedaży (R47); dobór do rezerwacji bez domyślnego wyboru, lista po
  cenie, jedno pasujące — zaznaczone (R38); dziecko — tylko imię i nazwisko (072 R24).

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

- **R128 — 077 przed 076, zakres ekranów** (decyzja autora, 073 R109): zakładka „Pozwolenia” strony łowiska, ścieżka
  zakupu samego pozwolenia, logowanie w trakcie (073 R101), **wspólny ekran podsumowania** (dane wymagane, obowiązki
  informacyjne, akceptacja dokumentów, telefon, licznik blokady, „Przejdź do płatności”, oznaczenie trybu demo — 075 R66),
  utworzenie relacji przy realizacji pierwszego zakupu, usługa doboru pozwoleń do stanowiska (używa jej 076).
- **R129 — rezygnacja z pozwolenia opłaconego online zablokowana w demo** (decyzja autora, 073 R110); anulacja
  przez operatora — R72.
- **R130 — numer pozwolenia nadawany przy realizacji** (ADR-036), nie przy blokadzie — bez dziur po porzuconych koszykach.
- **R131 — po opłaceniu `Active` z `confirmation_source = payment`**, niezależnie od ustawienia „wymagaj potwierdzenia”
  (dziś `PermitSale::write()` daje wtedy `Pending`).
- **R132 — dziecko i opiekun w jednym zamówieniu:** realizacja zapisuje najpierw pozwolenie opiekuna; `assertGuardian()`
  przy tworzeniu zamówienia uwzględnia pozycję tego samego zamówienia.
- **R133 — „jedno na osobę”** uwzględnia pozycje oczekującego zamówienia tej osoby.
- **R134 — „ostatnie sztuki”** liczone z blokadami (limit − żywe − trzymane); próg 5 jako stała w jednym miejscu.
- **R135 — wymagania danych (072)** — łowiska sprzedaży; dziecko bez danych dodatkowych. Kopia numeru i pliku zdjęcia
  powstaje przy realizacji z danych konta.
- **R136 — oferta:** rodzaje aktywne, obejmujące łowisko, z sezonem trwającym albo przyszłym. Karty „Masz to pozwolenie”
  i „Wyprzedane” wg makiety 073 §3.
- **R137 — relacja z łowiskiem powstaje przy realizacji, od razu `linked`** (ADR-036, R52). Akceptację dokumentów zapisuje
  `ConsentRegistry::recordDocuments()` w chwili „Przejdź do płatności” — kontekst `Purchase`, bez relacji; wersje
  trafiają też do zamówienia. Dokumenty pokazujemy, gdy `hasAccepted()` nie zwraca prawdy dla bieżącej wersji.
- **R138 — R74:** istniejąca relacja niepołączona (także „odrzucona” z 067) na adres konta zostaje połączona przy
  realizacji, bez drugiej relacji; obowiązuje telefon z profilu; `OrganizationAnglers::joinAccount()` jak w `link()`.
- **R139 — zakup wymaga** `auth`, `verified`, `two_factor` i telefonu (R44).
- **R140 — linijka w „Cenniku”** z odsyłaczem do zakładki „Pozwolenia”.
- **R209 — zakładka „Pozwolenia” i linia w „Cenniku” tylko z ofertą (decyzja implementacyjna — do potwierdzenia):**
  pokazują się wyłącznie tam, gdzie działa zakup online (`OnlineSale::availableIn()`) i łowisko ma co najmniej jeden
  rodzaj w ofercie (aktywny, **z ceną**, sezon trwa albo przed nami). Rodzaj bez ceny sprzedaje tylko operator (074 R195),
  więc w portalu go nie ma. Bez oferty strona łowiska wygląda jak dotąd — na produkcji bez zmian.
- **R210 — adresy ścieżki (decyzja implementacyjna — do potwierdzenia):** strona zakupu
  `/pl/zakup-pozwolenia/{slug}?pozwolenie=ID[&opiekun=ID]` (`/en/buy-permit/{slug}?permit=…&guardian=…`), wejście do
  logowania `…/zaloguj` (`…/sign-in`, `?register=1` — rejestracja); podsumowanie `/pl/zamowienie/{numer}/podsumowanie`,
  uzupełnienie danych `…/dane` (POST), „Zmień wybór” `…/zmien-wybor` (POST). Stan wyboru w adresie (ADR-022); `opiekun`
  to RODZAJ pozwolenia dokładany dla opiekuna do tego samego zamówienia.
- **R211 — imię i nazwisko dziecka w formularzu, nie w adresie (decyzja implementacyjna — do potwierdzenia):** dane
  osobowe nie trafiają do adresu ani do adresu powrotu po logowaniu. Gość widzi wybór i przyciski „Zaloguj się”/„Załóż
  konto” zamiast formularza; konto bez potwierdzonego adresu — prośbę o potwierdzenie.
- **R212 — uzupełnianie braków osobnym zapisem (decyzja implementacyjna — do potwierdzenia):** telefon, numer karty
  i zdjęcie zapisuje osobny formularz na podsumowaniu (od razu w koncie wędkarza); „Przejdź do płatności” niesie
  wyłącznie akceptacje dokumentów, a serwer sprawdza komplet (R202) — braki wracają na podsumowanie z komunikatem.
- **R213 — dokumenty Fisherya na podsumowaniu tą samą regułą co dokumenty łowiska (decyzja implementacyjna — do
  potwierdzenia):** wymagany dokument platformy dla wędkarzy wraca, gdy konto nie zaakceptowało jego bieżącej wersji
  (np. konto założone przed publikacją regulaminu albo po zmianie wersji). Wersje trafiają do `orders.documents`:
  dokumenty łowiska pod rodzajem, platformy pod `platform_<rodzaj>`. Opcjonalnej zgody marketingowej łowiska
  (makieta 073 §5) na podsumowaniu **nie ma** — poza zakresem wersji demonstracyjnej.
- **R214 — licznik blokady bez skryptu (decyzja implementacyjna — do potwierdzenia):** podsumowanie pokazuje godzinę
  końca blokady w strefie łowiska i samo odświeża się po terminie (`meta refresh`); zamówienie, które nie czeka już na
  „Przejdź do płatności” (po terminie, porzucone, w trakcie płatności, opłacone), podsumowania nie ma — przekierowanie na
  stronę stanu („Sprawdź termin ponownie”). Strona stanu zamówienia oczekującego dostała link „Wróć do podsumowania”.
- **R215 — połączenie przy realizacji nie potwierdza samo wpisów operatora (decyzja implementacyjna — do
  potwierdzenia):** relacja połączona przez zakup (R137, R138) idzie wspólnym rdzeniem `AnglerLinking`, ale oczekujące
  rezerwacje i pozwolenia wpisane wcześniej przez łowisko zostają oczekujące — wędkarz widzi je w koncie i potwierdza
  sam. Nowa relacja zapisuje w `given_*` imię i nazwisko, adres i telefon konta z chwili zakupu (adres pomijany, gdy
  w łowisku ma go już inna relacja). Relację niepołączoną na adres konta przejmuje wyłącznie konto z potwierdzonym
  adresem i tylko przy adresie równym dokładnie.
- **R216 — wymagania danych dotyczą kupującego także przy samym pozwoleniu dla dziecka (decyzja implementacyjna — do
  potwierdzenia):** łowisko poznaje opiekuna, więc telefon i dane wymagane obowiązują jak przy każdym zakupie; samo
  pozwolenie dla dziecka nie dostaje kopii numeru karty ani zdjęcia (R135).
- **R217 — pozwolenie z zakupu online: `created_by` = konto kupującego, bez tokenu zarządzania (decyzja
  implementacyjna — do potwierdzenia)** — spójnie z 076 R144; wędkarz ma je w „Moich pozwoleniach”.
- **R218 — `POST` płatności i strony atrapy wymaga potwierdzonego adresu (decyzja implementacyjna — do
  potwierdzenia):** trasy `portal.order.payment.*` i `portal.order.demo-payment.*.pay` dostały `verified` (R139) — konto
  bez potwierdzonego adresu nie rozpocznie płatności także za zamówienie złożone inną drogą.
- **R219 — reguły między pozycjami jednego zamówienia (R194) — zakres (decyzja implementacyjna — do potwierdzenia):**
  `PermitSale::reserve()` dostaje pozycje już przyjęte do tego samego zamówienia (`SameOrderPermits`): opiekun kupowany
  w zamówieniu uzasadnia pozwolenie dziecka, a ten sam rodzaj drugi raz dla tej samej osoby (albo tego samego dziecka)
  jest odmową. Blokady wierszy rodzajów nadal rosnąco po id; reguły sprawdzane w kolejności „własne przed dziećmi”.
  **Znane ograniczenie:** konto bez połączonej relacji jest przy zamówieniu osobą nieznaną (osoby nie rozpoznaje się po
  adresie e-mail), więc jeśli łowisko wpisało tej osobie pozwolenie na rekord niepołączony, zakup online tego samego
  rodzaju przejdzie, a po połączeniu rekordu (R138) osoba będzie miała dwa pozwolenia jednego rodzaju.
- **R220 — „Zmień wybór” wraca na stronę łowiska (decyzja implementacyjna — do potwierdzenia):** zamówienie z samymi
  pozwoleniami — na zakładkę „Pozwolenia”; z rezerwacją — na stronę łowiska (konfigurator z zachowanym stanem dołoży 076).

Poprawki po przeglądzie implementacji serii 065–078 (08.12.2026):

- **R259 — `orders.documents` niesie wyłącznie dokumenty wymagane do zakupu (poprawka po przeglądzie — decyzja do potwierdzenia)** Czyli dokładnie te, które konto zaakceptowało (teraz albo wcześniej w bieżącej wersji) — `OrderCheckout::documentVersions()`. Dokument obowiązujący, ale niewymagany, nie trafia do zamówienia ani do potwierdzenia zakupu jako „zaakceptowany”.

Poprawki po przeglądzie bezpieczeństwa (08.12.2026):

- **R267 — połączenie przy realizacji zakupu nie przenosi numeru łowiska do profilu (poprawka po przeglądzie bezpieczeństwa — decyzja do potwierdzenia)** `AnglerLinking::linkFromPurchase()` przekazuje `adoptsFisheryPhone: false` — jak ścieżka z konta (R167, R249). Numer wpisany przez operatora nie staje się numerem konta bez telefonu; zakup tego numeru wędkarzowi nie pokazuje.

## Powiązane ADR-y

- [ADR-031](../../adr/ADR-031-zakres-lowisk-pozwolenia-dlugookresowego.md), [ADR-033](../../adr/ADR-033-posiadacz-pozwolenia-wedkarza.md)
- [ADR-036 — Zamówienie, czasowa blokada zasobów i realizacja po płatności](../../adr/ADR-036-zamowienie-blokada-i-realizacja.md)
- [ADR-037 — Kontrakt operatora płatności i stany płatności](../../adr/ADR-037-kontrakt-operatora-platnosci.md)
