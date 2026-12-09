# Konwencje: rezerwacje — ekrany operatora i przepływy wędkarza

Obowiązuje przy zmianach w `app/Filament/Resources/ReservationResource/**`,
`app/Filament/Resources/ReservationResource.php`, `FisheryResource\Pages\ManageReservations`,
warstwie „Rezerwacje" kalendarza, `app/Services/Reservation*` i w mailach o rezerwacjach. Ścieżka
zapisu (`app/Services/Booking/**`) należy do [`dostepnosc.md`](dostepnosc.md) §6.

⚠️ **Rdzeń — model, sloty, jedna ścieżka zapisu `ReservationBooking`, zamrożone warunki — opisuje
[`dostepnosc.md`](dostepnosc.md) §6** (oś „czy wolno sprzedać") i [`cennik.md`](cennik.md) (warunki
i zwrot). Ten plik niesie reguły EKRANÓW i PRZEPŁYWÓW, które na tym rdzeniu stoją.

Zadania źródłowe: 041, 042, 043, 044, 045, 047, 048, 049, 063, 067. Decyzje: ADR-024…028, ADR-034.

---

## 1. Lista, formularz i szczegóły (zadanie 041)

- **„Rezerwacje" (`ManageReservations`) stoją w grupie „Obsługa" sub-nawigacji ZARAZ ZA „Kalendarzem"** — z kalendarza
  się je zakłada (042); układ grup — `panel-wlasciciela.md` §2. Strona to `ManageRelatedRecords` po relacji `reservations`, tabela deleguje do
  `ReservationResource::table()`, zakładki: „Bieżące i nadchodzące" (domyślna) i „Wszystkie".
- **„Do kontaktu" to osobna pozycja grupy „Obsługa", za „Pozwoleniami wędkarzy" — WSPÓLNA kolejka rezerwacji i pozwoleń
  wędkarzy** (`ManageToContact`, zadanie 062, R5) z kolumną typu i akcją „Oznacz jako załatwione". Tabela na danych
  własnych (`Table::records()`), bo łączy dwa modele: ⚠️ Filament nie zawęża takich wierszy ani nie pyta polityk, więc
  wiersze biorą się wyłącznie z relacji łowiska strony, a akcja pobiera rekord ponownie z tej relacji po kluczu wiersza
  (`reservation-12`, `permit-7` — dana od klienta) i pyta `update` na nim. Każdy typ wierszy tylko dla tego, kto może
  przeglądać jego listę (`viewAny` na `Reservation` / `PermitPurchase`) — wiersze niosą dane kontaktowe wędkarzy,
  a dostęp do łowiska to za mało. Plakietka liczy obie kolejki razem.
- **Tabela rezerwacji jest zwarta** (`ReservationResource::table()`): w kolumnie wędkarza ikona i podpis stanu danych oraz
  telefon, status z płatnością pod spodem, „Utworzył" domyślnie ukryte. Wszystkie akcje wiersza to jedno menu (`ActionGroup`; pozycja
  akcji po lewej to globalna reguła paneli, `panel-wlasciciela.md` §2), widoczne bez przewijania; kliknięcie wiersza otwiera szczegóły. Nie dokładaj kolumn — łącz w komórki.
- **Plakietka** = niepotwierdzone, którym termin potwierdzenia mija w ciągu 24 h (`Reservation::expiringWithin()`);
  liczona w `badgeFor()` z rekordu sub-nawigacji. „Do kontaktu" ma własną plakietkę na swojej pozycji.
- **`ReservationResource` jest zasobem podrzędnym łowiska bez pozycji w głównej nawigacji** — istnieje,
  bo polityka odpowiada zasobowi (`autoryzacja.md` §5). Strony: samodzielna lista (`?fishery=`, deep-link),
  **formularz C jako PEŁNA strona** (`CreateReservation`, `Grid` + `Section`, parametry `position`, `from`,
  `nights` z adresu) i **szczegóły D** (`ViewReservation`, infolista z zamrożonymi warunkami i historią
  z kanału `reservations`). Panel właściciela rejestruje zasób jawnie w `OwnerPanelProvider`.
- ⚠️ **Formularz C zapisuje przez `ReservationBooking`, nie `Model::create()`** — `handleRecordCreation()`
  woła serwis, a odmowa wraca powiadomieniem i `halt()` (formularz zostaje). Stanowisko, relacja wędkarza
  i łowisko przychodzą od klienta, więc przechodzą przez zawężenie do łowiska (`forceVerifiedFishery()`,
  zapytania z `where('fishery_id', …)`).
- **Pola formularza rezerwacji buduje JEDNA klasa — [`ReservationFormSchema`](../../app/Filament/Resources/ReservationResource/ReservationFormSchema.php)**:
  `full()` dla C i pełnej edycji, `quick()` dla krótkiego formularza kalendarza i szybkiej edycji. Zapis z każdego
  z nich idzie przez `ReservationFormSubmission` (`book()` / `update()`).
- ⚠️ **Łowisko pól reaktywnych nie pochodzi z pola `Hidden`.** Formularz C rozwiązuje je przez
  `FisheryAccess::findFishery()` (zawężone), edycja i kalendarz — z rekordu po stronie serwera. Podmieniony
  `fishery_id` daje puste opcje stanowisk, usług i wędkarzy, a nie cudze dane (047, D1).
- **Podgląd oferty** ([`ReservationFormQuote`](../../app/Filament/Resources/ReservationResource/ReservationFormQuote.php))
  pyta wyłącznie warstwę oferty i pokazuje cenę z rozbiciem z `StayPriceExplanation` (`cennik.md` §5).
  **Pole powodu wyjątku od reguł pojawia się wyłącznie przy odmowie oferty, którą wolno przekroczyć**
  (reguła sprzedaży, blokada, wycofanie), razem z listą naruszonych reguł — wtedy jest wymagane. Zajętość to
  twarda odmowa bez pola; brak ceny zastępuje cena uzgodniona. Przy edycji podgląd pomija własne sloty rezerwacji.
  **Wycena liczy się RAZ na stan formularza** (pamięć w `ReservationFormSchema::offerFields()`, żyje jedno żądanie):
  podgląd ceny oraz widoczność i wymagalność pól powodów pytają o nią kilka razy, a każda wycena to cennik, usługi,
  sloty i cechy — bez pamięci formularz wyceniał pobyt kilkakrotnie na każde odświeżenie (051).
- **Usługa niedostępna dla stanowiska albo terminu jest widoczna z ostrzeżeniem przed zapisem** (przyczyny
  z `StayServiceLine::warnings()`). Nieoferowana na stanowisku, bez wymaganej (lub z zawieszoną) cechy albo
  wymagająca pozwolenia, którego wędkarz nie ma (059; do 4.2 — każdy) —
  operator i admin zapisują ją jako wyjątek z powodem (pole pojawia się tylko wtedy). **Brak wolnych
  egzemplarzy nie ma wyjątku** — formularz ostrzega, zapis odmawia (`cennik.md` §7).
- **Edycja rezerwacji ma dwa wejścia** (lista, szczegóły, popover kalendarza): **„Szybka edycja"** — modal
  z krótkim formularzem jak „Zarezerwuj…", i **„Pełna edycja"** — strona `EditReservation` z formularzem jak C
  (usługi, cena uzgodniona i zapisane wyjątki widoczne). Trzeciego formularza edycji nie ma.
