# 067 — Samodzielna rejestracja i „Przekaż dane do łowiska” (TODO-7)

## Opis problemu

Połączenie konta z łowiskiem jest dziś możliwe wyłącznie z linku w mailu łowiska, ważnego 14 dni (zadanie 049).
Kto wybierze „Nie teraz” albo założy konto sam, bez linku, nie zobaczy swoich rezerwacji, choć łowisko ma je na
jego zweryfikowany adres ([DECYZJE-I-TODO-BIZNESOWE.md](../../project/DECYZJE-I-TODO-BIZNESOWE.md), TODO-7).
Ustalenia etapu 5: konto założone samodzielnie **nigdy nie łączy się automatycznie**; powiązanie dopiero po
potwierdzeniu przez wędkarza i akceptacji dokumentów łowiska. Portal nie może ujawniać relacji osobom trzecim
(ADR-024 pkt 2).

## Wymagania

- **Propozycje powiązania:** zalogowany wędkarz ze **zweryfikowanym** adresem widzi łowiska, które mają
  niepołączone rekordy na ten adres (znormalizowany) — **wyłącznie nazwę łowiska i liczbę rezerwacji / pozwoleń**,
  bez danych z rekordu, dopóki nie potwierdzi. Lista stoi w zakładce „Moje rezerwacje”, **nad** listą rezerwacji
  (sekcja „Do połączenia”) — bez banera i bez osobnej strony; znika, gdy propozycji nie ma.
- **„Przekaż dane do łowiska”:** wędkarz wybiera łowisko, akceptuje wymagane zgody i dokumenty tego łowiska
  (ADR-028), rozwiązuje rozbieżność telefonu (ADR-024 pkt 5) — relacja przechodzi w `linked`. Ta sama logika co
  łączenie z linku (`AnglerLinking`), inne wejście.
- **„To nie moje”:** wędkarz odrzuca propozycję — znika z listy na stałe, relacja przechodzi w stan **odrzucone**,
  a łowisko dostaje mail z prośbą o sprawdzenie adresu. Brak „Pokaż ukryte”: ponowne połączenie inicjuje łowisko
  (ponowna prośba o potwierdzenie, ścieżka z 049, stan wraca do `pending`) albo wędkarz przez kontakt z łowiskiem.
- **Łowisko** przy połączeniu widzi zmianę statusu wędkarza na „potwierdzone konto” i wpis w dzienniku — **bez maila**
  (decyzja autora, 07.12.2026). Przy odrzuceniu: stan „odrzucone”, wpis w dzienniku **i mail**.
- **Adres zweryfikowany przez Google** wystarcza — bez własnej weryfikacji.
- **Wiele relacji w organizacji** (zadanie 063): propozycje pokazują każde łowisko osobno; zgody per łowisko.
- Aktualizacja ADR-024 — nowe wejście do połączenia oraz świadome odstępstwo od pkt 3 (odrzucenie ujawnia łowisku
  istnienie konta pod adresem).

### Projekt

- Makieta przed implementacją: [`makieta-067-przekaz-dane-do-lowiska.html`](../../project/mockups/makieta-067-przekaz-dane-do-lowiska.html).

## Kryteria akceptacji

- [ ] Makieta zaakceptowana przez autora przed `/implement-task`. — zaakceptowana 08.12.2026 z poprawkami z przeglądu (R75).
- [ ] Propozycje widzi wyłącznie właściciel zweryfikowanego adresu; konto z niezweryfikowanym adresem — nic.
- [ ] Przed potwierdzeniem żadne dane z rekordu łowiska nie trafiają do wędkarza (test negatywny na HTML i odpowiedzi).
- [ ] Połączenie z konta wymaga zgód łowiska; wynik identyczny jak połączenie z linku.
- [ ] Rekord połączony z innym kontem nigdy nie jest proponowany.
- [ ] „To nie moje” ustawia stan „odrzucone”, wysyła mail do łowiska i usuwa propozycję na stałe; odrzucona relacja
  nie wraca na listę, dopóki łowisko nie wyśle ponownie prośby o potwierdzenie (wg R76: poprawa adresu albo kolejna
  rezerwacja / pozwolenie).
