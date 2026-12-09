# Konwencje: pozwolenia wędkarzy — zakup, numeracja, potwierdzenie

Obowiązuje przy zmianach w `app/Models/PermitPurchase.php`, `app/Services/Permits/**`,
`app/Filament/Resources/PermitPurchaseResource*`, `FisheryResource\Pages\ManagePermitPurchases`,
`FisheryResource\Pages\ManageToContact`, `app/Http/Controllers/Portal/PermitLinkController.php`,
`AccountPermitController` (pozwolenia w koncie wędkarza), w ofercie pozwoleń w portalu (`PermitOffer`, `PermitsForStay`)
i w mailach o pozwoleniach (`PermitRequestMail`, `PermitNoticeMail`).

Rodzaje pozwoleń (definicja, zakres łowisk, limity rezerwacji) to [`konfiguracja-lowiska.md`](konfiguracja-lowiska.md) §11.
Wspólny z rezerwacjami mechanizm potwierdzenia — [`rezerwacje.md`](rezerwacje.md) §3 i §5.

Zadania źródłowe: 062, 063, 064, 068, 072, 077, 087. Decyzje: ADR-033 (posiadacz, dziecko, zamrożenie), ADR-024 (wędkarz jako relacja z łowiskiem),
ADR-031 (zakres łowisk), ADR-034 (osoba wędkarza w organizacji).

---

## 1. Model: zakup wskazuje relację wędkarza z łowiskiem sprzedaży

- **Pozwolenie wędkarza (`PermitPurchase`) wskazuje relację `fishery_anglers` ŁOWISKA SPRZEDAŻY, nigdy `users`**
  (ADR-033 A, ADR-024). Relację rozwiązuje `FisheryAnglerResolver` — ta sama reguła co przy rezerwacji (adres e-mail
  w tym łowisku, telefon nie łączy; wędkarz wybrany z innego łowiska organizacji dostaje relację z łowiskiem sprzedaży,
  [`rezerwacje.md`](rezerwacje.md) §7). Wędkarz bez konta jest pełnoprawnym posiadaczem.
- **Posiadacz w innym łowisku zakresu = ta sama OSOBA w organizacji** (ADR-034): status posiadacza w łowisku X to żywe
  zakupy osoby, których zamrożony zakres obejmuje X — jeden dom: `FisheryAngler::permitsCoveringFishery()`.
- **Pozwolenie dla dziecka:** posiadaczem w bazie jest opiekun (relacja), dziecko to `child_name`
  (+ `child_name_normalized` — małe litery, pojedyncze spacje, jedyny dom: `PermitPurchase::normalizeChildName()`).
  Dziecko nie jest kontem ani osobnym rekordem.
- ⚠️ **Zamrożone w chwili wpisu:** nazwa rodzaju, sezon od–do, cena (`price_cents`) i cena uzgodniona z powodem, waluta,
  flaga „dla dziecka" — kolumny zakupu; **zakres łowisk — tabela `permit_purchase_fishery`**. Zmiana rodzaju po wpisie
  niczego w zakupie nie zmienia; czytaj z zakupu, nie z `permit`. Rodzaj usunięty miękko zostaje dostępny
  (`permit()` z `withTrashed()`).
- **Stany (R3):** oczekuje → aktywne; anulowane. Stanu „zwrócone" nie ma (087, R76) — zwrot to wymiar PŁATNOŚCI. „Żywe"
  (`PermitPurchase::live()`, `PermitPurchaseStatus::liveValues()`) = oczekujące i aktywne — jedyny dom tej reguły dla
  limitu, „jednego na osobę", licznika „sprzedane" i ważności tokenu.
- **Płatność (087) — osobny wymiar:** `permit_purchases.payment_status`, ten sam enum `PaymentStatus` co rezerwacje
  (etykiety i kolory z enuma). Domyślnie „nieopłacone" (R78); każde pozwolenie ma własną płatność, także dla dziecka
  (R79). **„Wpłacone" = opłacone albo płatne na miejscu** — jedyny dom: `PaymentStatus::isSettled()` / zakres
  `PermitPurchase::settled()`, czytany przez uprawnienia (§6), potwierdzenie i anulację. Rezerwacje z tej reguły nie
  korzystają. Limit sprzedaży i „jedno na osobę" płatności NIE patrzą.
- ⚠️ **Pozwolenie nie wygasa.** Niepotwierdzone czeka na liście „Pozwolenia wędkarzy" (plakietka sub-nawigacji) i zajmuje
  miejsce w limicie. Okno wygaśnięcia z ustawień łowiska dotyczy wyłącznie rezerwacji.
