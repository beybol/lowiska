# Konwencje: sprzedaż i dostępność

Obowiązuje przy zmianach w `app/Services/FishingDay*.php`, `app/Services/PositionAvailability.php`,
`app/Services/AvailabilityBlockSelectionResolver.php`, `app/Services/StaySellability*.php`,
`app/Services/PositionServices.php`, `app/Services/Booking/**` (ścieżka zapisu rezerwacji), `app/Services/ServiceStock.php`,
modelach `Reservation`, `ReservationSlot`, `ReservationServiceItem`, `SalePeriod`, `AvailabilityBlock` i `WholeTermPeriod` oraz w **każdym miejscu, które pyta,
czy dobę albo pobyt można sprzedać** — w panelu, w portalu wędkarza, w cenniku i w kalendarzu.

**Dzień łowiska — dniówki i wejściówki** (zadanie 084) stoi na tych samych klockach (czas łowiska, zajętość, jedna
ścieżka zapisu), a jego własne reguły — oferta dnia, pozwolenie w dniu, zapis, licznik — mieszkają w
[`dniowki.md`](dniowki.md).

⚠️ Ten plik nie należy do żadnego panelu. Reguły niżej wiążą tak samo zasób Filamenta, przyszły
portal, sprzedaż wpisywaną ręcznie i zadania 017–019. Dlatego mieszkają osobno, a nie w pliku
o panelu właściciela.

Zadania źródłowe: 015, 016, 017, 020, 039, 047. Uzasadnienia w
[ADR-010](../adr/ADR-010-doba-wedkarska-jako-przedzial-czasu.md),
[ADR-012](../adr/ADR-012-jedno-zrodlo-prawdy-o-dostepnosci.md),
[ADR-013](../adr/ADR-013-warstwa-regul-pobytu-i-spoiwo-dob.md)
i [ADR-025](../adr/ADR-025-zajetosc-stanowiska-jako-sloty-przedzialowe.md).

---

## 1. Doba wędkarska i okresy sprzedaży

- **Doba jest PRZEDZIAŁEM DWÓCH MOMENTÓW, nie datą kalendarzową.** Trwa od `day_start_time`
  dnia D do `day_end_time` dnia D+1, więc zawsze przechodzi przez północ, a przy zmianie czasu
  trwa 23 albo 25 godzin i mimo to jest jedną dobą. Identyfikuje ją dzień rozpoczęcia.
- **Wyliczenia biegną w strefie czasowej ŁOWISKA** (`fisheries.timezone`). Strefa aplikacji
  (`config/app.php`) nie bierze w nich udziału.
  ⚠️ **Strefę czyta się wyłącznie przez `Fishery::timezoneName()`**, a strefa domyślna ma jeden dom —
  `Fishery::DEFAULT_TIMEZONE`. Drugi `?: 'Europe/Warsaw'` w klasie usługi to defekt; pilnuje tego
  `tests/Feature/FisheryTimezoneTest.php`. Wyjątkiem jest wyłącznie historyczna migracja kolumny. Momenty graniczne porównuj jako punkty w czasie,
  nie jako daty lokalne — inaczej wynik zależy od kolejności rzutowania i rozjeżdża się dopiero
  przy zmianie czasu.
- ⚠️ **Dwie reguły dopasowania zakresu dat są CELOWO ASYMETRYCZNE** i nie wolno zastąpić jednej
  drugą:
  - **okres sprzedaży DOPUSZCZA** → wymaga **zawierania**: doba musi mieścić się w oknie
    w całości (`FishingDay::isContainedIn()`);
  - **blokada WYŁĄCZA** → wystarczy **przecięcie**: doba jest objęta, gdy jakakolwiek jej część
    wypada w oknie (`FishingDay::overlaps()`).

  Pomyłka w którąkolwiek stronę kończy się sprzedażą doby, której nie wolno sprzedać.
  Skutek praktyczny reguły zawierania, wart zapamiętania: **ostatnie pozwolenie jednodobowe
  kupuje się na PRZEDOSTATNI dzień okresu.**
- **Brak okresu sprzedaży oznacza brak sprzedaży**, nie sprzedaż bez ograniczeń. Reguła jest
  odwrotna do intuicji „nic nie ustawiłem, więc sprzedaję normalnie" i myli się wyłącznie
  w stronę odmowy.
- ⚠️ **Doby liczy wyłącznie [`FishingDayCalendar`](../../app/Services/FishingDayCalendar.php).**
  Ani zasoby Filamenta, ani zapytania o dostępność, cennik czy blokady nie liczą ich po swojemu.
  Drugi kod liczący doby jest defektem: asymetria reguł przestaje wtedy obowiązywać w jednym
  z dwóch miejsc i nic tego nie sygnalizuje.
