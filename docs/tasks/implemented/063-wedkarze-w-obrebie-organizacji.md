# 063 — Wędkarze w obrębie organizacji

## Opis problemu

Wędkarz istnieje w łowisku wyłącznie jako relacja z tym łowiskiem (`fishery_anglers`, ADR-024): operator widzi
tylko wędkarzy swojego łowiska, a podpowiedzi przy rezerwacji pochodzą wyłącznie z własnych relacji.

Pozwolenie może obejmować kilka łowisk jednej organizacji (ADR-031). Wędkarz kupuje „2 jeziora” w Gackim, a potem
dzwoni do Leśnego po rezerwację — operator Leśnego nie widzi go i nie może go wybrać, więc pozwolenie działa tylko
w łowisku sprzedaży. Ustalenie autora (03.12.2026): **wędkarze są zasobem wspólnym wszystkich łowisk organizacji**,
ale relacja wędkarza z łowiskiem zostaje jak dziś — przy pierwszej interakcji z nowym łowiskiem wędkarz akceptuje
jego dokumenty i zgody.

## Wymagania

- **Widoczność:** operator łowiska widzi wędkarzy wszystkich łowisk swojej organizacji:
  - podpowiedź przy rezerwacji i przy wpisie pozwolenia;
  - lista „Wędkarze” z filtrem „Z innych łowisk organizacji” i akcją „Dodaj do łowiska” (R3).

  Przed wyborem operator widzi wyłącznie imię i nazwisko, e-mail, telefon (bez nadpisania z innego łowiska)
  i nazwę łowiska źródłowego (R1).
- **Pierwsza interakcja z łowiskiem:** wybór wędkarza z innego łowiska organizacji tworzy **nową relację z bieżącym
  łowiskiem** (dane kontaktowe skopiowane jako dane od operatora, status jak dla nowego wędkarza), a potwierdzenie
  przez wędkarza wymaga akceptacji dokumentów **tego** łowiska — dokładnie jak dziś dla nowego wędkarza.
- **Tożsamość między łowiskami:** sposób rozstrzyga [ADR-034](../../adr/ADR-034-tozsamosc-wedkarza-w-organizacji.md).
  Pozwolenie kupione w Gackim ma rozpoznawać posiadacza w Leśnym, także gdy wędkarz nie ma konta.
- **Co zostaje na poziomie łowiska:** bez zmian zostają notatki operatora, telefon nadpisany w łowisku, status
  połączenia z kontem i zgody. Dane od operatora (`given_*`) są kopiowane przy pierwszym wyborze, potem niezależne:
  zmiana w jednym łowisku nie przenosi się do innych (R2).
- **Status posiadacza w innym łowisku:** pozwolenie z zamrożonym zakresem obejmującym łowisko jest widoczne przy
  wędkarzu w każdym łowisku zakresu (odczyt dla zadania 064).
- Aktualizacja ADR-024 (sekcja „Aktualizacja”) — widoczność w obrębie organizacji.

## Kryteria akceptacji

- [ ] Operator Leśnego znajduje wędkarza wpisanego w Gackim tej samej organizacji; wybór tworzy relację z Leśnym.
- [ ] Operator łowiska innej organizacji go nie widzi (testy negatywne, także przez podmienione ID w formularzu).
- [ ] Pierwsza rezerwacja w nowym łowisku idzie ścieżką potwierdzenia z akceptacją dokumentów tego łowiska.
- [ ] Pozwolenie kupione w Gackim na oba jeziora jest widoczne przy wędkarzu w Leśnym.
- [ ] Notatki i nadpisany telefon z Gackiego nie są widoczne w Leśnym.
- [ ] Zielony pełny pakiet testów (T3) i Pint.

## Zakres testów

- **Tier:** T3
- **Uruchamiamy:** `docker compose exec app php artisan test`
- **Uzasadnienie:** zmiana zasad widoczności danych osobowych między łowiskami (polityki, zakresy zapytań)
  i prawdopodobnie migracja (powiązanie relacji) — wyzwalacze T3; wymaga przeglądu bezpieczeństwa.

## Zakres wyłączeń

- Scalanie kont i rekordów wędkarzy (ETAP5-NOTATKI-PROJEKTOWE.md).
- Widoczność między organizacjami.
- Kwestie RODO widoczności danych przed pierwszą interakcją — do uregulowania w regulaminach łowisk (założenia).

