# 089 — Weryfikacja firmy oparta o konto w Tpay

## Opis problemu

Weryfikacja firmy jest dziś zaślepką:

- `companies.is_verified` to przełącznik, który admin ustawia ręcznie, a żadna reguła go nie czyta;
- kreator łowiska pokazuje krok „Verification transfer" o przelewie na 1 zł, za którym nic nie stoi;
- łowisko z niezweryfikowaną firmą da się opublikować i sprzedawać online.

Od podłączenia Tpay odbiorcą pieniędzy jest firma łowiska jako sprzedawca w Tpay. Sprzedaż może ruszyć dopiero po
zakończeniu weryfikacji u operatora, więc to **status konta w Tpay** ma decydować o weryfikacji firmy.

Chodzi też o ochronę przed oszustwem: bez tej bramki ktoś mógłby założyć fałszywe konto, opublikować ofertę
i przyjmować wpłaty poza systemem, np. BLIK-iem przez telefon. Za sprawdzenie prawdziwości danych odpowiadałaby
wtedy Fisherya.

## Wymagania

### Przebieg (ustalenia autora z 23.12.2026)

1. Po dodaniu firmy (formularz firmy albo kreator łowiska) system wysyła przez API zgłoszenie sprzedawcy do Tpay.
2. Po przyjęciu zgłoszenia łowisko dostaje od Fisherya mail z instrukcją, co dalej.
3. Tpay kontaktuje się z łowiskiem i przesyła link do aktywacji i weryfikacji. Weryfikacja toczy się między Tpay
   a łowiskiem, ze wsparciem Fisherya.
   *Do sprawdzenia na koncie testowym: czy Tpay wysyła link sam, czy przekazujemy `activationLink` z odpowiedzi.*
4. System **co godzinę** sprawdza status zgłoszonych kont.
5. Po potwierdzeniu konta łowisko dostaje mail, że płatności są gotowe i można rozpocząć sprzedaż.
6. Gdy weryfikacja się przeciąga: po **3 dniach** od zgłoszenia przypomnienie do łowiska, po **7 dniach** drugie
   do łowiska i informacja do administracji Fisherya, żeby skontaktować się z łowiskiem. Każde wychodzi raz na
   zgłoszenie, tylko w stanie „w weryfikacji"; wysyła je ta sama komenda godzinowa.

### Informacja przy dodawaniu firmy

- Widoczna przed zapisem w formularzu firmy i w kreatorze łowiska, tylko dla nowej firmy; bez pola zgody. Treść (PL i EN):

  > **Płatności obsługuje nasz partner, Tpay.** Po dodaniu firmy przekażemy do Tpay jej dane oraz dane osoby
  > kontaktowej. Aby rozpocząć sprzedaż, trzeba będzie dokończyć tam rejestrację i potwierdzić firmę. Łowisko możesz
  > konfigurować od razu, a opublikujesz je po potwierdzeniu firmy.

- Osoba kontaktowa to konto z reguły o adresie zgłoszenia (niżej). API wymaga jej imienia, nazwiska, telefonu i e-maila.
- **Konto bez nazwiska albo telefonu nie doda firmy** (R14): zapis odmawia z informacją, czego brakuje, i linkiem do
  profilu. Kreator łowiska mówi o tym na kroku firmy, nie po wypełnieniu całości. Admin dostaje komunikat przy polu
  „Owner" o brakach konta właściciela. Reguła działa tylko tam, gdzie działa weryfikacja (niżej).
- **NIP jest wymagany i sprawdzany** (cyfra kontrolna, reguła w `app/Rules/`), zapisywany jako same cyfry; unikalność
  porównuje zapis po normalizacji. Dotyczy tworzenia i edycji, także w demo (R13).

### Kiedy weryfikacja działa (R16)

- Decyduje konfiguracja dostępu do API kont Tpay, **niezależna od `PAYMENTS_DRIVER`** (sterownik `tpay` powstaje w 090):

  | Dostęp do API kont | Płatności | Zgłoszenia i sprawdzanie | Warunek weryfikacji |
  |---|---|---|---|
  | jest | dowolne, także demo | działają | obowiązuje |
  | brak | demo | nie wychodzą | uznany za spełniony |
  | brak | wyłączone (produkcja bez umowy) | nie wychodzą | obowiązuje — publikacja zablokowana |

