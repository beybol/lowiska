# Konwencje: cennik i wycena pobytu

Obowiązuje przy zmianach w `app/Services/StayPricing.php`, `app/Services/PriceRuleResolver.php`,
`app/Services/PriceRulePeriods.php`, `app/Services/StayOffer.php`,
`app/Services/PricingConfigurationAudit.php`, modelu `PriceRule`, regułach cenowych
w `app/Rules/`, jednostce rozliczenia usług dodatkowych (`ServiceBillingUnit`) oraz w **każdym
miejscu, które pyta, ile kosztuje doba albo pobyt**.

⚠️ Ten plik odpowiada na pytanie **„ile to kosztuje"**. Na pytanie **„czy wolno sprzedać"**
odpowiada [`dostepnosc.md`](dostepnosc.md) — inna oś, osobny plik. Obie warstwy dzielą enum
powodów odmowy i pojęcie doby, ale nie znają siebie nawzajem; składa je warstwa oferty (§5).

Zadania źródłowe: 018, 020, 021, 039, 060, 083. Uzasadnienia w
[ADR-014](../adr/ADR-014-cennik-jako-lista-regul-z-warunkami.md),
[ADR-015](../adr/ADR-015-warstwa-oferty-pobytu.md)
i [ADR-032](../adr/ADR-032-oplata-rezerwacyjna-i-cena-posiadacza.md).

---

## 1. Cennik jest listą reguł, a osie warunku rozkładają się ASYMETRYCZNIE

- **Cennik to LISTA REGUŁ, nie tabela stawek po wymiarach.** Dodanie wymiaru cennika jest dodaniem
  warunku, czasowa obniżka — zawieszeniem reguły, zmiana ceny wyjściowej — zmianą jednej liczby.
  Tabela kluczowana wymiarami wymagałaby migracji za każdym razem.
- **Dwa rodzaje reguł na jednej tabeli, odróżnia je flaga `kind`:** `rate` **zastępuje** cenę doby,
  `surcharge` **dodaje się**. Wszystkie pasujące dopłaty sumują się.
- ⚠️ **Stawka zna WYŁĄCZNIE daty.** Nie ma dni tygodnia, obsady ani roli — cały ciężar warunkowy
  siedzi na dopłacie (daty, dni tygodnia, obsada, `applies_to`). Kto chce różnicować cenę dniami
  tygodnia, **robi to dopłatą**: wtedy widać, że to dopłata, a nie druga cena bazowa.
- ⚠️ **Nie dokładaj stawce warunków.** Ich zdjęcie było sednem przedefiniowania z 22.09.2026:
  warunek na stawce potrafi po cichu podmienić cenę bazową, warunek na dopłacie może tylko dodać
  albo nie dodać znaną kwotę. Powrót warunków na stawkę przywraca pytanie „która stawka wygrywa",
  a z nim priorytety — patrz [ADR-014](../adr/ADR-014-cennik-jako-lista-regul-z-warunkami.md),
  sekcja „Aktualizacja".
- **Stawka ma opcjonalną NAZWĘ (`label`), która nie jest warunkiem** — formularz stawki ma sześć
  pól: dwie kwoty, nazwę, dwie daty i zawieszenie. Nazwa trafia do nagłówka wiersza, powiadomienia
  o domknięciu, rozbicia wyceny i listy martwych stawek. **Pusta nazwa zapisuje się jako `null`**:
  rozbicie niesie wtedy `null`, a powiadomienie o domknięciu i nagłówek pokazują kwotę.
- **Pusty warunek dopłaty znaczy „bez warunku na tej osi", NIE „warunek fałszywy".**
- ⚠️ **Pusty `Select` z formularza przysyła PUSTY ŁAŃCUCH, nie `null`** — i to jest stan normalny.
  Normalizacja mieszka w `ManagePricing::withoutBlankValues()`; bez niej rzut enuma na pusty łańcuch
  wywraca **cały zapis** formularza.

## 2. Jeden wymiar czasu, nie dwa

- **`first_day_on`/`last_day_on` mówią, KTÓRYCH DÓB reguła dotyczy** — i to jedyny wymiar czasu
  w cenniku. Obie granice są **domknięte**.
- ⚠️ **Nazwy są celowe i identyczne jak w `whole_term_periods`**: oba pola wskazują **dni
  rozpoczęcia dób**. `starts_on`/`ends_on` znaczą w tym projekcie co innego
  ([`dostepnosc.md`](dostepnosc.md) §4) i użycie ich tutaj byłoby zaproszeniem do skopiowania złej
  logiki granic.
