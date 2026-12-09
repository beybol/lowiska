# 083 — Dniówki i wejściówki: cennik i wpływ pozwoleń długookresowych

## Kontekst etapu 8 (wspólny dla zadań 081–086)

Specyfikacja etapu: [DNIOWKI-I-WEJSCIOWKI.md](../../project/DNIOWKI-I-WEJSCIOWKI.md) (ustalenia, rozstrzygnięcia R1–R17, przepływy, **mapa zmian** — wiersze tego zadania) i [makieta](../../project/mockups/makieta-081-dniowki-i-wejsciowki.html). W skrócie: **dniówka** to
rezerwacja nowego typu na jeden dzień na stanowisku (godziny dnia łowiska, np. 5:00–22:00, bez noclegu); **wejściówka**
to rezerwacja tego typu bez stanowiska — bez gwarancji miejsca i bez limitu. Cena za osobę (łowiący, towarzyszący), dwie
stawki; opłata rezerwacyjna opcjonalna i tylko przy dniówce ze stanowiskiem; posiadacz pozwolenia — wpływ wg rodzaju
pozwolenia (brak / tylko opłata rezerwacyjna / bez opłat), dniówki nie liczą się do limitów pozwolenia; stanowisko
„tylko dla posiadaczy" także dla dniówek. Sprzedaż w okresach sprzedaży dób; luki przy kolizji z dobami akceptowane
z obu stron; opcje: dniówki na wyznaczonych stanowiskach, horyzont sprzedaży (np. 48 h), godzina graniczna zakupu na
bieżący dzień. Potwierdzanie rezerwacji ręcznej jak dla dób. Kalendarz panelu i portalu — ta sama reguła kliku.

## Opis problemu

Cennik łowiska wycenia wyłącznie doby. Dniówka i wejściówka potrzebują własnych stawek za osobę, a rodzaj pozwolenia
długookresowego — informacji, jak wpływa na cenę dniówki.

## Wymagania

- Stawki za osobę: dniówka ze stanowiskiem i wejściówka — każda dla łowiącego i dla osoby towarzyszącej. Na start bez
  dopłat (weekend itp.) i bez przedsprzedaży.
- Miejsce: **nowa sekcja „Stawki dzienne" na stronie „Cennik" łowiska** (`ManagePricing`), obok stawek, dopłat, opłaty
  rezerwacyjnej i ceny posiadacza (083-R2). **Jedna para stawek na łowisko**, bez zależności od okresu sprzedaży (R6);
  zapis w kolumnach `fisheries` (083-R1).
- Puste pole stawki łowiącego = brak ceny (dniówki / wejściówki nie da się sprzedać — odmowę zgłasza 084); 0 zł dozwolone
  (darmowe); puste pole osoby towarzyszącej = 0 zł (083-R3).
- Rodzaj pozwolenia długookresowego: opcja „Wpływ na dniówki" — brak (pełna cena) / tylko opłata rezerwacyjna / bez opłat;
  działa na dniówkę i wejściówkę (R14).
  Dniówki **nie** liczą się do limitów pozwolenia (aktywne rezerwacje, doby w miesiącu).
