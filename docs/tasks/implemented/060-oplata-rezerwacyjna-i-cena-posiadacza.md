# 060 — Opłata rezerwacyjna i cena posiadacza pozwolenia

## Opis problemu

Łowiska stojące na pozwoleniach długookresowych sprzedają rezerwację jako **dwie opłaty**
([POZWOLENIA-DLUGOOKRESOWE.md](../../project/POZWOLENIA-DLUGOOKRESOWE.md)):

- **opłata stanowiskowa** — dzisiejszy cennik regułowy (ADR-014);
- **opłata rezerwacyjna** — nowa, płacona przez każdego.

Osoba bez pozwolenia płaci obie. Posiadacz pozwolenia płaci opłatę rezerwacyjną, a opłata stanowiskowa jest
dla niego **zniesiona albo obniżona procentowo lub kwotowo** — wariant wybiera łowisko. Przykład: 20 zł/dobę
rezerwacyjnej i 100 zł/dobę stanowiskowej; 3 doby kosztują posiadacza 60 zł, a osobę bez pozwolenia 360 zł.

Dziś wycena zna wyłącznie cennik regułowy i nie wie nic o wędkarzu. Wymaganie z etapu 0 (O19 pkt 3: „warunek
posiadacz pozwolenia nie wchodzi do reguł cenowych”) zostaje świadomie **odwrócone**.

## Wymagania

### Opłata rezerwacyjna

- Łowisko ustawia **opłatę rezerwacyjną za dobę** — **niezależnie od liczby osób** (decyzja autora,
  06.12.2026); brak wartości = łowisko jej nie pobiera (dzisiejsze zachowanie, bez zmiany cen).
- Opłata wchodzi do wyceny pobytu **każdej** rezerwacji, także osoby bez pozwolenia, jako osobna pozycja
  rozbicia („Opłata rezerwacyjna”).

### Cena posiadacza

- Ustawienie łowiska: opłata stanowiskowa dla posiadacza pozwolenia — **pełna**, **zniesiona**, **obniżona
  o %** albo **obniżona o kwotę za dobę**. Ustawienie per łowisko, niezależne od rodzaju pozwolenia (ustalenie
  z 03.12.2026).
- Wycena przyjmuje **wskazanie „wycena dla posiadacza”** — status posiadacza ustala wołający (w 4.2: zapis
  rezerwacji), nie wycena.
- **Podstawa zniżki** (R3): cała opłata stanowiskowa doby — stawki całej obsady (łowiący i towarzyszący) **i dopłaty**
  (R1); cena po zniżce nie schodzi poniżej 0; zniżka kwotowa to kwota za dobę od całości, nie od osoby.
  Znacznik „dla posiadacza” dotyczy całej rezerwacji, także przy mieszanej obsadzie (R7).
- **Obniżka przedsprzedażowa** działa wyłącznie na opłatę stanowiskową — opłaty rezerwacyjnej nie obejmuje (R1).
- **Rozbicie ceny** (R4): pełna opłata stanowiskowa + osobna pozycja „Posiadacz pozwolenia — opłata stanowiskowa
  zniesiona/obniżona −X zł” (wariant A makiety); opłata rezerwacyjna osobną pozycją każdej doby.
- **Zwrot** (R6): opłata rezerwacyjna podlega polityce zwrotu jak cała rezerwacja — bez zmian w `RefundPolicy`.

### Gdzie to widać (4.1)

- **Cennik łowiska:** sekcja „Opłata rezerwacyjna” i „Cena dla posiadaczy pozwoleń”.
- **Kalendarz podglądowy (019):** przełącznik widoku „bez pozwolenia / jako posiadacz pozwolenia” (w adresie strony,
  domyślnie „bez pozwolenia”) — komórki pokazują cenę doby **z opłatą rezerwacyjną** dla wybranej grupy. W widoku
  „bez pozwolenia” stanowiska z wymogiem pozwolenia (058) mają komórki „dla posiadaczy” zamiast ceny; w widoku
  posiadacza wymóg traktuje się jako spełniony (uproszczenie do „dowolne pozwolenie”) — R8. Przełącznik widoczny,
  gdy łowisko ma cenę posiadacza inną niż „pełna” albo stanowiska z wymogiem.
