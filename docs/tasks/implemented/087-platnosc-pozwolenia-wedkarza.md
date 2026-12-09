# 087 — Płatność pozwolenia wędkarza

## Opis problemu

Rezerwacja ma osobny status płatności (`payment_status`, enum `PaymentStatus`: nieopłacona, opłacona, płatne na miejscu,
do zwrotu). Ten status ma skutki w systemie:
- „opłacona” potwierdza oczekującą rezerwację (`ConfirmationSource::Payment`);
- anulacja opłaconej rezerwacji ze zwrotem ustawia „do zwrotu”;
- jest widoczny w kalendarzu, na liście, u wędkarza i na karcie wędkarza;
- przy zakupie online ustawia go płatność zamówienia.

Pozwolenie wędkarza (`permit_purchases`, zadanie 062) nie ma pola płatności. Informacja o wpłacie jest tylko pośrednio:
- **w stanie pozwolenia:** „anulowane” (bez wpłaty) i „zwrócone” (wpłata oddana poza systemem), R3 z 062 — i tylko
  przy anulacji;
- **przy zakupie online:** przez powiązanie pozycja zamówienia → zamówienie → płatność.

Dla pozwolenia wpisanego przez operatora (kasa, przelew, „zapłacę przy pierwszym przyjeździe”) system nie wie, czy
wędkarz zapłacił. Nieopłacone pozwolenie daje dziś pełne uprawnienia posiadacza: wymóg stanowiska (058), cenę posiadacza
(060), wymóg usług (059), ulgę w dniówkach (083/084). Aplikacja nie działa produkcyjnie, więc zmianę modelu
najtaniej zrobić teraz, przed etapem 6.

## Wymagania

### Status płatności pozwolenia

- Kolumna `payment_status` na `permit_purchases` z **tym samym enumem `PaymentStatus`** co rezerwacje; domyślnie
  **nieopłacone** (R78).
- Każde pozwolenie ma **własną płatność**, także pozwolenie dla dziecka — niezależnie od pozwolenia opiekuna (R79).
- **Zapis wyłącznie przez `PermitSale`** — nowa metoda wzorem `ReservationBooking::setPaymentStatus()`, z blokadą
  wiersza i wpisem w dzienniku zmian.
- **„Wpłacone” = „opłacone” albo „płatne na miejscu”** (R80, R84) — jedna reguła w jednym miejscu (metoda enuma, np.
  `PaymentStatus::isSettled()`), używana przez uprawnienia, potwierdzenie i anulację pozwolenia. „Płatne na miejscu”
  mogło już zostać opłacone, a nikt do tego nie wraca. Zachowanie rezerwacji bez zmian.
- **Wpłata potwierdza:** ustawienie płatności „wpłaconej” na pozwoleniu oczekującym potwierdza je (stan aktywne,
  źródło potwierdzenia `ConfirmationSource::Payment`) — R75, R84.
- **Pozwolenie z zakupu online** dostaje „opłacone” przy realizacji zamówienia (`zakup-online.md`); operator nie zmienia
  go ręcznie — odmowa w serwisie i ukryte akcje, wzorem `Reservation::manualPaymentProblem()`.

### Uprawnienia tylko z opłaconego pozwolenia (R77)

- **`PermitEntitlements` uwzględnia wyłącznie pozwolenia aktywne i wpłacone** (opłacone albo płatne na miejscu) — dotyczy wszystkiego, co pozwolenie daje
  w pobycie i w dniu: status posiadacza i cena posiadacza (060), wymóg pozwolenia stanowiska (058), dobór pozwolenia
  i limity rodzaju (058), wymóg pozwolenia usług (059), ulga w dniówkach i wejściówkach (083/084, `forDay()`).
  Reguła ma jedno miejsce (`PermitEntitlements`) — żaden ekran ani serwis nie sprawdza płatności sam.
