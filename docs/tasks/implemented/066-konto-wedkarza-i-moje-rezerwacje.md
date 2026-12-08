# 066 — Konto wędkarza i „Moje rezerwacje”

## Opis problemu

Wędkarz może dziś założyć konto i połączyć je z łowiskiem (zadanie 049), ale po zalogowaniu nie ma gdzie zobaczyć
swoich rezerwacji ani danych. Jedynym ekranem konta jest profil Breeze (`/profile`). Ustalenia etapu 5
([ETAP5-NOTATKI-PROJEKTOWE.md](../../project/ETAP5-NOTATKI-PROJEKTOWE.md), [ROADMAPA.md](../../project/ROADMAPA.md)):
„Moje rezerwacje” pokazują wyłącznie rezerwacje z łowisk, z którymi konto jest połączone, a z rekordu łowiska —
tylko to, co różni się od profilu (telefon).

## Wymagania

- **Konto wędkarza w portalu** (układ portalu, PL/EN): pozycja „Moje konto” w nagłówku po zalogowaniu.
  Konto to **sekcja portalu z własną nawigacją** (Profil, Moje rezerwacje; później Pozwolenia — 068, płatności
  i statystyki — kolejne etapy), adresy pod prefiksem języka (rozstrzygnięcie 2).
  - **Profil:** imię i nazwisko, e-mail (tożsamość — tylko do odczytu, zmiana w 069), telefon (tylko profil —
    rozstrzygnięcie 5), **język konta** (rozstrzygnięcie 4), zmiana hasła, preferencje powiadomień
    (`NotificationPreferences`: SMS, push; e-mail zawsze włączony).
  - **Zgody** (ADR-028): zaakceptowane dokumenty (rodzaj, wersja, data) tylko do odczytu oraz przełączniki zgód
    marketingowych Fisherya (e-mail, SMS) — każda zmiana to nowe zdarzenie `granted`/`withdrawn` zapisane przez
    `ConsentRegistry` (rozstrzygnięcie 6).
  - **Połączone łowiska:** lista łowisk, z którymi konto jest połączone; przy łowisku telefon podany łowisku,
    jeśli różni się od profilu.
- **„Moje rezerwacje”:** rezerwacje z połączonych łowisk — nadchodzące i historia; szczegóły z **zamrożonych
  warunków** (termin, stanowisko, obsada, rozbicie ceny, usługi, polityka zwrotu, wersje dokumentów); status
  rezerwacji i płatności. **Nigdy** notatki łowiska ani dane wewnętrzne.
- **Rezygnacja z konta** (decyzja autora, 07.12.2026): przycisk „Zrezygnuj” przy rezerwacji — ta sama reguła
  co „Zrezygnuj” z maila (zadanie 049): anulacja ze zwrotem według zamrożonej polityki zwrotu, z podglądem kwoty
  zwrotu przed potwierdzeniem.
- **Autoryzacja:** wędkarz widzi wyłącznie rezerwacje relacji `linked` ze swoim `user_id`; identyfikatory
  w adresach są danymi od klienta (zakres + jawne sprawdzenie).
- **Profile w panelach** (rozstrzygnięcie 3): administrator ma profil w panelu admina, operator — w panelu łowiska;
  natywna strona profilu Filamenta: imię, nazwisko, telefon, język konta, zmiana hasła; e-mail tylko do odczytu.
- **Breeze `/profile` znika** (widoki, kontroler, trasy `profile.*`, odnośniki w `layouts/navigation`):
  `GET /profile` przekierowuje do profilu właściwego dla konta — admin → profil w panelu admina, członek
  organizacji → profil w panelu łowiska, pozostali → „Moje konto” w portalu (jedna metoda obok `PanelHome`).
  Zmiana e-maila i usunięcie konta z Breeze **nie mają następcy** do zadania 069.
- **Po zalogowaniu wędkarz trafia na „Moje konto”** (`PanelHome::urlFor()`), w języku konta.
- **Język konta** (`users.locale`, migracja): ustawiany przy rejestracji z bieżącego języka portalu, zmieniany
  w profilu (wszystkie trzy). Maile do odbiorcy z kontem idą w języku konta (rozstrzygnięcie 4).

### Projekt

- Makieta przed implementacją: [`makieta-066-konto-wedkarza.html`](../../project/mockups/makieta-066-konto-wedkarza.html) (punkt wyjścia: ekran 8
  „Moje konto” z makiet portalu v1, `design/fisherya-design.html`, bez pozwoleń — te dochodzą w 068).

## Kryteria akceptacji

- [ ] Makieta zaakceptowana przez autora przed `/implement-task`.
- [ ] Wędkarz widzi rezerwacje wyłącznie z połączonych łowisk; cudza rezerwacja przez podmienione ID → 404
      (test negatywny).