- [ ] Akcje „Przekaż dane” i „To nie moje” blokują wiersz relacji i ponownie sprawdzają: rekord bez konta, adres zgodny
  z adresem konta, stan inny niż odrzucone.
- [ ] Zielony pełny pakiet testów (T3) i Pint.

## Zakres testów

- **Tier:** T3
- **Uruchamiamy:** `docker compose exec app php artisan test`
- **Uzasadnienie:** ścieżka łącząca dane osobowe z kontem — zmiana `AnglerLinking`, zgód i najpewniej migracja
  (stan „odrzucone” relacji); wymaga przeglądu bezpieczeństwa.

## Zakres wyłączeń

- Scalanie kont, wiele adresów e-mail jednego wędkarza.
- Zmiana adresu e-mail konta — zadanie 069.

## Zmiany dokumentacji

- [ ] `docs/adr/ADR-024-…` — aktualizacja
- [ ] `docs/processes/01-potwierdzenie-rezerwacji-i-konto.md`
- [ ] `docs/project/DECYZJE-I-TODO-BIZNESOWE.md` — TODO-7 zamknięte
- [ ] `docs/conventions/rezerwacje.md` §3 i §6, `strona-publiczna.md` §11, `integracje.md` (mail do łowiska),
      `autoryzacja.md` §6
- [ ] `CHANGELOG.md` — wpis w changelogu

## Ograniczenia techniczne

- Po 065, 066 i 063 (tożsamość wędkarza w organizacji — odpowiedź na pytanie 1 z 063 obowiązuje tutaj).
- Pliki konwencji: `rezerwacje.md`, `autoryzacja.md`, `strona-publiczna.md`, `dziennik-zmian.md`.

## Rozstrzygnięcia

- **Łowisko nie dostaje maila o połączeniu — status i dziennik w panelu** (decyzja autora, 07.12.2026).
- **R11 — liczba przed połączeniem:** nazwa łowiska i liczba rezerwacji / pozwoleń, bez szczegółów. Lista od razu
  w zakładce „Moje rezerwacje”, nad listą rezerwacji (decyzja autora, 08.12.2026).
- **R12 — „To nie moje” daje sygnał łowisku:** mail i stan relacji „odrzucone”. Świadomie ujawnia łowisku istnienie
  konta pod adresem — odstępstwo od ADR-024 pkt 3, odnotowane w aktualizacji ADR-u (08.12.2026). Zapis stanu — R77.
- **R13 — adres zweryfikowany przez Google wystarcza** (08.12.2026).
- **R14 — sekcja na koncie, nie osobna strona;** umiejscowienie wg R11 (08.12.2026).
- **R15 — brak przywracania odrzuconej propozycji:** ponowne połączenie inicjuje łowisko (ponowna prośba
  o potwierdzenie) albo wędkarz przez kontakt z łowiskiem (08.12.2026).

Rozstrzygnięcia z `/review-task` (08.12.2026):

- **R75 — makieta zaakceptowana z poprawkami** (decyzja autora): zdanie „Połączenie możesz w przyszłości cofnąć”
  pomijamy — cofanie połączenia należy do 069, które jest poza serią.
- **R76 — ponowna prośba po „To nie moje” bez nowej akcji w panelu** (decyzja autora): stan „odrzucone” zeruje się,
  gdy operator poprawi adres e-mail w rezerwacji (istniejąca ścieżka) albo wpisze kolejną rezerwację lub pozwolenie —
  wtedy prośba idzie zwykłym mailem. Panel pokazuje stan „odrzucone” z podpowiedzią; przycisk „Wyślij prośbę ponownie”
  wejdzie z 069.