- Reguła ma jeden dom; publikacja, `OnlineSale` i formularze pytają tylko tam.
- **Firmy sprzed włączenia weryfikacji** zgłasza ta sama komenda, na e-mail właściciela organizacji. Firma bez poprawnego
  NIP albo z niekompletnym kontem zostaje „niezgłoszona" z widocznym powodem. Łowiska już opublikowane nie są wtedy
  wycofywane, ale sprzedaż online w nich czeka na weryfikację.

### Status

- Stan konta u operatora — miejsce zapisu rozstrzyga [ADR-041](../adr/ADR-041-konto-sprzedawcy-u-operatora-platnosci.md): niezgłoszone, zgłoszenie nieudane, w weryfikacji, zweryfikowane, odrzucone.
  Osobno: weryfikacja cofnięta przez Tpay. Do tego identyfikator sprzedawcy, chwila zgłoszenia, weryfikacji i ostatniego sprawdzenia.
- `is_verified` przestaje być ręcznym przełącznikiem: znika z formularza i tabeli admina, a „zweryfikowana" wynika
  ze stanu konta. Jedna reguła w jednym miejscu. Kolumnę usuwa migracja, żeby nie została drugą prawdą.
- Stan widać przy firmie w obu panelach. Admin ma „Sprawdź teraz" i „Zgłoś ponownie";
  uprawnienie to metoda `CompanyPolicy` wymagająca `is_admin` (wzór: `FisheryPolicy::updateSlug()`), bez nowych uprawnień Shielda.
- **Istniejące konto Tpay:** admin może przypiąć jego identyfikator zamiast wysyłać zgłoszenie. System przyjmuje tylko
  konto widoczne w `GET /accounts` i z tym samym NIP co firma; stan bierze z Tpay, nie od admina. Przypadek rzadki —
  bez ekranu dla właściciela.
- **Adres zgłoszenia i maili:** e-mail konta, które dodaje firmę (operator organizacji). Gdy firmę dodaje admin —
  e-mail konta właściciela wskazanego w formularzu, nie admina. Adres zapisuje się przy zgłoszeniu.
- Krok „Verification transfer" znika z kreatora; jego miejsce zajmuje informacja o weryfikacji w Tpay.

### Skutki

- Brak zweryfikowanego konta **nie blokuje konfiguracji** łowiska.
- Brak zweryfikowanego konta **blokuje publikację** — nowy `PublicationIssue` z `blocksPublication()`; sprawdza go także
  sama akcja, jak dziś. Dotyczy również łowiska bez firmy.
- **Bramki nie da się obejść po publikacji:** opublikowanego łowiska nie można przepiąć na firmę bez zweryfikowanego konta
  ani zostawić bez firmy — sprawdza to zapis, w obu panelach.
- **Firmy zgłoszonej do Tpay albo mającej opublikowane łowisko nie da się usunąć** (R15) — w obu panelach, pojedynczo
  i zbiorczo, z komunikatem dlaczego. Dziś usunięcie firmy zostawia opublikowane łowisko z `company_id = null`.
- `OnlineSale::availableIn()` wymaga zweryfikowanego konta — druga warstwa, niezależna od publikacji.
- **Tpay cofa weryfikację:** sprzedaż online staje, a system wycofuje z portalu wszystkie łowiska firmy (`published_at` =
  `null`). Łowisko i administracja Fisherya dostają mail. Istniejące rezerwacje i pozwolenia bez zmian; wędkarz nadal
  widzi je na swoim koncie. Konta zweryfikowane są więc sprawdzane nadal, tą samą komendą.
- Po odzyskaniu weryfikacji łowisko **nie wraca samo** — właściciel publikuje je ponownie; mail o gotowości to mówi.
- ⚠️ Łowisko wycofuje wyłącznie jawne cofnięcie weryfikacji odczytane z Tpay. Błąd połączenia, brak odpowiedzi
  i nieznany status niczego nie wycofują.
- **NIP jest zablokowany dla właściciela od chwili zgłoszenia do Tpay** — sprawdza to zapis, nie tylko wyłączone pole
  (także pobranie danych z GUS). Zmienia go admin: stan konta wraca do „niezgłoszone", wychodzi nowe zgłoszenie,
  a opublikowane łowiska firmy są wycofywane jak przy cofnięciu weryfikacji.

