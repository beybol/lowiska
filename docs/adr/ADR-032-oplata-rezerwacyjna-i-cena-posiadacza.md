# ADR-032 — Opłata rezerwacyjna i cena posiadacza pozwolenia: ustawienie łowiska czy reguła cennika

- **Status:** accepted
- **Data:** 2026-12-06
- **Zadanie:** [060 — Opłata rezerwacyjna i cena posiadacza pozwolenia](../tasks/implemented/060-oplata-rezerwacyjna-i-cena-posiadacza.md)

## Kontekst

Łowiska stojące na pozwoleniach długookresowych sprzedają rezerwację jako dwie opłaty
([POZWOLENIA-DLUGOOKRESOWE.md](../project/POZWOLENIA-DLUGOOKRESOWE.md)): **stanowiskową** (dzisiejszy cennik
regułowy z [ADR-014](ADR-014-cennik-jako-lista-regul-z-warunkami.md) — stawki i dopłaty) oraz nową
**rezerwacyjną** — za dobę, niezależnie od liczby osób, płaconą przez każdego. Posiadacz pozwolenia ma opłatę
stanowiskową pełną, zniesioną albo obniżoną (% albo kwota za dobę) — wariant wybiera łowisko.

Dwie rzeczy przesądzają o kształcie schematu i o każdym miejscu pytającym o cenę (`StayPricing`, `StayOffer`,
kalendarz podglądowy, portal, zamrożone warunki z ADR-026):

1. **Gdzie żyje opłata rezerwacyjna** — jako jedna kwota w ustawieniach łowiska czy jako nowy rodzaj reguły
   cennika (z okresem obowiązywania, priorytetem, warunkami — jak stawka).
2. **Gdzie żyje cena posiadacza** — jako ustawienie łowiska (jeden wariant dla wszystkich pozwoleń) czy jako
   nowy warunek „posiadacz pozwolenia” na regułach cennika.

⚠️ Etap 0 ustalił **O19 pkt 3: „warunek posiadacz pozwolenia nie wchodzi do reguł cenowych”**. Zadanie 060
świadomie go odwraca w części „cena zależy od statusu posiadacza” — pytanie, czy odwrócenie ma wejść do silnika
reguł (nowa oś szczegółowości ADR-014), czy stać obok niego jako modyfikator wyniku.

Ustalenia już przyjęte w zadaniu 060 (06.12.2026), które każda opcja musi spełnić: opłata rezerwacyjna za dobę
bez względu na obsadę; zniżka posiadacza od całej opłaty stanowiskowej doby (stawki obsady + dopłaty), nie poniżej
zera; obniżka przedsprzedażowa nie obejmuje opłaty rezerwacyjnej; status posiadacza ustala wołający (4.2), wycena
dostaje go jako parametr; ustawienie per łowisko, niezależne od rodzaju pozwolenia (03.12.2026).

## Alternatywy

### Opcja A — oba jako ustawienia łowiska, poza silnikiem reguł

Opłata rezerwacyjna = kolumna kwoty na łowisku (ustawienia sprzedaży/cennika). Cena posiadacza = wariant
(`full` / `waived` / `percent` / `amount`) + wartość na łowisku. `StayPricing` liczy opłatę stanowiskową regułami
**jak dziś**, a potem — w jednym miejscu — dokłada opłatę rezerwacyjną doby i, przy wycenie „dla posiadacza”,
pozycję zniżki. O19 pkt 3 odwrócone tylko w tym sensie, że **wynik** wyceny zależy od statusu posiadacza; reguły
cennika dalej go nie znają.

**Zalety:**
- Silnik reguł ADR-014 (priorytet → szczegółowość osiami → remis jako błąd) bez zmian; brak nowej osi, brak nowych
  remisów i ostrzeżeń cennika.
- Najprostszy formularz (makieta 060) i najprostsza migracja (kolumny na łowisku); łowisko bez ustawień liczy
  dokładnie jak dziś.
- Odpowiada ustaleniu „per łowisko, niezależnie od rodzaju pozwolenia”.

**Wady:**
- Opłata rezerwacyjna nie zależy od sezonu ani dnia tygodnia — przejście na zmienną opłatę oznacza później
  migrację danych do reguł (zadanie wyłącza ją dziś świadomie).