- Pozwoleń się nie usuwa — historia w kanale dziennika `reservations` ([`dziennik-zmian.md`](dziennik-zmian.md) §6).

## 2. Jedna ścieżka zapisu: `PermitSale`

- **Każdy zapis (wpis, potwierdzenie, płatność, anulacja, „do kontaktu") idzie przez `App\Services\Permits\PermitSale`** —
  formularz „Dodaj pozwolenie" i akcje modalne wołają serwis, nigdy `Model::create()`/`update()`. Odmowa to
  `PermitSaleOutcome` z `PermitSaleProblem` (komunikat dla operatora), nie wyjątek.
- ⚠️ **Wpis blokuje wiersz RODZAJU pozwolenia (`lockForUpdate`), a dopiero potem wiersz ORGANIZACJI** (numeracja). Blokada
  rodzaju szereguje wszystkie wpisy tego rodzaju, więc reguły liczone pod nią są prawdziwe przy równoległych zapisach.
  Nie zmieniaj kolejności blokad.
- **Reguły wpisu, w tej kolejności:**
  1. rodzaj aktywny, tej samej organizacji co łowisko, z niepustym zakresem, który **obejmuje łowisko sprzedaży**;
  2. **brak wpisu po końcu sezonu** rodzaju (dzień w strefie łowiska); wpis w trakcie sezonu i przed nim dozwolony;
  3. **limit sprzedaży** rodzaju: żywe pozwolenia **plus miejsca trzymane przez zakupy online w toku** < `sales_limit`
     (`NULL` = bez limitu) — liczy wyłącznie `PermitSalesCount` (zadanie 074); formularz operatora pokazuje obie liczby
     („Sprzedane: N / limit · M w zakupie online w toku (do gg:mm)”);
  4. **jedno pozwolenie danego rodzaju na osobę w nakładającym się sezonie** — osoba = osoba wędkarza w organizacji
     (`organization_angler_id` relacji posiadacza — pozwolenia ze WSZYSTKICH łowisk organizacji, ADR-034;
     `child_name_normalized` puste), a przy pozwoleniu dla dziecka para (osoba opiekuna, znormalizowane imię dziecka);
     opiekun kupi pozwolenia kilkorgu dzieciom;
  5. **pozwolenie dla dziecka wymaga własnego żywego pozwolenia opiekuna** (nie dla dziecka, kupionego w dowolnym łowisku
     organizacji przez tę samą osobę), którego ZAMROŻONY zakres obejmuje łowisko sprzedaży, a sezon nakłada się na sezon
     pozwolenia dziecka — **bez względu na płatność opiekuna** (087, R86). Oczekujące się liczy — opiekun
     i dziecko dostają często pozwolenia jednym wpisem i jednym kliknięciem potwierdzenia.
- **Pozycja zamówienia zakupu online przechodzi te same reguły** — `PermitSale::reserve()` (zadanie 074): sprawdza je
  pod blokadą wiersza rodzaju i zwraca migawkę warunków, ale pozwolenia, numeru ani relacji wędkarza NIE tworzy; miejsce
  w limicie trzyma pozycja zamówienia do terminu blokady. Rodzaj bez ceny nie jest sprzedawany online. Woła się
  wyłącznie wewnątrz transakcji zamówienia ([`zakup-online.md`](zakup-online.md) §2). Reguły 4 i 5 liczą także
  pozycje już przyjęte do TEGO SAMEGO zamówienia (`SameOrderPermits`, zadanie 077): opiekun kupowany w zamówieniu
  uzasadnia pozwolenie dziecka, a drugi raz ten sam rodzaj dla tej samej osoby albo dziecka jest odmową.
- **Pozwolenie z opłaconego zamówienia zapisuje `PermitSale::issue()`** (zadanie 077) — z migawki pozycji, bez ponownego
  sprawdzania reguł (ADR-036): status `Active` **niezależnie od ustawienia łowiska „wymagaj potwierdzenia”**, źródło
  `online`, `confirmation_source = payment`, numer nadawany dopiero teraz (§3), `created_by` = konto kupującego, kopia
  danych posiadacza z konta (§7), płatność „opłacone" (087). Bez tokenu zarządzania i bez maila z prośbą o potwierdzenie. Woła je wyłącznie
  realizator pozycji (`Orders\Fulfilment\PermitItemFulfiller`), wewnątrz transakcji realizacji.
- **„Kto uzasadnia pozwolenie dziecka” ma jeden zapis — `PermitGuardians::justifying()`**: czyta go sprzedaż
  (`assertGuardian()`), kaskada anulacji i podpowiedź strony zakupu (`PermitOffer::guardianPermit()`).
- **Cena uzgodniona wymaga powodu** (jak w rezerwacji); kwota do zapłaty = uzgodniona, a bez niej zamrożona cena rodzaju
  (`PermitPurchase::totalCents()`).
- **Status nowego pozwolenia ustala ustawienie łowiska** `manual_reservation_confirmation_required` (sekcja „Rezerwacje
  i pozwolenia", [`rezerwacje.md`](rezerwacje.md) §5): włączone → oczekuje, wyłączone → aktywne od razu.
- **Wpłata potwierdza (087, R75, R84):** płatność „wpłacona" na pozwoleniu oczekującym — przy wpisie albo późniejszą
  zmianą — daje stan aktywne ze źródłem `ConfirmationSource::Payment` (jeden zapis: `PermitSale::confirmedByPayment()`).
- **Ręczna zmiana płatności — `PermitSale::setPaymentStatus()`** (blokada wiersza, dziennik zmian), reguła
  `PermitPurchase::manualPaymentProblem()`: odmowa dla pozwolenia z zakupu online (`PaidOnline`), nieżywego i dla
  „do zwrotu" (ustawia je wyłącznie anulacja) — wzór `Reservation::manualPaymentProblem()`.
- **Anulacja — wyłącznie przed dniem `valid_from` w strefie łowiska sprzedaży** (`PermitPurchase::beforeValidity()`;
  sam dzień rozpoczęcia już się nie kwalifikuje). Później pozwolenie jest tylko do odczytu. **Anulacja pozwolenia
  wpłaconego** ustawia stan „anulowane", płatność „do zwrotu" i „Do kontaktu" — sprawę zwrotu zamyka „Oznacz jako
  załatwione"; zwrot dalej poza systemem. Nieopłacone — „anulowane" bez zmiany płatności (087, R76, R84).
- **Anulacja pozwolenia opiekuna anuluje kaskadowo zależne pozwolenia dzieci** (`PermitGuardians`): żywe
  pozwolenia „dla dziecka" tej samej osoby, sprzedane w łowisku z zakresu pozwolenia opiekuna, z nakładającym się
  sezonem — chyba że opiekunowi zostaje inne własne żywe pozwolenie, które je uzasadnia (reguła 5). Dziecko jest
  anulowane według WŁASNEJ płatności (wpłacone → „do zwrotu", R79) z adnotacją o pozwoleniu opiekuna — w języku portalu
  (`PortalRoutes::DEFAULT_LOCALE`), bo to komunikat dla wędkarza, nie dla operatora. Pozwolenie dziecka, którego ważność
  już się zaczęła, zostaje (reguła anulacji niżej). Okno akcji operatora i strona rezygnacji wędkarza (§4) wymieniają
  pozwolenia dzieci, które pójdą za opiekunem.
  ⚠️ **Sprzedaż pozwolenia dziecka blokuje uzasadniające je pozwolenia opiekuna** (`assertGuardian()`, rosnąco po id),
  a anulacja blokuje opiekuna przed dziećmi — dzięki temu sprzedaż równoległa z anulacją opiekuna albo czeka i widzi
  anulację, albo kończy się wcześniej i kaskada ją obejmuje. Nie zamieniaj tej blokady na zwykłe `exists()`.
  ⚠️ **Kolejność blokad wpisu: rodzaj → pozwolenia opiekuna → relacja wędkarza → organizacja.** Pozwolenia idą przed
  relacją, tak jak w zapisie rezerwacji (pozwolenia-kandydaci w kroku 4a, relacja w kroku 8), dlatego osobę opiekuna
  ustala się bez blokady (`FisheryAnglerResolver::known()`). Odwrócenie tej kolejności zakleszcza równoległą sprzedaż
  pozwolenia dziecka i rezerwację tego samego wędkarza.
- Serwis **nie wysyła maili** — wysyła wołający po zatwierdzeniu zapisu (`PermitLinking::requestConfirmation()`).
- **„Osoba", „zakres" i „sezon" mają jeden zapis** — zakresy `PermitPurchase::ofPerson()`, `coveringFishery()`,
  `overlapping()`. Sprzedaż, status posiadacza, rezerwacje i karta wędkarza nie powtarzają tych warunków po swojemu.
- **Przeniesienie łowiska do innej organizacji** (zmiana firmy łowiska albo właściciela firmy) **nie przepina pozwoleń
  i nie jest blokowane**: zakup zachowuje `organization_id` sprzedaży. Formularz łowiska i firmy ostrzega przed zapisem
  liczbą żywych pozwoleń sprzedanych w łowiskach albo obejmujących je (`PermitTransferWarning`), bez obietnic co do
  skutków. ⚠️ **Otwarte:** relacja wędkarza przechodzi z łowiskiem, więc pozwolenie sprzedane w przeniesionym łowisku
  dalej daje tam status posiadacza, a nową organizację autoryzuje `PermitPurchasePolicy` (po organizacji łowiska
  sprzedaży) do anulacji i zwrotu. Rozstrzygnięcie czeka na osobne zadanie.

## 3. Numer pozwolenia (R4)

- **Numer jest unikalny w organizacji — pilnuje tego indeks `unique(organization_id, number)`**, nie tylko kod.
- **Domyślnie automat „RRRR/kolejny"** (`PermitSale::formatNumber()`, np. `2027/0042`): rok = rok początku sezonu rodzaju,
  kolejny = największy `number_sequence` tego roku w organizacji + 1. **Numer ręczny** z papierowego pozwolenia ma
  puste `number_year`/`number_sequence`; automat omija numer ręczny, który wygląda jak automatyczny (kolejny wolny,
  nie błąd). Zajęty numer ręczny → odmowa `NumberTaken`.

## 4. Potwierdzenie, rezygnacja i „To nie ja" (R2)

Logika: `App\Services\Permits\PermitLinking` (na `AnglerLinking`); strona: `PermitLinkController`.

- **Mail po wpisie** — oczekujące: `PermitRequestMail` z „Potwierdź" (token relacji wędkarza, **strona wspólna
  z rezerwacjami**) i „Zrezygnuj / to nie ja"; aktywne: `PermitNoticeMail` z samym „Zrezygnuj / to nie ja". Bez adresu
  e-mail — nic (jak przy rezerwacji). Limity wysyłki wspólne z rezerwacjami; przekroczenie, brak adresu przy wysyłce
  i błąd → „Do kontaktu".
- **Jedno kliknięcie „Potwierdź" potwierdza oczekujące rezerwacje i pozwolenia wędkarza w łowisku**
  (`ConfirmationSource::Link`); połączenie z kontem jest dobrowolne i też je potwierdza ([`rezerwacje.md`](rezerwacje.md) §3).
- **Token zarządzania pozwolenia** (`permit_purchases.manage_token_hash`, w bazie tylko SHA-256, niewypełnialny) dotyczy
  JEDNEGO pozwolenia i działa, dopóki pozwolenie jest żywe. Strona `/{locale}/pozwolenie/rezygnacja/{token}`
  (`PortalRoutes::PERMIT_PAGES`) — GET tylko pokazuje, POST z CSRF zmienia stan, ten sam limit prób co strony rezerwacji.
- ⚠️ **Rezygnacja wędkarza — jedna reguła dla linku z maila i konta: `PermitPurchase::anglerResignProblem()`**
  (zapis: `PermitLinking::resign()` → `PermitSale::resignByAngler()`, reguła sprawdzana ponownie pod blokadą wiersza
  pozwolenia). Odmowa, gdy pozwolenie nie jest żywe, ważność już się zaczęła, pozwolenie **opłacono online** (R85 —
  rezygnacja tylko przez łowisko) albo **na pozwoleniu są oczekujące lub potwierdzone rezerwacje** (R84 — najpierw trzeba
  je odwołać; zapis rezerwacji blokuje pozwolenia-kandydatów, więc rezerwacja równoległa jest widoczna albo czeka).
  Strona z linku i konto pokazują wtedy wyjaśnienie (`AnglerPermitView::resignBlockedMessage()`) zamiast przycisku,
  a POST z linku dostaje 409 bez zmian. Po rozpoczęciu ważności zostaje wyłącznie „To nie ja". Rezygnacja = anulacja
  (`CancellationReason::Angler`, wpłacone → „do zwrotu") i **zawsze** „Do kontaktu" — także z nieopłaconego (087, R83).
  Rezygnacja opiekuna anuluje kaskadowo
  pozwolenia dzieci (§2) — strona rezygnacji uprzedza o tym listą dzieci (`PermitGuardians::anglerNotice()`).
- **„To nie ja"** — prośba o powiązanie przestaje działać (token relacji zerowany, `AnglerLinking::withdrawRequest()`),
  token pozwolenia unieważniony, pozwolenie **nie anulowane**, tylko „Do kontaktu".
- **Z konta wędkarza (zadanie 068)** — „Potwierdź" (`PermitLinking::confirmFromAccount()`, `ConfirmationSource::Account`)
  i „To nie ja" (`notMeFromAccount()`) wyłącznie dla pozwolenia oczekującego, rezygnacja — `resignFromAccount()`.
  Każda akcja blokuje wiersz pozwolenia, potem relacji, i sprawdza, że relacja jest `linked` z tym kontem.
  ⚠️ Kolejność blokad pozwolenie → relacja (jak sprzedaż, §2) — nie odwracaj.

## 5. Ekrany operatora

- **„Pozwolenia wędkarzy" (`ManagePermitPurchases`) w grupie „Obsługa" sub-nawigacji zaraz za „Rezerwacjami"** — lista pozwoleń sprzedanych
  w łowisku (numer, rodzaj z sezonem, posiadacz albo dziecko z opiekunem, status z płatnością i „Do kontaktu", kwota,
  łowisko sprzedaży z liczbą łowisk zakresu), filtry statusu, płatności, rodzaju i „Źródło”. Tabela deleguje do
  `PermitPurchaseResource::table()`. Pod statusem (`statusDescription()`): „Płatność: …” (087, jak w rezerwacjach)
  i znacznik „🛒 online” z numerem zamówienia (078 R71); podpowiedź statusu mówi, że aktywne nieopłacone nie uprawnia.
- **„Dodaj pozwolenie" to PEŁNA strona** (`CreatePermitPurchase`, `?fishery=`), sekcja wędkarza wspólna z formularzem
  rezerwacji (`ReservationFormSchema::newAnglerSection()` — podpowiedź istniejącego wędkarza, zadanie 052) i polem
  „Płatność" (domyślnie „nieopłacone"; wartość od klienta tylko ze statusów ręcznych, 087). Lista rodzajów
  = aktywne rodzaje organizacji łowiska z zakresem obejmującym łowisko; rodzaj i relacja wędkarza od klienta są wyszukiwane
  ponownie w TYM łowisku przy zapisie.
- **Akcje wiersza to modale** (`PermitPurchaseActions`: potwierdź, „Oznacz jako opłacone", „Płatność…", „Anuluj…"
  — jedna akcja, okno mówi, czy powstanie zwrot — i „oznacz jako załatwione"); akcja zbiorcza „Oznacz jako opłacone"
  (087). Akcji płatności nie ma przy pozwoleniu z zakupu online ani nieżywym (`manualPaymentProblem()`) — świadome
  odstępstwo na warunkach `ReservationActions`: rekord z zawężonego zapytania, polityka w `visible()` i w `action()`,
  zapis przez `PermitSale`.
- **„Do kontaktu" (`ManageToContact`) to wspólna kolejka z rezerwacjami** — reguły w [`rezerwacje.md`](rezerwacje.md) §1;
  wiersz pozwolenia pokazuje płatność („Do zwrotu" po anulacji wpłaconego).
- Karta wędkarza („Wędkarze") pokazuje pozwolenia osoby obejmujące to łowisko, z łowiskiem sprzedaży (063) i płatnością; lista
  rodzajów ma kolumnę „Sprzedane / limit".
- Lista „Pozwolenia wędkarzy" łowiska pokazuje wyłącznie pozwolenia SPRZEDANE w tym łowisku (akcje należą do łowiska
  sprzedaży). Status posiadacza w rezerwacji — §6.
- **Anulacja pozwolenia z rezerwacjami zapisanymi na nim** (064, R3): okno akcji wymienia oczekujące
  i potwierdzone rezerwacje na pozwoleniu (`PermitPurchase::reservationsNotice()`), a wiersz pozwolenia na „Do kontaktu"
  (rezygnacja linkiem) — tę samą informację. Rezerwacje **zostają** z zamrożonymi warunkami i wskazaniem pozwolenia;
  operator anuluje je sam, jeśli trzeba. Anulacja przez operatora nie koliduje z ADR-027 (anulacja pozwolenia nie jest
  zmianą konfiguracji).
- ⚠️ **Pozwolenia opłaconego online łowisko nie anuluje i nie zmienia jego płatności** (078 R72, R150; 087):
  `PermitSale::cancel()` odmawia (`PermitSaleProblem::OnlineCancellation`), także gdy anulacja pozwolenia opiekuna
  pociągnęłaby kaskadą pozwolenie dziecka opłacone online. „Anuluj…” i akcje płatności są ukryte, wyjaśnienie
  w podpowiedzi statusu (`onlineLockedHint()`).
  Poza tym anulacja przez operatora nie ma blokad z §4 (rezerwacje na pozwoleniu niczego nie blokują).

## 6. Pozwolenie w rezerwacji (zadanie 064)

- **Co pozwolenia dają w pobycie, ustala WYŁĄCZNIE `App\Services\Permits\PermitEntitlements`** — zapis rezerwacji
  (`ReservationBooking`, krok 4a), podgląd formularza (`ReservationFormQuote`) i nikt więcej. Wejście: osoba wędkarza
  (`organization_angler_id`; relacja bez zakładania — `FisheryAnglerResolver::known()`), stanowisko, pobyt. Wynik
  (`PermitEntitlement`): dobrane pozwolenie, odmowa z wymogu, pozwolenie z wyczerpanym limitem, rodzaje ważne w całym
  pobycie (wymóg usług, 059) i limit pozostały po rezerwacji.
- **Liczą się wyłącznie pozwolenia `Active` i WPŁACONE** (opłacone albo płatne na miejscu — 087, R77, R80; oczekujące
  i nieopłacone nie uprawniają, choć zajmują limit sprzedaży), **nie „dla dziecka"** (posiadaczem jest dziecko,
  a rezerwacja zapisuje się na opiekuna), kupione w dowolnym łowisku organizacji, których ZAMROŻONY zakres obejmuje
  łowisko stanowiska. Dotyczy wszystkiego: cena posiadacza, wymóg stanowiska, dobór i limity, wymóg usług, ulga dnia.
  Żaden ekran ani serwis nie sprawdza płatności sam.
- **Powód „pozwolenie nieopłacone" (087, R82)** — gdy jedynym brakiem jest płatność: aktywne niewpłacone pozwolenie
  wymaganego rodzaju ważne w pobycie (w dniu) daje odmowę `SaleUnavailabilityReason::PermitUnpaid` zamiast
  `PermitHoldersOnly`/`PermitNotCoveringStay`; usługa z wymogiem — `ServiceUnavailabilityReason::PermitUnpaid`
  (`unpaidPermitIds` przez `StayOffer` → `PositionServices`); brak ceny posiadacza — `PermitEntitlement::$unpaid`
  (formularz rezerwacji panelu pokazuje pozwolenie jako nieopłacone). Pozwolenie kupowane w tym samym zamówieniu
  ma pierwszeństwo przed tym powodem.
- **Sezon a pobyt:** doba należy do sezonu, gdy dzień jej rozpoczęcia leży w `valid_from`–`valid_to`.
  - **stanowisko z wymogiem** (058) przyjmuje wyłącznie pozwolenie WYMAGANEGO RODZAJU ważne w CAŁYM pobycie — inaczej
    odmowa `PermitHoldersOnly` (brak rodzaju) albo `PermitNotCoveringStay` (rodzaj jest, sezon nie obejmuje pobytu);
  - **stanowisko bez wymogu** — wystarczy jedna doba w sezonie, a cena posiadacza obejmuje cały pobyt (na korzyść
    wędkarza). Znacznik posiadacza jest jeden na rezerwację ([`cennik.md`](cennik.md) §4).
- **Dobór:** pierwsze z wolnym limitem, przy równych — wcześniejszy koniec ważności (potem starsze). Ręcznego wyboru
  nie ma; formularz pokazuje wynik reguły i limit pozostały po rezerwacji.
- **Limity rodzaju** (`PermitLimits`) liczą się po rezerwacjach zapisanych na pozwoleniu (`reservations.permit_purchase_id`),
  więc wspólnie dla całego zakresu łowisk — **wyłącznie pobytów w dobach** (`kind = stay`; dniówki i wejściówki limitów
  nie zużywają, 084-R9). „Naraz" — oczekujące i potwierdzone, których pobyt się nie skończył; „doby
  w miesiącu" — doby oczekujących i potwierdzonych w miesiącu dnia rozpoczęcia doby. Zmieniana rezerwacja nie liczy się
  sama ze sobą. Progi czyta z RODZAJU (nie są zamrażane w zakupie).
  ⚠️ **Liczą się też pobyty trzymane przez zamówienia online w toku** (`PermitLimits::heldStays()`: pozycje rezerwacji
  zamówień `Order::holding()` z `snapshot.permit_purchase_id` tego pozwolenia) — zamówienie zajmuje limit od blokady,
  nie dopiero od opłacenia. Podgląd w konfiguratorze portalu pomija zamówienia WŁASNEGO konta
  (`excludingOrdersOfUserId`), bo nowe zamówienie i tak zamknie poprzednie; zapis zamówienia liczy już po tym zamknięciu.
  - stanowisko z wymogiem i wszystkie pasujące pozwolenia bez wolnego limitu → odmowa `PermitLimitReached`;
  - ⚠️ stanowisko bez wymogu i wyczerpany limit → rezerwacja **bez pozwolenia**, po cenie bez zniżki — nie odmowa
    (bez pozwolenia to stanowisko i tak wolno zarezerwować).
- **Pozwolenie przyszłe (zadanie 076)** — rodzaj kupowany w tym samym zamówieniu co pobyt, podany jawnie:
  `PermitEntitlements::resolve(…, purchasing: [rodzaje])`. Liczy się jak posiadane (wymóg stanowiska, cena posiadacza,
  wymóg usług, limity rodzaju liczone od zera), z tymi samymi regułami sezonu i bez rodzajów „dla dziecka". Wynik niesie
  RODZAJ w `PermitEntitlement::$future` (zakupu jeszcze nie ma), a `offerHolding()` daje wtedy `Holder`.
  ⚠️ **Posiadane ma pierwszeństwo:** pozwolenie przyszłe wchodzi dopiero, gdy żadne posiadane nie zostało dobrane,
  a posiadacz z wyczerpanym limitem na stanowisku z wymogiem dostaje odmowę także wtedy, gdy dokłada inny rodzaj.
  Parametr podają wyłącznie `ReservationBooking::hold()` (zamówienie) i `StayConfigurator` (podgląd) — wpis operatora nie.
- **Wyjątek operatora z powodem (R2)** — `TermsExceptionKind::Permit` z `rule` = powód odmowy, ten sam mechanizm co
  reguły sprzedaży (`BookingExceptions::forPermit()`, pole „powód wyjątku" formularza). Wymóg przekroczony →
  rezerwacja bez pozwolenia, cena bez zniżki; limit przekroczony → rezerwacja NA tym pozwoleniu, ponad limit, z ceną
  posiadacza. Kanał wędkarza nie zapisuje wyjątków nigdy.
- ⚠️ **Wiersze pozwoleń-kandydatów blokowane (`lockForUpdate`, rosnąco po id) PRZED liczeniem limitów**, po blokadzie
  stanowisk — dwie równoległe rezerwacje na tym samym pozwoleniu liczą limit kolejno. Nie przenoś liczenia przed blokadę.
  Liczenie widzi zapisy poprzednika tylko dlatego, że transakcja biegnie w READ COMMITTED (`dostepnosc.md` §6).
- **Zamrożone:** `reservations.permit_purchase_id` i `reservation_terms.permit` (id zakupu i rodzaju, nazwa, numer,
  sezon; `SCHEMA_VERSION` 3). Zmiana warunków bez zmiany ceny (`BookingChange::keepsPrice()`) zachowuje pozwolenie,
  status posiadacza i wyjątki `Permit` razem z ceną, którą wyznaczyło — bez ponownego doboru, także gdy pozwolenie
  anulowano albo oznaczono jako nieopłacone po rezerwacji albo wędkarz kupił pozwolenie później. Zmiana terminu,
  stanowiska lub obsady dobiera pozwolenie od nowa — nieopłacone się nie liczy (087, R81).
- **Pozwolenie w DNIU (dniówka, wejściówka — zadanie 084)** ustala `PermitEntitlements::forDay()`: te same kandydaty,
  ważne w tym dniu; wymóg stanowiska tylko przy dniówce; spośród pasujących — **najkorzystniejsze dla wędkarza**
  (`MostFavourablePermit`, jedyny dom tej reguły), bez limitów i bez blokady wierszy. Szczegóły:
  [`dniowki.md`](dniowki.md) §4.
- **Panel:** pasek kalendarza ma ikonę posiadacza (`ReservationCalendarBar::permitLabel()`), lista rezerwacji — filtr
  „Posiadacz pozwolenia", szczegóły — wiersz „Pozwolenie", rozbicie ceny — nazwę pozwolenia przy zniżce.

## 7. Kopia danych posiadacza przy pozwoleniu (zadanie 072)

- **Numer karty wędkarskiej i zdjęcie posiadacza zamrażają się przy wpisie** (ADR-033, R91):
  `permit_purchases.holder_card_number` i `holder_photo_path` — **osobna kopia pliku** (`AnglerPhotos::copyForPermit()`),
  więc zmiana albo usunięcie zdjęcia w koncie kopii nie rusza. Zapis w `PermitSale::write()` (`holderCopy()`): pola
  wymagane DZIŚ przez łowisko sprzedaży; numer — wartość z wpisu; zdjęcie — z konta, wyłącznie gdy łowisko sprzedaży
  je widzi (relacja `linked` i udostępnienie, `AnglerDataSharing::visibleValue()`). Pozwolenie dla dziecka — bez kopii
  (R24). Kopia pliku powstaje wewnątrz transakcji zapisu, więc `holderCopy()` rejestruje jej usunięcie na wypadek
  wycofania (`DB::afterRollBack()`) — odmowa dalszej pozycji zamówienia nie zostawia osieroconego pliku.
- **Zakup online** (zadanie 077): kopia powstaje przy REALIZACJI zamówienia, z danych konta — numer karty i zdjęcie,
  które łowisko sprzedaży widzi po połączeniu relacji i udostępnieniu pól wymaganych (`PurchaseRelation` →
  `AnglerDataSharing::shareRequired()`). Brak danych wymaganych blokuje płatność wcześniej, na podsumowaniu
  ([`zakup-online.md`](zakup-online.md) §7).
- **Wpis operatora (R29):** pole „Numer karty wędkarskiej” tylko, gdy łowisko go wymaga i rodzaj nie jest „dla dziecka”;
  podpowiedź z konta wyłącznie z relacji wędkarza z ŁOWISKIEM FORMULARZA i wyłącznie pola udostępnionego temu łowisku
  (`PermitHolderData`) — wędkarz wybrany z innego łowiska organizacji nie niesie danych tamtego łowiska. Wartość trafia
  do kopii, nie do konta. Zdjęcia operator nie wgrywa; brak danych nie blokuje wpisu.
- **Kopię widzi każde łowisko z zamrożonego zakresu** (R33) — `PermitPurchasePolicy::viewHolderData()` (bez nowego
  literału uprawnienia): akcja wiersza „Dane posiadacza” na liście pozwoleń i kolumna numeru w podglądzie wędkarza.
  Zdjęcie kopii — wyłącznie trasa `angler-photos.permit` ([`autoryzacja.md`](autoryzacja.md) §9).
- **Poprawka numeru w kopii (R30/R98)** — `PermitSale::correctHolderCardNumber()` (blokada wiersza pozwolenia),
  akcja „Popraw numer karty” z `PermitPurchasePolicy::update`; kolumna jest wypełnialna, więc zmiana trafia do kanału
  `reservations` ([`dziennik-zmian.md`](dziennik-zmian.md) §6). Konto wędkarza zostaje bez zmian.

## 8. Oferta w portalu i dobór pozwolenia do stanowiska (zadanie 077)

- **Które rodzaje wędkarz widzi i może kupić online, mówi wyłącznie `PermitOffer`** — zakładka „Pozwolenia” strony
  łowiska, strona zakupu i dobór do stanowiska czytają te same karty (`PermitOfferCard`). W ofercie: rodzaj aktywny,
  organizacji łowiska, obejmujący łowisko, **z ceną**, z sezonem trwającym albo przyszłym (przedsprzedaż); tylko tam,
  gdzie działa zakup online (`OnlineSale::availableIn()` — bez warunku publicznej dostępności,
  [`zakup-online.md`](zakup-online.md) §1). Stany karty: do kupienia, „Masz to pozwolenie” (własne żywe
  pozwolenie tego rodzaju na nakładający się sezon — osoba wyłącznie z relacji POŁĄCZONEJ z kontem), „Masz to
  pozwolenie — nieopłacone” (żadne z nich nie jest wpłacone, 087 R85 — bez opłacania istniejącego w zamówieniu
  online), „Wyprzedane”. Konfigurator rezerwacji przy odmowie `PermitUnpaid` nie proponuje pozwoleń do kupienia —
  pokazuje powód („opłać je w łowisku”).
- **„Ostatnie sztuki”** — `PermitSalesCount::isLastUnits()`: pozostało najwyżej `LAST_UNITS_THRESHOLD` (5) miejsc, licząc
  żywe pozwolenia i miejsca trzymane przez zakupy w toku (`remainingOf()`); bez liczby na ekranie. Drugiego literału
  progu nie dopisuj.
- ⚠️ **Karta to podpowiedź, nie gwarancja** — stan może się zestarzeć między wyświetleniem a kliknięciem. Reguły
  sprzedaży sprawdza `PermitSale::reserve()` pod blokadą; ekran nie powtarza ich po swojemu.
- **Dobór do stanowiska — `PermitsForStay::for(Position, pierwsza doba, liczba dób, ?User)`**: rodzaje spełniające wymóg
  stanowiska (`PositionPermitRequirement::requiredIds()`), które wędkarz może kupić (karta „do kupienia”), nie „dla
  dziecka”, z sezonem obejmującym CAŁY pobyt (`PermitEntitlements::stay()` — ta sama reguła doby co u posiadacza).
  Kolejność: cena rosnąco, potem nazwa; bez domyślnego wyboru, jedyne pasujące jest zaznaczone (`preselected()`).
  Ekran doboru buduje konfigurator rezerwacji ([`zakup-online.md`](zakup-online.md) §8).