- ⚠️ **Nie wprowadzaj drugiego wymiaru czasu** („kiedy ten zapis staje się aktywny"). Dawne
  `effective_*` zostało wycofane: różnica między nim a zakresem dób jest obserwowalna dopiero przy
  **utrwalonej transakcji** pamiętającej cenę z chwili zakupu, czyli razem ze snapshotem G1.
  Do tego czasu nowy cennik od 1 lipca to po prostu stawka z `first_day_on = 1.07`.
- **Brak `last_day_on` na stawce NIE jest tylko „bez granicy"** — to deklaracja „to jest aktualny
  cennik", i na niej stoi całe domykanie okresów (§3).

## 3. Rozstrzyganie: wygrywa tańsza, bez priorytetów

Dla jednej doby:

1. pomiń reguły miękko usunięte (globalny zakres `SoftDeletes`) i **zawieszone**;
2. pomiń te, których warunek nie jest spełniony dla TEJ doby — stawka: daty; dopłata: daty, dni
   tygodnia, obsada;
3. spośród stawek wygrywa **najniższa kwota za osobę łowiącą**;
4. wszystkie pasujące dopłaty **sumują się**.

- ⚠️ **Nachodzenie stawek NIE jest błędem zapisu i nie ma priorytetów.** Uwidacznia je **kalendarz
  podglądowy (019)**, a nie walidacja — to świadome przeniesienie odpowiedzialności z zapisu na
  widok skutku.
- ⚠️ **Pomyłka z koszem jest niewidoczna.** Przy wyborze „najniższa kwota" cena z reguły miękko
  usuniętej byłaby **korzystniejsza**, więc wygrałaby i nie rzuciłaby się w oczy.
- **Determinizm przy równych kwotach:** niższa kwota za towarzyszącą, potem mniejsze `id`. Kwota
  jest wtedy i tak identyczna — chodzi o to, żeby rozbicie wskazywało zawsze tę samą regułę.
  ⚠️ **Stawka bez kwoty za towarzyszącą przegrywa remis zawsze**, żeby wybór nie padł na regułę,
  która odmówi wyceny.
- ⚠️ **Warunek dopłaty sprawdza się osobno dla KAŻDEJ doby**, nie „całe albo wcale".
- **Wynik rozstrzygnięcia niesie KOMPLET kandydatów, nie samego zwycięzcę** — to diagnostyka dla
  kalendarza (019). Nie wchodzi do `StayPriceBreakdown`: rozbicie opisuje, za co wędkarz płaci,
  a komplet kandydatów opisuje stan konfiguracji.

### Domykanie okresów stawki

- **Utworzenie stawki z `first_day_on = D`, która sama jest bezterminowa, domyka poprzednie
  bezterminowe na `D − 1`.** Bez tego podwyżka cicho przestałaby działać: stara 70 zł i nowa 80 zł
  nachodzą, więc wygrałaby tańsza.
- ⚠️ **Stawka z datą KOŃCA nie domyka niczego.** To okno nakładkowe, nie nowy cennik. Wersja bez
  tego warunku otwierała dziurę w cenniku po końcu okna — i po to ten warunek istnieje.
- ⚠️ **Konsekwencja: stawką z datą końca da się cenę tylko OBNIŻYĆ.** Podwyżkę robi się nową
  stawką bezterminową albo dopłatą. Panel tego nie sygnalizuje — pokazuje to kalendarz (019).
- **Tylko przy UTWORZENIU, nigdy przy edycji** — domknięcie jest nieodwracalne.
- ⚠️ **Migawkę identyfikatorów sprzed zapisu rób w `beforeValidate`, nie w `beforeSave`.** Filament
  zapisuje repeatery relacyjne wewnątrz `getState()`, a `beforeSave` odpala się już po wstawieniu
  wierszy — migawka zrobiona tam zawiera je wszystkie i domykanie nigdy się nie uruchamia, cicho.
- **Kilka nowych stawek w jednym zapisie przetwarza się rosnąco po `first_day_on`**, w jednej
  transakcji, z powiadomieniem dla operatora. Cicha zmiana cudzego wpisu jest gorsza niż brak
  automatu.

## 4. Osoba towarzysząca i obniżka przedsprzedażowa

- **Cena osoby towarzyszącej to KOLUMNA `amount_companion` na stawce**, nie osobna reguła. Nie
  dorabiaj dla niej gałęzi ani konkurencyjnego wpisu.
  ⚠️ Pole kwoty dopuszcza **0,00** — minimum jest parametrem `SharedFormComponents::getPriceInput()`,
  bo należy do kontekstu, nie do komponentu. Tak samo cena usługi dodatkowej (§7).
- ⚠️ **`amount_companion = null` znaczy BRAK CENY, nie cenę zerową.** Zapytanie z osobą
  towarzyszącą dostaje wtedy odmowę `NoCompanionPrice` — **osobną** od `NoPriceDefined`, bo obie
  każą operatorowi zrobić co innego: tam dopisać stawkę, tu poprawić jedno pole w istniejącej.
  Darmowa towarzysząca to `0,00` wpisane świadomie; formularz czyni to pole wymaganym.
- **Komu nalicza się dopłatę, mówi `applies_to`** (`SurchargeAudience`: `angler` / `everyone` /
  `companion`). Warunek obsady decyduje, **czy** dopłata wchodzi; `applies_to` — **przez ilu** się
  ją mnoży. Oba są niezależne.
- ⚠️ **Domyślne jest `angler`, nie `everyone`** — i to jest decyzja o kosztach pomyłki. Osoba
  towarzysząca bywa darmowa, więc domyślne „dla każdego" obciążałoby kogoś, kto nie płaci nic.
  Pusta kolumna zachowuje się tak samo jak `angler`.
- ⚠️ **Obsadę liczą SAMI ŁOWIĄCY** — osoba towarzysząca nie podnosi `anglers_count`, inaczej
  dopłata za wyłączność znikałaby przez to, że wędkarz przyjechał z kimś.
- ⚠️ **Wycena wymaga co najmniej jednego łowiącego** — pilnuje tego obiekt zapytania wyjątkiem,
  a nie warstwa odmów: pobyt bez wędkarza nie jest pojęciem. Bez tej bramki „0 łowiących,
  1 towarzysząca" dałoby ofertę za 0,00 zł.
- **`ParticipantRole` przestało być osią warunku** — zostało wyłącznie etykietą pozycji w rozbiciu.

### Obniżka przedsprzedażowa

- **Liczy się PER DOBA i jest widoczna przy każdej dobie.** Podstawą jest **suma pozycji tej doby**
  (wszystkie role razem): wygrana stawka **wraz ze wszystkimi pasującymi dopłatami**. Usługi
  dodatkowe (020) zostają poza podstawą.
- **Zaokrąglenie następuje RAZ na dobę**, do pełnego grosza, **połówki w górę**.
- ⚠️ **Nie licz obniżki od samej stawki** — jej wysokość zależałaby wtedy od tego, czy operator
  wpisał kwotę jako stawkę, czy rozłożył ją na stawkę i dopłatę; ta sama cena końcowa dawałaby
  dwie różne obniżki.
- ⚠️ **Znane i świadomie przyjęte:** suma obniżek dób może różnić się o grosze od procentu
  policzonego od całości pobytu. **Nie „naprawiaj" tego przeliczaniem na całość.**
- Obniżka obowiązuje wyłącznie przy zakupie **w otwartym oknie przedsprzedaży** tego okresu, do
  którego należy doba. Pole mieszka w bloku przedsprzedaży na ekranie „Sprzedaż i sezony", nie
  w cenniku — wszystkie pięć pól opisuje tę samą ofertę tego samego sezonu.
- Podstawą jest opłata stanowiskowa doby **po zniżce posiadacza pozwolenia**; opłaty rezerwacyjnej obniżka
  nie obejmuje (niżej).

### Opłata rezerwacyjna i cena posiadacza pozwolenia (zadanie 060, ADR-032)

- **Rezerwacja = opłata rezerwacyjna + opłata stanowiskowa.** Opłata stanowiskowa to pozycje rozbicia
  (stawki i dopłaty całej obsady, §1–§4). Obie nowe rzeczy są **ustawieniami łowiska**, nie regułami
  cennika (`fisheries.reservation_fee`, `holder_price_mode` + `holder_discount`, ekran „Cennik" nad listami
  stawek i dopłat): silnik reguł ich nie zna i nie ma nowej osi ani remisów.
- **Opłata rezerwacyjna** — kwota za dobę, **niezależna od liczby osób**, płaci ją każdy, także posiadacz.
  Puste pole = łowisko jej nie pobiera. Nie zależy od sezonu ani dnia tygodnia (świadome wyłączenie).
- **Cena posiadacza** (`HolderPriceMode`): pełna / zniesiona / obniżona o % / obniżona o kwotę za dobę.
  Zniżka liczy się **od całej opłaty stanowiskowej doby** (stawki łowiących i towarzyszących + dopłaty),
  kwotowa — za dobę od całości, nie od osoby; nigdy poniżej 0 (`StayPricing::holderDiscountInCents()`,
  procent tą samą arytmetyką co przedsprzedaż). Znacznik „dla posiadacza" dotyczy całej rezerwacji, także
  mieszanej obsady.
- **Kolejność w dobie jest regułą:** opłata stanowiskowa → zniżka posiadacza → obniżka przedsprzedażowa (od
  tego, co zostało) → + opłata rezerwacyjna (`StayPricing::nightPrice()`, `StayNightPrice::totalInCents()`).
- **Status posiadacza ustala WOŁAJĄCY**, nie wycena: `StayPricing($position, $rules, forHolder)`; warstwa oferty
  dostaje `PermitHolding` (`Unverified` — kanały bez posiadacza, jak przed 060; `None`; `Holder`). Wymóg
  pozwolenia stanowiska (058) odmawia (`PermitHoldersOnly`) wyłącznie przy `None` — rozstrzyga
  `PermitRequirement::refuses()`, `StayOffer` tylko pyta, pierwszym krokiem (przyczyna niezależna od dat).
  `None`/`Holder` podaje przełącznik kalendarza podglądowego; zapis i formularz rezerwacji — `Holder` albo `Unverified`
  z `PermitEntitlements` (zadanie 064, [`pozwolenia-wedkarzy.md`](pozwolenia-wedkarzy.md) §6; posiadacz = pozwolenie
  aktywne i WPŁACONE, zadanie 087 — nieopłacone daje cenę bez zniżki) — wymóg rozstrzyga tam
  krok pozwolenia, a `Unverified` wycenia bez zniżki. Ścieżka wyjątku operatora (`BookingPricing`, pobyt
  niesprzedawalny) wycenia z tym samym statusem.
- ⚠️ **Łowisko bez obu ustawień wycenia bit w bit jak przed 060** (zera w nowych polach doby). Nie zamieniaj
  `StayPriceBreakdown::discountInCents()` z powrotem na „przed minus po" — między nimi stoją teraz opłata
  i zniżka posiadacza; każda składowa ma jawną sumę.
- Zwrot: opłata rezerwacyjna podlega polityce zwrotu jak cała rezerwacja (§8 bez zmian).

### Stawki dzienne i wpływ pozwolenia na dniówki (zadanie 083, [ADR-040](../adr/ADR-040-dzien-w-warstwie-oferty-i-cennika.md))

- **Cztery kwoty łowiska, nie reguły cennika:** `day_ticket_angler_price`, `day_ticket_companion_price`,
  `day_pass_angler_price`, `day_pass_companion_price` (`decimal:2`) — dniówka i wejściówka × łowiący i osoba towarzysząca,
  za osobę za dzień. Jedna para na łowisko, bez okresów, dopłat i przedsprzedaży; silnik reguł doby (`PriceRule`,
  `PriceRuleResolver`) ich nie zna. Ekran: sekcja „Stawki dzienne" na „Cenniku" (`ManagePricing`), zwykły zapis kolumn
  jak opłata rezerwacyjna. Opłata rezerwacyjna dniówki to osobna, piąta kwota (`day_ticket_reservation_fee`, 082).
- ⚠️ **Puste znaczy co innego dla łowiącego i dla osoby towarzyszącej** (083-R3, jak w cenniku dób, §6): stawka łowiącego
  pusta = **brak ceny** — produktu nie da się sprzedać, odmowę zgłasza warstwa oferty dnia; `0` = darmowy produkt, nie
  brak; stawka osoby towarzyszącej pusta = **0 zł**. Formularz niczego nie wymusza (minimum 0,00). **Jedyny odczyt kolumn
  to `DayRates`** (w groszach, z tą semantyką pustych pól) — nie czytaj ich wprost i nie powtarzaj przeliczenia na grosze.
- **Cena posiadacza łowiska (`holder_price_mode`, 060) dnia NIE obejmuje.** Dzień liczy ulgę wyłącznie wg „Wpływu na
  dniówki" rodzaju pozwolenia — `LongTermPermit::dayHolderEffect()` (`DayHolderEffect`: brak / tylko opłata
  rezerwacyjna / bez opłat), w każdym łowisku zakresu pozwolenia, domyślnie „brak" (istniejące rodzaje nie zmieniają
  ceny). Dotyczy dniówki i wejściówki; przy wejściówce „tylko opłata rezerwacyjna" daje 0 zł za łowiącego, bo wejściówka
  opłaty nie ma. Dni nie liczą się do limitów pozwolenia. Pola tylko zapisują wybór — **cenę dnia liczy `DayPricing`**
  (zadanie 084): za osobę plus opłata rezerwacyjna dniówki, a ulga dotyczy JEDNEGO łowiącego — posiadacza (`Waived`
  znosi też opłatę rezerwacyjną); pozwolenie o największej uldze wybiera `MostFavourablePermit`
  ([`dniowki.md`](dniowki.md) §3–§4).