- **R77 — „odrzucone” to kolumna `link_rejected_at` przy statusie `unlinked`,** nie nowa wartość `AnglerLinkStatus` —
  logika danych efektywnych (`effectiveContact()`, `effectiveSql()`, `FisheryAnglerResolver`) zostaje bez zmian.
  Zeruje ją wydanie nowego tokenu (`issueLinkToken()`) i zmiana adresu. Etykieta stanu w panelu liczona z modelu.
- **R78 — połączenie z konta to nowa metoda w `AnglerLinking` bez tokenu.** Pod blokadą wiersza relacji: `user_id`
  puste, `given_email_normalized` równe adresowi konta porównanemu dokładnie (pułapka kolacji, `autoryzacja.md` §6),
  adres konta zweryfikowany, brak odrzucenia. Reszta wspólna z `link()` (zgody, telefon, `joinAccount`, `confirmPending`).
- **R79 — propozycja pomijana, gdy konto ma już relację w tym łowisku** (`unique(fishery_id, user_id)`).
- **R80 — liczniki** to wszystkie rezerwacje i wszystkie pozwolenia relacji — to, co wędkarz zobaczy po połączeniu.
- **R81 — „To nie moje” działa jak „To nie ja”:** unieważnia tokeny relacji; aktywne rezerwacje i żywe pozwolenia
  trafiają do „Do kontaktu”.
- **R82 — mail do łowiska** na e-mail z sekcji „Kontakt” łowiska; brak adresu — tylko panel i dziennik. Język: domyślny
  portalu. Wpis w `MailPreviews`.
- **R83 — trasy** wg `strona-publiczna.md` §11: `auth`, `two_factor`, `verified`, `no-store`; POST z CSRF
  i `throttle:30,1`; ścieżki w `PortalRoutes::ACCOUNT_PAGES`.

Rozstrzygnięcia z `/implement-task` (08.12.2026):

- **R165 — relacja bez rezerwacji i pozwoleń też jest propozycją** (np. dodana z innego łowiska organizacji) — zamiast
  liczb napis „Na razie bez rezerwacji i pozwoleń”; połączenie daje łowisku dane konta, więc decyzja należy do wędkarza
  (decyzja implementacyjna — do potwierdzenia).
- **R166 — propozycja nie pokazuje nazwy organizacji/firmy**, choć makieta ją miała (ekran 1) — wymaganie mówi „wyłącznie
  nazwa łowiska i liczba” (decyzja implementacyjna — do potwierdzenia).
- **R167 — formularz „Przekaż dane do łowiska” przy rozbieżności telefonu nie pokazuje numeru podanego łowisku** —
  wędkarz wybiera „numer z mojego konta” albo „zostaw numer, który ma łowisko (tylko dla tego łowiska)”; opcji zapisania
  numeru łowiska w koncie nie ma (nie widząc go, nie może świadomie go przejąć). Kryterium „żadnych danych z rekordu przed
  potwierdzeniem” obowiązuje bez wyjątku — inaczej niż przy linku z maila (decyzja orkiestratora — do potwierdzenia).
- **R168 — połączenie z konta potwierdza oczekujące rezerwacje i pozwolenia ze źródłem `account`** (nie `link`); zgody
  łowiska z kontekstem `AnglerLink` (ten sam co z linku); zdarzenie dziennika `linked_from_account`, odrzucenie —
  `link_rejected` (decyzja implementacyjna — do potwierdzenia).
- **R169 — zakres „To nie moje”:** „Do kontaktu” dostają rezerwacje aktywne, których pobyt się jeszcze nie skończył,
  oraz żywe pozwolenia z ważnością niezakończoną; tokeny „Zrezygnuj / to nie ja” zerują się dla WSZYSTKICH rezerwacji
  i pozwoleń relacji (decyzja implementacyjna — do potwierdzenia).