### Odporność i bezpieczeństwo

- Zgłoszenie wychodzi po zapisie firmy, poza transakcją (`DB::afterCommit()` — kreator zapisuje firmę razem z łowiskiem),
  w żądaniu i z krótkim limitem czasu, bo na Cloud Run nie ma workera kolejki (ADR-004). Niedostępny Tpay nie blokuje dodania firmy; zgłoszenie ponawia
  komenda godzinowa.
- **Bez podwójnych kont:** API nie ma klucza idempotencji. Po niejednoznacznym wyniku (przekroczony czas) system przed
  ponowieniem szuka konta na liście `GET /accounts` po NIP.
- ⚠️ **Znalezione konto system przypina sam tylko wtedy, gdy zgadza się NIP i e-mail zgłoszenia, a konto nie jest
  przypięte do żadnej firmy.** W każdym innym przypadku stan to „zgłoszenie nieudane" i decyduje admin. Bez tego ktoś, kto
  doda firmę z cudzym NIP, przejąłby gotową weryfikację (R17).
- `merchantApiConsent` zostaje **wyłączone** — zgoda zwraca klucze API sprzedawcy, a ich nie potrzebujemy.
- ⚠️ Schemat konta w API zawiera PESEL, dane dokumentów i numer rachunku. Z odpowiedzi czytamy wyłącznie identyfikator
  i status; **surowej odpowiedzi nie zapisujemy ani nie logujemy**, także w zgłoszeniach błędów.
- Nieznana wartość statusu nigdy nie oznacza „zweryfikowane": stan konta zostaje bez zmian i idzie `report()`.
- Każdy mail o zmianie stanu wychodzi raz — z przejścia stanu, nie z kolejnego sprawdzenia.

## Kryteria akceptacji

- [x] Dodanie firmy w formularzu i w kreatorze tworzy zgłoszenie i wysyła mail z instrukcją
- [x] Błąd albo brak odpowiedzi Tpay nie blokuje zapisu firmy; ponowienie nie zakłada drugiego konta
- [x] Komenda zmienia stan po potwierdzeniu i wysyła jeden mail o gotowości; kolejne uruchomienie nic nie wysyła
- [x] Nieznany status nie weryfikuje firmy
- [x] Przypomnienia wychodzą po 3 i 7 dniach, każde raz; po weryfikacji żadne
- [x] Informacja o Tpay jest widoczna przed zapisem nowej firmy w formularzu i w kreatorze, w obu językach
- [x] Łowiska z niezweryfikowaną firmą nie da się opublikować, także żądaniem z pominięciem modala; konfigurować można
- [x] Opublikowanego łowiska nie da się przepiąć na firmę bez zweryfikowanego konta
- [x] Cofnięcie weryfikacji wyłącza sprzedaż online, wycofuje z portalu wszystkie łowiska firmy i wysyła po jednym
      mailu do łowiska i administracji; rezerwacje i pozwolenia zostają, wędkarz widzi je na koncie
- [x] Błąd połączenia z Tpay i nieznany status nie wycofują łowiska
- [x] Właściciel nie zmieni NIP zgłoszonej firmy, także podmienionym stanem formularza; zmiana przez admina zeruje
      weryfikację i wysyła nowe zgłoszenie
- [x] Przypięcie konta spoza naszej listy albo z innym NIP jest odrzucone
- [x] Zgłoszenie firmy dodanej przez admina niesie e-mail właściciela, nie admina
- [x] Właściciel i admin nie mogą ustawić weryfikacji ręcznie, także podmienionym stanem formularza
- [x] W bazie i logach nie ma surowej odpowiedzi o koncie
- [x] Bez dostępu do API kont tryb demonstracyjny publikuje i sprzedaje jak dziś, a przy wyłączonych płatnościach
      publikacja jest zablokowana; z dostępem do API warunek obowiązuje także w demo
- [x] Firma bez NIP albo z błędną cyfrą kontrolną nie zapisze się; NIP z kreskami zapisuje się jako same cyfry
- [x] Konto bez telefonu albo nazwiska nie doda firmy i widzi, co uzupełnić — w formularzu, w kreatorze i u admina
- [x] Firmy zgłoszonej albo z opublikowanym łowiskiem nie da się usunąć, także akcją zbiorczą
- [x] Konto Tpay z tym samym NIP, ale innym e-mailem albo przypięte do innej firmy nie zostaje przypięte automatycznie
- [x] Komenda zgłasza firmy dodane przed włączeniem weryfikacji; opublikowane łowiska zostają w portalu bez sprzedaży online
- [x] Testy klas zmienionych zielone; pełny pakiet **odroczony** do przeglądu pakietu (`/review-implementation`)

