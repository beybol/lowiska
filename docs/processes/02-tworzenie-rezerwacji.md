# Tworzenie rezerwacji i kolejność reguł

## W skrócie

Rezerwację zakłada obsługa łowiska — z kalendarza albo pełnym formularzem. Zanim system ją zapisze, sprawdza
termin w **stałej kolejności**. Kolejność ma znaczenie: odmowa podaje **pierwszy** napotkany powód, więc
najpierw sprawdzane są przyczyny najtrwalsze (te, których nie da się „przeczekać").

Trzy rodzaje odpowiedzi:

- **Twarda odmowa — nie da się obejść nigdy:** stanowisko już zajęte w tym terminie, za dużo osób na stanowisku,
  łowisko bez ustawionej doby, brak wolnych egzemplarzy usługi (np. wszystkie łódki wypożyczone).
- **Odmowa, którą obsługa może świadomie przekroczyć z powodem:** termin poza sezonem, blokada stanowiska,
  stanowisko wycofane, za krótki albo za długi pobyt, przerwany pakiet weekendowy, termin za daleko w przyszłości,
  usługa nieoferowana na tym stanowisku, stanowisko tylko dla posiadaczy pozwolenia, wyczerpany limit rezerwacji
  pozwolenia, usługa wymagająca pozwolenia. Powód zapisuje się z nazwiskiem i godziną.
- **Brak ceny** — termin bez stawki w cenniku: obsługa może wpisać **cenę uzgodnioną** (też z powodem).

Wędkarz rezerwujący sam w portalu nie ma żadnych wyjątków ani ceny uzgodnionej — dostaje odmowę. Jego termin
przechodzi **te same reguły w tej samej kolejności**, ale w chwili tworzenia zamówienia: system blokuje wtedy stanowisko
na czas płatności, a rezerwacja powstaje dopiero po opłaceniu — z warunków i ceny zamrożonych w zamówieniu, bez
ponownego sprawdzania ([proces 7](07-zakup-online.md)). Pozwolenie kupowane w tym samym zamówieniu liczy się przy tym
jak posiadane.

**Termin wybiera się w kalendarzu tak samo w panelu i w portalu:** kliknięcie dnia przyjazdu, potem dnia wyjazdu
w tym samym wierszu; kolejne kliknięcie dnia wyjazdu wydłuża pobyt o dobę, kliknięcie wcześniejszego dnia przesuwa
przyjazd. Zaznaczenie nie przejdzie przez dobę, której nie da się wybrać (zajętą, zablokowaną, poza sezonem). Różni
się pierwszy klik: w panelu zaznacza jedną dobę, w portalu — od razu najkrótszy pobyt, jaki łowisko sprzedaje od tego
dnia (np. cały pakiet weekendowy). Zaznaczenie to tylko wygoda — o tym, czy termin można sprzedać, i tak rozstrzygają
reguły poniżej.

**Wędkarz** to wędkarz tego łowiska albo wędkarz innego łowiska tego samego właściciela (zadanie 063). Podpowiedź
pokazuje przy nim nazwę jego łowiska i tylko dane kontaktowe. Wybór takiego wędkarza zakłada przy zapisie jego
relację z tym łowiskiem. Jego notatki i historia z tamtego łowiska tam zostają. Jeśli w tym łowisku jego adres
e-mail ma już ktoś inny, zapis kończy się odmową. Osoby nie są wtedy scalane.

**Pozwolenie długookresowe** (zadanie 064). System sam sprawdza aktywne pozwolenia wędkarza obejmujące łowisko —
także kupione w innym łowisku tego samego właściciela:

- stanowisko „dla posiadaczy" przyjmuje tylko wymagany rodzaj pozwolenia, ważny przez cały pobyt;
- na zwykłym stanowisku wystarczy pozwolenie ważne choć jedną dobę — cały pobyt kosztuje wtedy cenę posiadacza;
- gdy pasuje kilka pozwoleń, system bierze pierwsze z wolnym limitem rezerwacji, a przy równych — kończące się
  wcześniej. Formularz pokazuje, z którego pozwolenia skorzysta wędkarz i ile limitu zostanie;
- wyczerpany limit na stanowisku „dla posiadaczy" to odmowa (obsługa może ją przekroczyć z powodem); na zwykłym
  stanowisku rezerwacja idzie po prostu bez pozwolenia, po pełnej cenie.

Rezerwacja zapamiętuje użyte pozwolenie. Anulacja pozwolenia nie zmienia rezerwacji na nim — obsługa dostaje
ostrzeżenie z ich listą.

**Trzy typy rezerwacji** (zadanie 084): **pobyt w dobach** (wszystko powyżej i niżej), **dniówka** — jeden dzień na
stanowisku w godzinach dnia łowiska (np. 5:00–22:00, bez noclegu) — i **wejściówka** — dzień bez stanowiska, bez
gwarancji miejsca. Dniówka i wejściówka przechodzą tę samą ścieżkę zapisu, w uproszczonej kolejności (diagram
„Dzień" niżej): sprzedają się w tych samych okresach sprzedaży co doby, z wyprzedzeniem i godziną graniczną zakupu na
dziś; cena jest za osobę, a posiadacz pozwolenia dostaje ulgę wg swojego rodzaju pozwolenia — system sam wybiera
pozwolenie, które daje mu najwięcej, i nie liczy dni do limitów pozwolenia. Dniówka zajmuje stanowisko na godziny
dnia, więc wyklucza dobę kończącą się tego dnia i dobę zaczynającą się tego dnia (i odwrotnie). Wejściówka niczego
nie zajmuje — system tylko liczy, ile osób ma wejściówki na dany dzień. Potwierdzanie i wygasanie — jak przy dobie.

Po zapisie rezerwacja ma **zamrożone warunki**: cenę z rozbiciem, politykę zwrotu, wersje dokumentów i dane
kontaktowe z tej chwili. Późniejsza zmiana cennika czy regulaminu jej nie zmienia.

Dwie rezerwacje tego samego stanowiska na ten sam termin są niemożliwe — także wtedy, gdy dwie osoby klikną
„Zapisz" w tej samej sekundzie (system zakłada blokadę na stanowisko na czas zapisu).

## Kolejność sprawdzania

```mermaid
flowchart TD
    S["Obsługa: stanowisko, przyjazd, liczba dób,<br/>skład, usługi, dane wędkarza"] --> L["Blokada stanowiska na czas zapisu<br/>(równoległy zapis czeka)"]
    L --> D{"1. Łowisko ma ustawioną dobę<br/>dla każdego dnia pobytu?"}
    D -- "nie" --> R1["Odmowa: brak doby"]
    D -- "tak" --> O{"2. Któraś doba zajęta<br/>przez inną rezerwację?"}
    O -- "tak" --> R2["Odmowa: stanowisko zarezerwowane<br/>(bez wyjątków)"]
    O -- "nie" --> C{"3. Skład mieści się<br/>w pojemności stanowiska?"}
    C -- "nie" --> R3["Odmowa: za dużo osób"]
    C -- "tak" --> PM{"3a. Pozwolenie: wymóg stanowiska<br/>i limit spełnione? (blokada pozwoleń)"}
    PM -- "nie" --> PMX{"Kanał obsługi<br/>i podany powód?"}
    PMX -- "nie" --> R8["Odmowa: tylko dla posiadaczy /<br/>pozwolenie nie obejmuje pobytu / limit"]
    PMX -- "tak" --> OF
    PM -- "tak (cena posiadacza, gdy jest pozwolenie)" --> OF["4. Oferta (sprzedawalność) — patrz niżej"]
    OF --> OFQ{"Sprzedawalny?"}
    OFQ -- "tak" --> P{"5. Cena z cennika?"}
    OFQ -- "nie, reguła sprzedaży / blokada / wycofanie" --> EX{"Kanał obsługi<br/>i podany powód?"}
    EX -- "nie" --> R4["Odmowa z powodem reguły<br/>(formularz prosi o powód)"]
    EX -- "tak" --> EXOK["Wyjątek zapisany w warunkach"] --> P
    P -- "jest" --> SV
    P -- "brak" --> AG{"Cena uzgodniona z powodem?"}
    AG -- "nie" --> R5["Odmowa: brak ceny w cenniku"]
    AG -- "tak" --> SV
    SV{"6. Usługi dodatkowe"} --> SV1{"Usługa dostępna<br/>na stanowisku i w terminie?"}
    SV1 -- "nie" --> SV2{"Powód wyjątku?"}
    SV2 -- "nie" --> R6["Odmowa: usługa niedostępna"]
    SV2 -- "tak" --> STOCK
    SV1 -- "tak" --> STOCK{"Wolne egzemplarze?"}
    STOCK -- "nie" --> R7["Odmowa: brak egzemplarzy<br/>(bez wyjątków)"]
    STOCK -- "tak" --> W["7. Zapis: rezerwacja, zajęte doby,<br/>egzemplarze usług, zamrożone warunki"]
    W --> MAIL["Mail z prośbą o potwierdzenie<br/>(gdy jest adres) — proces 1"]
```

### Krok 4 — co znaczy „sprzedawalny"

Warstwa oferty sprawdza najpierw **każdą dobę osobno**, potem **cały pobyt**:

```mermaid
flowchart LR
    subgraph doba["Każda doba pobytu"]
      direction TB
      a1["Stanowisko wycofane?"] --> a2["Doba w okresie sprzedaży?"] --> a3["Blokada stanowiska<br/>na tej dobie?"] --> a4["Zajęta?"]
    end
    subgraph pobyt["Cały pobyt"]
      direction TB
      b1["Pakiet (weekend, cały termin)<br/>objęty w całości?"] --> b2["Długość: min. / maks. liczba dób"] --> b3["Horyzont sprzedaży,<br/>a w nim minimum przedsprzedaży"]
    end
    doba --> pobyt --> c["Cena (proces 6)"]
```

Zawieszenie cechy stanowiska (np. „prąd chwilowo nie działa") **nie blokuje** sprzedaży — jest tylko
informacją.

### Dzień — dniówka i wejściówka

```mermaid
flowchart TD
    S["Obsługa albo wędkarz: typ (dniówka / wejściówka),<br/>dzień, skład, stanowisko (tylko dniówka), dane wędkarza"] --> L["Blokada stanowiska dniówki<br/>na czas zapisu"]
    L --> H{"1. Łowisko ma godziny dnia?"}
    H -- "nie" --> R1["Odmowa: brak godzin dnia"]
    H -- "tak" --> O{"2. Dniówka: stanowisko zajęte<br/>w godzinach dnia (doba albo dniówka)?"}
    O -- "tak" --> R2["Odmowa: zajęte (bez wyjątków)"]
    O -- "nie" --> C{"3. Dniówka: skład mieści się<br/>w pojemności stanowiska?"}
    C -- "nie" --> R3["Odmowa: za dużo osób"]
    C -- "tak" --> PM{"4. Pozwolenie: stanowisko „dla posiadaczy”?<br/>(najkorzystniejsze ważne tego dnia)"}
    PM -- "brak wymaganego" --> PMX{"Kanał obsługi<br/>i podany powód?"}
    PMX -- "nie" --> R4["Odmowa: tylko dla posiadaczy"]
    PMX -- "tak" --> OF
    PM -- "spełniony albo bez wymogu" --> OF{"5. Sprzedaż dnia: włączona, stanowisko wyznaczone,<br/>okres sprzedaży, godzina graniczna, wyprzedzenie, blokada"}
    OF -- "nie" --> EX{"Kanał obsługi<br/>i podany powód?"}
    EX -- "nie" --> R5["Odmowa z powodem reguły"]
    EX -- "tak" --> P
    OF -- "tak" --> P{"6. Cena za osobę<br/>(ulga posiadacza)"}
    P -- "brak stawki" --> AG{"Cena uzgodniona z powodem?"}
    AG -- "nie" --> R6["Odmowa: brak ceny dnia"]
    AG -- "tak" --> W
    P -- "jest" --> W["7. Zapis: rezerwacja dnia, zajęty dzień (dniówka),<br/>zamrożone warunki z godzinami dnia"]
```

## Dla zespołu

| Krok | Gdzie | Decyzja |
|---|---|---|
| Jedyna ścieżka zapisu, blokady, odmowy, kolejność 1–8 | `Booking\ReservationBooking::write()` | ADR-025 pkt 4, ADR-026 |
| Oferta z wyjątkami i cena uzgodniona (kroki 5–6) | `Booking\BookingPricing` | ADR-026 pkt 8, zadanie 061 |
| Zajętość sprawdzana wprost, przed ofertą | `PositionAvailability::isOccupied()` | ADR-025 |
| Sprzedawalność doby i pobytu | `PositionAvailability`, `StaySellability` (przez `StayOffer`) | ADR-012, ADR-013, ADR-015 |
| Wyjątki operatora | `Booking\BookingExceptions` (reguła), `ReservationTermsSnapshot::exception()` (zapis), `ReservationSource::allowsExceptions()` | ADR-026 pkt 8, ADR-027 pkt 7 |
| Usługi i limit egzemplarzy | `StayOffer::services()`, `Booking\BookingServiceCheck`, `ServiceStock::remaining()` | zadanie 020, 047 |
| Pozwolenie: status posiadacza, wymóg, dobór, limity (krok 3a) | `Permits\PermitEntitlements`, `Permits\PermitLimits`, `Booking\BookingPermit` | zadanie 064 |
| Formularze | `ReservationFormSchema`, `ReservationFormSubmission`, `ReservationFormQuote` | zadanie 041, 047, 064 |
| Zaznaczanie zakresu w kalendarzu (panel, portal, konfigurator) | `StayRangeSelection` (reguła kliku); „doba wybieralna": `ReservationCalendar` w panelu, `PortalCalendarSelection` w portalu | zadanie 080 |
| Opis pobytu z godzinami doby | `StayDescription` | zadanie 080 |
| Rezerwacja wędkarza: reguły przy zamówieniu, zapis z migawki po płatności | `ReservationBooking::hold()` (kroki wspólne z `write()`), `ReservationBooking::fulfil()` | ADR-036, zadanie 076 |
| Dniówka i wejściówka: zapis, oferta dnia, pozwolenie w dniu, licznik wejściówek | `ReservationBooking::bookDay()` / `holdDay()` → `Booking\DayBooking`; `DayOffer` (`DaySellability`, `DayPricing`); `Permits\PermitEntitlements::forDay()`, `Permits\MostFavourablePermit`; `DayPassCounter` | ADR-039, ADR-040, zadanie 084 |
| Wędkarz z innego łowiska organizacji (wybór, relacja z łowiskiem zapisu) | `OrganizationAnglers::selectable()` / `adopt()` przez `FisheryAnglerResolver` | zadanie 063, ADR-034 |

Konwencje: [`dostepnosc.md`](../conventions/dostepnosc.md) §2–§6, [`rezerwacje.md`](../conventions/rezerwacje.md) §1,
[`pozwolenia-wedkarzy.md`](../conventions/pozwolenia-wedkarzy.md) §6, [`dniowki.md`](../conventions/dniowki.md).