- **Portal** (R5): „cena od” bez zmiany kwoty (za osobę za dobę), pod nią osobna linia „+ opłata rezerwacyjna
  20 zł / doba”; zakładka „Cennik” z wierszem opłaty rezerwacyjnej i wierszem „Posiadacze pozwoleń długookresowych —
  …” opisującym wariant ceny posiadacza (np. „tylko opłata rezerwacyjna”).
- **Zamrożone warunki rezerwacji** (ADR-026): opłata rezerwacyjna i ewentualna zniżka w rozbiciu; podniesienie
  `ReservationTerms::SCHEMA_VERSION`. Istniejące rezerwacje bez zmian.

### Projekt formularza

- Makieta przed implementacją: [`makieta-060-oplata-rezerwacyjna.html`](../../project/mockups/makieta-060-oplata-rezerwacyjna.html)
  (sekcje cennika, rozbicie ceny, przełącznik kalendarza podglądowego, portal). Rozstrzygnięcia z przeglądu makiety
  wiążą tak samo jak treść zadania.

## Kryteria akceptacji

- [ ] Makieta zaakceptowana przez autora przed `/implement-task` (rozstrzygnięcia R1–R8 wybierają warianty makiety).
- [ ] Decyzja w ADR-032 wypełniona.
- [ ] Łowisko bez opłaty rezerwacyjnej i bez ustawienia ceny posiadacza wycenia pobyty dokładnie jak dziś
      (testy regresji wyceny, kalendarza, „ceny od”, cennika portalu bez zmian).
- [ ] Przykład z założeń: 20 zł + 100 zł, 3 doby → 360 zł dla osoby bez pozwolenia, 60 zł dla posiadacza
      przy zniesionej opłacie stanowiskowej; warianty % i kwotowy objęte testami.
- [ ] Opłata rezerwacyjna nie zależy od liczby łowiących ani osób towarzyszących.
- [ ] Rozbicie ceny (jedno miejsce, `cennik.md` §5) pokazuje opłatę rezerwacyjną i zniżkę posiadacza.
- [ ] Kalendarz podglądowy przełącza widok „jako posiadacz”; w widoku „bez pozwolenia” stanowiska z wymogiem
      pokazują „dla posiadaczy” (R8).
- [ ] Portal: „cena od” z osobną linią opłaty rezerwacyjnej i wiersz ceny posiadacza w cenniku (R5).
- [ ] Nowa rezerwacja operatora zamraża opłatę rezerwacyjną w warunkach; nowa wersja schematu warunków.
- [ ] Zielony pełny pakiet testów (T3) i Pint.

## Zakres testów

- **Tier:** T3
- **Uruchamiamy:** `docker compose exec app php artisan test`
- **Uzasadnienie:** migracje (ustawienia łowiska) i zmiana wyceny leżącej na każdej ścieżce sprzedaży
  (`StayPricing`, `StayOffer`, kalendarz, portal, zapis rezerwacji, zamrożone warunki).

## Zakres wyłączeń

- Ustalanie statusu posiadacza przy rezerwacji — etap 4.2 (tu wycena dostaje go jako parametr).
- Rezerwacja wykraczająca poza ważność pozwolenia — w 4.2 (dziś: blokada; wariant „doby poza ważnością
  płatne jak bez pozwolenia” — pytanie w założeniach).
- Mieszana obsada liczona per osoba — w 060 znacznik „dla posiadacza” dotyczy całej rezerwacji (R7); ostateczna
  odpowiedź łowiska w założeniach.
- Opłata rezerwacyjna zależna od sezonu albo dnia tygodnia.

## Zmiany dokumentacji