---

## 5. Granice warstw i warstwa oferty

⚠️ **Wycena nie pyta o sprzedawalność, sprzedawalność nie pyta o cenę.**
[`StayPricing`](../../app/Services/StayPricing.php) nie woła `StaySellability` i nie powtarza
żadnego z jej warunków; zmiana reguł pobytu z 017 nie zmienia wyniku wyceny.

```
FishingDayCalendar        czas: doby, sezony                      (ADR-010)
        ↑
PositionAvailability      doba na stanowisku                      (ADR-012)
        ↑
StaySellability           ciąg dób: spoiwo, długość, horyzont     (ADR-013)
        ↑                          StayPricing   ile kosztuje     (ADR-014)
        └──────────────┬──────────────────┘
                 StayOffer                 czy w ofercie          (ADR-015)
                        ↑
        kalendarz (019) · przyszły koszyk · portal
```

- **Zamrożone warunki rezerwacji składa wyłącznie `ReservationTermsSnapshot`** (ADR-026): kolumny dla
  kwot w groszach (`stay_total_cents`, `services_total_cents`, `computed_total_cents`,
  `agreed_total_cents`, `total_cents` = uzgodniona albo wyliczona), JSON dla rozbicia, usług, polityki
  zwrotu, parametrów stanowiska, id wersji dokumentów, wyjątków i kontaktu. Cena wyliczona nie jest
  nadpisywana ceną uzgodnioną — stoją obok siebie. Zmiana kształtu JSON podnosi
  `ReservationTerms::SCHEMA_VERSION` (dziś 4: dzień — blok `day` i rozbicie ceny dnia z `buildDay()`/`dayBreakdown()`,
  [`dniowki.md`](dniowki.md) §5).