- **Pozwolenie z tego samego zamówienia** (076, `future`) liczy się jak dziś — zostaje opłacone razem z rezerwacją.
- **Rezerwacje już zapisane na pozwoleniu** zachowują zamrożone warunki (ADR-026). Reguła działa przy nowym zapisie
  i przy zmianie rezerwacji: `rebook()` bez zmiany tego, co kształtuje cenę, zachowuje zamrożone warunki; zmiana terminu,
  stanowiska lub obsady dobiera pozwolenie od nowa — nieopłacone się nie liczy (R81).
- **Osobny powód odmowy „pozwolenie nieopłacone”** (R82) — nowy przypadek w słowniku powodów (G11:
  `SaleUnavailabilityReason` / `BookingProblem`), gdy jedynym brakiem jest płatność: odmowa stanowiska z wymogiem,
  usługi z wymogiem i brak ceny posiadacza są odróżnione od braku pozwolenia. Treść dla wędkarza: „Opłać pozwolenie
  w łowisku, żeby korzystać z uprawnień”.
- **Zakup online (R85):** wędkarz z aktywnym, nieopłaconym pozwoleniem rodzaju X wybiera stanowisko wymagające X —
  reguła „jedno danego rodzaju na osobę” nie pozwala kupić X ponownie, więc X znika z listy pozwoleń do kupienia,
  a konfigurator pokazuje powód „pozwolenie nieopłacone” z informacją, że trzeba je opłacić w łowisku. Bez opłacania
  istniejącego pozwolenia w zamówieniu online. Karta X w zakładce „Pozwolenia” strony łowiska — „Masz to pozwolenie —
  nieopłacone”.
- Limit sprzedaży i reguła „jedno pozwolenie danego rodzaju na osobę” liczą pozwolenia żywe jak dziś — **bez względu
  na płatność**.

### Anulacja i zwrot zamiast stanu „zwrócone” (R76, wariant b)

- Stan pozwolenia **„zwrócone” (`Refunded`) znika**. Anulacja pozwolenia wpłaconego (opłacone albo płatne na miejscu,
  R84) ustawia stan „anulowane” i płatność „do zwrotu”; anulacja nieopłaconego — „anulowane” bez zmiany płatności.
- Akcje „Anuluj…” i „Zwrot…” łączą się w jedną „Anuluj…” (okno akcji mówi, czy powstanie zwrot). Sprawę zwrotu zamyka
  „Oznacz jako załatwione” na „Do kontaktu”, jak w rezerwacjach.
- Rezygnacja wędkarza z linku i z konta (062, 068): jak anulacja (wpłacone → „do zwrotu”) i — **zawsze, także przy
  nieopłaconym** — „Do kontaktu”, jak dziś (R83).
- Kaskada na pozwolenia dzieci (`PermitGuardians`) — każde dziecko według własnej płatności.
- **Wpis pozwolenia dla dziecka** wymaga żywego pozwolenia opiekuna jak dziś — **bez względu na jego płatność** (R86).
- Blokady pozwolenia opłaconego online (078 R72) bez zmian.

### Ekrany

- **Panel łowiska — „Pozwolenia wędkarzy”:** kolumna płatności pod statusem (jak w rezerwacjach), filtr płatności,
  akcje „Płatność…” i „Oznacz jako opłacone” w menu wiersza i w szczegółach, akcja zbiorcza „Oznacz jako opłacone”.
- **Formularz wpisu pozwolenia (062):** pole „Płatność”, domyślnie „nieopłacone”.
- **Karta wędkarza („Wędkarze”)** i szczegóły pozwolenia: status płatności.
- **Portal — „Moje pozwolenia” (068):** status płatności; pozwolenie nieopłacone (nie „wpłacone”) ma informację „Nie daje
  uprawnień do czasu opłacenia w łowisku” i nie pokazuje pasków limitów.
- Etykiety i kolory płatności z `PaymentStatus` — jeden słownik dla rezerwacji i pozwoleń.

### Migracja danych