## Zakres testów

- **Tier:** T3 (migracja, polityka firmy), wykonanie pełnego pakietu odroczone do przeglądu pakietu zadań etapu 6
- **Uruchamiamy:** `docker compose exec app php artisan test --filter="CompanyPaymentAccountTest|FisheryPublicationTest|FisheryPublicationReadinessTest|FisheryWizardTest|FisheryWizardEntryPointsTest|FisheryOwnershipTest|OrganizationAccessTest|OrderPlacementTest|OwnerPanelTest|AdminPanelTest|MailTemplateTest|PaymentDriverGuardTest"`
- **Uzasadnienie:** zmiana dotyka publikacji, kreatora i warunku sprzedaży online. `CompanyPaymentAccountTest` powstaje
  w tym zadaniu; odpowiedzi Tpay podstawiane, bez połączeń sieciowych.

## Zakres wyłączeń

- Zbieranie dokumentów i danych do weryfikacji — robi to Tpay.
- Przyjmowanie płatności (090), zwroty (092), ustawienie prowizji w panelu Tpay.
- Raportowanie DAC7.
- Zmiana nazwy i adresu firmy po weryfikacji — nadal dozwolona i nieprzesyłana do Tpay. ⚠️ Nazwę widzi wędkarz jako
  odbiorcę płatności; do rozważenia przed uruchomieniem sprzedaży na produkcji.
- Biblioteka Tpay — klient HTTP Laravela wystarcza; o bibliotece decyduje 090.

## Zmiany dokumentacji

- [x] `docs/conventions/konfiguracja-lowiska.md` — §10: trzeci brak blokujący publikację; wyjątek od „wycofuje wyłącznie właściciel"
- [x] `docs/conventions/panel-admina.md` — §12: NIP, zakaz usunięcia firmy, akcje konta Tpay; `autoryzacja.md` — metoda polityki
- [x] `docs/conventions/dziennik-zmian.md` — zmiany stanu konta w dzienniku, godzinowe sprawdzenia bez wpisów
- [x] `docs/conventions/integracje.md` — Tpay: konta sprzedawców, zakaz zapisu surowych odpowiedzi
- [x] `docs/conventions/zakup-online.md` — §1: warunek zakupu online
- [x] `docs/processes/` — nowy opis: weryfikacja firmy i uruchomienie sprzedaży
- [x] `docs/operations/obraz-produkcyjny.md` — Cloud Run Job i Cloud Scheduler dla komendy godzinowej, zmienne Tpay
- [x] `docs/project/IDEA.md` — usunąć weryfikację przelewem 1 zł
- [x] `docs/project/DECYZJE-I-TODO-BIZNESOWE.md` — TODO-2: odpowiedzi Tpay i przebieg wdrożenia
- [x] `docs/project/ROADMAPA.md` — publikacja łowisk na produkcji zależy od działającej weryfikacji w Tpay
- [x] `CHANGELOG.md` — wpis w changelogu

## Ograniczenia techniczne

- API: `POST /v1/accounts/merchant` (wymagane `offerCode` i `email`), `GET /accounts/{accountId}`, `GET /accounts`.
- **Status:** poradnik Tpay pokazuje `verificationStatus` w przykładach odczytu konta tylko z wartością `0`, bez opisu
  wartości; formalny schemat odczytu tego pola nie zawiera. Autor dopyta Tpay albo sprawdzimy to na koncie testowym.
  Mapowanie wartości ma jedno miejsce, żeby uzupełnić je bez zmian w reszcie kodu.
- Mail do administracji idzie na `config('app.admin_email')`; wszystkie maile przez `PortalMailable` i wpis w `MailPreviews`.
- Wycofanie łowisk zapisuje każde przez model, nie masowym `UPDATE` — inaczej nie trafi do dziennika.
- Konto Tpay ustawia autor. Kod i testy powstają na podstawionych odpowiedziach; **odbiór zadania wymaga potwierdzonego
  mapowania statusów** — do tego czasu żadna prawdziwa firma nie przejdzie weryfikacji.