- **R170 — mail do łowiska idzie jako wiadomość portalu**, bez ramki „Wiadomość od łowiska”: dane wędkarza wpisane przez
  łowisko (imię, e-mail, telefon) i przycisk do strony „Wędkarze” w panelu łowiska; błąd wysyłki nie cofa odrzucenia
  (decyzja implementacyjna — do potwierdzenia).
- **R171 — ścieżki:** `/pl/moje-konto/lowiska/{id}/przekaz-dane` i `…/to-nie-moje` (en: `my-account/fisheries/{id}/share-details`,
  `…/not-mine`). GET pokazuje formularz albo potwierdzenie odrzucenia (makieta ekran 3), POST zapisuje; po zapisie
  powrót do „Moich rezerwacji” z komunikatem. `PortalRoutes::accountUrl()` przyjmuje id rezerwacji albo propozycji
  (decyzja implementacyjna — do potwierdzenia).
- **R172 — konto z niezweryfikowanym adresem** widzi w miejscu sekcji zachętę z „Wyślij link ponownie” (makieta ekran 4);
  trasy propozycji kierują je (`verified`) na ekran weryfikacji Breeze (decyzja implementacyjna — do potwierdzenia).
- **R173 — panel:** filtr „Dane wędkarza” na stronie „Wędkarze” dostaje opcję „Odrzucone przez właściciela adresu”,
  a „Wpisane ręcznie” jej nie obejmuje; podpowiedź „popraw adres albo wpisz nową rezerwację lub pozwolenie” stoi
  w podglądzie wędkarza (decyzja implementacyjna — do potwierdzenia).
- **R174 — odrzucenie zeruje każda zmiana adresu relacji** (hak `saving` modelu, nie tylko `applyContact()`) oraz
  każde wydanie tokenu prośby; samo powiadomienie o aktywnym pozwoleniu (bez prośby o potwierdzenie) go nie zeruje
  (decyzja implementacyjna — do potwierdzenia).

Poprawki po przeglądzie implementacji serii 065–078 (08.12.2026):

- **R249 — połączenie z poziomu konta nie przenosi numeru podanego łowisku do profilu (poprawka po przeglądzie — decyzja do potwierdzenia)** Profil bez telefonu dostaje numer łowiska WYŁĄCZNIE na ścieżce z tokenem z maila. Na ścieżce z konta (`linkFromAccount()`, `AnglerLinkAttempt::$adoptsFisheryPhone = false`) numer wpisał operator, a konto dowiodło tylko adresu e-mail (spójnie z R167: formularz numeru nie pokazuje). Zapis `attach()` i `registerAndLink()` przez `WriteTransaction::run()`.

Poprawki po przeglądzie dotyczące kodu zadań 065 i 066 (zadania zamrożone — wpisy przeniesione tutaj, 08.12.2026):