- ⚠️ **Edycja nie gubi zamrożonych warunków** (047, C2): zmiana samego kontaktu albo notatki idzie przez
  `ReservationBooking::updateContact()` i warunków nie dotyka; zmiana terminu, stanowiska, składu, usług albo
  ceny idzie przez `rebook()` z powodem zmiany (`ReservationFormSchema::priceDriversChanged()` rozstrzyga, która
  ścieżka). `rebook()` startuje od istniejących wyjątków: wyjątek od tej samej reguły nie wymaga nowego powodu,
  „zostaw" z `block_id` i zwroty zostają zawsze, polityka zwrotu, wersje dokumentów i kontakt z chwili
  rezerwacji są zamrożone, a cena przelicza się tylko przy zmianie tego, co ją kształtuje. Kontakt zmienia się
  w tej samej transakcji co termin; adres zajęty przez inną relację łowiska to komunikat (`EmailTaken`).
  Pusta notatka czyści notatkę.
- **Typy rezerwacji (zadanie 084):** pobyt w dobach, dniówka i wejściówka — jeden model, kolumna `kind`
  (`ReservationKind`); wejściówka nie ma stanowiska (`position_id` = `null`). Ekrany i maile czytające rezerwację znoszą
  oba typy dnia — pilnuje tego dymny test `DayReservationViewsSmokeTest` (lista, „Do kontaktu", szczegóły, kalendarz,
  „Moje rezerwacje", maile); termin dnia opisuje `Reservation::stayLabel()` / `StayDescription` („pt 11.12.2026 od 5:00
  do 22:00 · Dniówka"). Zapis, oferta i licznik wejściówek (`DayPassCounter`) — [`dniowki.md`](dniowki.md).
  ⚠️ Zmiana warunków dniówki i wejściówki nie ma jeszcze ścieżki: `rebook()` odrzuca rezerwację dnia (`BookingChange`).
- **Dzień kupiony online (zadanie 086):** blokada pozycji dniówki w kalendarzu operatora to prostokąt dnia
  (`ReservationCalendarHold::$day`, etykieta „dd.mm · Dniówka", nie pokrywa dób); wejściówka w zamówieniu nie ma paska.
  „Moje rezerwacje" i szczegóły rezerwacji pokazują typ i godziny dnia (`data-account-day`), wejściówka — bez stanowiska;
  zasady zwrotu w szczegółach, mailach i podglądzie operatora brzmią z `RefundPolicy::lines()` (dzień bez progów —
  „bez zwrotu", [`cennik.md`](cennik.md) §8).
- **Zamrożone warunki w wersji schematu 2** (`ReservationTerms::SCHEMA_VERSION`, zadanie 060): rozbicie ceny niesie
  opłatę rezerwacyjną i zniżkę posiadacza pozwolenia — per doba (`reservation_fee_cents`, `holder_discount_cents`)
  i dla pobytu (plus `holder_price_mode`, `null` = wycena bez pozwolenia). Rezerwacje w wersji 1 tych kluczy nie mają
  i się ich nie dopisuje. ⚠️ `rebook()` bez zmiany tego, co kształtuje cenę, przepisuje stare rozbicie **razem
  z jego `schema_version`** — rozbicie ma kształt wersji, w której powstało. Opłata rezerwacyjna jest częścią
  `stay_total_cents` i zwraca się według polityki jak cała rezerwacja.
- ⚠️ **Świadome odstępstwo od „akcje prowadzą na pełne strony" (§2): krótkie akcje na rezerwacji są
  MODALAMI** — szybka edycja, anulacja, potwierdzenie, status płatności, „Oznacz jako załatwione"
  ([`ReservationActions`](../../app/Filament/Resources/ReservationResource/ReservationActions.php)),
  współdzielone przez listę, szczegóły i kalendarz. Warunek odstępstwa: rekord z zawężonego zapytania,
  polityka pytana w `visible()` **i** w `action()`, zapis przez serwis, który sam pilnuje łowiska.
  Nowa akcja na rezerwacji spełnia te trzy warunki albo idzie na pełną stronę.
- **Opłacona rezerwacja jest zawsze potwierdzona:** `ReservationBooking::setPaymentStatus()` przy „opłacona"
  potwierdza oczekującą rezerwację (źródło `ConfirmationSource::Payment`, bez terminu wygaśnięcia). Każda droga
  do RĘCZNEJ zmiany płatności — „Oznacz jako opłaconą", status płatności, akcja zbiorcza —
  idzie przez tę metodę, nie obok. **Rezerwacji z zakupu online (źródło `Online`) status płatności ustawia płatność
  zamówienia; operator go nie zmienia:** serwis odmawia (`BookingProblem::PaidOnline`), akcje „Płatność"
  i „Oznacz jako opłaconą" są ukryte, akcja zbiorcza takie rezerwacje pomija. Regułę niesie
  `Reservation::manualPaymentProblem()`; szczegóły rezerwacji pokazują wtedy sekcję „Zakup online" (zamówienie,
  płatność, status) — [`zakup-online.md`](zakup-online.md) §6.
- **Rezerwacji z zakupu online łowisko nie anuluje i nie zmienia jej terminu, stanowiska, obsady ani usług**
  (078 R72, R73 — zmiana ruszyłaby zapłaconą kwotę; pełna edycja z dopłatą albo zwrotem — TODO-10). Regułę niesie
  `Reservation::operatorChangeProblem()` dla `ReservationBooking::cancel()` / `rebook()` (odmowa
  `BookingProblem::OnlinePurchaseLocked`) i dla widoczności akcji: „Anuluj…” i „Pełna edycja” są ukryte, `EditReservation`
  daje 404, a „Szybka edycja” zamienia się w „Notatka wewnętrzna” (`ReservationActions::updateNote()` → `updateContact()`
  z kontaktem relacji bez zmian). Zamiast przycisków — wyjaśnienie w sekcji „Zakup online” szczegółów i w popoverze
  kalendarza. Akcja zbiorcza anulacji takie rezerwacje pomija (odmowa serwisu). Na ekranie kolizji (§4) decyzja
  „anuluj” zostawia rezerwację online jako wyjątek (`ConfigurationCollisionService::decisionFor()`).
- **Sprzedaż online na liście** (078 R71, R155): znacznik „🛒 online” z numerem zamówienia pod płatnością w kolumnie
  statusu (`ReservationResource::onlineMarker()` — bez nowej kolumny), filtr „Źródło” (`ReservationSource::options()`);
  numer zamówienia z pozycji, `orderItem.order…` w `ReservationResource::eagerLoads()`. Odmowa serwisu (np. rezerwacja
  anulowana w międzyczasie) daje komunikat odmowy, nigdy „Zapisano".
- **Anulacja pobytu w toku** wymaga zaznaczenia potwierdzenia w modalu (walidacja `accepted`); akcja
  zbiorcza takie pobyty pomija. Zwrot: z warunków albo wyjątek z powodem. Po anulacji mail do wędkarza
  (`ReservationMailer`); brak adresu albo błąd wysyłki → „Do kontaktu".
- **Wyszukiwanie wędkarza: relacje TEGO łowiska, a w formularzu nowego wpisu także wędkarze innych łowisk organizacji**
  (ADR-024 z aktualizacją 2026-12-07, ADR-034) — nigdy `users`, nigdy inna organizacja. Tabela rezerwacji szuka
  w relacjach łowiska po danych efektywnych tą samą regułą co strona „Wędkarze" (`FisheryAngler::matchingContact()`, §6);
  cofnięty dostęp nie pasuje nigdy. Pole „Returning angler" i podpowiedź (052) dokładają po własnych relacjach wędkarzy
  z `FisheryAngler::sharedWith()` (§7) z dopiskiem łowiska.
- ⚠️ **Wskazany wędkarz to dana od klienta — jeden dom sprawdzenia: `OrganizationAnglers::selectable()`**
  (przez `ReservationFormSubmission::findAngler()`). Przepuszcza relację łowiska albo relację z `sharedWith()` łowiska
  formularza i nic więcej. Relacja innego łowiska organizacji idzie do zapisu jako `FisheryAngler`, a
  `FisheryAnglerResolver` zakłada w transakcji relację osoby z łowiskiem zapisu (§7).
- **Podpowiedź istniejącego wędkarza przy zakładaniu (052)** — w formularzu C i w krótkim formularzu kalendarza, nigdy
  w edycji. Gdy wpisywane dane nowego wędkarza pasują do relacji łowiska, pod polami kontaktu stoi ramka z kandydatami
  i „Use this angler" (ustawia `fishery_angler_id`, wypełnia i blokuje pola; w krótkim formularzu ukryte pole
  i „Change" odpina wybór). Regułę ma jeden dom — `FisheryAngler::similarTo()`: efektywna nazwa zawiera frazę
  (od 3 znaków) albo ostatnie 9 cyfr efektywnego telefonu jest równe, najwyżej 5 kandydatów, cofnięty dostęp nigdy.
  E-mail nie jest kryterium — łączy po nim sam zapis (`FisheryAnglerResolver`, tylko w obrębie łowiska).
  Po kandydatach łowiska idą kandydaci z innych łowisk organizacji (`sharedWith()`, dopasowanie po telefonie bez
  nadpisania), pokazywani z nazwą łowiska zamiast liczby rezerwacji. ⚠️ **Nic nie dowiązuje się bez
  kliknięcia** (ADR-024 pkt 4): nazwa i telefon nie identyfikują osoby, więc nie wracaj do automatycznego łączenia
  po danych opisowych. Wskazany kandydat przechodzi ponownie przez `ReservationFormSubmission::findAngler()`.

- **Pozwolenie w rezerwacji** (zadanie 064) — status posiadacza, wymóg, limity, wyjątki, filtr listy i ikona paska:
  [`pozwolenia-wedkarzy.md`](pozwolenia-wedkarzy.md) §6.

---

## 2. Kalendarz — warstwa „Rezerwacje" (zadania 042, 047)

Specyfikacja wyjściowa: §3/§3a `docs/project/mockups/etap3/README.md` i makieta `etap3.html`. ⚠️ Tam, gdzie
makieta się różni (model połówek, zaznaczanie przyjazd → wyjazd, domyślne okno 2 tygodnie i przesuw o tydzień,
popover nad albo pod wierszem, oferta w pustych dobach), obowiązuje ten plik.

- **Jeden ekran, dwie warstwy** (G4): `ManageCalendar` z `?layer=reservations` (domyślna, także dla
  admina) i `?layer=offer` (podgląd 019, bez zmian funkcji). Wartość spoza `CalendarLayer` → domyślna.
  Okna: **2 tygodnie (domyślne)** i tydzień (od poniedziałku); ‹ › przesuwają OBA okna o tydzień
  (`CalendarWindow::next()`/`previous()` — drugi tydzień zostaje jako kontekst); **miesiąc wyłącznie w „Ofercie"
  (`CalendarWindow::optionsFor()`, `unit()` zamienia miesiąc na dwa tygodnie w „Rezerwacjach").
  Warstwa „Rezerwacje" nie jest przypięta do sezonu — nawigacja okna jest wolna („Dziś", ‹, ›).
  **Ostatnie miejsce (warstwa, okno, początek okna, sezon) żyje w sesji** pod `calendar.{id łowiska}`, osobno
  dla każdej warstwy; wejście bez `?layer=` je odtwarza. Stan z sesji waliduje się jak dane od klienta
  (`ManageCalendar::restoreWindow()`).
- **Kolumna siatki = dzień kalendarzowy z dwiema połowami (model połówek).** Pierwsza połowa należy do doby
  zaczętej dzień wcześniej (`ReservationCalendarCell::$morningOccupied`), druga — do doby od tego dnia
  (`$occupied`). Pasek rezerwacji biegnie **od połowy dnia przyjazdu do połowy dnia wyjazdu**, z ukośnymi
  końcami „/" od lewego dolnego rogu komórki do połowy jej górnej krawędzi (przyjazd — prawa część komórki,
  wyjazd — lewy górny trójkąt); krawędzie są równoległe, więc dzień wyjazdu jednej i przyjazdu drugiej
  rezerwacji to jedna komórka z dwoma paskami stykającymi się na tej samej linii. Paski i zaznaczenie są
  warstwą nad komórkami (`clip-path` obcina też klikanie, więc wolna część trafia w komórkę). Kształt i wcięcia
  tekstu (osobno dla linii górnej i dolnej, żeby ikony nie wchodziły pod ukos) mają jeden dom —
  [`CalendarBarShape`](../../app/Support/CalendarBarShape.php), wspólny z portalem.
  ⚠️ Nie wracaj do kolumny = doby: operator czyta kolumny jak dni i wskazywał dzień wyjazdu jako ostatnią dobę.
- **Siatkę składa [`ReservationCalendar`](../../app/Services/ReservationCalendar.php), widok niczego nie
  liczy.** Zajętość i blokady — `PositionAvailability` (to samo źródło co ścieżka zapisu); paski rezerwacji
  z `first_night_on` + `nights` (`span` obejmuje dzień wyjazdu, `coversNight()` — doby pobytu), przycięte do
  okna (◀, bez ukosu po stronie przycięcia); **paski blokad** — ten sam model połówek i ten sam kształt co
  rezerwacja — szary, kreskowany, z powodem (pełny w `title`) i liczbą dób (doby blokady = doby od „od" do „do",
  `dostepnosc.md` §3), z pominięciem dób pobytu rezerwacji
  zostawionej przy blokadzie.
  ⚠️ **Liczba zapytań nie rośnie ani z dobami, ani ze stanowiskami:** stanowiska wczytują z góry
  `reservationSlots` (od północy pierwszego dnia okna — jego pierwsza połowa to doba sprzed okna), a okresy
  i blokady łowiska idą przez `FisheryReadCache` raz na żądanie (`dostepnosc.md` §2, ADR-029). Pilnują tego
  `ReservationCalendarTest` (siatka rezerwacji) i `FisheryReadCacheTest` (siatka oferty).
  Stanowisko zaznaczenia i jego wycena biorą stanowisko z siatki (`ReservationFormQuote::for(..., loaded:)`),
  bez ponownego odczytu.
  ⚠️ **Strona liczy siatkę raz na żądanie** (`ManageCalendar::getReservationGrid()`, klucz: początek okna, liczba dni,
  grupa, filtr). Inaczej klik w dzień budowałby ją dwa razy: w `selectCell()` i w renderze. Każda akcja zapisująca
  rezerwację albo blokadę woła `forgetReservationLayer()`. Bez tego render po zapisie pokazałby siatkę sprzed zapisu.
- **Klik w kalendarzu daje natychmiastowy ślad.** Livewire ustawia `data-loading` na klikniętym elemencie na czas
  żądania. Komórka pokazuje wtedy `[data-pending-selection]` — **kształt, jaki zaznaczenie przyjmie po tym kliku**
  (te same przypadki co `selectCell()`, kształt z `CalendarBarShape`). Dotychczasowe zaznaczenie znika, a paski
  przyciemniają się. Zaznaczenie i popover przychodzą z serwera, więc bez śladu klik wygląda na martwy, a ślad
  w innym kształcie (pełne pole) przeskakuje na skos. Zmiana reguł `selectCell()` zmienia też ten ślad w widoku.
- **Siatka nie ma własnego przewijania** (bez `max-height`): przy wielu stanowiskach przewija się strona, nie
  wewnętrzny kontener. Dlatego kontener ma `overflow-clip`, a nie `overflow-auto`.
- **Warstwa „Rezerwacje" pokazuje ofertę** (odwrócenie decyzji §3 makiety etapu 3 „brak ceny w komórce", 047 A3): w pustej
  dobie drobnym szarym drukiem cena pobytu od tej doby albo „zacznij <dzień>" — z tej samej siatki
  `SaleCalendar` co warstwa „Oferta", przypiętej do komórki (`ReservationCalendarCell::$offer`). Pasek
  rezerwacji niesie nazwisko, liczbę osób, status i **kwotę z zamrożonych warunków** (`total_cents`, z usługami
  i ceną uzgodnioną); niepotwierdzona — kreskowany pasek, zegar, „wygasa dd.mm gg:mm".
  ⚠️ **Oferta liczy się WYŁĄCZNIE dla dób wolnych i nieminionych** — tych, w których komórka ją pokazuje (051):
  `ReservationCalendar::grid()` dostaje `SaleCalendar` jako źródło i pyta `SaleCalendar::offerCellsFor()` o wybrane
  doby, tym samym kodem co pełna siatka. Wybór dób należy do siatki rezerwacji, nie do warstwy oferty (`cennik.md`
  §5, ADR-015). Komórki zajęte i minione mają `offer = null`; warstwa „Oferta" i kalendarz portalu liczą całe okno.
