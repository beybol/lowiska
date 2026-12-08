# ADR-040 — Dzień jako druga jednostka sprzedaży w warstwie oferty i cennika

- **Status:** accepted
- **Data:** 2026-12-08
- **Zadanie:** [081 — Dniówki i wejściówki: specyfikacja i makiety](../tasks/implemented/081-dniowki-i-wejsciowki-specyfikacja-i-makiety.md)

## Kontekst

ADR-025 pkt 9 zostawił punkt rozszerzenia: sprzedawalność i cennik mówią „doba" (`FishingDayCalendar`, okresy
sprzedaży, reguły pobytu, `StaySellability`, `StayOffer`, `StayPricing`), a sprzedaż dnia „wymaga osobnej decyzji
o schemacie slotów łowiska". Etap 8 jest tym momentem.

Reguły dnia (ustalenia autora z 08.12.2026, rozstrzygnięcia zadania 081) różnią się od reguł doby:
- **wspólne:** okresy sprzedaży (te same co doby), zajętość i blokady stanowiska (kolizja przedziałów), wymóg
  pozwolenia stanowiska, posiadacz pozwolenia (`PermitEntitlements`), pojemność stanowiska (dniówka);
- **tylko doba:** długość pobytu, minimalny pobyt, weekend i święta w całości, pakiety „zacznij wcześniej",
  przedsprzedaż, cennik regułowy z dopłatami i okresami, horyzont w dniach;
- **tylko dzień:** godziny dnia łowiska, sprzedaż dniówek / wejściówek (przełączniki), wyznaczone stanowiska,
  wyprzedzenie w godzinach (np. 48 h), godzina graniczna zakupu na bieżący dzień, jedna para stawek za osobę na
  łowisko (dniówka, wejściówka; łowiący, towarzyszący), osobna opłata rezerwacyjna dniówki, „wpływ na dniówki"
  w rodzaju pozwolenia (brak / tylko opłata / bez opłat), dniówki poza limitami pozwolenia.

Z warstwy oferty korzystają: kalendarz portalu (cena w komórce, okno pierwszego kliku), kalendarz panelu, formularze
operatora (`ReservationFormQuote`), konfigurator i zamówienie (`StayConfigurator`, `OrderPlacement`), wyjaśnienie ceny
(`StayPriceExplanation`). `ReservationBooking`, `PortalCalendar` i `ManageCalendar` są ponad progiem złożoności (ratchet).

## Alternatywy

### Opcja A — osobna warstwa oferty dnia obok doby, ze wspólnymi klockami

Nowe klasy dla dnia (np. `DayOffer`, `DaySellability`, `DayPricing`, `FishingDayCalendar` uzupełniony o „dzień
łowiska"), a wspólne części wydzielone i używane przez obie warstwy: okresy sprzedaży, zajętość (`PositionAvailability`
z typem slotu), wymóg pozwolenia i status posiadacza. Werdykt dnia ma ten sam kształt odpowiedzi co werdykt doby
(sprzedawalne / powód odmowy / rozbicie ceny), więc ekrany pokazują oba tym samym kodem.

**Zalety:**
- Reguły dnia są proste i różne — nie trzeba ich wciskać w klasy pełne reguł pobytu.
- `StayOffer` i `StayPricing` bez zmian zachowania — mniejsze ryzyko regresji sprzedaży dób.
- Nowe gałęzie w nowych klasach — bramka złożoności nie czerwienieje na klasach ponad progiem.

**Wady:**
- Dwie warstwy do utrzymania; przy trzeciej jednostce (półdzień) pojawi się trzecia — wtedy uogólnienie będzie
  potrzebne (koszt odroczony).
- Ryzyko rozjazdu wspólnych reguł, jeśli nie zostaną naprawdę wydzielone (a skopiowane).

### Opcja B — „schemat slotów łowiska": uogólnienie istniejących klas na jednostkę sprzedaży

`StayOffer::offer(unit, …)`, `StaySellability` i `StayPricing` przyjmują jednostkę (`SlotType`), a reguły pobytu
i cennik regułowy dostają zakres jednostki; konfiguracja łowiska opisuje schemat slotów (doba, dzień, w przyszłości
półdzień).

**Zalety:**
- Jedno miejsce prawdy o sprzedawalności i cenie każdej jednostki; trzecia jednostka to konfiguracja, nie klasy.

**Wady:**
- Duża przebudowa klas, które dziś działają i są ponad progiem złożoności — każda nowa gałąź czerwieni CI.
- Większość reguł dotyczy tylko jednej jednostki — uogólnienie na zapas (warunki „jeśli doba…" w każdej regule).
- Wysokie ryzyko regresji sprzedaży dób w trakcie etapu, który ich nie zmienia.

### Opcja C — dzień jako szczególny przypadek doby w istniejących klasach

Flaga „dzień" w `StayOffer`/`StayPricing`, stawki dnia jako `PriceRule` z nowym rodzajem, godziny dnia jako wariant
`FishingDayCalendar`.

**Zalety:**
- Najmniej nowych klas.

**Wady:**
- Warunki „dzień czy doba" rozsiane po klasach ponad progiem złożoności; cennik regułowy z dopłatami i okresami
  niesie stawki, które z założenia ich nie mają — model myli się z treścią.

## Rekomendacja

**Opcja A**, z warunkiem: wspólne części (okresy sprzedaży, zajętość z typem slotu, wymóg pozwolenia i posiadacz)
**wydzielone, nie skopiowane** — w 084 każda z nich ma jeden dom używany przez obie warstwy, a werdykt dnia ma kształt
werdyktu doby. Uogólnienie z opcji B zostaje punktem rozszerzenia na trzecią jednostkę (półdzień), wtedy z dwoma
działającymi wzorcami zamiast jednego. Aktualizacja ADR-025 pkt 9: „dzień — osobna warstwa oferty (ADR-040)".

## Decyzja
Decyzja: A