- **R244 — podwójne „Załóż konto łowiska” szereguje się na wierszu konta (poprawka po przeglądzie — decyzja do potwierdzenia)** `FisheryAccountRegistration::grant()` blokuje wiersz konta i dopiero pod blokadą (po `forgetOrganizationIds()`) sprawdza członkostwo — drugie żądanie nie zapisuje drugiego kompletu zgód ani drugiej organizacji. `register()` i `grant()` otwierają transakcję przez `WriteTransaction::run()`.
- **R245 — rezygnacja z konta ma własne wejście ze sprawdzeniem relacji pod blokadą (poprawka po przeglądzie — decyzja do potwierdzenia)** `AnglerLinking::resignFromAccount(Reservation, User)` blokuje relację i odmawia (`BookingProblem::NotActive`), gdy nie jest już `linked` z tym kontem; kontroler nie woła `resign()` wprost. Symetrycznie do `confirmFromAccount()`.
- **R246 — nazwy języków konta to endonimy z jednej listy (poprawka po przeglądzie — decyzja do potwierdzenia)** `PortalRoutes::LOCALE_NAMES` („Polski”, „English”) — wspólna dla profilu portalu, profilu paneli i `PlatformDocumentResource`. Skutek uboczny: administrator widzi w zasobie dokumentów platformy „Polski / English” zamiast nazw tłumaczonych; klucze „Polish” / „English” usunięte z `lang/pl.json`.
- **R247 — prezentacja rezerwacji w koncie wydzielona z `AnglerAccount` (poprawka po przeglądzie — decyzja do potwierdzenia)** Statyczne metody widoku (etykiety, podgląd zwrotu, `priceLines()`, `positionFeatures()`, dokumenty, telefon łowiska) żyją w `App\Services\AnglerReservationView`; `AnglerAccount` zostaje zakresem odczytu konta (`find*`, listy).
- **R248 — telefon konta walidowany jedną regułą w każdym formularzu (poprawka po przeglądzie — decyzja do potwierdzenia)** `App\Rules\PhoneNumber` w profilu portalu, profilu paneli (`EditProfile`), na podsumowaniu zamówienia i w „Załóż konto łowiska”. Numery zapisane wcześniej nie są ruszane — reguła działa przy następnym zapisie pola.
- **R262 — nowe konto od dostawcy logowania zweryfikowane tylko przy jawnym potwierdzeniu adresu (poprawka po przeglądzie bezpieczeństwa — decyzja do potwierdzenia)** `SocialAuthController` ustawia `email_verified_at` nowemu kontu wyłącznie przy `email_verified === true` od dostawcy (Google podaje tę flagę jako wartość logiczną — logowanie Google bez zmian). Dostawca milczący (Facebook) → konto z `email_verified_at = null` i standardowy mail weryfikacyjny (zdarzenie `Registered`); trasy wymagające `verified` są dla niego zamknięte do kliknięcia linku. Flaga przechodzi przez sesję ekranu zgód (049); brak klucza = niezweryfikowane.
- **R265 — zmiana i ustawienie hasła w profilu portalu kończą pozostałe sesje i wysyłają mail (poprawka po przeglądzie bezpieczeństwa — decyzja do potwierdzenia)** Jeden dom: `App\Services\AccountPasswordChange::apply()` — nowy `remember_token`, `Auth::logoutOtherDevices()` z nowym hasłem (działa też dla konta bez hasła, bo nowe hasło jest znane w tej chwili), usunięcie pozostałych wierszy sesji konta przy sterowniku `database` (portal nie ma `AuthenticateSession`), `session()->regenerate(true)` ze świeżym skrótem hasła w sesji (bieżące urządzenie zostaje zalogowane w panelach) i mail `PasswordChangedMail` („Hasło do Twojego konta zostało zmienione” / „Dla Twojego konta ustawiono hasło”) w języku konta (`MailLocale::forUser()`), z linkiem do konta i do resetu hasła; błąd wysyłki tylko `report()`. Wpis w `MailPreviews`. Profil paneli (`EditProfile`) poza zakresem tej poprawki.
- **R266 — bez ponownego uwierzytelnienia przed „Ustaw hasło” na koncie bez hasła (poprawka po przeglądzie bezpieczeństwa — decyzja do potwierdzenia)** Konto z Google nie ma czym się uwierzytelnić ponownie (brak hasła; ponowny przebieg u dostawcy to osobna funkcja). W wersji demonstracyjnej wystarcza mail do właściciela adresu (R265) i unieważnienie pozostałych sesji; ponowne uwierzytelnienie (np. przez dostawcę albo kod na e-mail) — do rozważenia przed produkcją.

## Powiązane ADR-y

- [ADR-024](../../adr/ADR-024-wedkarz-jako-tozsamosc-globalna-i-relacja-z-lowiskiem.md) — do aktualizacji
- [ADR-028](../../adr/ADR-028-zapis-zgod-i-dokumenty-platformy.md)