- **Popover i widok telefonu to wyspy Livewire (051)** — osobne widoki, które nie przerysowują się z resztą strony
  i liczą swoje dane same przez `$this` (zmienne z bloku PHP strony nie są w nich widoczne):
  - **`popover` (`always`)**: pasek rezerwacji i blokady woła `selectReservation()`/`selectBlock()` z
    `wire:island="popover"`, więc odpowiedź niesie tylko popover; podświetlenie paska (`brightness-90`) i kotwicę
    popovera bierze Alpine ze stanu (`$wire.selReservation`/`$wire.selBlock`), nie z atrybutu z serwera. **Klik
    w dzień zostaje pełnym renderem**: nakładka zaznaczenia i podgląd kształtu zależą od reguł `selectCell()`
    i `CalendarBarShape`, których nie kopiujemy do JS. Zdjęcie nakładki z wyspy (✕, klik w pasek przy zaznaczonych
    dobach) wymusza pełny render (`clearSelection()` → `forceRender()` tylko przy zaznaczeniu dób).
  - **`phone` (`skip`)**: strona renderuje szkielet z `wire:intersect.once="loadPhoneView"`; na komputerze szkielet
    jest ukryty (`md:hidden`), więc wyspa nigdy się nie wczytuje ani nie liczy. Po wczytaniu (`phoneLoaded`) zmiany
    spoza wyspy — okno, grupa, zapis (`forgetReservationLayer()`) — odświeżają ją jawnie przez `refreshPhoneView()`;
    kliknięcia wewnątrz wyspy odświeżają ją same. ⚠️ `refreshPhoneView()` **odkłada** render na koniec żądania
    (kolejka `implicitIslandMorphs`, renderowana przed `dehydrate`) — `renderIsland()` renderuje w chwili wywołania,
    więc wyspa widziałaby stan sprzed dalszych zmian w tej samej akcji (anulacja z arkusza zostawiała arkusz otwarty).
  - Wyspy montują się tylko przy pierwszym renderze komponentu: powrót z warstwy „Oferta" resetuje je
    (`updatedLayer()`), inaczej siatka wróciłaby pusta.
  - **Rekord popovera czyta się RAZ na żądanie** (`scopedReservation()`/`scopedBlock()` z pamięcią po id): popover
    pyta o niego z `selectedReservation()` i z `record()` sześciu akcji, które Filament rozwiązuje wielokrotnie — bez
    pamięci jeden klik w pasek czytał rezerwację 31 razy. Każda akcja zapisująca woła `forgetReservationLayer()`
    w `after()`, żeby render po zapisie widział świeży rekord; nowa akcja na rezerwacji z kalendarza robi to samo.
  - ⚠️ **Akcje Filamenta z wnętrza wyspy działają bez pełnego renderu** — Filament 5 otwiera modal własnym renderem
    częściowym (`PartialsComponentHook`, efekt `partials`). Nie wymuszaj pełnego renderu w `mountAction()`: wyłącza
    to ten mechanizm i testy modali (`assertMountedActionModalSee`).
  - ⚠️ W komentarzu Blade tego widoku nie pisz dosłownie dyrektywy bloku PHP — Blade dopasowuje ją do pierwszego
    jej zamknięcia i połyka nagłówek widoku.
