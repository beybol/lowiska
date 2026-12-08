# 068 — „Moje pozwolenia”

## Opis problemu

Po etapie 4.2 wędkarz może mieć pozwolenia długookresowe wpisane przez operatora (062), w tym pozwolenia dla
dzieci kupione przez opiekuna, a rezerwacje zapisują użyte pozwolenie i liczą limity (064). Wędkarz nie widzi
tego nigdzie poza mailem.

## Wymagania

- **Sekcja „Moje pozwolenia”** w koncie wędkarza (066): pozwolenia aktywne, oczekujące na potwierdzenie i historia.
  - nazwa rodzaju, numer, sezon, **zakres łowisk**, łowisko sprzedaży, status;
  - **pozostały limit** rezerwacji (aktywne naraz, doby w bieżącym miesiącu) — z tego samego miejsca, które liczy
    limit przy zapisie rezerwacji (064);
  - rezerwacje zrealizowane w ramach pozwolenia (z „Moich rezerwacji”);
  - **pozwolenia dla dzieci** kupione przez opiekuna — osobna grupa z imieniem i nazwiskiem dziecka.
- **Oczekujące na potwierdzenie:** „Potwierdź” i „To nie ja” dla zalogowanego właściciela połączonego konta — skutek
  jak z linku w mailu.
- **Pozwolenie bez limitu rezerwacji:** karta bez pasków, napis „bez limitu rezerwacji”.
- **Łowisko zakresu niepołączone z kontem:** w szczegółach pozwolenia informacja „obejmuje też X, z którym Twoje konto
  nie jest połączone” z przyciskiem do ekranu „Przekaż dane do łowiska” (067) — tylko gdy to łowisko ma niepołączony
  rekord na zweryfikowany adres konta.
- **Rezygnacja** z pozwolenia przed rozpoczęciem ważności — ta sama reguła co „Zrezygnuj” z maila (062); gdy na
  pozwoleniu są już rezerwacje — przycisk zablokowany z wyjaśnieniem.
- **Zakładka „Pozwolenia”** widoczna zawsze; bez pozwoleń — pusty stan.
- Widoczne wyłącznie pozwolenia relacji połączonych z kontem (jak rezerwacje w 066).

## Kryteria akceptacji

- [ ] Wędkarz widzi wyłącznie swoje pozwolenia i pozwolenia dzieci, które kupił; cudze przez podmienione ID → 404.
- [ ] Pozostały limit zgodny z liczeniem przy zapisie rezerwacji (jedna implementacja, test spójności).
- [ ] Rezygnacja przed ważnością działa jak z maila; po rozpoczęciu ważności przycisku nie ma; przy rezerwacjach
  na pozwoleniu — zablokowana z wyjaśnieniem (także po stronie serwera).
- [ ] „Potwierdź” / „To nie ja” sprawdza, że relacja należy do zalogowanego konta (z blokadą wiersza); obca → 404.
- [ ] Karta łowiska niepołączonego pojawia się wyłącznie przy niepołączonym rekordzie na zweryfikowany adres konta.
- [ ] Testy w zadeklarowanym zakresie zielone; pełny pakiet **odroczony** na koniec sesji. Pint.

## Zakres testów

- **Tier:** T2
- **Uruchamiamy:** `docker compose exec app php artisan test --filter="Permit|Portal|Reservation|Angler|Account"`
- **Uzasadnienie:** strony odczytu w portalu nad modelem z 062/064; bez migracji.

## Zakres wyłączeń

- Zakup pozwolenia w portalu — etap 7.
- Wydruk pozwolenia.

## Zmiany dokumentacji

- [ ] `docs/conventions/strona-publiczna.md` — konto wędkarza
- [ ] `docs/conventions/pozwolenia-wedkarzy.md` §4 — potwierdzenie i rezygnacja z konta, blokada rezygnacji (R84)
- [ ] `CHANGELOG.md` — wpis w changelogu

## Ograniczenia techniczne

- Po 062, 064, 066 i 067 (R17 korzysta z ekranu połączenia). Makieta: [`makieta-068-moje-pozwolenia.html`](../../project/mockups/makieta-068-moje-pozwolenia.html) (osobny plik).

## Rozstrzygnięcia

Decyzje autora z 08.12.2026 (numeracja pytań z makiety):

- **R16 — „Potwierdź” / „To nie ja” dla zalogowanego** przy pozwoleniu oczekującym — tak, spójnie z 066.
- **R17 — łowiska zakresu niepołączone z kontem:** informacja w szczegółach pozwolenia z możliwością połączenia
  (wprost do ekranu „Przekaż dane do łowiska” z 067). Bez niepołączonego rekordu w tym łowisku karty nie ma.