- **`StayOffer` jest JEDYNYM wejściem dla kalendarza (019), koszyka i portalu.** Panel
  konfiguracyjny nadal woła to, co odpowiada na jego pytanie — sam cennik albo samą sprzedawalność. Dla dnia
  (dniówka, wejściówka) tę samą rolę ma `DayOffer`; oba werdykty odpowiadają przez wspólny interfejs
  `SaleOfferVerdict` (dostępne, powód, suma, rozbicie — [`dniowki.md`](dniowki.md) §3).
- **Kolejność: najpierw sprzedawalność, potem cena.** Pobyt niesprzedawalny **nie jest wyceniany**,
  więc odmowa niesie przyczynę trwalszą („stanowisko wycofane" przed „brak ceny").
- **Cennik może przyjść GOTOWY od wołającego** — `StayOffer`, `StayPricing`
  i `PricingConfigurationAudit` przyjmują opcjonalną tablicę reguł. Kalendarz (019) wczytuje cennik
  raz i podaje go wszystkim stanowiskom; pozostali wołający nie podają nic i wycena wczytuje go
  sama. To jedno wczytanie na żądanie, nie bufor werdyktu.
- **Wołający wybiera doby, o które pyta** — `SaleCalendar::offerCellsFor()` liczy komórki wyłącznie dla wskazanych
  dób, tym samym `cellFor()` co pełna siatka (warstwa „Rezerwacje" kalendarza pyta tylko o doby wolne i nieminione,
  `rezerwacje.md` §2, zadanie 051). Warstwa oferty nie rozstrzyga, które komórki liczyć — to decyzja widoku;
  ADR-015 bez zmian.
