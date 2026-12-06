# ADR-031 — Rodzaj pozwolenia długookresowego z zakresem łowisk

- **Status:** accepted
- **Data:** 2026-12-03
- **Zadanie:** [057 — Rodzaje pozwoleń długookresowych](../tasks/implemented/057-rodzaje-pozwolen-dlugookresowych.md)

## Kontekst

Dziś rodzaj pozwolenia należy do jednego łowiska (`long_term_permits.fishery_id`, relacja 1:N).
Pierwszy klient sprzedaje pozwolenia na jedno jezioro i na dwa jeziora razem
([POZWOLENIA-DLUGOOKRESOWE.md](../project/POZWOLENIA-DLUGOOKRESOWE.md)). Ustalenia autora (03.12.2026):

- pozwolenie na kilka łowisk widać w tych samych miejscach co zwykłe i definiuje się je z tego samego
  formularza — przełącznik „Obejmuje wiele łowisk” odsłania wybór łowisk;
- należy do właściciela łowisk; łowiska mogą należeć do różnych firm tego samego właściciela;
- edytowalne z każdego objętego łowiska, bez dodatkowych komunikatów; łowisko, z którego edytujemy,
  jest zawsze w zakresie i nie da się go odznaczyć;
- zmniejszenie zakresu przy sprzedanych pozwoleniach to kolizja konfiguracji (ADR-027);
- ustawienia łowiska (zastrzeżone stanowiska, limit rezerwacji, cena posiadacza) zostają per łowisko —
  pozwolenie daje wyłącznie status posiadacza;
- zakup zawsze odbywa się w konkretnym łowisku (miejsce sprzedaży); wpłata trafia do firmy tego łowiska,
  a rozliczenie między łowiskami różnych firm jest sprawą właściciela, nie systemu.

Dlaczego to ADR: **zasięg** — kształt rodzaju pozwolenia wiąże zakup, rezerwację, usługi wymagające
pozwolenia, portal i panel; **koszt odwrócenia** — migracja danych i odwołań z zakupów;
**uzasadnienie** — „dlaczego pozwolenie nie ma `fishery_id`” nie wynika z kodu.

## Alternatywy

### Opcja A — osobna tabela pozwoleń na wiele łowisk
Pozwolenia wielołowiskowe w nowej tabeli; listy łączą obie tabele (`union` albo dwa zapytania).

**Zalety:**
- Obecna tabela bez zmian.

**Wady:**
- Identyczne pola w dwóch tabelach; każde miejsce korzystające z pozwoleń (zakup, usługa wymagająca
  pozwolenia, status posiadacza, limit sprzedaży, portal, raporty) pyta o dwa źródła — dwa domy tej
  samej logiki.
- Przełączenie „Obejmuje wiele łowisk” na istniejącym pozwoleniu przenosi rekord między tabelami
  i psuje odwołania z zakupów.

### Opcja B — byt wspólny właściciela i odbicia w łowiskach
**Zalety:**
- Możliwość różnicowania opisu per łowisko.

**Wady:**
- Trzeba pilnować, co należy do bytu wspólnego (cena, sezon, limit), a co do odbicia, i synchronizować
  obie strony; odbicie i tak sprowadza się do wskaźnika.

### Opcja C — jedna tabela, właściciel i zakres jako N:M
- `long_term_permits.organization_id` (właściciel, [ADR-030](ADR-030-wlasciciel-jako-byt.md)) zamiast
  `fishery_id`.
- `fishery_long_term_permit` (`fishery_id`, `long_term_permit_id`, PK złożony, kaskada) — zakres.
  Pozwolenie zwykłe ma jeden wiersz, pozwolenie na wiele łowisk kilka; brak osobnej flagi.
- Niezmiennik: każde łowisko zakresu należy do właściciela pozwolenia — reguła w `app/Rules/`.
- `Fishery::longTermPermits()` zmienia się z `HasMany` na `BelongsToMany`; polityka sprawdza właściciela
  i obecność łowiska w zakresie zamiast `$record->fishery` (T3).
- Migracja: właściciel z łowiska wskazanego przez `fishery_id`, jeden wiersz zakresu, usunięcie kolumny;
  pozwolenia z `fishery_id = NULL` dostają właściciela z dziennika zmian.
- Zakup (etap 4.2) wskazuje rodzaj pozwolenia, miejsce sprzedaży i posiadacza z tego łowiska, a zakres
  zamraża w chwili sprzedaży (osobna tabela, wzorem ADR-026) — status posiadacza sprawdza się po
  zamrożonym zakresie.

**Zalety:**
- Jedno źródło, jedno zapytanie przez tabelę zakresu; przełącznik zmienia tylko listę łowisk.
- Dzisiejsze dane przechodzą mechaniczną migracją.

**Wady:**
- Zmiana relacji dotyka polityki, zasobu i formularza stanowiska (dziś filtruje pozwolenia po
  `fishery_id`).

## Rekomendacja

Opcja C.

Ustalone z autorem (03.12.2026): pusty zakres może powstać wyłącznie przez usunięcie łowiska — pozwolenie
staje się wtedy nieaktywne i ukryte; formularz nie pozwala odpiąć wszystkich łowisk. Pozwolenia z
`fishery_id = NULL` dostają właściciela z dziennika zmian.

## Decyzja
Decyzja: C

## Aktualizacja — 2026-12-04, przegląd zadania 057: łowisko zmieniające organizację

Zakres pozwolenia nie wychodzi poza jego organizację także po fakcie. Łowisko, które zmienia organizację
(przepięcie firmy na inne konto albo zmiana firmy łowiska), **wypada z zakresu pozwoleń poprzedniej
organizacji** — hak `updated` w `Fishery` woła `LongTermPermitScope::detachFromForeignPermits()`, który
zostawia wpis w dzienniku każdego dotkniętego pozwolenia. Pozwolenie, któremu nie zostało żadne łowisko,
znika z list jak przy usunięciu łowiska (pusty zakres liczony), ale nie wraca samo.

Powód: bez tego nowy właściciel widział w sekcji łowiska cudze pozwolenie (z nazwami łowisk poprzedniej
organizacji) i mógł przełączać jego aktywność z tabeli, a poprzedni nie mógł zapisać pozwolenia z łowiskiem,
którego nie ma na liście opcji. Lista sekcji łowiska i jej plakietka dodatkowo filtrują po organizacji łowiska.

## Aktualizacja — 2026-12-06, zadanie 058: wymóg pozwolenia na stanowisku

Tabela `long_term_permit_position`, usunięta w zadaniu 057 jako powiązanie bez znaczenia, **wraca z nowym znaczeniem**:
„stanowisko może zarezerwować wyłącznie posiadacz jednego z tych pozwoleń”. Ustalenie z 03.12.2026, że rodzaj pozwolenia
nie wpływa na dostępność, zostaje odwrócone dla wymogu stanowiska i limitów rezerwacji (limity żyją na rodzaju pozwolenia,
łącznie dla zakresu łowisk). Odczyt wymogu pomija pozwolenia, które nie obejmują już łowiska stanowiska — tak jak zakres
liczony z decyzji C. Ceny nadal nie zależą od rodzaju pozwolenia.