- Cena posiadacza jedna dla całego łowiska — różnicowanie po rodzaju pozwolenia albo terminie wymaga przebudowy.

### Opcja B — opłata rezerwacyjna jako nowy rodzaj reguły (`kind = reservation_fee`), cena posiadacza jako ustawienie łowiska

Reguła cennika trzeciego rodzaju obok `rate` i `surcharge`: kwota za dobę, okres obowiązywania, dni tygodnia,
bez osi obsady. Rozstrzyganie: jak `rate` (najwyższy priorytet, szczegółowość, remis = błąd).

**Zalety:**
- Opłata rezerwacyjna od razu zmienna w czasie (sezon, weekend) bez migracji w przyszłości.
- Jedna lista reguł w cenniku, jedno miejsce ostrzeżeń („dziura”, remis).

**Wady:**
- Nowy rodzaj w silniku: osobne rozstrzyganie, nowe remisy, nowe ostrzeżenia, rozszerzone testy całego cennika.
- Brak opłaty rezerwacyjnej w danej dobie musi znaczyć „0”, a brak stawki znaczy „nie do sprzedania” — dwa
  różne znaczenia „braku” w jednym silniku.
- Złożoność ponad dzisiejszą potrzebę (zadanie wyłącza opłatę zależną od sezonu).

### Opcja C — wszystko w regułach: opłata rezerwacyjna jako rodzaj reguły, „posiadacz pozwolenia” jako nowa oś warunku

Jak B, a dodatkowo reguły stawek i dopłat dostają warunek „posiadacz pozwolenia (tak/nie)” — operator zapisuje
np. „posiadacz: stawka 0 zł”.

**Zalety:**
- Pełna elastyczność: różne ceny posiadacza w sezonach, dniach, dla ról.
- Odwrócenie O19 pkt 3 w całości, spójnie z ADR-014 („nowy wymiar = nowy warunek”).

**Wady:**
- Nowa oś szczegółowości zmienia rozstrzyganie i wykrywanie remisów we **wszystkich** istniejących cennikach.
- Warianty „zniesiona / −% / −kwota” trzeba wyrazić regułami — obniżki % nie ma dziś w modelu reguł wcale.
- Operator konfiguruje cenę posiadacza przez kopie reguł — sprzeczne z prostotą ustalenia z 03.12.2026.

## Rekomendacja

**Opcja A.** Spełnia wszystkie przyjęte ustalenia przy najmniejszym ruchu w silniku, który leży na każdej
ścieżce sprzedaży; łowisko bez ustawień wycenia bit w bit jak dziś. Odwrócenie O19 pkt 3 ograniczone do
modyfikatora wyniku wyceny („dla posiadacza”), bez nowej osi w regułach — ADR-014 dostaje aktualizację
opisującą, że opłata rezerwacyjna i zniżka posiadacza stoją **obok** rozstrzygania reguł, w `StayPricing`.
Zmienność w czasie (Opcja B) jest dziś poza zakresem; jeśli wróci, migracja jednej kwoty do reguły jest
ograniczona i jednorazowa.

## Decyzja
Decyzja: A

## Aktualizacja (2026-12-08) — status posiadacza przy zapisie rezerwacji (zadanie 064)

Status posiadacza ustala przy zapisie i w formularzu rezerwacji `PermitEntitlements` — nadal wołający, nie wycena.
Ustalenia:

- cenę posiadacza daje wyłącznie pozwolenie `Active`, którego zamrożony zakres obejmuje łowisko;
- na stanowisku bez wymogu wystarczy pozwolenie ważne choć jedną dobę pobytu — cena posiadacza obejmuje wtedy cały
  pobyt (decyzja autora 07.12.2026, „na korzyść wędkarza”); znacznik pozostaje jeden na rezerwację;
- rezerwacja ponad limit pozwolenia przyjęta wyjątkiem operatora zachowuje cenę posiadacza; rezerwacja przyjęta wbrew
  wymogowi stanowiska — cenę bez zniżki;
- rozbicie ceny podaje przy zniżce nazwę użytego pozwolenia.