## Zmiany dokumentacji

- [ ] `docs/adr/ADR-024-…` — aktualizacja (widoczność w organizacji, tożsamość wg ADR-034)
- [ ] `docs/adr/ADR-033-…` — adnotacja: „jedno na osobę” i rozpoznanie posiadacza wg ADR-034
- [ ] `docs/conventions/pozwolenia-wedkarzy.md` — rozpoznanie posiadacza w łowiskach zakresu
- [ ] `docs/conventions/rezerwacje.md` §6 (wędkarze łowiska), `autoryzacja.md`
- [ ] `docs/processes/01-potwierdzenie-rezerwacji-i-konto.md`, `02-tworzenie-rezerwacji.md`
- [ ] `CHANGELOG.md` — wpis w changelogu

## Ograniczenia techniczne

- Pliki konwencji: `rezerwacje.md`, `autoryzacja.md`, `dziennik-zmian.md`.
- Unikalność relacji (`fishery_id`, `user_id`) i (`fishery_id`, znormalizowany e-mail) bez zmian.

## Rozstrzygnięcia

- **Wędkarze wspólni w organizacji, relacja i zgody per łowisko** (decyzja autora, 03.12.2026).
- **Pytanie 3: zmiany kontaktu nie propagują się między łowiskami** (decyzja autora, 07.12.2026) — model zmian
  kontaktu ustala zadanie 069 (etap 5).
- **R1 — dane przed wyborem:** operator widzi o wędkarzu z innego łowiska tylko:
  - imię i nazwisko, e-mail, telefon (bez `phone_override` innego łowiska);
  - nazwę łowiska źródłowego.

  Notatki, rezerwacje, pozwolenia, zgody i status połączenia innego łowiska są niewidoczne. Te dane wystarczą do
  rozpoznania osoby przez telefon i rozróżnienia imienników (decyzja autora, 07.12.2026).
- **R2 — bez propagacji danych:** `given_*` kopiowane przy utworzeniu relacji, potem niezależne w każdym łowisku.
  Operator nie jest źródłem prawdy o osobie (ADR-024); wędkarz z kontem i tak ma jedne dane z konta (decyzja autora,
  07.12.2026).
- **R3 — lista „Wędkarze”:** domyślnie pokazuje własnych wędkarzy. Filtr (zakładka) „Z innych łowisk organizacji”
  pokazuje osoby bez relacji z bieżącym łowiskiem: kolumna łowiska źródłowego i akcja „Dodaj do łowiska” (tworzy
  relację). Liczniki, filtry statusu i „Do kontaktu” liczą tylko własne relacje (decyzja autora, 07.12.2026).
- **R4 — osoba ma już relację z bieżącym łowiskiem:** wybór (podpowiedź albo „Dodaj do łowiska”) używa istniejącej
  relacji, bez duplikatu. Unikalność `(fishery_id, user_id)` i `(fishery_id, e-mail)` zostaje. Kolizja e-maila
  z inną osobą łowiska daje komunikat walidacji, nie scalenie (rozstrzygnięte w przeglądzie).
- **R5 — źródło podpowiedzi:** jedna osoba z wieloma łowiskami organizacji pojawia się w podpowiedzi raz. Dane
  pochodzą z relacji ostatnio aktualizowanej, a nazwa łowiska źródłowego to nazwa łowiska tej relacji
  (rozstrzygnięte w przeglądzie).

## Powiązane ADR-y

- [ADR-024 — Wędkarz jako tożsamość globalna i relacja z łowiskiem](../../adr/ADR-024-wedkarz-jako-tozsamosc-globalna-i-relacja-z-lowiskiem.md) — do aktualizacji
- [ADR-030 — Właściciel jako byt](../../adr/ADR-030-wlasciciel-jako-byt.md)
- [ADR-033 — Posiadacz pozwolenia wędkarza](../../adr/ADR-033-posiadacz-pozwolenia-wedkarza.md) — rozpoznanie posiadacza
  poza łowiskiem sprzedaży, „jedno na osobę”
- [ADR-034 — Tożsamość wędkarza między łowiskami jednej organizacji](../../adr/ADR-034-tozsamosc-wedkarza-w-organizacji.md)
  — **decyzja do wypełnienia przez autora**