- **Popover jest WARSTWĄ nad siatką** (`position: absolute` w kontenerze kalendarza), zakotwiczoną przy
  klikniętym elemencie (`data-popover-anchor`): **nad wierszem elementu, gdy mieści się na ekranie, inaczej
  pod nim** (z przewinięciem do widoku), wyśrodkowany w poziomie w granicach kontenera. ⚠️ Nigdy obok
  zaznaczenia w tym samym wierszu — zasłaniał doby, którymi wydłuża się pobyt. Nie rozsuwa wierszy. Stan zaznaczenia w Livewire, pozycja w Alpine.
  **Klik w dzień przyjazdu zaznaczenia albo ponownie w ten sam pasek zamyka popover**; zamykają go też Esc, ✕ i klik poza kalendarzem.
  Strzałki przesuwają fokus po dniach, Enter = klik; paski są osiągalne Tabem.
- **Pierwszy klik wskazuje dzień PRZYJAZDU** (doba od tego dnia wolna), **klik w późniejszy dzień tego wiersza —
  dzień WYJAZDU**; zakres zatrzymuje się przed pierwszą zajętą dobą. Klik we wcześniejszy dzień przesuwa
  przyjazd. Klik w dzień przyjazdu zamyka zaznaczenie. **Klik w bieżący dzień wyjazdu przedłuża pobyt o dobę**
  (działa jak klik w dzień następny); sam pierwszy klik to już jedna doba, więc dwa kliki w sąsiednie dni =
  dwie doby, a każdy kolejny klik w dzień wyjazdu dokłada dobę. Dzień z zajętą drugą połową może być
  tylko dniem wyjazdu; dzień z obiema połowami zajętymi i przeszłość nie reagują. `selStart`/`selEnd` to
  pierwsza i ostatnia DOBA (formularze dostają przyjazd + liczbę dób).
  ⚠️ **Reguła kliku ma jeden dom — [`StayRangeSelection`](../../app/Services/StayRangeSelection.php)**, wspólny
  z kalendarzem portalu i konfiguratorem rezerwacji (zadanie 080). Usługa nie zna widoku ani Livewire: dostaje stan
  (stanowisko, pierwsza i ostatnia doba), klik, długość pierwszego zaznaczenia (panel: 1 doba, portal: najkrótszy
  sprzedawalny pobyt) i odpowiedź „czy doba jest wybieralna" — w panelu z `ReservationCalendar`, w portalu
  z warstwy oferty ([`strona-publiczna.md`](strona-publiczna.md) §6). Nie zmieniaj reguły w `ManageCalendar` ani
  w widoku: zmiana w usłudze obowiązuje wszędzie naraz.
  **Opis zaznaczonego pobytu** (przyjazd i wyjazd z godzinami w dymku zaznaczenia) składa `StayDescription`
  ([`dostepnosc.md`](dostepnosc.md) §1), nie widok.
- **Łowisko sprzedające dniówki (085):** pierwszy klik zaznacza cały dzień — także taki, w którym wolny jest tylko
  dzień łowiska, a doba nie (`ReservationCalendarCell::$dayFree`) — a popover proponuje „+ Dniówka…" i „+ Doba…";
  dniówka to prostokąt na całą komórkę, nad siatką wiersz „Wejściówki". Reguły trybu dnia, popover i wiersz
  wejściówek: [`dniowki.md`](dniowki.md) §7.