- `payment_status` = „nieopłacone” dla pozwoleń wpisanych przez operatora (R78), „opłacone” dla pozwoleń z opłaconego
  zamówienia online.
- Stan „zwrócone” → „anulowane” z płatnością „do zwrotu”.
- Pozwolenia z danych testowych tracą uprawnienia do czasu opłacenia — skutek przyjęty (aplikacja nie działa produkcyjnie).

## Kryteria akceptacji

- [ ] Pozwolenie ma status płatności, domyślnie „nieopłacone”; pozwolenie dla dziecka — własny.
- [ ] Ustawienie „opłacone” albo „płatne na miejscu” na pozwoleniu oczekującym je potwierdza (źródło `Payment`).
- [ ] Nieopłacone pozwolenie nie daje: ceny posiadacza, dostępu do stanowiska z wymogiem, usług z wymogiem, ulgi
      w dniówkach; „opłacone” i „płatne na miejscu” — dają (testy `PermitEntitlements` dla doby i dnia).
- [ ] Zmiana terminu, stanowiska lub obsady rezerwacji na nieopłaconym pozwoleniu dobiera pozwolenie od nowa;
      zmiana bez wpływu na cenę zachowuje zamrożone warunki (testy).
- [ ] Portal: wędkarz z nieopłaconym pozwoleniem wymaganego rodzaju widzi powód „pozwolenie nieopłacone”, a rodzaj
      nie jest proponowany do kupienia (test).
- [ ] Odmowa z powodu nieopłaconego pozwolenia ma własny powód, odróżniony od braku pozwolenia.
- [ ] Pozwolenie z zakupu online jest opłacone po realizacji zamówienia; operator nie zmienia jego płatności (test negatywny).
- [ ] Stanu „zwrócone” nie ma; anulacja wpłaconego → „anulowane” + „do zwrotu”; rezygnacja wędkarza zawsze trafia
      na „Do kontaktu”; migracja przenosi istniejące dane.
- [ ] Lista „Pozwolenia wędkarzy”: kolumna, filtr, akcje i akcja zbiorcza płatności; „Moje pozwolenia” pokazuje
      płatność i brak uprawnień przy nieopłaconym.
- [ ] Testy utworzone i zmienione w zadaniu zielone; Pint.

## Zakres testów

- **Tier:** wyjątek — bez tieru na koniec zadania (decyzja autora, 09.12.2026).
- **Uruchamiamy:** w trakcie implementacji — testy utworzone lub zmienione w zadaniu
  (`docker compose exec app php artisan test --filter="<klasy testów dotknięte w zadaniu>"`).
- **Uzasadnienie:** zmiana dotyka migracji i rdzenia uprawnień (wyzwalacze T3), ale pełny pakiet przechodzi świadomie
  do `/review-implementation` (Krok 1). `/implement-task` raportuje, które klasy testów uruchomił — pełnego pakietu
  **nie** uruchamia.

## Zakres wyłączeń

- Prawdziwy operator płatności, płatność pozwolenia online poza zamówieniem, częściowe płatności i zaliczki.
- Wykonanie zwrotu w systemie — zwrot dalej poza systemem (D7).
- Zmiana treści maili o pozwoleniach (poza etykietami, jeśli szablon pokazuje stan).
- Wpływ płatności na limit sprzedaży i regułę „jedno na osobę”.

## Zmiany dokumentacji

- [ ] `docs/conventions/pozwolenia-wedkarzy.md` — §2 (stany, płatność, anulacja), §5 (ekrany), §6 (uprawnienia tylko
      z opłaconego), §4 (rezygnacja)
- [ ] `docs/conventions/zakup-online.md` — realizacja ustawia płatność pozwolenia
- [ ] `docs/conventions/dniowki.md`, `cennik.md` §5 — posiadacz = pozwolenie aktywne i opłacone
- [ ] `docs/conventions/strona-publiczna.md` — „Moje pozwolenia”
- [ ] `docs/adr/ADR-033-…` — „Aktualizacja”: uprawnienia tylko z opłaconego pozwolenia, płatność jako osobny wymiar
- [ ] `docs/project/POZWOLENIA-DLUGOOKRESOWE.md` — założenie: pozwolenie uprawnia po opłaceniu
- [ ] `CHANGELOG.md` — wpis w changelogu