- Na Cloud Run nie ma procesu harmonogramu: komenda wymaga osobnego Joba, zakładanego ręcznie po wdrożeniu.
- `OnlineSale::availableIn()` woła się na każdą komórkę kalendarza — stan konta musi być wczytany z góry.
- Pliki konwencji: `konfiguracja-lowiska.md`, `panel-admina.md`, `panel-wlasciciela.md`, `autoryzacja.md`, `integracje.md`,
  `zakup-online.md`, `dziennik-zmian.md`.

## Rozstrzygnięcia

Decyzje autora z 23.12.2026:

- **089-R1 — o weryfikacji firmy decyduje status konta w Tpay**, nie ręczny przełącznik.
- **089-R2 — brak weryfikacji blokuje publikację, nie blokuje konfiguracji.**
- **089-R3 — zgłoszenie do Tpay wysyła system po dodaniu firmy; status sprawdza co godzinę.**
- **089-R4 — sprzedaż nie rusza przed zakończeniem weryfikacji.**

Decyzje autora z 24.12.2026:

- **089-R5 — blokada publikacji dotyczy każdego łowiska, także niesprzedającego online** („na razie tak przyjmijmy").
  Powód: ochrona przed fałszywymi kontami; bez Tpay prawdziwość danych musiałaby sprawdzać Fisherya.
- **089-R6 — cofnięcie weryfikacji przez Tpay blokuje sprzedaż online.**
- **089-R7 — zgłoszenie idzie na e-mail tego, kto dodaje firmę** (operator organizacji); bez nowego pola w firmie.
- **089-R8 — istniejące konto Tpay można przypiąć**; przypadek brzegowy, więc tylko dla admina.

- **089-R9 — cofnięcie weryfikacji ukrywa też stronę łowiska** — inaczej oferta z telefonem nadal pozwalałaby
  przyjmować wpłaty poza systemem (powód z R5).
- **089-R10 — właściciel nie zmienia NIP zweryfikowanej firmy**; robi to admin, z nowym zgłoszeniem do Tpay.

- **089-R11 — przypomnienia po 3 i 7 dniach**; po 7 dniach także do administracji Fisherya.
- **089-R12 — przy dodawaniu firmy krótka informacja, bez zgody**: Tpay jest partnerem obsługującym płatności, dostanie
  dane firmy i osoby kontaktowej, a rejestrację i potwierdzenie firmy trzeba tam dokończyć. Ocena prawnika: TODO-3.

Decyzje autora z przeglądu zadania (24.12.2026):

- **089-R13 — NIP jest wymagany i sprawdzany, a właściciel nie zmienia go od chwili zgłoszenia** (rozszerza R10): na nim
  stoją blokada, szukanie konta i przypinanie, a Tpay w trakcie weryfikacji sprawdza zgłoszony numer.
- **089-R14 — konto dodające firmę musi mieć nazwisko i telefon**; do Tpay idzie zawsze komplet osoby kontaktowej.
- **089-R15 — firmy zgłoszonej do Tpay albo z opublikowanym łowiskiem nie da się usunąć**: usunięcie omijałoby bramkę
  publikacji i gubiło powiązanie z kontem, na którym mogą być rozliczenia.
- **089-R16 — o działaniu weryfikacji decydują dane dostępowe do API Tpay**, nie tryb płatności; dzięki temu da się ją
  sprawdzić na stagingu przed zadaniem 090.

Ustalenie z przeglądu zadania:

- **089-R17 — zgodność samego NIP nie wystarcza do automatycznego przypięcia konta.** NIP jest jawny, więc każdy mógłby
  dodać cudzą firmę i odziedziczyć jej weryfikację. *Do sprawdzenia na koncie testowym: czy `GET /accounts` zwraca e-mail;
  jeśli nie, przypina wyłącznie admin.*

## Powiązane ADR-y

- [ADR-041 — Konto sprzedawcy u operatora płatności](../adr/ADR-041-konto-sprzedawcy-u-operatora-platnosci.md) — opcja A
- [ADR-037 — Kontrakt operatora płatności](../adr/ADR-037-kontrakt-operatora-platnosci.md)
- [ADR-030 — Właściciel jako byt](../adr/ADR-030-wlasciciel-jako-byt.md)