- ⚠️ **Akcje kalendarza dostają stanowisko, dzień, liczbę dób (albo id rezerwacji / blokady) w ARGUMENTACH**,
  nie z zaznaczenia — zaznaczenie bywa wyczyszczone, gdy modal jest otwarty. Id z argumentów to dane od
  klienta: wyłącznie z łowiska strony (`scopedReservation()`, `scopedBlock()`, `positions()` łowiska).
- **Liczniki nad siatką filtrują po kliknięciu** (przyjazdy i wyjazdy dziś, niepotwierdzone ≤ 24 h,
  niepotwierdzone, do kontaktu), obok filtr statusu i „wymagają reakcji". **Filtr przygasza niepasujące paski,
  nie usuwa ich** — zajęta doba bez paska wyglądałaby na wolną (`ReservationCalendar::FILTERS`).
- **Krótki formularz rezerwacji** ma nagłówek „Rezerwacja stanowiska: X" (sama nazwa pod nagłówkiem bywa
  gołym numerem) i maksymalną długość = wolne doby (`ReservationCalendar::freeNightsFrom()`,
  maks. `MAX_FREE_NIGHTS` = 30 — stała w jednym miejscu). Obok liczby dób (tu i w pełnym formularzu) stoi
  przyjazd i wyjazd z godzinami z `FishingDayCalendar`. **„Zapisz i otwórz pełny formularz →" zapisuje
  rezerwację tą samą ścieżką co „Zarezerwuj" i przekierowuje do `EditReservation`** — nie przenosimy stanu
  niezapisanego formularza między stronami.
- **Skrót „Zablokuj…"** pyta `CollisionGate` (czyli `ConfigurationCollisionService::affected()` — skrót nie ma
  własnej reguły kolizji): bez kolizji zapisuje blokadę jednego stanowiska (`AvailabilityBlockWriter`), przy
  kolizji przechodzi na ekran decyzji E (§4). Klik w pasek blokady: powód, okres, „Edytuj blokadę",
  „Usuń blokadę…" (polityka blokady).
- **Rezerwacja z zakupu online ma 🛒 przed nazwiskiem na pasku** (078 R71, `data-bar-online`, wpis w legendzie),
  a popover — wiersz „Źródło” z numerem zamówienia i wyjaśnienie zamiast akcji anulacji i pełnej edycji.
- **Blokada zakupu online (zadanie 074) to osobny pasek** — `ReservationCalendarHold` w `ReservationCalendarRow::$holds`,
  z jednego zapytania na siatkę (`ReservationCalendar::holds()`): żółty, kreskowany, „Zakup online w toku · do gg:mm”
  i numer zamówienia; wpis w legendzie tylko wtedy, gdy taki pasek jest widoczny. Klik otwiera **natywny popover HTML**
  (numer, pobyt, termin blokady i możliwe przedłużenie, zdanie wyjaśnienia) — bez żądania do serwera i **bez akcji**:
  operator blokady nie zwalnia. ⚠️ Pasek nie niesie danych wędkarza — do opłacenia łowisko nie wie, kto kupuje.
  Na telefonie stanowisko trzymane trafia na listę pozostałych z tą samą etykietą. Reguły blokady:
  [`zakup-online.md`](zakup-online.md) §3.