- [ ] `docs/conventions/cennik.md` — opłata rezerwacyjna, cena posiadacza, rozbicie
- [ ] `docs/processes/06-wycena-pobytu.md` — nowy składnik i wariant posiadacza
- [ ] `docs/conventions/strona-publiczna.md` — „cena od”, cennik portalu
- [ ] `docs/conventions/rezerwacje.md` — zamrożone warunki
- [ ] `docs/adr/ADR-014-…` — aktualizacja wg decyzji ADR-032 (co stoi obok rozstrzygania reguł)
- [ ] `docs/project/POZWOLENIA-DLUGOOKRESOWE.md` — odpowiedzi
- [ ] `CHANGELOG.md` — wpis w changelogu

## Ograniczenia techniczne

- Pliki konwencji do przeczytania przed edycją: `cennik.md` (całość — §1 asymetria osi, §5 granice warstw
  i warstwa oferty, rozbicie), `dostepnosc.md`, `rezerwacje.md`, `strona-publiczna.md`.
- `StayPricing` nie pyta o sprzedawalność; warstwa oferty nie liczy niczego własnego (`cennik.md` §5).

- Kształt opłaty rezerwacyjnej i ceny posiadacza w modelu — wg decyzji
  [ADR-032](../../adr/ADR-032-oplata-rezerwacyjna-i-cena-posiadacza.md).
- Rozbicie ceny ma jedno miejsce (`cennik.md` §5) — opłata rezerwacyjna i zniżka nie są liczone w kalendarzu,
  portalu ani formularzu rezerwacji osobno.

## Rozstrzygnięcia

- **Opłata rezerwacyjna za dobę, niezależnie od liczby osób** (decyzja autora, 06.12.2026).

Z przeglądu `/review-task` (06.12.2026):

- **R1. Dopłaty są częścią opłaty stanowiskowej — zniżka posiadacza je obejmuje; obniżka przedsprzedażowa nie
  obejmuje opłaty rezerwacyjnej** (decyzja autora, za makietą) — zgodnie z przykładem z założeń.
- **R2. Kształt w modelu — ADR-032** (ustawienie łowiska czy reguła cennika; odwrócenie O19 pkt 3).
- **R3. Zniżka liczy się od całej opłaty stanowiskowej doby** (stawki obsady + dopłaty), nie poniżej 0; kwotowa —
  kwota za dobę od całości.
- **R4. Rozbicie: zniżka osobną pozycją** (wariant A) — widać oszczędność, zamrożone warunki niosą pełną informację,
  działa tak samo dla zniżki %, kwotowej i zniesienia.
- **R5. Portal: wiersz ceny posiadacza w cenniku; „cena od” z opłatą rezerwacyjną osobną linią** — bez mieszania
  jednostek („za osobę” i „za dobę”); wiersz posiadacza zachęca do kupna pozwolenia.
- **R6. Opłata rezerwacyjna podlega polityce zwrotu jak całość** — bez nowej reguły zwrotu.
- **R7. Znacznik „dla posiadacza” dotyczy całej rezerwacji**, także mieszanej obsady (jedna opłata rezerwacyjna,
  zniżka od całej opłaty stanowiskowej) — spójnie z R3; ostateczna odpowiedź łowiska w założeniach.
- **R8. Kalendarz podglądowy w widoku „bez pozwolenia” pokazuje stanowiska z wymogiem (058) jako „dla posiadaczy”**
  — przełącznik i tak mówi „kto pyta”; rozszerza 058 („komórki bez zmian”) o podgląd wymogu. Widok posiadacza
  traktuje wymóg jako spełniony.

## Powiązane ADR-y

- [ADR-014 — Cennik jako lista reguł](../../adr/ADR-014-cennik-jako-lista-regul-z-warunkami.md) — do aktualizacji
- [ADR-026 — Zamrożenie warunków rezerwacji](../../adr/ADR-026-zamrozenie-warunkow-rezerwacji.md) — kontekst
- [ADR-032 — Opłata rezerwacyjna i cena posiadacza](../../adr/ADR-032-oplata-rezerwacyjna-i-cena-posiadacza.md) —
  **Decyzja do wypełnienia przez autora**