- [ ] Szczegóły rezerwacji z zamrożonych warunków, bez notatek łowiska.
- [ ] „Zrezygnuj” z konta daje ten sam wynik co z maila (wspólna ścieżka, test na obie).
- [ ] Profil, preferencje powiadomień i zgody działają; konto właściciela bez relacji widzi pusty stan.
- [ ] Zmiana zgody marketingowej zapisuje nowe zdarzenie w rejestrze zgód (nie nadpisuje poprzedniego).
- [ ] Profil w panelu admina i w panelu łowiska: zmiana danych, telefonu, języka i hasła; e-mail tylko do odczytu.
- [ ] `/profile` przekierowuje do profilu właściwego dla konta; Breeze-owe widoki i trasy `profile.*` usunięte.
- [ ] Mail do odbiorcy z kontem idzie w języku konta (test na mail rezerwacji do wędkarza z kontem EN przy
      operatorze pracującym po polsku); odbiorca bez konta — jak dotąd.
- [ ] Strony w PL i EN.
- [ ] Zielony pełny pakiet testów (T3). Pint, PHPStan bez nowych naruszeń.

## Zakres testów

- **Tier:** T3
- **Uruchamiamy:** `docker compose exec app php artisan test`
- **Uzasadnienie:** migracja (`users.locale`), providery obu paneli (strony profilu) i `User` — wyzwalacze T3
  z `CLAUDE.md`, bez wyboru. Punktowo w trakcie:
  `docker compose exec app php artisan test --filter="Portal|Reservation|AnglerLinking|Consent|Profile|PanelHome"`.

## Zakres wyłączeń

- „Moje pozwolenia” — zadanie 068.
- Łączenie z łowiskami z poziomu konta — zadanie 067.
- Zmiana adresu e-mail, zmiany kontaktu u łowiska, odłączenie, usunięcie konta — zadanie 069.
- Zakup i płatność online — etap 7; historia płatności i statystyki wędkarza — kolejne etapy (nawigacja konta
  ma je pomieścić, ale ich nie buduje).
- Język interfejsu paneli Filamenta — zostaje przy przełączniku języka panelu; język konta steruje mailami
  i domyślnym językiem portalu po zalogowaniu.
- Zgody marketingowe łowisk i partnerów — w profilu tylko zgody Fisherya.

## Zmiany dokumentacji

- [ ] `docs/conventions/strona-publiczna.md` — konto wędkarza (sekcja portalu, adresy, autoryzacja odczytu)
- [ ] `docs/conventions/rezerwacje.md` — rezygnacja z konta
- [ ] `docs/conventions/panel-admina.md` i `panel-wlasciciela.md` — profil w panelu, koniec Breeze `/profile`
- [ ] `docs/conventions/integracje.md` — język maili = język konta odbiorcy
- [ ] `docs/processes/03-cykl-zycia-rezerwacji.md`
- [ ] `docs/processes/05-logowanie-i-zakladanie-konta.md` — cel po zalogowaniu wędkarza
- [ ] `MANUAL.md` — profil i konto wędkarza
- [ ] `CHANGELOG.md` — wpis w changelogu

## Ograniczenia techniczne

- Pliki konwencji: `strona-publiczna.md` (układ, języki, adresy), `rezerwacje.md`, `autoryzacja.md`, `integracje.md`.
- Po zadaniu 065 (rozdzielenie kont).
- **Makieta przygotowywana przez autora osobno** (rozstrzygnięcie 7): `/implement-task` startuje dopiero, gdy
  `docs/project/mockups/makieta-066-konto-wedkarza.html` jest w repozytorium i zaakceptowana.

### Otwarte pytania (dla `/review-task`)

_Rozstrzygnięte w przeglądzie: 1 → rozstrzygnięcie 2, 2 → 3, 3 → 5._

1. Adresy stron konta: pod prefiksem języka (`/pl/konto/...`), wzorem `PortalRoutes`?
2. Breeze `/profile`: usunąć i przekierować do konta w portalu, czy zostawić dla właścicieli?
3. Zmiana telefonu w profilu — tylko profil, czy z propozycją dla połączonych łowisk (model z 069)? Proponuję:
   w 066 tylko profil, propagacja w 069.

## Rozstrzygnięcia

1. **Rezygnacja z rezerwacji z poziomu konta w etapie 5, ta sama reguła co z maila** (decyzja autora, 07.12.2026) —
   wspólna ścieżka `AnglerLinking::resign()`.