- **Warstwa oferty konstruuje się PER STANOWISKO**, jak `PositionAvailability` i `StaySellability`.
  Gdyby budowała zależności przy każdym wywołaniu, memoizacja z [`dostepnosc.md`](dostepnosc.md) §2
  przestałaby działać — a pomiar kosztu w 019 wyszedłby zły **z powodu kształtu konstruktora, nie
  realnej ceny algorytmu**.
- ⚠️ **GRANICA NA PRZYSZŁOŚĆ: warstwa oferty nie liczy niczego własnego.** Pierwsza reguła
  sprzedażowa zapisana w niej, a nie w `StaySellability` albo w cenniku, czyni z niej czwarte
  źródło prawdy — i wtedy ADR-015 trzeba **odwrócić**, a nie rozszerzyć.

### Najkrótszy kupowalny pobyt

`StayOffer::shortestOffer()` odpowiada na drugie pytanie kalendarza: **„ceny od"**. Bez niego 019
miałby dwa wyjścia, oba złe — próbować kolejnych długości (dziesiątki tysięcy wywołań przy siatce
stanowiska × doby) albo odtworzyć u siebie reguły z 017.

⚠️ **Metoda SZUKA, ale nie ROZSTRZYGA.** Nie czyta `min_nights`, `max_nights` ani
`presale_min_nights` i nie wie nic o spoiwie — pyta o kolejne długości i **czyta z odmowy**, co
robić dalej. Dzięki temu zwolnienie świąteczne z minimum, minimum przedsprzedaży i przycinanie
pakietu działają **same z siebie**. Odmowa ze spoiwa niesie zakres pakietu, więc:

- pakiet zaczynający się **przed** pytaną dobą → pobytu nie da się tu zacząć; wynik niesie
  **pierwszą dobę pakietu**;
- pakiet zaczynający się **w** pytanej dobie → skok od razu na długość pokrywającą cały pakiet.

### Kalendarz portalu — trzeci widok tej samej prawdy

- **Kalendarz portalu (033) i kalendarz podglądowy panelu (019) czytają TEN SAM model siatki**
  (`SaleCalendar` → `SaleCalendarGrid`/`Row`/`Cell`), a ten pyta wyłącznie warstwę oferty. Widoki są
  osobne (portal: `PortalCalendar` + Blade, bez Filamenta i bez diagnostyki cennika). Test zgodności
  komórek obu widoków: `PortalCalendarTest`.
- **Komórka sprzedawalna niesie rozbicie z warstwy oferty** (`SaleCalendarCell::$breakdown`) — portal czyta
  z niego znacznik „z dopłatą". **Rozbicie ceny zaznaczonego pobytu** (panel zaznaczenia, zadanie 080) pochodzi
  z werdyktu `StayOffer::offer()` dla CAŁEGO zakresu, nie z komórki: stawka × doby, towarzysząca tylko płatna,
  dopłaty pod nazwami łowiska, obniżka, suma. ⚠️ Portal niczego w rozbiciu nie przelicza — grupuje pozycje
  i formatuje kwoty. Usługi obowiązkowe stoją POD sumą, osobno (decyzja z 020).
- **Pas „Pakiety" składa się z werdyktów „zacznij wcześniej"** widocznych wierszy — bez metody
  „pakiety łowiska" w warstwie oferty (ADR-013/015 bez zmian).

### „Cena od" łowiska — odczyt cennika, jawny wyjątek od „wyłącznie `StayOffer`"

- **„Cenę od" liczy WYŁĄCZNIE [`PriceFrom`](../../app/Services/PriceFrom.php)** (zadanie 032) — portal,
  karta listy i strona łowiska tylko ją formatują (`AmountFormatter::forVisitor()`). Drugie miejsce
  liczenia tej liczby to defekt.
- **Definicja:** najniższa kwota za osobę łowiącą spośród stawek **wygrywających w którejś dobie od
  dziś do końca trwającego albo najbliższego okresu sprzedaży**, w strefie łowiska. Bez dopłat, obniżki
  przedsprzedażowej, kwoty za towarzyszącą i usług. Brak godzin doby, okresu albo stawki → `null`
  („cennik w przygotowaniu"). **Opłaty rezerwacyjnej nie dolicza** (jednostki „za osobę" i „za dobę" się nie
  mieszają) — karta i box pokazują ją osobną linią „+ opłata rezerwacyjna X / doba"
  (`PortalFisheries::reservationFee()`, zadanie 060).
- ⚠️ **To świadomy wyjątek od reguły „portal pyta wyłącznie `StayOffer`"** — tak jak lista usług
  stanowiska z 020. „Cena od" jest liczbą ŁOWISKA, niezależną od daty i długości pobytu, a warstwa
  oferty pracuje per stanowisko. **Cena i sprzedawalność POBYTU nadal wyłącznie przez `StayOffer`.**
- ⚠️ **`PriceFrom` nie ma własnych reguł cennika:** która stawka obowiązuje w dobie (daty, zawieszenie,
  miękkie usunięcie, remis) rozstrzyga `PriceRuleResolver::candidatesFor()`, które doby należą do
  okresu — `FishingDayCalendar::daysBetween()`, tak jak w `firstPricingGap()`. Nie przepisuj tego na
  porównanie dat stawki z datami okresu: pominiesz granicę ostatniej doby okresu.
- Przeszłości nie sprzedajemy: stawka obowiązująca wyłącznie w minionej części sezonu się nie liczy.