- Cennik w portalu (zakładka „Cennik"): **osobna sekcja „Dniówki i wejściówki" po stawkach dób, przed usługami** —
  tabela 2×2 (dniówka / wejściówka × łowiący / towarzyszący), godziny dnia i opłata rezerwacyjna dniówki (z 082);
  pokazywana tylko, gdy sprzedaż danego produktu jest włączona (082) i ma stawkę łowiącego (083-R4). Formatowanie kwot
  przez `AmountFormatter::forVisitor()`, jak reszta cennika.

## Kryteria akceptacji

- [ ] Operator ustawia stawki dzienne; portal pokazuje je w „Cenniku".
- [ ] Rodzaj pozwolenia zapisuje „Wpływ na dniówki" (domyślnie: brak).
- [ ] Testy formularzy i widoku cennika.
- [ ] Zielony pełny pakiet testów (T3) i Pint.

## Zakres testów

- **Tier:** T3
- **Uruchamiamy:** `docker compose exec app php artisan test --parallel`
- **Tryb równoległy obowiązkowy** (decyzja autora, 08.12.2026): każdy proces na własnym schemacie `lowiska_test_test_{N}`
  (`docs/operations/docker.md`). ⚠️ Nie uruchamiaj pakietu równocześnie w dwóch sesjach — oba przebiegi używają tych
  samych schematów `lowiska_test_test_{N}` i nawzajem czyszczą sobie bazę.
- **Uzasadnienie:** migracja (stawki, pole rodzaju pozwolenia).

## Zakres wyłączeń

- Wycena pobytu dziennego w warstwie oferty (084) — tu tylko konfiguracja i prezentacja stawek.

## Zmiany dokumentacji

- [ ] `docs/conventions/cennik.md` — stawki dzienne
- [ ] `docs/conventions/konfiguracja-lowiska.md` §11 — wpływ rodzaju pozwolenia na dniówki
- [ ] `docs/conventions/strona-publiczna.md` — „Cennik"
- [ ] `docs/conventions/dziennik-zmian.md` — nowe pola łowiska i rodzaju pozwolenia w dzienniku zmian (jeśli wymaga wpisu)
- [ ] `docs/project/DNIOWKI-I-WEJSCIOWKI.md` — tylko jeśli implementacja zmieni regułę etapu
- [ ] `CHANGELOG.md` — wpis w changelogu

## Ograniczenia techniczne

- Pliki konwencji: `cennik.md`, `konfiguracja-lowiska.md`, `pozwolenia-wedkarzy.md`, `strona-publiczna.md`.
- Po 081. **Implementacja po zakończeniu 082** (oba zadania zmieniają model `Fishery`, migracje `fisheries`,
  `lang/pl.json`, `CHANGELOG.md` i `konfiguracja-lowiska.md`, a pełne pakiety testów biegną na jednym schemacie
  `lowiska_test` — równoległy przebieg psuje oba). `/review-task` może iść równolegle.

## Na start `/review-task 083` (sesja bez kontekstu rozmowy z 08.12.2026)

Przeczytaj przed oceną zadania:
1. [Specyfikacja etapu — DNIOWKI-I-WEJSCIOWKI.md](../../project/DNIOWKI-I-WEJSCIOWKI.md) — „Ustalenia autora", „Rozstrzygnięcia" R1–R17,
   „Przepływy" i **„Mapa zmian" — wiersze z kolumną „083"**. Przebieg ustaleń i pytania do makiety —
   [zadanie 081](081-dniowki-i-wejsciowki-specyfikacja-i-makiety.md).
2. [ADR-039](../../adr/ADR-039-dniowka-i-wejsciowka-w-modelu-rezerwacji.md) i [ADR-040](../../adr/ADR-040-dzien-w-warstwie-oferty-i-cennika.md) — przyjęte, opcja A.
3. [Makieta](../../project/mockups/makieta-081-dniowki-i-wejsciowki.html) — sekcje A3, P4 (rozbicie ceny).
4. Pliki konwencji z kolumny „Konwencje" mapy zmian.

Otwarte pytania znane z 081 (do rozstrzygnięcia w `/review-task 083`; kandydaci na ADR tylko wg kryterium z `CLAUDE.md`):
1. Gdzie żyją stawki dzienne (R6): kolumny łowiska czy osobna tabela; ekran — sekcja w cenniku łowiska czy w „Sprzedaży dziennej" (082)?
2. Waluta i format kwot — jak stawki dób (`AmountFormatter`); czy cena 0 zł jest dozwolona (darmowa wejściówka)?
3. Kolejność w zakładce „Cennik" portalu i brzmienie wiersza stawek dziennych.

## Rozstrzygnięcia

- Z 081 (08.12.2026): jedna para stawek na łowisko (R6); „wpływ na dniówki" działa też na wejściówkę (R14).

Z `/review-task 083` (08.12.2026):

- **083-R1 — stawki w kolumnach `fisheries`** obok `reservation_fee` i ceny posiadacza (060) — spójne z dzisiejszym
  modelem; cztery kwoty (`decimal:2`, jak `reservation_fee`). Konsekwencja: implementacja po 082.
  ⚠️ **Nazwy wg zasady przedrostka z 082 R295** — nigdy gołe `day_*` (to doba): np. `day_ticket_angler_price`,
  `day_ticket_companion_price`, `day_pass_angler_price`, `day_pass_companion_price`. Sekcja „Stawki dzienne" stoi na
  stronie „Cennik" obok sekcji „Opłata rezerwacyjna", do której 082 dokłada kwotę dniówki (082 R298).
- **083-R2 — ekran: nowa sekcja „Stawki dzienne" na stronie „Cennik"** (`ManagePricing`) — wszystkie kwoty łowiska
  w jednym miejscu. Opłata rezerwacyjna dniówki zostaje w 082 (R17, R298 — ta sama strona „Cennik", sekcja „Opłata rezerwacyjna").
- **083-R3 — puste = brak ceny, 0 zł dozwolone; puste dla osoby towarzyszącej = 0 zł** — jak w cenniku dób
  (`cennik.md` §6, „dziura w cenniku jest odmową"). Formularz nie wymusza kwot.
- **083-R4 — portal: osobna sekcja „Dniówki i wejściówki" po stawkach dób, przed usługami** — widoczna dla produktu
  z włączoną sprzedażą i stawką łowiącego.
- **083-R5 — cena posiadacza z 060 nie dotyczy dni** (wniosek z ustalenia 25 i R14, bez pytania): pobyt w dobach liczy
  ulgę wg ustawienia łowiska (`holder_price_mode`), dzień — wg „Wpływu na dniówki" rodzaju pozwolenia. Opcja rodzaju
  działa w każdym łowisku jego zakresu (ADR-031). Domyślnie „brak" — istniejące rodzaje po migracji nie zmieniają ceny.

## Powiązane ADR-y

- [ADR-039](../../adr/ADR-039-dniowka-i-wejsciowka-w-modelu-rezerwacji.md), [ADR-040](../../adr/ADR-040-dzien-w-warstwie-oferty-i-cennika.md) (z 081)
- [ADR-033 — Posiadacz pozwolenia wędkarza](../../adr/ADR-033-posiadacz-pozwolenia-wedkarza.md)