2. **Adresy konta pod prefiksem języka, wzorem `PortalRoutes`**: `/pl/moje-konto`, `/pl/moje-konto/rezerwacje`,
   `/pl/moje-konto/rezerwacje/{id}` (`/en/my-account/...`), stałe i nazwy tras w `PortalRoutes`, przełącznik języka
   prowadzi do odpowiednika. Id rezerwacji w adresie to dane od klienta: wyszukiwanie wyłącznie w rezerwacjach
   relacji `linked` z `user_id` zalogowanego — obce id → 404.
3. **Trzy profile, nie jeden** (decyzja autora): wędkarz — konto w portalu (spójne z portalem, z czasem bogate:
   dane, hasło, powiadomienia, zgody, płatności, statystyki); administrator i operator — proste profile w swoich
   panelach (natywna strona profilu Filamenta), bo pozostałe ustawienia żyją gdzie indziej. Breeze `/profile`
   nie pasuje do żadnej z odsłon i znika w 066. E-mail tylko do odczytu wszędzie, zmiana e-maila i usunięcie konta
   — zadanie 069.
4. **Język konta z mailami w języku konta** (decyzja autora): kolumna `users.locale` (`pl`/`en`, `null` = domyślny
   aplikacji), `User` implementuje `HasLocalePreference`. Maile do odbiorcy, który ma konto (wędkarz z relacją
   `linked`, właściciel, admin), idą w języku konta; odbiorca bez konta (sam adres z rekordu łowiska) — w języku
   z chwili wysyłki, jak dotąd. Wybór w przełączniku portalu **nie** zmienia języka konta — zmienia go tylko profil.
5. **Telefon zmieniany tylko w profilu** — bez propozycji dla połączonych łowisk; propagacja należy do 069.
6. **Zgody:** dokumenty tylko do odczytu + przełączniki zgód marketingowych Fisherya (e-mail, SMS); zapis wyłącznie
   przez `ConsentRegistry`, jako nowe zdarzenie (ADR-028) — rejestr nigdy nie nadpisuje historii.
7. **Makietę przygotowuje autor osobno**; implementacja czeka na plik i akceptację.
8. **ADR nie powstaje.** Podział profili (pkt 3) wiąże przyszłe zadania, ale cofnięcie nie wymaga migracji danych
   (trasy i widoki) — warunek kosztu odwrócenia niespełniony; niezmiennik trafia do konwencji.
9. **Pytania makiety M1–M10** (odpowiedzi autora, 07.12.2026 — wiążą implementację obok makiety):
   - **M1:** menu „Moje konto” pokazuje członkowi organizacji „Panel łowiska”, administratorowi „Panel administratora”.
   - **M2:** „Potwierdź” na liście dla rezerwacji czekającej na potwierdzenie — zalogowany właściciel połączonego konta
     potwierdza bez linku; ta sama reguła co potwierdzenie z maila (POST), wyłącznie rezerwacje relacji `linked`
     z jego `user_id`.
   - **M3:** etykieta płatności dla wędkarza: „Do zapłaty” / „Opłacona” (bez „u łowiska”); bez „Zapłać” do etapu 7.
   - **M4:** kontakt łowiska w szczegółach — bieżące dane łowiska, nie z chwili rezerwacji.
   - **M5:** wędkarz widzi **id rezerwacji** (nie numer rok/kolejny). Unikalny kod rezerwacji do wyszukiwania —
     osobne zadanie, zapisane jako TODO-8 w `docs/project/DECYZJE-I-TODO-BIZNESOWE.md`.
   - **M6:** rezygnacja przy zwrocie 0% dozwolona, z ostrzeżeniem w podglądzie — jak z maila.
   - **M7:** podgląd rezygnacji pokazuje **tylko kwotę** zwrotu wg polityki — bez zdania o tym, kto zwrot wykonuje.
   - **M8:** konto Google bez hasła (`has_password = false`): „Ustaw hasło” bez pola „obecne hasło” — w portalu
     i w profilach paneli.
   - **M9:** bez zapowiedzi „wkrótce” — e-mail tylko do odczytu bez komentarza, lista łowisk bez słowa o odłączeniu.
   - **M10:** **push nie powstaje** (ani przełącznik, ani zapis preferencji) do czasu, aż powstanie kanał push.
   - **SMS:** przełącznik preferencji SMS i zgoda marketingowa SMS są widoczne, choć system jeszcze nie wysyła SMS-ów.

## Powiązane ADR-y

- [ADR-024](../../adr/ADR-024-wedkarz-jako-tozsamosc-globalna-i-relacja-z-lowiskiem.md), [ADR-026](../../adr/ADR-026-zamrozenie-warunkow-rezerwacji.md), [ADR-028](../../adr/ADR-028-zapis-zgod-i-dokumenty-platformy.md)