### Cennik strony łowiska — drugi jawny wyjątek (zadanie 034)

- **Zakładkę „Cennik" portalu układa [`PortalPriceList`](../../app/Services/PortalPriceList.php)** —
  stawki, dopłaty, przedsprzedaż i usługi łowiska jako odczyt konfiguracji, niezależny od daty i długości
  pobytu. Ten sam powód wyjątku co przy „cenie od": to dane ŁOWISKA, a warstwa oferty pracuje per
  stanowisko. Klasa **nie ma własnych reguł** — formatuje i odfiltrowuje. Cena i sprzedawalność POBYTU
  nadal wyłącznie przez `StayOffer`.
- ⚠️ **„Stawka żywa" to ta, która wygrywa w jakiejś dobie OD DZIŚ** — rozstrzyga
  `PricingConfigurationAudit::deadRates($dziś)`, ta sama implementacja co lista martwych stawek
  kalendarza (019); bez argumentu analiza jest bez zmian. Nie przepisuj tego w portalu na porównanie
  dat stawki. Parametr daty zawęża analizę do dób od niej (z `$dziś` jedyna, już zakończona stawka też
  jest martwa).
- Nad stawkami sekcja „Opłaty": opłata rezerwacyjna (`reservationFee()`) i wiersz „Posiadacze pozwoleń
  długookresowych" z opisem wariantu ceny posiadacza (`holderPrice()`; przy cenie „pełnej" brak wiersza) —
  opis ustawienia, nie wycena (zadanie 060).
- Po stawkach dób, przed usługami sekcja „Dniówki i wejściówki" (`dayRates()`, zadanie 083): wiersz ma wyłącznie
  produkt z włączoną sprzedażą (082) **i** stawką łowiącego — bez niej produktu nie da się kupić, więc cennik go nie
  obiecuje; `0` pokazuje się jako „bezpłatna". Godziny dnia i opłata rezerwacyjna dniówki to opis ustawień, nie wycena.
### Rozbicie ceny do pokazania człowiekowi — jedno miejsce (zadanie 047)