- **Telefon:** pasek dni i lista dnia (przyjazdy, wyjazdy, aktualnie na łowisku, wolne stanowiska z „wolne do
  dd.mm · maks. N dób"). Wolne stanowisko → arkusz od dołu: krok 1 — liczba dób, przyjazd i wyjazd, cena
  (`ManageCalendar::quote()`, bez przerysowania strony); „Dalej" → krok 2 — krótki formularz „Zarezerwuj…"
  (dane wędkarza i zapis). Zajęte stanowisko → arkusz z akcjami rezerwacji. Całość to wyspa `phone` (wyżej):
  testy czytają jej treść z efektu `islandFragments`, nie z `html()` strony.

---

## 3. Wędkarz: potwierdzenie rezerwacji i połączenie z kontem (zadania 043, 049, 067)

Logika: [`AnglerLinking`](../../app/Services/AnglerLinking.php); strony: [`strona-publiczna.md`](strona-publiczna.md) §8.
Decyzje: ADR-024 (z aktualizacją 2026-10-11), ADR-028 (zgody).

- **Token „Potwierdź" i strona potwierdzenia są wspólne z pozwoleniami wędkarzy** (zadanie 062, R2): strona wylicza
  aktywne rezerwacje i żywe pozwolenia wędkarza, a jedno kliknięcie (i połączenie z kontem) potwierdza oczekujące
  obu typów (`AnglerLinking::confirmPending()`). Pozwolenie ma własny token zarządzania i własną stronę rezygnacji —
  [`pozwolenia-wedkarzy.md`](pozwolenia-wedkarzy.md) §4. Wydawanie tokenu (`issueLinkToken()`), limity
  (`sendLimited()`, `recordSend()`) i „To nie ja" po stronie relacji (`withdrawRequest()`) są jedne dla obu typów.

- **Po zapisie rezerwacji z adresem e-mail idzie prośba o potwierdzenie** (`ReservationConfirmation::afterBooking()`
  z formularza C i z kalendarza; zapis bezpośrednio przez `ReservationBooking` maila nie wysyła). Bez adresu —
  nic: relacja zostaje niepowiązana, bez maili.
- ⚠️ **Operator widzi ZAWSZE ten sam komunikat** (`CreateReservation::requestNotice()`) — panel nie zdradza, czy
  adres ma konto w portalu (ADR-024 pkt 3). Konto wyszukuje się dopiero na stronie po kliknięciu linku.
- **Dwa tokeny, w bazie tylko SHA-256**: `fishery_anglers.link_token_hash` (ważność `link_expires_at`,
  `AnglerLinking::VALID_DAYS`; związany z adresem z chwili wysyłki — `autoryzacja.md` §6) i
  `reservations.manage_token_hash` — „Zrezygnuj" (anulacja przez wędkarza, zwrot z warunków) albo „To nie ja"
  (token unieważniony, rezerwacja **nie anulowana**, tylko „Do kontaktu" do weryfikacji przez operatora).
  **Token rezygnacji jest ważny do końca aktywności rezerwacji** (rozstrzygnięcie 047, H1) — także po upływie okna
  powiązania; przestaje działać z anulacją albo wygaśnięciem. Strona po rezygnacji mówi tylko to, co prawdziwe:
  anulację łowisko widzi na liście rezerwacji.
- ⚠️ **„Potwierdź rezerwację" NIE wymaga konta** (`confirmReservations()`): oczekujące rezerwacje wędkarza w łowisku
  → potwierdzone (`confirmation_source = link`), bez zapisu do `users` i **bez zużycia tokenu**. Relacja zostaje
  `pending` z ważnym linkiem do `link_expires_at` (R1) — wędkarz może połączyć konto później tym samym linkiem.
- **Połączenie z kontem to osobny, dobrowolny krok** po potwierdzeniu (zachęta „Zaloguj się, żeby widzieć historię
  rezerwacji" / „Załóż konto, żeby mieć historię rezerwacji", „Nie teraz"). „Połącz konto" zapisuje znacznik w
  sesji (`AnglerLinkSession`) i prowadzi na stronę łączenia: konto o adresie z prośby istnieje → logowanie (hasło
  albo Google, z 2FA) i powrót; nie istnieje → założenie konta hasłem (adres z prośby, zgody Fisherya i łowiska)
  albo przez Google. Zalogowany na konto o innym adresie dostaje odmowę z wylogowaniem. Połączenie (`link()`) →
  relacja `linked`, akceptacja wymaganych dokumentów łowiska (`required_at_registration` = „akceptowany przy
  połączeniu konta", `ConsentRegistry`), token zużyty, oczekujące rezerwacje potwierdzone.
  ⚠️ **Znacznik łączenia nie przeżywa porzucenia:** „Nie teraz" to POST (`action=dismiss`), który go czyści, a
  `AnglerLinkSession::pendingUrl()` czyści znacznik nieważnego linku — inaczej każde późniejsze logowanie w tej sesji
  lądowałoby na stronie „link nieaktualny".
- **Panel pokazuje stan wędkarza osobno od statusu rezerwacji** („Wpisane ręcznie", „Potwierdzone konto", „Odrzucone przez
  właściciela adresu", „Dostęp cofnięty" — `FisheryAngler::accountLabel()`/`accountColor()`, liczone z modelu, nie z samego
  statusu) — na liście pod nazwiskiem (ikona i podpis), w szczegółach i w popoverze kalendarza.
  „Potwierdzona" nie znaczy „powiązana z kontem".
- ⚠️ **Zmiana adresu relacji `Pending` unieważnia wysłaną prośbę** (token i ważność zerowane, status `Unlinked`)
  — inaczej link z maila wysłanego na pomyłkowy adres dowiązałby rezerwację do konta właściciela poprawionego
  adresu. Ta sama zmiana zeruje tokeny „Zrezygnuj / to nie ja" rezerwacji i pozwoleń relacji
  (`FisheryAnglerResolver::applyContact()`) — obca osoba z pomylonym adresem nie anuluje cudzej rezerwacji.
  „Potwierdź" sprawdza token ponownie na zablokowanym wierszu relacji i potwierdza POD TĄ SAMĄ blokadą, w jednej
  transakcji (`WriteTransaction`) — „To nie ja" i poprawka adresu nie przegrywają z równoległym potwierdzeniem (047, D2/D3).
- **Konflikt telefonu** (konto ma inny numer niż podany łowisku): wybór „z profilu" / „nowy i zapisz w profilu" /
  „nowy tylko dla tego łowiska" (`phone_override`) — wyłącznie w kroku połączenia, po zalogowaniu. Profil bez
  telefonu dostaje numer podany łowisku (`AnglerLinking::settlePhone()`). Porównanie numerów ma jeden dom —
  `FisheryAngler::samePhone()` (same cyfry).
  ⚠️ **Wyjątek — połączenie z poziomu konta, bez tokenu (`linkFromAccount()`, R167):** formularz ma tylko DWIE opcje
  (`profile` / `fishery`), numeru podanego łowisku nie pokazuje, a profil bez telefonu go NIE dostaje
  (`AnglerLinkAttempt::$adoptsFisheryPhone = false`) — numer wpisał operator, konto dowiodło wyłącznie adresu e-mail.
- **Limity** (ADR-024 pkt 8): `MAX_PENDING_PER_EMAIL` oczekujących próśb na adres w całym portalu,
  `MAX_SENDS_PER_FISHERY_PER_DAY` wysyłek z łowiska na dobę i `MAX_SENDS_PER_EMAIL_PER_DAY` wysyłek na adres na dobę
  w całym portalu — wspólne dla maili o rezerwacjach i pozwoleniach, liczone przy każdej wysyłce
  (`AnglerLinking::recordSend()`), także powiadomienia bez prośby o powiązanie. Klucz limitu adresu to skrót adresu,
  nie adres. Przekroczenie: rekord powstaje, mail nie wychodzi, rekord → „Do kontaktu".
- **Z „Mojego konta" (zadanie 066)** wędkarz rezygnuje **tą samą ścieżką co z maila** — `AnglerLinking::resign()`
  (anulacja `angler`, zwrot z zamrożonej polityki, token zarządzania zerowany), ale wejściem jest
  `AnglerLinking::resignFromAccount()`: pod blokadą relacji sprawdza ponownie, że jest `linked` z TYM kontem (inaczej
  `BookingProblem::NotActive`) — kontroler nie woła `resign()` wprost; konto pokazuje przed tym podgląd
  procentu i kwoty zwrotu z `BookingRefund` (`AnglerReservationView::refundPreview()`), przy 0% z ostrzeżeniem. Przycisk
  tylko przed rozpoczęciem pobytu (`AnglerReservationView::canResign()`). „Potwierdź" z konta (`confirmFromAccount()`)
  potwierdza JEDNĄ oczekującą rezerwację (`confirmation_source = account`) po sprawdzeniu pod blokadą relacji, że
  jest wciąż `linked` z tym kontem. Zakres i widoki konta — [`strona-publiczna.md`](strona-publiczna.md) §11.
- **Połączenie z poziomu konta, bez tokenu (zadanie 067, ADR-024 akt. 2026-12-08).** Reguła „co proponujemy kontu” ma jeden
  dom — [`AnglerLinkProposals`](../../app/Services/AnglerLinkProposals.php) (`stillProposed()` i zapytanie `forUser()`):
  relacja bez konta, `unlinked`/`pending`, nieodrzucona, adres podany łowisku równy DOKŁADNIE adresowi zweryfikowanego
  konta, łowisko, w którym konto nie ma relacji (R79). „Przekaż dane do łowiska” → `AnglerLinking::linkFromAccount()` —
  ten sam rdzeń co `link()` (`attach()`: telefon, `linked`, `joinAccount()`, zgody łowiska z kontekstem `AnglerLink`,
  potwierdzenie oczekujących ze źródłem `account`), inne jest tylko sprawdzenie pod blokadą wiersza. Łowisko nie dostaje
  maila o połączeniu. ⚠️ Konto nigdy nie łączy się samo — nie dodawaj automatycznego łączenia po rejestracji.
- **„To nie moje” (`AnglerLinkProposals::reject()`)** — pod blokadą i po `stillProposed()`: stan „odrzucone” to
  `fishery_anglers.link_rejected_at` przy statusie `unlinked` (**nie** nowa wartość `AnglerLinkStatus` — reguła danych
  efektywnych zostaje bez zmian, R77), token „Potwierdź” i tokeny „Zrezygnuj / to nie ja” rezerwacji i pozwoleń relacji
  zerowane, aktywne rezerwacje (pobyt się nie skończył) i żywe pozwolenia → „Do kontaktu”, po transakcji mail do łowiska
  ([`integracje.md`](integracje.md) §2). Odrzucenie zeruje wyłącznie nowa prośba (`issueLinkToken()`) i zmiana adresu
  relacji (hak `saving` modelu); powiadomienie bez prośby (`PermitNoticeMail`) go nie zeruje.
- **Dane dodatkowe przy połączeniu (zadanie 072, R97, ADR-024 akt. 2026-12-08 „dane dodatkowe”).** Wspólny rdzeń
  `attach()` woła `AnglerDataSharing::shareRequired()` pod blokadą wiersza relacji (potem wiersza `angler_profiles`):
  udostępnia pola wymagane DZIŚ przez łowisko i uzupełnione w koncie (`fishery_anglers.*_shared_at`); reszta nie blokuje
  połączenia. Ekran połączenia (049 w trybie „link” i 067) wymienia te pola wśród danych, które łowisko zobaczy
  (`portal.account.partials.required-data`, `AnglerDataSharing::linkPreview()`).
- **Z rezerwacji opłaconej online wędkarz nie rezygnuje sam** (zadanie 076, wersja demonstracyjna): reguła ma jeden
  dom — `Reservation::isOnlinePurchase()` w `AnglerReservationView::canResign()` (brak przycisku w koncie) i na początku
  `AnglerLinking::resign()` (odmowa `BookingProblem::OnlineResignation`, także dla linku z maila). Tekst odsyła do
  łowiska. Rezerwacja online powstaje wyłącznie przez `ReservationBooking::fulfil()`
  ([`zakup-online.md`](zakup-online.md) §4) — od razu potwierdzona, bez tokenu i bez maila z prośbą o potwierdzenie.
- Zdarzenia (`link_requested`, `link_request_limited`, `reservations_confirmed`, `permits_confirmed`, `linked`,
  `linked_from_account`, `link_rejected`, `not_me`, `additional_data_shared`) idą do kanału `reservations` na relacji.
- Poza zakresem etapu 3 (W9): propozycje zmian kontaktu przez operatora i cofanie dostępu (`revoked`).

---

## 4. Kolizje zmian konfiguracji z rezerwacjami (zadanie 044)

Decyzja: [ADR-027](../adr/ADR-027-kolizje-konfiguracji-z-rezerwacjami.md); zasada G8.

- **Jedna usługa — [`ConfigurationCollisionService`](../../app/Services/ConfigurationCollisionService.php)** — i jeden
  ekran decyzji (`FisheryResource\Pages\ResolveCollisions`, `/{record}/collisions/{token}`). Opis zmiany to
  `ConfigurationChange` (rodzaj + stanowiska + okno + to, co zapisać); zbiór decyzji zależy od rodzaju
  (`ConfigurationChangeKind::decisions()`): blokada sprzedaży i wycofanie stanowiska — „anuluj z pełnym
  zwrotem" albo „zostaw"; zawieszenie cechy — wyłącznie informacja. Kolejna zmiana konfiguracji dokłada rodzaj,
  nie drugą logikę kolizji.
- **Dotknięta = aktywna, jeszcze nierozpoczęta, nakładająca się na zmianę.** Pobytów w toku nie ma na liście
  nigdy. Rezerwacja zostawiona przy danej blokadzie (wyjątek z `block_id`) nie wraca przy edycji tej blokady.
- **Rezerwacja zostawiona („zostaw") jest oznaczona na pasku kalendarza** — ikona ostrzeżenia z nazwą wyjątku w `title`
  i `aria-label` (`ReservationCalendarBar::exceptionLabels()`). Oznaczenie obejmuje wyjątki od dzisiejszej konfiguracji:
  `SaleBlocked` (blokada) i `SaleRule` (reguły sprzedaży, wycofane stanowisko); cena uzgodniona, zwrot i usługa — nie.
- ⚠️ **Zmiana NIE zapisuje się przed decyzjami.** Strony zapisu pytają `CollisionGate` przed zapisem: przy
  kolizji szkic idzie do SESJI (`CollisionDrafts`) i operator trafia na ekran decyzji, gdzie zmiana i decyzje
  zapisują się w jednej transakcji, pod blokadą wierszy stanowisk. Lista liczy się od nowa przy zapisie —
  nowa rezerwacja w międzyczasie wycofuje zapis (`StaleCollisionDecision`) i wraca do decyzji.
  Wycofanie stanowiska w formularzu stanowiska: pozostałe zmiany zapisują się od razu, status zostaje,
  a wycofanie — na ekranie decyzji.
- **„Anuluj"** — `ReservationBooking::cancel()` z rodzajem `collision` (pełny zwrot jako status), komunikat
  wspólny albo indywidualny trafia do maila. **„Zostaw"** — wyjątek w warunkach (`recordException()`):
  `sale_blocked` z `block_id` przy blokadzie, `sale_rule` przy wycofaniu. Rezerwacja zostaje widoczna
  w kalendarzu na zablokowanej dobie.
- ⚠️ **Maile bez limitu, po kolei, PO zatwierdzeniu transakcji** (Q6, decyzja autora 10.10.2026). Błąd wysyłki
  nie przerywa pętli — rezerwacja trafia do „Do kontaktu", a powiadomienie po zapisie podaje, do ilu wyszedł
  mail. Świadome ryzyko: bardzo duża liczba anulacji wydłuża żądanie (limit czasu Cloud Run); gdyby się
  zmaterializowało, odpowiedzią jest kolejka/partia — osobne zadanie.
- Skrót „Zablokuj…" z kalendarza przechodzi przez `CollisionGate` jak strona blokady (§2).
- **Usunięcie stanowiska z aktywnymi przyszłymi rezerwacjami jest blokowane z komunikatem** (akcja pojedyncza
  i zbiorcza, `CollisionGate::blockingDeletion()`): usunięcie nie ma decyzji „zostaw", więc operator najpierw
  wycofuje stanowisko (ekran decyzji) albo anuluje rezerwacje.
- `apply()` liczy jako anulowane wyłącznie rezerwacje, które `cancel()` faktycznie anulował — anulowana
  w międzyczasie nie dostaje drugiego maila. Kolejność blokad jak w ścieżce zapisu: stanowiska rosnąco po id,
  potem wiersze rezerwacji.

---

## 5. Ustawienia rezerwacji i wygasanie (zadanie 045)

- **Sekcja „Rezerwacje i pozwolenia" na „Sprzedaż i sezony"** (`ManageSaleSettings`):
  `manual_reservation_confirmation_required` (domyślnie wyłączone), `manual_reservation_hold_hours` (domyślnie
  `Fishery::DEFAULT_HOLD_HOURS` = 48, zakres 1–`MAX_HOLD_HOURS` = 720, wymagane tylko przy włączonym potwierdzaniu)
  i `public_availability_enabled` (logika w portalu — zadanie 046).
- ⚠️ **Przełącznik potwierdzania obejmuje rezerwacje i pozwolenia wędkarzy, okno wygaśnięcia — wyłącznie rezerwacje**
  (zadanie 062): niepotwierdzone pozwolenie nie wygasa ([`pozwolenia-wedkarzy.md`](pozwolenia-wedkarzy.md) §3).
- **`confirm_by` liczy wyłącznie `ReservationConfirmation::deadlineFor()`: `min(teraz + okno, początek pobytu)`**
  albo `null` (ADR-024, aktualizacja 11.10.2026), wołane przez `ReservationFormSubmission` — formularz C
  i krótki formularz kalendarza, dla doby i dnia. **Pobyt albo dzień już rozpoczęty w chwili wpisu → `null`, czyli
  rezerwacja potwierdzona od razu** (termin równy minionemu początkowi wygasiłby ją przy najbliższym przebiegu
  komendy). Niepotwierdzona rezerwacja wygasa najpóźniej w chwili rozpoczęcia pobytu;
  `expire()` pomija pobyty rozpoczęte z terminem sprzed tej reguły, więc pobyt w toku nie wygasa. Zmiana
  ustawień nie przepisuje terminów rezerwacji już założonych.
- **Wygasza wyłącznie `reservations:expire`** przez `ReservationBooking::expire()` (blokada wiersza, ponowne
  sprawdzenie — idempotentne, bezpieczne równolegle), co 5 minut z harmonogramu. Na Cloud Run wyzwala ją Cloud
  Scheduler → Cloud Run Job, bez endpointu HTTP ([`obraz-produkcyjny.md`](../operations/obraz-produkcyjny.md) §13).
  Po wygaszeniu mail do wędkarza z adresem (decyzja autora); rezerwacja bez adresu nie trafia do „Do kontaktu".
  Ta sama komenda wygasza zamówienia zakupu online po terminie blokady (`OrderLifecycle::expire()`,
  [`zakup-online.md`](zakup-online.md) §3) — bez maila.
- Potwierdzenie (operator albo wędkarz linkiem) czyści `confirm_by`. Plakietka „≤ 24 h" liczy się z `confirm_by`
  (`Reservation::expiringWithin()`, §1).

---

## 6. Wędkarze łowiska — lista i podgląd (zadania 048, 063)

Strona `FisheryResource\Pages\ManageAnglers` — pozycja grupy „Obsługa" sub-nawigacji **zaraz za „Do kontaktu"**, w obu
panelach (układ grup — `panel-wlasciciela.md` §2).

- ⚠️ **Źródłem są wyłącznie relacje `fishery_anglers`, nigdy `users`** (ADR-024 pkt 2). `FisheryAngler` nie ma zasobu
  ani polityki, dostęp wynika z dostępu do łowiska jak przy „Rezerwacjach" (`autoryzacja.md` §5). Cudze łowisko to 404.
- **Dwie zakładki (zadanie 063, R3):** „Wędkarze tego łowiska" (domyślna, wszystko niżej) i „Z innych łowisk
  właściciela". Druga ma WŁASNE zapytanie tabeli (`Table::query()` ma pierwszeństwo przed relacją strony):
  `FisheryAngler::sharedWith()` łowiska strony. Rekordy akcji rozwiązują się z tego samego zapytania. Kolumny:
  `sharedContact()` i nazwa łowiska. Bez agregatów rezerwacji, podglądu i filtrów — filtry są ukryte, a ich zapytania
  i tak nic nie robią na tej zakładce (`ownOnly()`), bo dotyczą rezerwacji innego łowiska. Jedyny zapis strony to
  **„Dodaj do łowiska"** (`OrganizationAnglers::addToFishery()`), dla kogo może edytować łowisko (`FisheryPolicy::update`).
  Liczniki i „Do kontaktu" liczą wyłącznie własne relacje.
- **Dane efektywne ma jedna reguła — `FisheryAngler::effectiveContact()`**; jej odpowiednikiem w SQL jest
  `FisheryAngler::effectiveSql()` (wyszukiwanie i sortowanie). ⚠️ Zmiana jednej wymaga zmiany drugiej — pilnuje tego
  test porównujący obie dla każdego stanu relacji. Wyszukiwarka (`matchingContact()`) szuka po danych efektywnych:
  `linked` po danych konta (z `phone_override`), `unlinked`/`pending` po `given_*`, `revoked` nigdy; nie szuka po notatkach.
- **Stan danych na liście i w filtrze to cztery stany z `FisheryAngler::accountLabel()`** (wpisane ręcznie, potwierdzone
  konto, odrzucone przez właściciela adresu — zadanie 067, dostęp cofnięty) — to samo słownictwo co podpis pod nazwiskiem
  na liście rezerwacji (§1, §3). Filtr „wpisane ręcznie” nie obejmuje odrzuconych. Czterostanowy status (`label()`), ważność
  linku i podpowiedź przy odrzuceniu („popraw adres albo wpisz nową rezerwację lub pozwolenie”) są dopiero w podglądzie.
- **Podgląd pokazuje pozwolenia OSOBY obejmujące to łowisko** (`FisheryAngler::permitsCoveringFishery()` — sprzedane tu
  albo w innym łowisku organizacji, po zamrożonym zakresie, także dla dzieci, których jest opiekunem; kolumna łowiska
  sprzedaży; zadania 062, 063). Filtr „Do kontaktu" obejmuje rezerwacje i pozwolenia relacji tego łowiska.
- **Liczba rezerwacji w kolumnie to rezerwacje aktywne, a podgląd pokazuje wszystkie statusy z TEGO łowiska, od najnowszej**
  (`FisheryAngler::reservationHistory()`); numer prowadzi do szczegółów tylko, gdy `ReservationPolicy` pozwala (`view`).
  Liczba i najbliższy pobyt to agregaty w zapytaniu (`withCount`, `withMin`), nie zapytania na wiersz.
- **„Dane dodatkowe” w podglądzie (zadanie 072)** — `AnglerAdditionalDataSection` z `AnglerDataSharing::operatorView()`:
  wyłącznie relacja `linked`, bieżące dane konta tylko dla pól udostępnionych temu łowisku, pole wymagane a nieudostępnione
  — „Nie udostępniono”; relacja niepołączona — sekcji nie ma. Lista pozwoleń osoby pokazuje numer karty z kopii przy
  pozwoleniu ([`pozwolenia-wedkarzy.md`](pozwolenia-wedkarzy.md) §7). Tylko wgląd, bez weryfikacji.
- Podgląd to `ViewAction` ze schematem: ⚠️ `ViewAction` domyślnie wypełnia stan z `attributesToArray()` — to wkładałoby
  pola `given_*` do stanu Livewire w przeglądarce, także przy cofniętym dostępie. Dlatego `fillForm(fn () => [])`,
  a każdy wpis schematu ma jawny `state()` z rekordu. Treść modala nie trafia do `html()` komponentu w testach Livewire — testy renderują
  schemat zamontowanej akcji (`previewHtml()` w `FisheryAnglersPageTest`).

---

## 7. Wędkarze wspólni w organizacji (zadanie 063)

Decyzje: ADR-034 (opcja C), ADR-024 (aktualizacja 2026-12-07). Logika: [`OrganizationAnglers`](../../app/Services/OrganizationAnglers.php).

- **Każda relacja `fishery_anglers` należy do osoby w organizacji** (`organization_angler_id` → `organization_anglers`,
  NOT NULL). Osoba to wyłącznie klucz grupujący, bez danych osobowych, ekranu i polityki. Relacja wpisana od zera
  dostaje nową osobę w haku `creating`; ⚠️ jeden adres e-mail wpisany w dwóch łowiskach **nie** daje jednej osoby.
- **Osoby łączą dwie drogi i tylko one:**
  - jawny wybór operatora: `adopt()` zakłada relację z łowiskiem z osobą relacji źródłowej;
  - zweryfikowane konto: `joinAccount()` w `AnglerLinking::link()` przepina całą osobę relacji do osoby, która ma już
    to konto w organizacji.

  Scalanie po danych opisowych nie wchodzi w grę (ADR-024 pkt 4).
- **`FisheryAngler::sharedWith($fishery)` — jedyny dom reguły „kogo z innych łowisk widzi łowisko”:**
  - relacje nieusuniętych łowisk tej samej organizacji, bez cofniętego dostępu;
  - bez osób, które mają już relację z `$fishery` (wtedy obowiązuje własna relacja, R4);
  - jeden wiersz na osobę — relacja ostatnio aktualizowana (R5).

  Operator widzi z nich wyłącznie `sharedContact()`: dane efektywne bez `phone_override` tamtego łowiska, a w SQL
  `effectiveSql($field, false)` oraz `matchingContact($term, false)`. Do tego nazwę łowiska relacji (R1). Nowe
  miejsce pokazujące wędkarzy innych łowisk bierze ich wyłącznie z tego zakresu.
- **`adopt()` — relacja osoby z łowiskiem:**
  - woła ją `FisheryAnglerResolver` w transakcji zapisu (rezerwacja i pozwolenie);
  - pod blokadą wiersza osoby — istniejąca relacja osoby w łowisku wygrywa;
  - nowa jest `unlinked`, z `sharedContact()` jako danymi od operatora, bez notatek i nadpisania;
  - dalej dane żyją niezależnie (R2), więc zmiana w jednym łowisku nie przechodzi do innych;
  - adres używany w łowisku przez inną osobę daje `AnglerEmailTaken`, a wołający ma odmowę `EmailTaken` (rezerwacja
    i pozwolenie), nie scalenie;
  - pierwsze potwierdzenie idzie zwykłą ścieżką (§3) z dokumentami tego łowiska.
- ⚠️ **Osoba należy do organizacji łowisk swoich relacji.** Zmiana organizacji łowiska (`Fishery::booted()`, `updated`)
  przepina jego relacje przez `moveFishery()` na osoby nowej organizacji: tę z tym samym kontem albo nową. Osoby
  starej organizacji bez relacji są usuwane. Nowa ścieżka zmiany organizacji łowiska musi przejść przez ten hak.
- **Status posiadacza pozwolenia w łowisku** to zakupy osoby z zamrożonym zakresem obejmującym łowisko
  (`FisheryAngler::permitsCoveringFishery()`, [`pozwolenia-wedkarzy.md`](pozwolenia-wedkarzy.md) §2).

