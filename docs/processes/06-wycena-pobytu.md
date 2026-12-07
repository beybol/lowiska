# Wycena pobytu

## W skrócie

Cena pobytu to **suma cen kolejnych dób** plus **usługi dodatkowe**. Cena doby to **opłata stanowiskowa**
(stawka i dopłaty) plus **opłata rezerwacyjna**, jeśli łowisko ją pobiera. Każdą dobę wycenia się osobno:

1. **Stawka** — z cennika łowiska bierze się stawki, które obowiązują w tę dobę (zależą tylko od dat). Jeśli
   pasuje kilka, **wygrywa najtańsza** dla łowiącego — bez priorytetów. Stawka ma cenę za osobę łowiącą i za
   osobę towarzyszącą.
2. **Dopłaty** — wszystkie pasujące dopłaty **sumują się**. Dopłata może zależeć od dat, dni tygodnia i liczby
   łowiących (np. „wyłączność stanowiska"); dotyczy łowiących, wszystkich albo tylko towarzyszących.
3. **Cena posiadacza pozwolenia** — gdy wycena jest „dla posiadacza" pozwolenia długookresowego, opłata
   stanowiskowa doby (stawki całej obsady i dopłaty) jest pełna, zniesiona albo obniżona o procent lub o kwotę za
   dobę — wariant ustawia łowisko; nigdy poniżej zera.
4. **Obniżka przedsprzedażowa** — gdy wędkarz kupuje w otwartym oknie przedsprzedaży sezonu, od opłaty
   stanowiskowej tej doby (po zniżce posiadacza) odejmuje się procent, zaokrąglony do grosza.
5. **Opłata rezerwacyjna** — kwota łowiska za dobę, niezależna od liczby osób; płaci ją każdy, także posiadacz,
   i nie obejmuje jej ani zniżka posiadacza, ani przedsprzedaż.

Potem dochodzą **usługi dodatkowe**: „za dobę" (cena × liczba dób × liczba sztuk, np. łódka) albo „za pobyt"
(cena × liczba sztuk, np. pellet).

**Doba bez stawki nie jest darmowa** — jest niesprzedawalna. Wtedy odmowa wskazuje, której doby brakuje,
i rozróżnia „brak stawki" od „stawka nie ma ceny dla osoby towarzyszącej". Obsługa może taki pobyt sprzedać
z **ceną uzgodnioną** (z powodem).

Wycenę widać zawsze z rozbiciem — w formularzu rezerwacji, w kalendarzu i w portalu — i to rozbicie zamraża się
w rezerwacji. Kto jest posiadaczem, wycena nie ustala: w kalendarzu podglądowym mówi to przełącznik
(„bez pozwolenia / jako posiadacz"), w rezerwacji — aktywne pozwolenie wędkarza dobrane przy zapisie (zadanie 064,
proces 2). Na stanowisku bez wymogu wystarczy pozwolenie ważne choć jedną dobę pobytu — cena posiadacza obejmuje
wtedy cały pobyt. Rozbicie podaje przy zniżce nazwę użytego pozwolenia.

## Przebieg

```mermaid
flowchart TD
    A["Pobyt: stanowisko, doby, łowiący, towarzyszący, usługi"] --> N["Dla każdej doby"]
    N --> R{"Pasujące stawki<br/>(daty, bez zawieszonych)?"}
    R -- "brak" --> X1["Odmowa: brak ceny — ta doba"]
    R -- "są" --> W["Najtańsza stawka za łowiącego wygrywa<br/>(remis: tańsza za towarzyszącą, starsza reguła)"]
    W --> CP{"Są towarzyszący,<br/>a stawka nie ma dla nich ceny?"}
    CP -- "tak" --> X2["Odmowa: brak ceny dla towarzyszącej"]
    CP -- "nie" --> SUR["+ wszystkie pasujące dopłaty<br/>(daty, dni tygodnia, obsada łowiących)"]
    SUR --> HOL{"Wycena dla posiadacza<br/>pozwolenia?"}
    HOL -- "tak" --> HD["− zniżka posiadacza od opłaty stanowiskowej<br/>(zniesiona / % / kwota za dobę, nie poniżej 0)"]
    HOL -- "nie" --> PRE
    HD --> PRE{"Zakup w otwartym oknie<br/>przedsprzedaży sezonu tej doby?"}
    PRE -- "tak" --> DISC["− obniżka % od opłaty stanowiskowej,<br/>zaokrąglenie do grosza"]
    PRE -- "nie" --> FEE
    DISC --> FEE["+ opłata rezerwacyjna doby<br/>(niezależna od liczby osób)"]
    FEE --> SUM["Suma dób"
    SUM --> SV["+ usługi: za dobę × doby × sztuki,<br/>za pobyt × sztuki"]
    SV --> T["Cena pobytu z rozbiciem"]
```

## Dla zespołu

| Krok | Gdzie | Decyzja |
|---|---|---|
| Rozstrzygnięcie stawek i dopłat | `StayPricing`, `PriceRuleResolver` | ADR-014 |
| Przedsprzedaż | `SalePeriodFinder::hasOpenPresale()` | zadanie 018 |
| Opłata rezerwacyjna, cena posiadacza | `StayPricing::nightPrice()`, `holderDiscountInCents()` | ADR-032, zadanie 060 |
| Kto jest posiadaczem w rezerwacji | `Permits\PermitEntitlements` (zapis i formularz) | zadanie 064 |
| Usługi | `StayServicePricing`, `StayServiceLine::amountInCents()` | zadanie 020 |
| Złożenie oferty (sprzedawalność + cena) | `StayOffer` | ADR-015 |
| Rozbicie do pokazania | `StayPriceExplanation` | zadanie 047 |

Konwencje: [`cennik.md`](../conventions/cennik.md) §1–§7.
