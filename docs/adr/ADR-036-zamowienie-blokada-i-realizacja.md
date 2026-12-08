# ADR-036 — Zamówienie, czasowa blokada zasobów i realizacja po płatności

- **Status:** accepted
- **Data:** 2026-12-08
- **Zadanie:** [074 — Zamówienie i czasowa blokada zasobów](../tasks/implemented/074-zamowienie-i-czasowa-blokada-zasobow.md) (wiąże też 075, 076, 077, 078)

## Kontekst

Zakup online (etap 7) wprowadza zamówienie, które między wejściem na podsumowanie a opłaceniem
**trzyma** stanowisko, usługi dodatkowe i miejsce w limicie sprzedaży pozwolenia przez 15–30 minut
(R58, R59). Kierunek z R59 brzmi: „blokada to rodzaj slotu zajętości”. Dzisiejszy schemat tego nie
unosi wprost:

- `reservation_slots.reservation_id` i `reservation_service_items.reservation_id` są `NOT NULL`
  z kluczem obcym — slot istnieje tylko jako część rezerwacji;
- `reservations.fishery_angler_id` i `permit_purchases.fishery_angler_id` są `NOT NULL` — rezerwacja
  i pozwolenie wymagają relacji wędkarza z łowiskiem;
- blokada powstaje przy wejściu na podsumowanie (R37), **przed** akceptacją dokumentów łowiska,
  a do opłacenia łowisko nie ma widzieć danych wędkarza (R52, R57).

ADR-025 (pkt 4 i 6) ustala jedno źródło zajętości (`reservation_slots` z `unique(position_id, starts_at)`)
i jedną ścieżkę zapisu (`ReservationBooking`). Każde rozwiązanie musi to zachować albo świadomie zmienić.

Druga oś: **co dzieje się po płatności.** Dziś `ReservationBooking::book()` zawsze wycenia od nowa
i sprawdza reguły sprzedaży, a `PermitEntitlements` liczy wyłącznie pozwolenia `Active`. Opłacone
zamówienie, które przy realizacji odbije się od reguły zmienionej w ciągu 15–30 minut, daje stan
„opłacone i nieudane” — w etapie 6 oznacza to obowiązkowy zwrot.

## Alternatywy

### Opcja A — slot i egzemplarz usługi należą do pozycji zamówienia
`reservation_slots` i `reservation_service_items` dostają nullable `reservation_id` oraz nullable
`order_item_id` (dokładnie jedno ustawione). Zamówienie trzyma `user_id`; relacja z łowiskiem,
rezerwacja i pozwolenie powstają dopiero przy realizacji, która przejmuje sloty (przepina je
na rezerwację).

**Zalety:**
- jedno źródło zajętości i ta sama siatka `unique(position_id, starts_at)` — chroni także parę
  blokada–rezerwacja (zgodne z ADR-025 i z R59);
- łowisko nie widzi wędkarza przed opłaceniem (R52, R57); porzucony koszyk nie zostawia śladu
  w „Wędkarzach” ani w numeracji pozwoleń.

**Wady:**
- zmiana schematu dwóch tabel i przegląd konsumentów slotów (`PositionAvailability`, `ServiceStock`,
  `ReservationBooking`, modele, `ReservationPolicy`);
- ⚠️ pułapka: `ServiceStock::remaining()` filtruje `where('reservation_id', '!=', $x)` — w SQL odrzuca
  wiersze z `NULL`, więc blokady znikałyby z liczenia przy `rebook()`; trzeba to przepisać.

### Opcja B — rezerwacja i pozwolenie „zalążek” w nowym stanie
`book()`/`sell()` zapisują od razu rezerwację i pozwolenie w stanie `awaiting_payment`; płatność
zmienia stan.

**Zalety:**
- warunki zamrożone „za darmo”, realizacja to zmiana stanu; najmniej nowej logiki zapisu.

**Wady:**
- relacja `fishery_anglers` musi powstać przed akceptacją dokumentów — wędkarz pojawia się
  w danych łowiska przed opłaceniem (wbrew R52);
- porzucone koszyki zużywają numery pozwoleń i identyfikatory rezerwacji;
- nowy stan trzeba wykluczyć w każdym zapytaniu o rezerwacje i pozwolenia (listy, liczniki, maile,
  limity, „Do kontaktu”).

### Opcja C — osobna tabela blokad
Nowa tabela czytana przez `PositionAvailability` i `ServiceStock`; istniejące tabele bez zmian.

**Zalety:**
- zero zmian w istniejących tabelach i ścieżkach zapisu rezerwacji.

**Wady:**
- dwa źródła zajętości (wbrew ADR-025 pkt 4 i 6) i brak wspólnej siatki `unique` między tabelami —
  wyścig blokada–rezerwacja zamyka tylko blokada wiersza stanowiska;
- każde nowe miejsce pytające o zajętość musi pamiętać o drugiej tabeli.

### Druga oś — realizacja po płatności

- **R1 — realizacja z zamrożonej migawki.** Pozycja zamówienia niesie komplet warunków
  (`ReservationTermsSnapshot` i cenę z chwili zamówienia). Nowa metoda w `ReservationBooking`
  (jedyna ścieżka zapisu) przejmuje sloty i zapisuje rezerwację **bez ponownej wyceny i bez ponownego
  sprawdzania reguł sprzedaży i limitów** — sprawdzono je przy tworzeniu zamówienia, a zasoby są
  trzymane. Opłacone zamówienie realizuje się zawsze, dopóki blokada trwa.
- **R2 — pełne `book()`/`sell()` po płatności z ceną z zamówienia.** Mniej nowego kodu, ale zmiana
  konfiguracji między zamówieniem a płatnością daje „opłacone i nieudane”.

## Rekomendacja

**Opcja A + R1.** A jako jedyna zachowuje jedno źródło zajętości i nie wpuszcza wędkarza do danych
łowiska przed opłaceniem. R1 sprawia, że opłacone zamówienie z trzymanymi zasobami nie może się
nie udać z powodu zmiany konfiguracji. Ustalenia towarzyszące:

- realizacja w jednej transakcji `WriteTransaction::run()` (nigdy `DB::transaction()`,
  `dostepnosc.md` §6), kolejność: pozwolenie własne → pozwolenia dzieci → rezerwacja ze wskazaniem
  nowego pozwolenia; odmowa wycofuje całość, zamówienie → `failed`;
- miejsce w limicie sprzedaży pozwolenia: `PermitSale::assertLimit()` liczy `live()` plus pozycje
  zamówień oczekujących z niewygasłą blokadą;
- kolejność blokad wierszy: stanowisko → rodzaj pozwolenia → pozwolenia-kandydaci → relacja →
  organizacja (zgodnie z dzisiejszymi ścieżkami);
- numer pozwolenia nadawany przy realizacji, nie przy blokadzie;
- po przyjęciu: krótka „Aktualizacja” w ADR-025 (slot może należeć do pozycji zamówienia)
  i ADR-026 (warunki zamrażane w chwili zamówienia).

## Decyzja
Decuyzja: A + R1