- **R18 — pozwolenie bez limitu:** bez pasków, napis „bez limitu rezerwacji”.
- **R19 — rezygnacja przy rezerwacjach na pozwoleniu:** blokada z wyjaśnieniem.
- **R20 — zakładka „Pozwolenia”** widoczna zawsze, z pustym stanem.

Rozstrzygnięcia z `/review-task` (08.12.2026):

- **R84 — blokada rezygnacji przy rezerwacjach to jedna reguła dla obu wejść** (decyzja autora):
  `PermitLinking::resign()` odmawia, gdy na pozwoleniu są aktywne rezerwacje (oczekujące i potwierdzone
  z `permit_purchase_id` tego pozwolenia) — z konta i z linku w mailu (062); strona z linku pokazuje wyjaśnienie.
  Zmienia zachowanie z 062 (operator dostawał tylko ostrzeżenie).
- **R85 — rezygnacja z pozwolenia opłaconego online zablokowana w demo** (decyzja autora, wspólna z 076/077):
  bez przycisku, serwer odmawia, tekst odsyła do łowiska. Do czasu etapu 7 dotyczy tylko danych z fabryk.
- **R86 — zakres odczytu w `AnglerAccount`:** pozwolenia relacji `linked` z `user_id` zalogowanego; obce id → 404.
- **R87 — „Potwierdź”** = `PermitSale::confirm(…, ConfirmationSource::Account)` po sprawdzeniu pod blokadą relacji,
  że jest `linked` z tym kontem (wzór `confirmFromAccount()`). **„To nie ja”** = `PermitLinking::notMe()`.
- **R88 — „Zarezerwuj stanowisko”** prowadzi do strony łowiska sprzedaży (kalendarz).
- **R89 — zakładka „Pozwolenia”** w nawigacji konta (hero) i w menu nagłówka.

Decyzje implementacyjne (08.12.2026, nocna seria — do potwierdzenia):

- **R175 — „Potwierdź” i „To nie ja” z konta wyłącznie dla pozwolenia oczekującego** (decyzja implementacyjna — do
  potwierdzenia): tak jak w wymaganiach; strona z linku w mailu nadal daje „To nie ja” także przy aktywnym.
- **R176 — rezygnacja z konta jako osobna strona** `…/moje-konto/pozwolenia/{id}/rezygnacja` (en `…/permits/{id}/cancel`),
  wzorem rezygnacji z rezerwacji (066), zamiast okna modalnego z makiety — portal działa bez skryptów (decyzja
  implementacyjna — do potwierdzenia).
- **R177 — grupy listy** (decyzja implementacyjna — do potwierdzenia): aktywne = status aktywne i sezon się nie skończył;
  czekające = oczekujące (bez względu na sezon — pozwolenie nie wygasa); dla dzieci = żywe, sezon się nie skończył
  (oczekujące dziecka też tu, z przyciskami); historia = anulowane, zwrócone i aktywne po sezonie (etykieta „Wygasło”).
- **R178 — limit** (decyzja implementacyjna — do potwierdzenia): pozwolenie dla dziecka limitów nie pokazuje (nie uprawnia
  do rezerwacji, 064); zamiast pasków z segmentem na jednostkę — jeden pasek postępu (próg dób w miesiącu bywa duży).
  Miesiąc „dób w miesiącu” — bieżący w strefie łowiska sprzedaży.
- **R179 — odmowy R84/R85 to nowe powody `PermitSaleProblem`** (`HasReservations`, `PaidOnline`) z regułą w jednym
  miejscu — `PermitPurchase::anglerResignProblem()`; anulacja przez operatora pozostaje bez blokady (konwencja §5)
  (decyzja implementacyjna — do potwierdzenia).
- **R180 — akcje z konta blokują wiersz pozwolenia, potem relacji** (kolejność sprzedaży), odwrotnie niż
  `AnglerLinking::confirmFromAccount()` dla rezerwacji (relacja → rezerwacja) — żeby nie zakleszczyć się ze sprzedażą
  pozwolenia dziecka (decyzja implementacyjna — do potwierdzenia).
- **R181 — pominięte z makiety:** wiersz „Numer karty wędkarskiej” (zadanie 072) i podpis o usłudze wymagającej
  pozwolenia na karcie; liczba rezerwacji w historii liczy wyłącznie rezerwacje z relacji połączonych z kontem
  (decyzja implementacyjna — do potwierdzenia).

## Powiązane ADR-y

- [ADR-033 — Posiadacz pozwolenia wędkarza](../../adr/ADR-033-posiadacz-pozwolenia-wedkarza.md)