- **Linie rozbicia składa WYŁĄCZNIE [`StayPriceExplanation`](../../app/Services/StayPriceExplanation.php)**:
  opłata rezerwacyjna × doby (pierwsza), stawka × osoby × doby, osoba towarzysząca (tylko płatna), dopłaty pod
  nazwami z cennika, zniżka posiadacza pozwolenia jako **osobna linia z kwotą ujemną** („Posiadacz pozwolenia —
  opłata stanowiskowa zniesiona/obniżona", zadanie 060), obniżka przedsprzedażowa, usługi według jednostki ×
  liczba, suma. Wejście to rozbicie warstwy oferty
  (`StayPriceBreakdown`) i wycena usług (`StayServicesQuote`); klasa grupuje, niczego nie liczy od nowa.
  Korzystają z niej panel zaznaczenia w kalendarzu portalu (`PortalSelectionPanel`) i formularze rezerwacji panelu
  (`ReservationFormQuote`). Kwoty w groszach — formatuje widok (portal `forVisitor`, panel `cents`).
  ⚠️ Warstwa oferty nie przejmuje prezentacji (granica ADR-015) — nie dokładaj linii rozbicia do `StayOffer`.
  Rozbicie dnia składa ta sama klasa — `StayPriceExplanation::ofDay()` (opłata, łowiący × osoby, towarzysząca, ulga
  posiadacza `dayHolderLabel()`), z tymi samymi nazwami składników (zadanie 084).
- **Rozbicie NA DOBY dla wędkarza** (podsumowanie zamówienia, „Moje rezerwacje", konfigurator rezerwacji) składa
  `AnglerReservationView::priceLines()` z kształtu zamrożonych warunków. Konfigurator nie ma jeszcze warunków, więc buduje ten
  sam kształt z oferty przez publiczne `ReservationTermsSnapshot::breakdown()` i `services()` — nie pisz drugiego
  układania linii na potrzeby podglądu.
- ⚠️ **Składnik ceny nazywa się wszędzie tak samo, a nazwa ma jeden dom w `StayPriceExplanation`**
  (`componentLabel()` — „Łowiący", „Osoba towarzysząca", dopłata pod nazwą z cennika; `holderLabel()`;
  `discountLabel()`). Układ bywa inny (linie pobytu w panelu zaznaczenia, linie doby u wędkarza), brzmienie nie:
  `priceLines()` bierze nazwę z roli i rodzaju pozycji zapisanych w rozbiciu, nie z jej etykiety. **Etykieta stawki
  (`price_rules.label`) jest nazwą roboczą łowiska i nie trafia do wędkarza jako nazwa składnika.**
- **Cena posiadacza z pozwoleniem kupowanym w tym samym zamówieniu** (zadanie 076): warstwa oferty dostaje `Holder`
  z `PermitEntitlement::offerHolding()` tak samo jak dla pozwolenia posiadanego — reguła w
  [`pozwolenia-wedkarzy.md`](pozwolenia-wedkarzy.md) §6; cennik niczego o zamówieniu nie wie.

- **Tekst warunku dopłaty ma jeden dom — `PriceRule::conditionText()`** (obsada, dni tygodnia jako
  przedział dób, daty), okres stawki — `PriceRule::visitorPeriod()`; `periodText()` zostaje dla
  operatora (daty ISO). Doby tygodnia piszą się jako PRZEDZIAŁ dób (`WeekdayNights`): „czw→pon" to doby
  zaczynające się od czwartku do niedzieli włącznie.

---

## 6. Dziura w cenniku jest odmową

- **Doba w otwartym sezonie, do której nie pasuje żadna reguła `rate`, jest NIESPRZEDAWALNA** —
  nie kosztuje zera. Powód dokłada się do `SaleUnavailabilityReason`, bo enum jest **jeden dla
  całej sprzedaży** ([`dostepnosc.md`](dostepnosc.md) §2).
- ⚠️ **Powód „brak ceny" nazywa WARSTWA OFERTY, nie wycena.** Wycena zwraca typowaną informację,
  że nie umie wycenić doby (`PricingFailure`), i dzięki temu zostaje wolna od słownika odmów
  sprzedaży.
- **Odmowa wskazuje DOBĘ**, dla której zabrakło ceny — sam powód jest bezużyteczny przy pobycie
  wielodobowym, bo operator nie wie, którą regułę poprawić.
- ⚠️ **Dwa powody, nie jeden:** `NoPriceDefined` (żadna stawka nie pasuje) i `NoCompanionPrice`
  (stawka pasuje, ale nie ma kwoty za towarzyszącą). Zlanie ich posłałoby operatora szukać
  nieistniejącej dziury w cenniku.

### Ostrzeżenie przy zapisie to POMOC, nie gwarancja

Zakres sprawdzenia: **doby** okresów sprzedaży **od dziś** do końca ostatniego okresu, wobec reguł
obowiązujących **dziś**. I tyle.

⚠️ **Nie dokładaj tu pętli po obsadach ani po rolach.** Dopasowanie stawki zależy wyłącznie od daty,
a dopłaty dziur nie tworzą, bo tylko dodają — taka pętla nie może znaleźć nic, czego nie znajdzie
iteracja po dobach, a kosztuje iloczyn.

⚠️ **Dziura powstaje także POZA ekranem cennika** — wydłużeniem okresu sprzedaży albo skróceniem
stawki — a sprawdzenie widzi wyłącznie dzisiejszy stan reguł. **Gwarancją jest odmowa przy
sprzedaży**, nie ostrzeżenie przy zapisie.

### Co jest błędem, a co ostrzeżeniem

Twarde reguły zapisu mieszkają w `app/Rules/`; ostrzeżenia — w
[`PricingConfigurationAudit`](../../app/Services/PricingConfigurationAudit.php), bo laravelowa
reguła walidacji potrafi tylko odrzucić zapis.

- **Błędy:** `last_day_on` przed `first_day_on`; brak kwoty za osobę towarzyszącą na stawce;
  obniżka spoza zakresu 0–100.
- **Ostrzeżenia:** dziura w cenniku; domknięcie okresu poprzedniej stawki (powiadomienie, nie
  ostrzeżenie o błędzie).
- ⚠️ **Czego tu NIE MA i nie ma wracać:** ostrzeżenia o stawce, która przegrywa z tańszą.
  Nachodzenie uwidacznia kalendarz (019) — formularz mógłby najwyżej zgadywać intencję, a jedna
  wiedza ma mieć jeden dom.
- ⚠️ **Remis nierozstrzygalny przestał istnieć** razem z priorytetami. Jego powrót do `app/Rules/`
  znaczyłby, że wróciła konkurencja między stawkami.
- **Martwe stawki** (niewygrywające w żadnej dobie swojego okresu) wskazuje
  `PricingConfigurationAudit::deadRates()` — dla kalendarza, nie dla formularza. Kalendarz opisuje
  każdą nazwą (gdy jest), kwotą z walutą łowiska i zakresem dat, żeby operator trafił do właściwego
  wiersza cennika.

---

## 7. Usługi dodatkowe: jednostka rozliczenia i cena

Zadanie źródłowe: 020. Dostępność usługi na stanowisku opisuje [`dostepnosc.md`](dostepnosc.md) §5.

- **Usługa ma WYMAGANĄ jednostkę rozliczenia z dwóch wartości** (`ServiceBillingUnit`), a obie
  mnożą się przez **liczbę egzemplarzy** wybraną przez wędkarza (policzalne — „liczba", nie „ilość"):

  | Jednostka | Rachunek | Przykłady |
  |---|---|---|
  | **za dobę** (`per_night`) | cena × liczba dób pobytu × liczba | łódka, hamak, postawienie przyczepy, wywózka pontonem |
  | **za pobyt** (`per_stay`) | cena × liczba | pellet, lód, drewno |

- ⚠️ **„Za sztukę" i „za wejście" nie istnieją i nie mają wracać.** „Za sztukę" to jedna z dwóch
  jednostek razy liczba. Opłaty za każde użycie (prysznic płacony za wejście) nie da się sprzedać
  z góry, bo wędkarz nie zna liczby wejść — zostaje **na miejscu** i opisuje ją treść oferty łowiska.
- ⚠️ **Egzemplarz usługi „za dobę" zajmuje WSZYSTKIE doby pobytu** — nie ma wyboru części dób.
- **Rachunek z tabeli jest regułą jednostki i ma jeden dom — `StayServiceLine::amountInCents()`.**
  Wycenę usług pobytu składa [`StayServicePricing`](../../app/Services/StayServicePricing.php)
  (usługi stanowiska z `PositionServices`, zostało egzemplarzy z `ServiceStock`), a warstwa oferty
  ją tylko udostępnia: `StayOffer::services()` (zadanie 039, aktualizacja ADR-015). Usługa
  obowiązkowa wchodzi do wyceny z liczbą co najmniej 1.
  ⚠️ `StayOffer::offer()`, kalendarz i „ceny od" usług **nadal nie doliczają** — usługi sumuje dopiero
  zapis rezerwacji (`reservation_terms.services_total_cents`), a obniżka przedsprzedażowa ich nie
  obejmuje (§4).
- **Trzy rodzaje niedostępności usługi w wycenie pobytu** (`StayServiceLine`, zadanie 047): nieoferowana na
  stanowisku (`offered = false`), brak albo zawieszenie wymaganej cechy lub brak wymaganego pozwolenia (`problems`,
  zadanie 059) i brak egzemplarzy
  (`exceedsStock()`). Dwa pierwsze operator i admin przekraczają wyjątkiem z powodem (`TermsExceptionKind::Service`
  w warunkach: usługa, przyczyny, powód, kto, kiedy — ADR-026, aktualizacja 11.10.2026); **wyczerpanego limitu
  egzemplarzy nie przekracza nikt** — to podwójna sprzedaż tego samego przedmiotu (ADR-025 pkt 7). Kanał wędkarza
  nie zapisuje takich wyjątków nigdy. Przyczyny dla operatora składa `StayServiceLine::warnings()`.
- **Cena usługi może wynosić 0,00** — usługa darmowa („postawienie przyczepy") nadal niesie
  deklarację wędkarza i limit egzemplarzy. Pokazuje się jako **„bezpłatna"**, nie „0,00 zł / doba".
- **Cenę z jednostką jako tekst składa `AdditionalService::priceLabel()`** („20,00 zł / doba") —
  jeden dom dla tabeli usług i kalendarza; kwotę formatuje `AmountFormatter`.

---

## 8. Polityka zwrotu

Zadanie źródłowe: 021. Ekran: [`panel-wlasciciela.md`](panel-wlasciciela.md) §9.

- ⚠️ **Na pytanie „jaki procent zwrotu przy odwołaniu w chwili D pobytu od doby S" odpowiada
  WYŁĄCZNIE [`RefundPolicy`](../../app/Services/RefundPolicy.php).** Progi to lista `{days, percent}`
  w kolumnie JSON łowiska — bieżąca, bez wersji, jak cennik; zamrożenie w chwili zakupu robi
  snapshot transakcji (G1, Z1): `reservation_terms.refund_policy`. ⚠️ Zwrot rezerwacji liczy się
  WYŁĄCZNIE z progów zamrożonych — `RefundPolicy::frozen($fishery, $terms->refund_policy)` — nigdy
  z bieżącej konfiguracji (ADR-026 pkt 5). Inny zwrot to jawny wyjątek z powodem w warunkach.
- **„N dni przed" to różnica DAT KALENDARZOWYCH w strefie łowiska** między dniem rozpoczęcia
  pierwszej doby a dniem odwołania — godziny doby nie grają roli. ⚠️ Liczona na datach, nie na
  momentach: doba przy zmianie czasu ma 23 albo 25 godzin i `diffInDays()` na momentach ucinałby dzień.
- **Granica domknięta**: próg „N dni" obowiązuje przy różnicy **co najmniej N**. Odwołanie dalej niż
  najdalszy próg podlega najdalszemu; bliżej niż najbliższy — **0%**. Łowisko, które chce zwracać coś
  do ostatniej chwili, ustawia próg „0 dni".
- **Odwołać można wyłącznie przed rozpoczęciem pierwszej doby** (moment z `FishingDayCalendar`);
  później to przerwanie pobytu (`RefundOutcome::StayStarted`), poza zakresem.
- ⚠️ **Brak progów = „polityka nieustawiona"** (`RefundOutcome::PolicyNotSet`) — ani 0%, ani 100%.
  Co wtedy ze sprzedażą, rozstrzyga koszyk.
- **Procent liczy się od całej zapłaconej kwoty, ze wszystkimi usługami dodatkowymi**; samo liczenie
  kwoty i podział prowizji powstają z płatnościami (D1, D7).
- ⚠️ **Polityka dotyczy wyłącznie odwołania przez wędkarza.** Odwołanie przez łowisko (blokada na
  sprzedany termin, G8) to **zawsze pełny zwrot** i nie przechodzi przez progi.
- **Dniówki i wejściówki mają osobny zestaw progów** (zadanie 086, 086-R4, R7): `RefundPolicy::forDays()` czyta
  `fisheries.day_sale_refund_policy`, a `RefundPolicy::frozen(…, day: true)` — progi zamrożone w warunkach dnia
  (`ReservationTermsSnapshot::buildDay()`, także w migawce pozycji zamówienia). Ten sam mechanizm progów, z dwiema
  różnicami: „N dni przed" liczy się do daty DNIA, a odwołać można przed początkiem godzin dnia
  (`FishingDayCalendar::daySaleWindowOn()`); ⚠️ **brak progów to jawne „bez zwrotu" (0%), nie „polityka nieustawiona"**.
  Brzmienie progów dla wędkarza i operatora ma jeden dom — `RefundPolicy::lines($tiers, $day)`; nie składaj go w widoku.
- **Zapis:** liczby całkowite (dni 0–365, procent 0–100), bez duplikatów dni, procent **nie rośnie**
  w miarę zbliżania się pobytu (`RefundTiersAreValid`). Portal nie narzuca widełek — „0% zawsze" jest
  poprawne, a panel tylko ostrzega (D2).
