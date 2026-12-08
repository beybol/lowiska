# 077 — Zakup pozwolenia przez wędkarza

## Kontekst etapu 7 (wspólny dla zadań 073–078)

Wersja demonstracyjna sprzedaży online ([ROADMAPA.md](../project/ROADMAPA.md), etap 7, zmiana kolejności z 07.12.2026):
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

- Makiety: [`makieta-073-zakup-online.html`](../project/mockups/makieta-073-zakup-online.html) (portal) i [`makieta-078-sprzedaz-online-w-panelu.html`](../project/mockups/makieta-078-sprzedaz-online-w-panelu.html) (panel, maile) — pytania 67–74 (rozstrzygnięte).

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

## Powiązane ADR-y

- [ADR-031](../adr/ADR-031-zakres-lowisk-pozwolenia-dlugookresowego.md), [ADR-033](../adr/ADR-033-posiadacz-pozwolenia-wedkarza.md)
- [ADR-036 — Zamówienie, czasowa blokada zasobów i realizacja po płatności](../adr/ADR-036-zamowienie-blokada-i-realizacja.md)
- [ADR-037 — Kontrakt operatora płatności i stany płatności](../adr/ADR-037-kontrakt-operatora-platnosci.md)