## Ograniczenia techniczne

- **Nie zaczynać przed zakończeniem 086** (trwa implementacja; zmiana dotyka `PermitEntitlements::forDay()`).
- Pliki konwencji: `pozwolenia-wedkarzy.md`, `rezerwacje.md` (wzór płatności), `zakup-online.md`, `dniowki.md`,
  `cennik.md`, `strona-publiczna.md`, `autoryzacja.md`, `dziennik-zmian.md`.
- Zapis płatności i anulacji wyłącznie przez `PermitSale`; uprawnienia wyłącznie w `PermitEntitlements`.
- Akcje na pozwoleniu jako modale (`PermitPurchaseActions`) — warunki odstępstwa z `rezerwacje.md` §1.

## Rozstrzygnięcia

Decyzje autora z 09.12.2026:

- **R75 — opłacenie oznacza potwierdzenie** pozwolenia oczekującego, jak w rezerwacjach.
- **R76 — wariant (b):** stan „zwrócone” znika; anulacja opłaconego = „anulowane” + płatność „do zwrotu”, sprawę zamyka
  „Oznacz jako załatwione”.
- **R77 — nieopłacone pozwolenie nie daje uprawnień** wynikających z posiadania pozwolenia — większa zmiana, ale konieczna.
- **R78 — domyślnie „nieopłacone”** — przy wpisie i w migracji pozwoleń operatora.
- **R79 — pozwolenie dla dziecka ma własną płatność.**
- **Testy:** bez tieru na koniec zadania; w trakcie — testy utworzone i zmienione; pełny pakiet w `/review-implementation`.
  Zadanie zawiera migrację (wyzwalacz T3) — pełny pakiet jest **odroczony**, nie pominięty.

Rozstrzygnięcia `/review-task` (09.12.2026):

- **R80 — „płatne na miejscu” uprawnia jak „opłacone”** — mogło zostać już opłacone na miejscu, a nikt do tego nie wraca.
- **R81 — zmiana rezerwacji dobiera pozwolenie od nowa** przy zmianie terminu, stanowiska lub obsady; zmiana bez wpływu
  na cenę zachowuje zamrożone warunki.
- **R82 — osobny powód odmowy „pozwolenie nieopłacone”** — wędkarz i operator wiedzą, że pozwolenie jest, a brakuje wpłaty.
- **R83 — rezygnacja wędkarza zawsze trafia na „Do kontaktu”**, także z nieopłaconego pozwolenia — jak dziś.
- **R84 — „płatne na miejscu” w pełni jak „opłacone”:** potwierdza oczekujące pozwolenie i przy anulacji daje „do zwrotu”
  — jedna reguła „wpłacone” bez wyjątków.
- **R85 — zakup online przy nieopłaconym pozwoleniu wymaganego rodzaju:** komunikat „opłać w łowisku”, rodzaj nie jest
  proponowany do kupienia; bez opłacania istniejącego pozwolenia w zamówieniu.
- **R86 — pozwolenie dla dziecka wymaga żywego pozwolenia opiekuna bez względu na jego płatność.**
- **R87 — bez nowego ADR-u:** zmiana definicji posiadacza i płatność jako osobny wymiar — sekcja „Aktualizacja”
  w ADR-033 przy implementacji (wariant już podjętej decyzji).

## Powiązane ADR-y

- [ADR-033 — Posiadacz pozwolenia wędkarza](../../adr/ADR-033-posiadacz-pozwolenia-wedkarza.md) — sekcja „Aktualizacja” w ramach zadania (R87)
- [ADR-026 — Zamrożenie warunków rezerwacji](../../adr/ADR-026-zamrozenie-warunkow-rezerwacji.md)
