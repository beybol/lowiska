# ADR-039 — Dniówka i wejściówka w modelu rezerwacji

- **Status:** accepted
- **Data:** 2026-12-08
- **Zadanie:** [081 — Dniówki i wejściówki: specyfikacja i makiety](../tasks/implemented/081-dniowki-i-wejsciowki-specyfikacja-i-makiety.md)

## Kontekst

Etap 8 wprowadza sprzedaż jednego dnia (godziny dnia łowiska, np. 5:00–22:00): **dniówkę** — dzień na stanowisku —
i **wejściówkę** — dzień bez stanowiska, bez gwarancji miejsca i bez limitu. Autor (08.12.2026) chce zamknąć oba
produkty w istniejących rezerwacjach: „dodać typ i zdjąć wymaganie przypisania do stanowiska".

Dzisiejszy model zakłada pobyt w dobach na stanowisku:
- `reservations.position_id` — NOT NULL, `restrictOnDelete`; `first_night_on` + `nights` opisują pobyt;
- `reservation_slots` — sloty `[starts_at, ends_at)` z `slot_type` (dziś tylko `fishing_day`) na stanowisku;
  `unique(position_id, starts_at)` jako siatka bezpieczeństwa, kolizja pilnowana w kodzie (ADR-025 pkt 3);
- ADR-025 pkt 11: „jedna rezerwacja = jedno stanowisko";
- jedyna ścieżka zapisu (`ReservationBooking`), zamrożone warunki (ADR-026), pozycja zamówienia z migawką i blokadą
  slotu (ADR-036), „Moje rezerwacje", kalendarze, listy, maile, potwierdzanie — wszystko czyta rezerwację.

Wymagania etapu dla modelu:
- dniówka zajmuje stanowisko w godzinach dnia i koliduje z dobami (luki akceptowane — reguła przedziałów);
- wejściówka nie zajmuje niczego; liczy się tylko jako suma osób na dzień (licznik w kalendarzach);
- dniówka i wejściówka przechodzą tę samą ścieżkę co doba: wpis operatora z potwierdzaniem, zakup online z zamówieniem
  i atrapą płatności, „Moje rezerwacje", maile, panel;
- reguły rezerwacji, które wejściówki nie dotyczą: zajętość, pojemność stanowiska, usługi stanowiska, wymóg pozwolenia
  stanowiska, opłata rezerwacyjna.

## Alternatywy

### Opcja A — typ rezerwacji w `reservations`; wejściówka bez stanowiska i bez slotów

Kolumna typu (`kind`: `stay` / `day` / `day_pass`), `position_id` nullable — wymagane dla `stay` i `day`, puste dla
`day_pass` (sprawdzane w ścieżce zapisu i w modelu). Dniówka ma jeden slot `SlotType::Day` na czas dnia łowiska;
wejściówka nie ma slotów. Pola pobytu: dla dnia `first_night_on` = dzień, `nights` = 1 (albo nowe neutralne nazwy
w migracji — do rozstrzygnięcia w 084). Reguły warunkowane typem w jednym miejscu (strategia typu w `app/Services/Booking/`).

**Zalety:**
- Jedna ścieżka zapisu, jedno zamówienie, jedno potwierdzanie, jedne „Moje rezerwacje" — zgodnie z decyzją autora.
- Reguła kolizji z ADR-025 działa bez zmian dla dniówki (nowa wartość `slot_type`, bez zmiany schematu slotów).
- Licznik wejściówek to zwykłe zapytanie po typie i dniu (suma osób).

**Wady:**
- `position_id` nullable rozluźnia niezmiennik czytany w wielu miejscach (listy, polityki, kalendarze, maile, migawka
  zamówienia) — każde miejsce musi obsłużyć brak stanowiska; ryzyko błędów „null" w zapomnianym widoku.
- Pola `first_night_on`/`nights` dla dnia znaczą coś innego niż dla pobytu.
- Wyjątek od ADR-025 pkt 11.

### Opcja B — wejściówka jako osobny byt (`day_passes`)

Dniówka jako typ rezerwacji (jak w A), a wejściówka w osobnej tabeli z własną ścieżką zapisu i pozycją zamówienia.

**Zalety:**
- `reservations.position_id` zostaje NOT NULL; niezmiennik „rezerwacja = stanowisko" nienaruszony.

**Wady:**
- **Odrzucone przez autora (08.12.2026):** „zupełnie nowy model i nowa gałąź" — dubluje zamówienie, potwierdzanie,
  „Moje rezerwacje", panel, maile; dwie ścieżki zapisu do utrzymania.

### Opcja C — wejściówka jako rezerwacja na „stanowisku wirtualnym"

Każde łowisko z wejściówkami dostaje techniczne stanowisko (np. „Brzeg") bez limitu pojemności, wyłączone z kolizji;
wejściówka to rezerwacja typu dzień na tym stanowisku.

**Zalety:**
- `position_id` zostaje NOT NULL; mniej miejsc do obsłużenia braku stanowiska.

**Wady:**
- Stanowisko wirtualne przecieka do list, kalendarzy, filtrów grup i cech, map, statystyk, polityk i konfiguracji —
  każde miejsce musi je ukrywać, czyli ten sam koszt co w A, tylko ukryty.
- Wyjątek od reguły kolizji i pojemności dla jednego stanowiska — reguła z kodem specjalnym zamiast typu.

## Rekomendacja

**Opcja A.** Odpowiada decyzji autora i trzyma jedną ścieżkę dla wszystkich typów. Koszt (brak stanowiska
w wejściówce) jest jawny: typ rezerwacji mówi, kiedy stanowiska nie ma, a miejsca czytające `position` dostają
typ do sprawdzenia zamiast ukrytego stanowiska z opcji C. Konsekwencje dla 084: migracja (`kind`, nullable
`position_id`, `SlotType::Day`), reguły typu w jednym miejscu w `app/Services/Booking/`, test „żaden widok nie pada
na wejściówce" (lista, szczegóły, kalendarz, maile, „Moje rezerwacje"), aktualizacja ADR-025 pkt 11 („jedna
rezerwacja = najwyżej jedno stanowisko; wejściówka — żadne").

## Decyzja
Decyzja: A