- **Opis pobytu dla człowieka ma jeden dom — [`StayDescription`](../../app/Services/StayDescription.php)**
  („śr 13.05.2026 od 15:00 → pt 15.05.2026 do 15:00 · 2 doby", w strefie łowiska). Klasa niczego nie liczy — to format
  dla dymka zaznaczenia w panelu, kalendarza portalu, konfiguratora, podsumowania, potwierdzenia, maili zakupu
  i „Moich rezerwacji".
  ⚠️ **Dwa źródła chwil, jeden format:** zakres jeszcze NIEZAPISANY (`forNights()`) bierze przyjazd i wyjazd
  z `FishingDayCalendar`, czyli z bieżących godzin doby; pobyt ZAPISANY (`ofReservation()`, `ofOrderItem()`) —
  wyłącznie ze swojego `starts_at` / `ends_at`. Opis zapisanego pobytu z bieżących godzin doby zmieniałby historię
  po zmianie ustawień łowiska (ADR-026), a test bez przestawienia doby tego nie złapie.
- **Pola doby żyją POZA `FisheryResource::fisheryDetailComponents()`**, bo ta metoda jest
  współdzielona z krokiem „Fishery" kreatora. Łowisko powstaje niesprzedające i to jest stan
  zamierzony. Pilnuje tego
  [`tests/Feature/SaleSettingsPageTest.php`](../../tests/Feature/SaleSettingsPageTest.php). To samo dotyczy pól
  sprzedaży dziennej (dniówki i wejściówki, zadanie 082) — pilnuje ich `DaySaleSettingsTest`.
- ⚠️ **`day_start_time`, `day_end_time` i `FishingDay` znaczą wyłącznie DOBĘ.** Ustawienia sprzedaży dziennej mają
  przedrostek `day_sale_` / `day_ticket_` / `day_pass_` (`day_sale_start_time`, `day_sale_end_time`,
  `day_sale_horizon_hours`, `day_sale_cutoff_time`, …) — dzień kończy się po swoim początku tego samego dnia, bez
  północy, a doba zawsze przez nią przechodzi. Gołe `day_*` w nowej kolumnie albo klasie to pomyłka. Zapisuje je ekran
  „Sprzedaż i sezony" ([`konfiguracja-lowiska.md`](konfiguracja-lowiska.md) §6). **„Dzień łowiska" (`DaySaleWindow`)
  składa wyłącznie `FishingDayCalendar::daySaleWindowOn()`**, a jego okres sprzedaży — te same okresy co doby
  (`daySaleAvailability()`); sprzedawalność dnia należy do warstwy oferty dnia ([`dniowki.md`](dniowki.md) §2–§3).
  ⚠️ Godziny zapisanej dniówki są zamrożone — zmiana godzin dnia jej nie rusza i nie jest sprawdzana pod kątem kolizji
  (znane ograniczenie, 084-R5).
  Godziny porównuj jako minuty doby (`TimeOfDay::minutes()`), nigdy jako teksty — „9:00" jest tekstowo późniejsze
  niż „10:00".

---

## 2. Jedno źródło prawdy o dostępności

- **Na pytanie „czy tę dobę można sprzedać na tym stanowisku — i dlaczego nie" odpowiada
  WYŁĄCZNIE [`PositionAvailability`](../../app/Services/PositionAvailability.php).**
  ⚠️ **Lista wołających zmieniła się w zadaniu 018.** Panel konfiguracyjny woła tę klasę wprost,
  ale kalendarz podglądowy (019), koszyk i portal pytają **warstwę oferty**
  ([`cennik.md`](cennik.md) §5, ADR-015) — bo od chwili, w której dziura w cenniku jest odmową,
  odpowiedź „czy wolno sprzedać" ma dwóch dostawców i ktoś musi ich złożyć w JEDNYM miejscu.
  ⚠️ Zapytanie z `where('status', 'available')` napisane w zasobie Filamenta obok usługi jest
  defektem, nawet gdy dziś zwraca to samo — przestanie, gdy dojdzie piąty warunek.
- **`PositionAvailability` KOMPONUJE `FishingDayCalendar`, nie zastępuje go.** Kalendarz wie
  o **czasie** (doby, reguły granic), usługa dostępności o **stanowisku** (stan własny, blokady).
  Pytasz wyłącznie o doby sezonu, bez stanowiska → kalendarz. Pytasz o sprzedaż → **zawsze**
  usługa dostępności.
- ⚠️ **Stanowisko bez łowiska to nie odmowa, tylko błąd wywołania** — `PositionAvailability`
  rzuca wtedy `InvalidArgumentException` z konstruktora. `positions.fishery_id` jest świadomie
  `nullable` z `set null` ([`panel-wlasciciela.md`](panel-wlasciciela.md) §8), więc taki rekord
  może istnieć; bez łowiska nie ma jednak ani doby, ani okresów, więc nie ma o co pytać.
  **Nie zastępuj tego `assert()`** — asercje są wyłączone w obrazie produkcyjnym
  (`zend.assertions=-1`), czyli dokładnie tam, gdzie ochrona ma działać.
- **Pięć warunków składanych w STAŁEJ kolejności, wyrażającej trwałość przyczyny:**
  1. stan własny stanowiska (`withdrawn` → odmowa niezależnie od dat),
  2. konfiguracja doby i okres sprzedaży (przez kalendarz),
  3. blokada `sale_blocked` **przecinająca** dobę,
  4. **zajętość** — slot rezerwacji nakładający się na dobę (`Occupied`, §6),
  5. zawieszenia cech — **nie wpływają na sprzedawalność**, wracają osobno.

  ⚠️ Kolejność jest umową produktową, nie skutkiem kosztu zapytania. **Nie przestawiaj jej dla
  wydajności** — komunikat widziany przez wędkarza zmieniłby się przy okazji optymalizacji.
- **Kalendarz portalu (033) jest kolejnym odbiorcą tej samej prawdy przez warstwę oferty** — przez
  `SaleCalendar`, jak panel (019). Znacznik ograniczenia w wierszu portalu bierze zawieszenia cech
  wczytane RAZ na render w `SaleCalendar` (`SaleCalendarRow::$suspensions`), z przecięciem doby i wpisu
  liczonym `FishingDay::overlaps()` — nie zakłada drugiej reguły przecięcia. Zawieszenie nadal nie jest
  odmową. Powód blokady widoczny dla wędkarza: `SaleCalendarCell::$blockPublicReason` (tylko przy
  `reason_visible`).
- **Odmowa niesie PIERWSZY napotkany powód** (`SaleUnavailabilityReason`), nigdy samo „nie".
  Stanowisko wycofane ORAZ poza sezonem raportuje stan stanowiska, bo ten nie zmieni się jutro.
- **Enum powodów jest JEDEN dla całej sprzedaży.** Nowy warunek dokłada wartość do
  `SaleUnavailabilityReason`, nie zakłada własnego słownika komunikatów.
- **Zawieszenie cechy nie jest odmową sprzedaży.** Stanowisko z zawieszonym pomostem nadal się
  sprzedaje — tylko bez pomostu. `suspendedAttributes()` jest osobnym pytaniem; nie zlewaj go
  z wynikiem odmowy.
- **Dostępność wylicza się z rekordów przy każdym pytaniu — nie ma kolumny, która by ją
  buforowała.** Bufor, gdyby był kiedyś potrzebny, jest nową decyzją z własnym uzasadnieniem
  **pomiarowym**, nie rozwinięciem tej.
  ⚠️ **To nie zakazuje pamiętania ODCZYTU w obrębie jednego żądania.** Okresy sprzedaży, okresy
  całego terminu i blokady łowiska czyta się **wyłącznie przez
  [`FisheryReadCache`](../../app/Services/FisheryReadCache.php)** ([ADR-029](../adr/ADR-029-pamiec-odczytow-dostepnosci-na-zadanie.md)):
  raz na żądanie i łowisko, blokady od razu dla wszystkich stanowisk (bez N+1). Siatki tworzą usługi
  per stanowisko i per pytanie, więc pamięć w instancji powtarzała te same zapytania dziesiątki razy.
  Reguły magazynu:
  - **rejestracja `scoped`, nigdy `singleton`**, nigdy pole komponentu Livewire ani pole statyczne;
    komenda albo zadanie przetwarzające wiele łowisk czyści go między łowiskami;
  - **leniwie** — konstruktor niczego nie wczytuje, każda kolekcja osobno, przy pierwszym pytaniu; nic
    nie rozgrzewa magazynu z góry, więc strona bez pytań o dostępność nie wykonuje zapytań;
  - **zapytanie o te tabele napisane bezpośrednio w usłudze dostępności albo w siatce jest defektem**
    (wyjątek: odczyt relacji wczytanej przez wołającego dla wielu łowisk naraz, np. lista kart portalu);
  - **zajętość (sloty) nie trafia do magazynu** — ochrona przed podwójną rezerwacją nie zależy od pamięci;
  - **unieważnianie**: zdarzenia `SalePeriod`, `WholeTermPeriod`, `AvailabilityBlock` i modelu tabeli
    łączącej `AvailabilityBlockPosition` (`using()` po obu stronach relacji — `attach`/`detach`/`sync`
    z każdego miejsca, także z formularza Filamenta). ⚠️ Masowe `query()->update()`/`delete()`
    i `DB::table()` na tych tabelach omijają zdarzenia — wołaj wtedy `FisheryReadCache::forget()` jawnie;
  - zapamiętywanie **między** żądaniami nadal wymaga osobnej decyzji pomiarowej — magazyn jest jej
    docelowym miejscem, nie zgodą na nią.

  Odczyty żyjące tylko w instancji zostały tam, gdzie dotyczą jednego stanowiska (sloty w
  `PositionAvailability`). **`FishingDayCalendar` i `PositionAvailability` nie są klasami `readonly`**
  — instancja żyje tyle, co jedno pytanie, więc nie trzymaj jej dłużej w polu innego obiektu.

---

## 3. Blokady i ograniczenia — jeden wpis ze skutkiem

- **Blokada sprzedaży i zawieszenie cechy to JEDEN byt** (`AvailabilityBlock`) o identycznym
  kształcie: zbiór stanowisk, zakres dat, powód, widoczność powodu. Różni je wyłącznie `effect`.
  Nie rozdzielaj ich na dwa modele — dublowałoby to politykę, zasób i formularz.
- ⚠️ **Zbiór stanowisk jest ZMATERIALIZOWANY** w `availability_block_position`, także przy wyborze
  „całe łowisko". `selection_kind` i `selection_label` mówią wyłącznie, JAK zbiór wybrano, i **nie
  są rozwiązywane przy odczycie** — zmiana cechy na stanowisku nie wciąga go do blokady ani z niej
  nie wypycha. Kryterium podpowiada, lista przesądza.
  - Skutek, o którym panel MUSI mówić: **stanowisko założone później nie wchodzi do istniejącej
    blokady całościowej**. `CreatePosition` ostrzega przy zapisie, wskazując wpisy, które go nie
    obejmują.
  - Przeliczenie kryterium na listę ma jeden dom:
    [`AvailabilityBlockSelectionResolver`](../../app/Services/AvailabilityBlockSelectionResolver.php).
- ⚠️ **Opcje zależne od cech znikają, dopóki słownik nie ma ani jednej cechy typu `flag`** —
  skutek „zawieszenie cechy" i kryterium „stanowiska z cechą". Przy pustym słowniku obie są
  ślepą uliczką: pierwszej nie przepuści `AvailabilityBlockEffectMatchesAttribute`, druga zawsze
  daje pusty zbiór, którego nie przepuści `PositionsBelongToFishery`. Cecha typu liczba albo
  wybór z listy ich **nie odblokowuje** — zawiesić da się tylko flagę.
  - Pusty słownik jest stanem DOMYŚLNYM: `DatabaseSeeder` sieje `State`, `FishingMethod`
    i `Currency`, ale nie cechy.
  - **Wpis, który już zawiesza cechę, zachowuje swoją opcję** także po opróżnieniu słownika —
    inaczej edycja dat albo powodu po cichu gubiłaby skutek wpisu. Bramka pyta więc o `$record`,
    nie o stan pola.
- **Zawiesić można wyłącznie cechę typu `flag`** — zawiesza się to, co stanowisko MA albo czego
  NIE MA. Zawieszenie liczby albo wyboru z listy byłoby **nadpisaniem**, czyli innym pojęciem.
  Pilnuje tego `app/Rules/AvailabilityBlockEffectMatchesAttribute`.
- **Zawieszenie nie zmienia wartości cechy na stanowisku.** Po upływie okresu wszystko wraca samo,
  bez żadnej operacji — to warunek, bez którego ograniczenie byłoby nieodwracalne.
- **Puste `ends_on` znaczy „do odwołania".** **`starts_on` i `ends_on` to pierwsza i ostatnia DOBA wpisu, jak
  w rezerwacji** ([ADR-010](../adr/ADR-010-doba-wedkarska-jako-przedzial-czasu.md), aktualizacja 11.10). Okno w momentach
  to początek doby z `starts_on` → koniec doby z `ends_on`, a przełom dnia wypada o godzinie doby, nie o północy. Okno
  ma jeden dom: `FishingDayCalendar::nightsWindow()`. Korzystają z niego dostępność (`PositionAvailability`),
  podpowiedzi siatki (`SaleCalendar`), kolizje z rezerwacjami (`ConfigurationCollisionService`) i podpowiedź
  godzin w formularzu blokady (`AvailabilityBlockResource`). Przecięcie z dobą
  liczy `FishingDay::overlaps()`. Blokada 12.06 to więc dokładnie doba 12.06, a rezerwacja kończąca się w chwili
  startu blokady z nią nie koliduje. ⚠️ Nie wracaj do okna od północy: blokada wycinała wtedy także dobę
  poprzednią i kolidowała z wyjazdem w dniu „od".
- ⚠️ **Zbiór jest niepusty i w całości z łowiska wpisu** — pilnuje tego
  `app/Rules/PositionsBelongToFishery`, a nie samo zawężenie opcji w formularzu. Identyfikatory
  z wyboru wielokrotnego przychodzą od klienta (`autoryzacja.md` §4).
- **Klucz obcy do łowiska jest WYMAGANY z kaskadą** — jak `sale_periods` i `position_groups`.
  Wpis nie ma wartości historycznej ani ścieżki dostępu poza łowiskiem.
- **Blokada nie unieważnia sprzedanej rezerwacji sama z siebie.** Kolizja wymaga jawnej decyzji
  operatora — „anuluj z pełnym zwrotem" albo „zostaw"
  ([ADR-027](../adr/ADR-027-kolizje-konfiguracji-z-rezerwacjami.md)). Zapis blokady kolidującej z rezerwacją
  idzie przez ekran decyzji — mechanizm w [`rezerwacje.md`](rezerwacje.md) §4. Rezerwacja operatora na
  zablokowanym stanowisku jest dozwolona jako wyjątek z powodem (§6).

---

## 4. Pobyt, spoiwo dób i reguły sprzedaży

Zadanie źródłowe: 017. Uzasadnienie i odrzucone warianty:
[ADR-013](../adr/ADR-013-warstwa-regul-pobytu-i-spoiwo-dob.md).

- **Pobyt** to ciągły zakres dób na JEDNYM stanowisku, opisany dobą rozpoczęcia i liczbą dób.
  Reguły z tego rozdziału dotyczą **ciągu dób** i nie dają się wyrazić jako własność żadnej
  z nich osobno.
- ⚠️ **Na pytanie „czy ten pobyt wolno kupić — i dlaczego nie" odpowiada WYŁĄCZNIE
  [`StaySellability`](../../app/Services/StaySellability.php).** Klasa **komponuje**
  `PositionAvailability`, nie zastępuje jej ani nie powtarza jej warunków. Granica jest ta sama
  co między `FishingDayCalendar` a `PositionAvailability`:

  | Pytasz o | Wołasz |
  |---|---|
  | doby sezonu, bez stanowiska | `FishingDayCalendar` |
  | jedną dobę na stanowisku | `PositionAvailability` |
  | ciąg dób kupowany razem | `StaySellability::verdict()` |
  | czy doba SAMA nadaje się do pobytu (zaznaczanie zakresu) | `StaySellability::nightVerdict()` |
  | **ile ten pobyt kosztuje** | `StayPricing` ([`cennik.md`](cennik.md)) |
  | **czy pobyt jest w ofercie** | `StayOffer` ([`cennik.md`](cennik.md) §5) |
  | **jakie usługi ma stanowisko** | `PositionServices` (§5) |

  ⚠️ **`StaySellability` NIE jest już bezpośrednim wejściem dla cennika, kalendarza ani portalu** —
  zostaje jedynym źródłem prawdy o **sprzedawalności pobytu**, a wołającym jest warstwa oferty
  (ADR-015). Decyzja ADR-013 zostaje w mocy; zmieniła się wyłącznie lista wołających.

  ⚠️ **Pytania o jedną dobę nie zastępuj `verdict()` o pobyt jednodobowy.** Kroki werdyktu zapadają
  w ustalonej kolejności, więc przy `min_nights` ≥ 2 albo dobie w pakiecie odmowa długości i spoiwa
  ZASŁANIA horyzont sprzedaży — doba poza horyzontem wygląda wtedy na „odmowę dotyczącą pobytu".
  `nightVerdict()` odpowiada wyłącznie warunkami o jednej dobie (dostępność, horyzont z wyjątkiem
  otwartej przedsprzedaży); woła go warstwa oferty (`StayOffer::nightCanJoinStay()`, która dokłada
  cenę doby). Podział „doba czy pobyt" nie jest cechą powodu odmowy — nie odtwarzaj go metodą
  na `SaleUnavailabilityReason`.

- ⚠️ **Brak reguły pobytu znaczy BRAK OGRANICZENIA** — odwrotnie niż przy okresach sprzedaży,
  gdzie brak wpisu jest odmową (§1). Asymetria jest zamierzona: okres sprzedaży mówi, co
  **wolno**, a reguła pobytu, czego **nie wolno**. Intuicja podpowiada tu spójność, której nie ma,
  więc nie „poprawiaj" jednej strony pod drugą.

### Spoiwo dób

- **Weekend i święto to JEDNA mechanika o dwóch regułach powtarzania**, nie dwa mechanizmy:
  doby, które idą wyłącznie razem — **cyklicznie** (`fisheries.weekend_days`) albo
  **jednorazowo** (`whole_term_periods`). Nie rozdzielaj ich: objęcie w całości, przycinanie,
  zlewanie i kształt odmowy są wspólne, a druga kopia tej mechaniki rozjechałaby się bez sygnału.
- *Instancja pakietu* to **maksymalny ciąg kolejnych dób** spiętych spoiwem. **Nic nie jest
  zmaterializowane** — instancje liczą się w chwili pytania.
- **Pobyt przecinający instancję musi ją objąć W CAŁOŚCI.** Kupno samej soboty z weekendu pt–sob
  jest odmową; kupno pakietu wraz z dobami przed nim i po nim jest dozwolone.
- ⚠️ **`weekend_days` to zbiór DÓB, nie dni.** Wartości to dni ISO-8601 (1 = poniedziałek)
  **rozpoczęcia dób**, więc weekend „od piątku 15:00 do niedzieli 15:00" to `{5, 6}`, a **nie**
  `{5, 6, 7}`. Doba `nd 15:00 → pon 15:00` leży **poza** weekendem i sprzedaje się jak zwykły
  dzień — potwierdzone przez łowisko (pytanie 7a). Walidacja zbioru
  (`app/Rules/WeekendDaysAreContiguous`): ciąg **cykliczny** (`{7, 1}` jest poprawne), co najmniej
  dwie doby, nie wszystkie siedem.
- **Instancję PRZYCINA się do dób sprzedawalnych.** Blokada w sobotę wycina dobę sob→nd, więc
  piątek sprzedaje się sam — tej soboty i tak nie ma. Wariant „pakiet z niesprzedawalną dobą jest
  cały niesprzedawalny" jest odrzucony: blokada soboty wyłączałaby cicho piątek.
- **Nachodzące pakiety ZLEWAJĄ się** — spoiwo jest przechodnie. Święto śr–pt nachodzące na weekend
  pt–sob daje jeden pakiet śr–sob (4 doby). **Nie ma walidacji nienachodzenia**: nachodzenie jest
  stanem poprawnym, nie błędem zapisu. Skutek jest niewidoczny w formularzu — pokazuje go kalendarz
  podglądowy (019).

### Zwolnienie z minimum długości

- **Pobyt obejmujący pakiet, w którym jest doba święta, NIE PODLEGA `min_nights`.** Zwolnienie jest
  **zero-jedynkowe** i należy do **pakietu**, nie do samego święta. `max_nights` obowiązuje dalej —
  „spoiwo tylko zaostrza, święto może łagodzić".
- **Pakiet czysto weekendowy nie zwalnia z niczego.**
- ⚠️ **Nie zapisuj tego jako „obniżenie minimum do długości pakietu".** Oba zapisy dają ten sam
  wynik, bo pobyt dochodzący do sprawdzenia długości **już** obejmuje każdy dotknięty pakiet
  w całości, więc nigdy nie jest od niego krótszy. Wersja z arytmetyką sugeruje obliczenie, którego
  nie ma i które nigdy nie zmienia werdyktu.
- **Wynik jest monotoniczny** i o to chodziło: przy `min_nights = 5` i trzydobowym święcie
  przechodzą pobyty 3-, 4-, 5- i 6-dobowe. Zwolnienie „tylko dla pobytu **równego** świętu" dałoby
  ciąg „3 przechodzi, 4 odmowa, 5 przechodzi".
- ⚠️ **Weekend zlany ze świętem jest zwolniony razem z pakietem**, a **pakiet przycięty do jednej
  doby zwolnienie zachowuje.** Oba skutki są zamierzone. Odwrócenie pierwszego znaczyłoby, że samo
  dołożenie reguły weekendu czyni święto niekupowalnym.

### Kolejność sprawdzania

⚠️ Stała, wyrażająca **trwałość przyczyny** — to samo kryterium, którym ADR-012 uporządkował
warunki wewnątrz dostępności. **Nie przestawiaj jej dla wydajności**, bo zmienia komunikat widziany
przez wędkarza:

1. **dostępność każdej doby** pobytu (przez `PositionAvailability`),
2. **spoiwo** — objęcie instancji w całości,
3. **długość** — `min_nights` / `max_nights`,
4. **horyzont**, a w jego obrębie **minimum przedsprzedaży**.

Skutek praktyczny wart zapamiętania: przy zlanym pakiecie krótszy pobyt odpada jako **przerwany
pakiet**, a nie „za krótki" — tylko pierwszy komunikat mówi, co zrobić.

### Horyzont i przedsprzedaż

- **Horyzont liczy się od dzisiejszego dnia w strefie łowiska do dnia rozpoczęcia doby** i obejmuje
  **wszystkie** doby pobytu, nie tylko pierwszą. **Granica jest domknięta**
  (`dzień rozpoczęcia ≤ dzisiaj + sale_horizon_days`). Porównanie idzie na **datach** w strefie
  łowiska, nie na momentach — inaczej zmiana czasu przesuwałaby granicę o godzinę.
- **Przedsprzedaż jest WŁAŚCIWOŚCIĄ OKRESU SPRZEDAŻY i wyjątkiem od horyzontu — nie od okresu ani
  od dostępności.** Zakres objętych dób to z definicji zakres okresu, więc nie ma osobnej tabeli
  ani kolumn `covers_from`/`covers_to` i nie da się skonfigurować okna obejmującego doby poza
  sezonem. Okno **nie otwiera** sprzedaży w blokadzie, na stanowisku wycofanym ani na dobach
  **innego** okresu.
- **Przedsprzedaż jest WŁĄCZONA, gdy obie daty okna są wypełnione.** Nie ma kolumny-przełącznika
  i mieć jej nie ma — dwie prawdy o tym samym rozjechałyby się przy pierwszym zapisie z pominięciem
  formularza.
- ⚠️ **Minimum przedsprzedaży obowiązuje KAŻDY zakup dób okresu dokonany w oknie**, także dób
  leżących w horyzoncie: przedsprzedaż jest ofertą hurtową, nie furtką na pojedyncze doby.
  Flaga `presale_whole_terms_bypass_min_nights` (**domyślnie włączona**) zwalnia z tego minimum
  pobyt obejmujący pakiet ze świętem; weekend sam z siebie nigdy nie zwalnia.
- **Okno obejmuje CAŁE dni brzegowe** — od `presale_opens_on` od północy do `presale_closes_on`
  do końca dnia w strefie łowiska — ⚠️ inaczej niż okno blokady (§3), liczone od godziny doby do godziny
  doby. Porównywanym momentem jest
  **chwila zakupu**.

### Granice święta znaczą co innego niż granice okresu sprzedaży

⚠️ **To jest pułapka, którą najłatwiej skopiować w złą stronę**, i jedyny powód, dla którego
kolumny święta nazywają się inaczej:

| Zapis | 30.04 – 02.05 | Dlaczego |
|---|---|---|
| `sale_periods.starts_on`/`ends_on` | **2 doby** (30.04, 01.05) | `ends_on` to ostatni dzień OKNA, a doba musi zawrzeć się w nim w całości |
| `whole_term_periods.first_day_on`/`last_day_on` | **3 doby** (30.04, 01.05, 02.05) | `last_day_on` to dzień rozpoczęcia ostatniej OBJĘTEJ doby |

**Nie kopiuj logiki granic z `SalePeriod` do `WholeTermPeriod`.** Formularz pokazuje wyliczony pobyt
(„czw 30.04 15:00 → nd 3.05 15:00 · 3 doby"), żeby operator nie mylił ostatniej doby z dniem wyjazdu.

### Zapis reguł — co jest błędem, a co ostrzeżeniem

Walidacja ma jeden dom w `app/Rules/`, nie w formularzu strony — formularz jest jedną ze ścieżek
zapisu. Reguła mieszczenia się święta w sezonie **woła `FishingDayCalendar`** zamiast porównywać
daty po swojemu (§1).

- **Błędy zapisu:** `min_nights > max_nights`; okno przedsprzedaży zamykające się przed otwarciem;
  święto krótsze niż **dwie doby**; **święto, którego choć jedna doba nie mieści się w okresie
  sprzedaży** — także wtedy, gdy doba przecina granicę dwóch sąsiadujących okresów.
- ⚠️ **Na świeżym łowisku komunikat musi mówić prawdę o przyczynie.** Kalendarz odmawia każdej doby
  i przy braku godzin doby, i przy braku okresów — bez rozróżnienia operator zobaczyłby „święto poza
  sezonem" tam, gdzie problemem jest brak konfiguracji. Dlatego **bez godzin doby sekcja świąt
  i przełącznik weekendu są wyłączone**, a brak okresów sprzedaży daje **własny** komunikat.
- **Ostrzeżenia (zapis przechodzi):** okno przedsprzedaży otwierające się po starcie okresu;
  przedsprzedaż na łowisku **bez horyzontu** (okno wtedy niczego nie otwiera, a jedynie ogranicza
  sprzedaż przez `presale_min_nights`); zmiana okresu zostawiająca istniejące święto poza sezonem;
  `min_nights` większe niż długość weekendu; `max_nights` mniejsze niż długość pakietu.
  Powód, dla którego to ostrzeżenia, a nie błędy: operator porządkuje sezon w dowolnej kolejności,
  a w czasie działania ratuje go **przycinanie**.

### Odmowa pobytu

- **Sześć powodów dokłada się do `SaleUnavailabilityReason`** — enum jest JEDEN dla całej sprzedaży
  (§2). Pobyt nie dostaje własnego słownika komunikatów.
- **Odmowa wskazuje, CZEGO dotyczy** — to pole
  [`StaySellabilityVerdict`](../../app/Services/StaySellabilityVerdict.php);
  `FishingDayAvailability` zostaje nietknięte:
  - powód z poziomu doby, przepuszczony z `PositionAvailability`, niesie **dobę**, która zawiodła
    („stanowisko wycofane" bez daty nic nie mówi przy pobycie ośmiodobowym);
  - powód ze spoiwa niesie **pełny zakres pakietu** do objęcia, a nie sam zakres święta czy weekendu
    — bez tego wędkarz nie wie, ile dobrać;
  - powody o całym pobycie (za krótki, za długi, minimum przedsprzedaży) nie niosą ani jednego,
    ani drugiego.
- ⚠️ **Zlany pakiet odmawia jako „przerwane święto"**, gdy jest w nim choć jedna doba święta — nie
  jako „przerwany weekend". Święto nadaje pakietowi zwolnienie z minimum, więc jest jego cechą
  dominującą, a jego nazwa własna jest dla wędkarza rozpoznawalna. Siódmego powodu dla pakietów
  zlanych świadomie nie ma.
- **Zmiana reguł obowiązuje od daty zapisu i nie rusza tego, co sprzedane.** Ponieważ nic nie jest
  zmaterializowane, nie ma „otwartych tygodni" do migrowania.

---

## 5. Usługi dodatkowe na stanowisku

Zadanie źródłowe: 020. Jednostka rozliczenia i cena usług: [`cennik.md`](cennik.md) §7.

- ⚠️ **Na pytanie „jakie usługi ma to stanowisko w dobie (albo ciągu dób) i czy każda jest dostępna
  — a jeśli nie, to dlaczego" odpowiada WYŁĄCZNIE [`PositionServices`](../../app/Services/PositionServices.php).**
  Składa: `is_active` usługi, **zasięg**, przypięcia z `is_required`, **wymagane cechy** i **wymóg pozwolenia**. Doby bierze
  z `FishingDayCalendar`, a wpisy zawieszające cechy z `PositionAvailability::attributeSuspensions()`
  — **nie pyta o blokady sama**, bo reguła przecięcia wpisu z dobą ma jeden dom (§2, §3).
  Warstwa oferty korzysta z niego przez wycenę usług pobytu (`StayOffer::services()`,
  [`cennik.md`](cennik.md) §7).
- **Niedostępna usługa nie jest odmową sprzedaży** stanowiska ani pobytu — ma własny powód
  (`ServiceUnavailabilityReason`), nie dokłada wartości do `SaleUnavailabilityReason`.
- **Zasięg jest JAWNYM polem** (`ServiceScope`): **całe łowisko** obejmuje każde stanowisko, także
  dodane później; **wybrane stanowiska** czyta przypięcia z `additional_service_position`.
  - ⚠️ **„Wybrane stanowiska" bez przypięć = dostępna NIGDZIE**, z ostrzeżeniem w formularzu i na
    liście. Odpięcie ostatniego stanowiska nie zmienia usługi po cichu w ogólnołowiskową.
  - ⚠️ **Usługa ogólnołowiskowa nie ma przypięć, więc nie bywa obowiązkowa** (`is_required` żyje na
    przypięciu). Zmiana zasięgu na „całe łowisko" **usuwa przypięcia** — robi to hak modelu
    `AdditionalService`, więc obowiązuje także z pominięciem formularza; ślad trafia do dziennika
    zmian. Powrót na „wybrane" zaczyna od pustej listy.
  - Przypiąć da się **wyłącznie usługę „wybrane stanowiska"** — pilnuje tego `AdditionalServiceSync`
    w każdym wejściu zapisu (repeater stanowiska, akcje „Przypnij"/„Odepnij"), nie lista opcji.
- **Wymagane cechy to wyłącznie FLAGI** (`additional_service_required_attribute`). Usługa jest na
  stanowisku niedostępna, gdy brakuje **którejkolwiek**:
  - wartość „nie" **albo brak wartości** — ⚠️ trzeci stan liczy się tu jako brak (odwrotnie niż
    w filtrowaniu, gdzie nie bierze udziału): bezpieczniej nie sprzedać przyczepy tam, gdzie nikt
    nie potwierdził wjazdu;
  - **zawieszenie** cechy ograniczeniem w danej dobie — przyczyna niesie wpis, czyli powód i daty.
  - ⚠️ **Wymóg cechy usuniętej miękko ze słownika jest POMIJANY** (globalny zakres `SoftDeletes`
    w relacji), a wiersz pośredni **zostaje** — zapis usługi go nie kasuje, więc `restore()` cechy
    przywraca wymóg. Bramka zapisu przepuszcza wyłącznie istniejące flagi.
- **Wymóg pozwolenia** (`additional_service_long_term_permit`, zadanie 059): usługa z wymogiem OBOWIĄZUJĄCYM jest
  niedostępna dla pytającego, który nie ma żadnego ze wskazanych pozwoleń — powód `PermitRequired`, opis
  „wymaga pozwolenia: Open RC”. Działa przy obu zasięgach. Posiadane pozwolenia podaje się w konstruktorze
  `PositionServices` (`$heldPermitIds`) — rodzaje pozwoleń wędkarza ważnych w CAŁYM pobycie, z `PermitEntitlements`
  przez `StayOffer` (zapis i formularz rezerwacji, zadanie 064); pusto = brak (portal, wędkarz nieznany). Bez pozwolenia
  operator dobiera usługę wyjątkiem z powodem (ADR-026), kanał wędkarza wcale.
  - Odczyt pomija pozwolenia, które przestały obejmować łowisko usługi (warunek w relacji
    `AdditionalService::requiredPermits()`, wspólny ze stanowiskiem — `PermitRequirement`); wiersz zostaje.
    **Wymóg nieaktualny** (zapisany, ale pusty po tym filtrze) = usługa dla każdego, z ostrzeżeniem w formularzu
    i plakietką „Wymóg nieaktualny” na liście (`AdditionalService::hasStalePermitRequirement()`).
  - ⚠️ **Usługa z wymogiem pozwolenia nie bywa obowiązkowa** — obowiązkowa i niedostępna blokowałaby nieposiadaczowi
    stanowisko, dublując wymóg stanowiska z 058. Pilnuje tego `AdditionalServiceSync` w każdym wejściu zapisu
    (repeater zdejmuje `is_required`, `pin()` odmawia, `syncRequiredPermits()` nie dokłada wymogu usłudze
    z przypięciami obowiązkowymi), a formularze zgłaszają to regułami `ServiceCanBeRequired`
    i `PermitRequirementWithoutRequiredPins`.
- **`available_count` to liczba egzemplarzy dostępnych w KAŻDEJ dobie**; egzemplarz wzięty do pobytu
  jest zajęty w każdej jego dobie, przy obu jednostkach. `null` = bez limitu. Przełącznika „limit
  globalny" nie ma i mieć nie ma — pula globalna nie odpowiada na pytanie „czy w tę dobę jest wolna
  łódka". **Ile egzemplarzy zostało, liczy wyłącznie
  [`ServiceStock`](../../app/Services/ServiceStock.php)** — limit minus największa suma zajętych
  egzemplarzy w którejkolwiek dobie zakresu (`reservation_service_items`). Publiczny widok bez zajętości
  (`StayOffer` z `includeOccupancy = false`) dostaje sam limit (`ServiceStock::limit()`); zapis rezerwacji
  liczy zawsze z zajętością, pod blokadą wiersza usługi (§6).
- **Usługi, przypięcia i wartości cech wczytuje się RAZ na instancję**, dla wszystkich stanowisk
  łowiska — to odczyt w obrębie jednego pytania, nie bufor werdyktu (§2).

---

## 6. Zajętość i jedna ścieżka zapisu rezerwacji

Zadanie źródłowe: 039. Uzasadnienia: [ADR-025](../adr/ADR-025-zajetosc-stanowiska-jako-sloty-przedzialowe.md),
[ADR-026](../adr/ADR-026-zamrozenie-warunkow-rezerwacji.md),
[ADR-027](../adr/ADR-027-kolizje-konfiguracji-z-rezerwacjami.md) pkt 7.

- **Zajętość to sloty `[starts_at, ends_at)` w UTC** (`reservation_slots`), po jednym na dobę pobytu,
  typ `fishing_day`, albo jeden na dniówkę, typ `day_ticket` (godziny dnia; wejściówka slotu nie ma —
  [`dniowki.md`](dniowki.md) §1). Kolizja to **nakładanie** (`FishingDay::overlaps()`, `DaySaleWindow::overlaps()`) niezależnie od typu slotu —
  przyleganie 13–15 / 15–17 jest dozwolone, częściowe nakładanie 13–15 / 14–16 nie.
  ⚠️ Kolumny momentów rezerwacji czyta i pisze rzut `App\Casts\UtcDateTime` — strefą aplikacji jest
  `Europe/Warsaw`, a wbudowany rzut `datetime` przesunąłby moment o różnicę stref.
- **Wiersz zajętości należy do rezerwacji ALBO do pozycji zamówienia** (zadanie 074, ADR-036): slot i egzemplarz
  usługi z `order_item_id` to czasowa blokada zakupu online z terminem `hold_expires_at`. Blokada po terminie nie
  zajmuje niczego — **każdy odczyt tych tabel filtruje przez `live()` / `isLive()`** (trait
  `OccupiesForReservationOrOrder`), a wykluczenie własnej rezerwacji idzie przez `exceptReservation()`, nie przez
  `reservation_id != …` (porównanie z `NULL` zgubiłoby blokady). Reguły blokady: [`zakup-online.md`](zakup-online.md) §2–§3.
- **`PositionAvailability` zna zajętość dwojako:** jako czwarty powód w łańcuchu (`Occupied` dla rezerwacji,
  `HeldByOnlineOrder` dla blokady zakupu online — `occupancyReason()`, rezerwacja ma pierwszeństwo;
  `SaleUnavailabilityReason::isOccupancy()` łączy oba) i jako osobne pytanie `isOccupied()`. ⚠️ Łańcuch niesie tylko pierwszy powód, więc na stanowisku wycofanym
  albo zablokowanym zajętości nie zgłosi — **ścieżka zapisu pyta o nią wprost**, zanim zapyta o ofertę.
  Sloty stanowiska wczytuje się raz na instancję (odczyt w obrębie pytania, §2).
- ⚠️ **Wszystkie zapisy slotów, egzemplarzy usług i warunków idą przez
  [`ReservationBooking`](../../app/Services/Booking/ReservationBooking.php)** (`book()`, `rebook()`, `confirm()`,
  `cancel()`, `expire()`): transakcja → `lockForUpdate` na wierszu stanowiska (przy zmianie stanowiska
  na obu, rosnąco po id) → **wyczyszczenie odczytów łowiska w `FisheryReadCache`** (siatka w tym samym
  żądaniu mogła je wczytać przed blokadą wiersza; ADR-029) → NOWA instancja dostępności → zapis. Zapis gdzie indziej jest defektem;
  pilnuje tego `tests/Unit/ReservationWritePathTest.php`. Jedyny drugi pisarz to `Booking\StayHold` — wiersze blokady
  zamówienia; wygasłe usuwa pod blokadą wiersza stanowiska (`purgeExpired()` w `lockedPosition()`), zanim zapis
  zapyta o zajętość. Reguły pobytu dla zamówienia sprawdza ta sama klasa: `ReservationBooking::hold()` (kroki 1–7
  wspólne z `write()` w `prepare()`), wołana wewnątrz transakcji `OrderPlacement`; czwarty argument niesie rodzaje
  pozwoleń kupowanych w tym samym zamówieniu (krok 4a liczy je jak posiadane). Opłacone zamówienie zapisuje
  `ReservationBooking::fulfil()` — rezerwacja z migawki pozycji, sloty przejęte przez `StayHold::takeOver()`, **bez
  kroków 1–7 i bez wyceny** ([`zakup-online.md`](zakup-online.md) §4); woła ją wyłącznie realizator pozycji, wewnątrz
  transakcji `OrderFulfilment`. **Dzień** (dniówka, wejściówka) zapisuje ta sama klasa — `bookDay()` i `holdDay()` —
  a kroki i zapis wykonuje wydzielony `Booking\DayBooking` w jej transakcji i z jej obsługą odmowy; to jedyny
  trzeci plik dopuszczony przez `ReservationWritePathTest` ([`dniowki.md`](dniowki.md) §5). `unique(position_id, starts_at)` w bazie to
  siatka bezpieczeństwa, nie gwarancja — MySQL nie ma ograniczenia wykluczającego przedziały.
- ⚠️ **Transakcje zapisu rezerwacji i pozwoleń biegną w READ COMMITTED** (`App\Services\WriteTransaction`).
  Wzorzec „blokada wiersza → ponowne liczenie" (limit pozwolenia, egzemplarze usług, zajętość) wymaga, żeby odczyt PO
  blokadzie widział zapisy zatwierdzone przez poprzedniego posiadacza blokady; w domyślnym REPEATABLE READ zwykły odczyt
  widzi migawkę sprzed blokady. Nie wracaj do odczytów blokujących (`sharedLock()`) zamiast tego — blokady luk na
  indeksie zakleszczają się z zapisami bez pozwolenia. Nowa ścieżka zapisu z blokadą wiersza otwiera transakcję przez
  `WriteTransaction::run()`, nie `DB::transaction()` (dla `app/Services/Booking`, `app/Services/Permits`
  i `app/Services/Orders` pilnuje tego `tests/Unit/WriteTransactionTest.php`). ⚠️ Nie owijaj wywołań `ReservationBooking` ani `PermitSale` własnym
  `DB::transaction()` — poziom izolacji ustawia się tylko przed transakcją najwyższego poziomu, więc zapis w środku
  cudzej transakcji biegłby w REPEATABLE READ.
- ⚠️ **Ścieżka zapisu żyje w `app/Services/Booking/`; zapisy, blokady i odmowy wyłącznie w
  `ReservationBooking`** (dla dnia — w jego części `DayBooking`). Decyzje kroków zapisu podejmują klasy bez efektów ubocznych: `BookingPricing`
  (oferta z wyjątkami, cena uzgodniona), `BookingServiceCheck` (usługi niedostępne; limit egzemplarzy
  sprawdza `ReservationBooking` pod blokadą) i `BookingExceptions` — **jedyny dom reguły wyjątków
  operatora** (co przechodzi z poprzednich warunków, kiedy potrzebny jest powód, kiedy dopisać nowy).
  Klasy decyzyjne **nie rzucają `BookingRefused`**: odmowę zwracają jako `BookingOutcome`, a sukces jako
  obiekt wyniku, który niesie wyłącznie dane sukcesu (`BookingPricingResult`, `BookingServiceCheckResult`).
  Odmowę zamienia na wycofanie transakcji `ReservationBooking::write()`, więc każde wyjście z zapisu widać
  w jednej metodzie (zadanie 061).
- **Krok 4a — pozwolenie (zadanie 064)**, po pojemności, przed ofertą: blokada wierszy pozwoleń-kandydatów, potem
  `PermitEntitlements` (status posiadacza, wymóg stanowiska, limity) i decyzja `BookingPermit` (odmowa albo wyjątek
  z powodem). Oferta dostaje wynik jako parametr — `Holder` albo `Unverified` i rodzaje dla wymogu usług — więc wymogu
  nie sprawdza drugi raz. Reguły: [`pozwolenia-wedkarzy.md`](pozwolenia-wedkarzy.md) §6.
- **Zmiana, która zostawia cenę** (`BookingChange::keepsPrice()` — stanowisko, termin, doby, skład i usługi bez zmian,
  porównane z wyceną usług z obowiązkowymi): krok 4a nie zapada drugi raz — pozwolenie, status posiadacza i wyjątki
  `Permit` idą z poprzednich warunków (`BookingPermitResult::kept()`), a cena i rozbicie zostają zamrożone. Dlatego
  wycena usług powstaje przed krokiem 4a (zależy tylko od rodzajów pozwoleń); sprawdzenie usług zostaje krokiem 7.
  Formularz edycji pyta TĘ SAMĄ funkcję (`BookingChange::keepsPriceOf()` w `ReservationFormQuote::for()`, z usługami
  po wycenie, czyli z obowiązkowymi): pokazuje pozwolenie z warunków, nie zgłasza odmowy z pozwolenia i nie pyta
  o powód wyjątku od niej. ⚠️ Nie wracaj do osobnego porównania w formularzu (np. przez `priceDriversChanged()`) —
  żądane ilości usług różnią się od wyceny, więc przy usłudze obowiązkowej formularz i zapis by się rozjechały.
- **Termin trzymany przez zakup online jest odmową bez wyjątku operatora** (`BookingOccupancy::refusal()`): powód
  `HeldByOnlineOrder` z godziną zwolnienia w `BookingOutcome::$heldUntil` — operator nie zwalnia i nie nadpisuje blokady.
- **Konflikt jest odmową z powodem (`BookingOutcome`), nie błędem.** Odmowa wewnątrz transakcji wycofuje
  wszystko — także sloty zwolnione na początku `rebook()`.
- **Zajętości nie omija nikt.** Kanał operatora i admina (`ReservationSource::allowsExceptions()`) może
  zapisać rezerwację wbrew odmowie sprzedaży (sezon, reguły pobytu, wycofane stanowisko, blokada) —
  wyłącznie z powodem, jako wyjątek w `reservation_terms.exceptions` (rodzaj, reguła, doba, powód, kto,
  kiedy). Zapisuje się pierwszy powód odmowy. Kanał wędkarza (`Online`, etap 4) nie zapisuje wyjątków nigdy.
- **Pojemność stanowiska jest walidacją składu** (`BookingProblem::CapacityExceeded`), nie zajętością — jedna reguła
  dla pobytu i dniówki (`BookingCapacity`); stan nowej rezerwacji (oczekująca z terminem potwierdzenia, inaczej
  potwierdzona) — `BookingStatus::initial()`.
  **Usługi z limitem** sprawdza się pod blokadą wiersza usługi, po jej założeniu (`ServiceStock`) — egzemplarze
  trzymane przez zakupy online w toku liczą się do limitu, także przy zmianie innej rezerwacji.
- **Zwolnienie zasobu usuwa sloty i egzemplarze usług**; rezerwacja i warunki zostają. Dlatego przedział
  pobytu (`starts_at`, `ends_at`, `first_night_on`, `nights`) jest powtórzony na rezerwacji — historia
  pokazuje termin anulowanej rezerwacji bez slotów.
- **Tryb bez zajętości — wyłącznie dla portalu z wyłączoną publiczną dostępnością** (zadanie 046):
  `PositionAvailability`, `StaySellability`, `StayOffer` i `SaleCalendar::grid()` przyjmują
  `includeOccupancy: false`, a wtedy łańcuch nie zgłasza `Occupied`. ⚠️ Ścieżka zapisu i panel zawsze liczą
  zajętość (wartość domyślna); nie przekazuj `false` nigdzie poza `PortalCalendar`.
- **Kalendarze pokazują zajętość z tego samego źródła:** warstwa „Oferta" (019) — powód `Occupied`
  jako krótka etykieta „zajęte"; warstwa „Rezerwacje" (042) — `isOccupied()`/`isBlocked()` na komórkach,
  paski blokad z `saleBlocksOn()` ([`rezerwacje.md`](rezerwacje.md) §2). Wołający pytający o wiele stanowisk
  wczytuje z góry sloty (relacja `reservationSlots`, którą `PositionAvailability` wtedy czyta); blokady
  `PositionAvailability` bierze z `FisheryReadCache` (§2) — bez zapytań per stanowisko.
- ⚠️ **Sloty wczytane z góry wyłącznie od okna widoku w przód** (zadanie 047, G1): `SaleCalendar` od dnia
  przed pierwszą dobą okna (doba zaczęta dzień wcześniej przecina okno), `ReservationCalendar` od północy
  pierwszego dnia okna (jego pierwsza połowa należy do doby sprzed okna) — wiersz nie rośnie z historią rezerwacji. Przy `includeOccupancy: false` sloty nie są
  wczytywane wcale. Kto pyta o doby PRZED oknem, nie może polegać na tej relacji.
- **Kolizja zmiany konfiguracji z rezerwacjami ma jedną regułę — `ConfigurationCollisionService::affected()`**
  (ADR-027). Skrót „Zablokuj…" kalendarza i usuwanie stanowiska pytają ją przez `CollisionGate`; własna reguła
  nakładania w skrócie byłaby drugim źródłem prawdy (zadanie 047, A9/F1).
- **„W toku" nie jest stanem** (`ReservationStatus`: `pending`, `confirmed`, `cancelled`, `expired`) —
  wylicza się z przedziału i chwili pytania (`Reservation::isInProgress()`).
- **Relacja z wędkarzem** (`fishery_anglers`, ADR-024): zapis operatora wiąże rezerwację z relacją
  znalezioną po znormalizowanym adresie e-mail w TYM łowisku albo tworzy nową; telefon nie łączy relacji.
  Dane operatora poprawiają tylko relację niepowiązaną — do `users` operator nie pisze.
