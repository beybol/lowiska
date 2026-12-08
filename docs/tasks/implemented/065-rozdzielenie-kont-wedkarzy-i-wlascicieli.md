# 065 — Rozdzielenie kont wędkarzy i właścicieli łowisk (TODO-6)

## Opis problemu

Dziś rolę `owner` nadają:

- każda rejestracja (Breeze `RegisteredUserController`, `Filament\Pages\Auth\Register`);
- pierwsze logowanie społecznościowe (`SocialAuthController`), przez `OwnerRoleProvisioner::addOwnerRole()`.

Panel `/owner` wpuszcza każde takie konto. Od zadania 049 konto zakłada też wędkarz (z linku w mailu łowiska). Takie
konto roli nie dostaje, ale wędkarz, który wejdzie do `/owner`, może stać się „właścicielem” tak samo jak przy otwartej
rejestracji ([DECYZJE-I-TODO-BIZNESOWE.md](../../project/DECYZJE-I-TODO-BIZNESOWE.md), TODO-6).

Etap 5 ([ROADMAPA.md](../../project/ROADMAPA.md)) daje wędkarzowi konto w portalu, a etap 7 — zakup. Bez rozdzielenia
ról portal i panel właściciela mieszają dwie grupy użytkowników. Od zadania 056 istnieje naturalne kryterium:
**członkostwo w organizacji**.

Portal kieruje się do wędkarzy. Przyciski rejestracji w portalu zakładają konto wędkarza. Rejestracja łowiska jest
osobną ścieżką, do której prowadzi wyłącznie landing „Dla łowisk” podlinkowany ze stopki.

## Wymagania

### Dostęp i rola

- **Dostęp do `/owner` = członkostwo w organizacji** (`User::organizationIds()` niepuste), [ADR-030](../../adr/ADR-030-wlasciciel-jako-byt.md),
  sekcja „Aktualizacja (zadanie 065)”. Dotyczy także administratora: do `/owner` wchodzi tylko z członkostwem
  (R7).
- **Konto bez organizacji** wchodzące na `/owner` (także zalogowane przez Google) jest przekierowywane na stronę
  główną portalu. Widzi komunikat „To konto nie ma dostępu do panelu łowiska” z odsyłaczem do landingu „Dla łowisk”
  (R6).
- **`PanelHome`** odpowiada, dokąd trafia konto:
  - administrator → `/admin`;
  - członek organizacji → `/owner`;
  - pozostałe konta → strona główna portalu (R6).

  Wyjątek łączenia konta z łowiskiem (`AnglerLinkSession`) zostaje bez zmian.
- **Rola Shielda `owner` przestaje być nadawana przy rejestracji i logowaniu.** Nadaje ją wyłącznie założenie
  członkostwa: `OrganizationProvisioner` przy tworzeniu członkostwa. Wywołania `addOwnerRole()` w
  `RegisteredUserController`, `Filament\Pages\Auth\Register` i `SocialAuthController` znikają.
- **Rejestracja w portalu** (Breeze `/register`, Google) tworzy **konto wędkarza**: bez roli, bez organizacji,
  ze zgodami na dokumenty platformy adresata „wędkarz” (ADR-035).

### Publiczna rejestracja łowiska — „Załóż konto łowiska” (R2, R3)

- **Landing „Dla łowisk”** (istniejąca strona `PortalRoutes::PAGES['for-fisheries']`):
  - dostaje sekcję „Jak przebiega rejestracja”, dziś jako **placeholder** (kilka kroków, treść do podmiany);
  - główne wezwanie do działania to „Załóż konto łowiska”, prowadzące do strony rejestracji łowiska;
  - „Napisz do nas” zostaje jako wezwanie dodatkowe.
- **Strona rejestracji łowiska**: jedna strona poza panelem, w układzie portalu, lokalizowana PL/EN (R3). Dwa
  stany:
  - **gość**: formularz nowego konta (imię, nazwisko, e-mail, hasło, potwierdzenie, opcjonalnie telefon) ze zgodami
    na dokumenty platformy adresata „łowisko”. Obok odsyłacz „Masz już konto w Fisherya? Zaloguj się”. Logowanie
    (hasłem albo przez Google) wraca na tę stronę. Bez przycisków „Zarejestruj przez Google”: nowe konto przez Google
    zakłada się w portalu jako konto wędkarza, a potem przechodzi stan „zalogowany”.
  - **zalogowany bez organizacji**: potwierdzenie „Załóż konto łowiska dla <e-mail>” ze zgodami na dokumenty
    platformy adresata „łowisko”. Konto zachowuje relacje z łowiskami (jest wędkarzem i członkiem organizacji).
  - **zalogowany z organizacją**: przekierowanie do `/owner`.
- Zapis zakłada organizację, członkostwo i rolę (przez `OrganizationProvisioner`) i zapisuje zgody w kontekście
  `ConsentContext::FisheryRegistration` (nowy przypadek) w jednej transakcji. Potem przenosi do kreatora łowiska
  w `/owner` (`filament.owner.resources.fisheries.create`).
- **Rejestracja Filamenta jest wyłączona w obu panelach** (`->registration()` znika z `AdminPanelProvider`
  i `OwnerPanelProvider`). Klasa `App\Filament\Pages\Auth\Register` jest usuwana albo przenoszona do nowej strony,
  jeśli jej części (pola, zgody) zostaną tam użyte.

### Ścieżka administratora (R4)

- Akcja **„Nadaj dostęp do panelu łowiska”** na liście i na ekranie konta w `/admin` (`UserResource`). Woła
  `OrganizationProvisioner::forOwner()`, które zakłada organizację, członkostwo i rolę. Konto, które już ma
  organizację, nie widzi akcji.
- Pole „Owner” przy firmie w `/admin` podpowiada jak dziś konta z rolą `owner`. Po tym zadaniu oznacza to konta
  z członkostwem.

### Dokumenty platformy dla łowisk (R5, [ADR-035](../../adr/ADR-035-adresat-dokumentow-platformy.md))

- Dokumenty platformy mają adresata: wędkarz albo łowisko. Model rozstrzyga ADR-035. Rekomendacja: kolumna
  `audience`, istniejące wiersze migracja oznacza jako „wędkarz”.
- `PlatformDocumentResource` w `/admin`: pole „Dla kogo” i grupowanie albo filtr po adresacie. Reguła „najwyżej
  jedna obowiązująca wersja rodzaju” działa osobno dla każdego adresata.
- Rejestracja wędkarza (Breeze, Google, link z maila łowiska) wymaga dokumentów adresata „wędkarz”. Rejestracja
  łowiska wymaga dokumentów adresata „łowisko”. Brak obowiązującej wersji oznacza brak pola, jak dziś.

### Portal: nagłówek, stopka, ekrany Breeze (R8, R9)

- **Nagłówek portalu**: „Łowiska”, „Jak to działa”, język. „Dla łowisk” znika z nagłówka (desktop i menu ☰).
  Dla gościa dochodzą „Zaloguj się” (→ `login`) i „Załóż konto” (→ `register`, konto wędkarza). Po zalogowaniu
  przycisków gościa nie ma; „Moje konto” dodaje zadanie 066.
- **Stopka**: grupa „Dla łowisk” zostaje: „Dodaj swoje łowisko” (→ landing) i „Panel łowiska” (→ logowanie `/owner`).
  Link do strony rejestracji łowiska jest **wyłącznie na landingu**.
- **Ekrany Breeze** (`login`, `register`) i nawigacja Breeze (`layouts/navigation.blade.php`) tracą link
  „Register fishery” (`x-create-fishery-link`). Komponent jest usuwany.

### Migracja danych (R1)

- Konta z rolą `owner` bez członkostwa w żadnej organizacji **tracą rolę** i stają się kontami wędkarzy. Konta
  z członkostwem zachowują rolę i dostęp.
- Migracja dokumentów platformy: istniejące wersje dostają adresata „wędkarz” (zgodnie z decyzją ADR-035).

## Kryteria akceptacji

- [ ] Konto bez organizacji nie wchodzi do `/owner` (także po zalogowaniu przez Google). Trafia na stronę główną
      portalu z komunikatem. Test negatywny w `OwnerPanelTest`.
- [ ] Rejestracja w portalu (`/register`, Google) i logowanie nie nadają roli `owner`. Rejestracja zapisuje zgody
      na dokumenty adresata „wędkarz”.
- [ ] Gość na stronie „Załóż konto łowiska” zakłada konto, organizację, członkostwo i rolę, z akceptacją dokumentów
      adresata „łowisko”, i trafia do kreatora łowiska.
- [ ] Zalogowane konto wędkarza przechodzi tę ścieżkę, zachowuje swoje relacje z łowiskami i dostaje dostęp do
      `/owner`. Konto z organizacją jest przekierowane do `/owner`.
- [ ] Administrator nadaje dostęp do panelu łowiska wskazanemu kontu akcją w `/admin`. Akcji nie ma dla konta
      z organizacją.
- [ ] Rejestracja Filamenta nie istnieje w `/admin` ani w `/owner` (trasy `…/register` → 404).
- [ ] Nagłówek portalu: brak „Dla łowisk”, dla gościa są „Zaloguj się” i „Załóż konto”. Stopka prowadzi do landingu.
      Landing ma placeholder procesu i przycisk „Załóż konto łowiska”. Ekrany Breeze bez „Register fishery”.
- [ ] Dokumenty platformy mają adresata. Ekran w `/admin` pozwala ustawić adresata, a wersja obowiązująca liczy się
      osobno dla każdego adresata.
- [ ] Migracja zdejmuje rolę `owner` kontom bez organizacji. Istniejący właściciele z organizacją są bez zmian
      w dostępie.
- [ ] Zielony pełny pakiet testów (T3) i Pint.

## Zakres testów

- **Tier:** T3
- **Uruchamiamy:** `docker compose exec app php artisan test`
- **Uzasadnienie:** wyzwalacze T3:
  - zmiana nadawania ról Shielda;
  - `User` (`canAccessPanel`);
  - oba providery paneli (wyłączenie rejestracji, bramka dostępu);
  - migracje (rola, adresat dokumentów).

  Szczególnie: `OwnerRoleProvisioningTest`, `OwnerPanelTest`, `AdminPanelTest`, testy logowania społecznościowego,
  rejestracji i zgód, `PlatformDocument*`, testy portalu (nagłówek, stopka, landing).

## Zakres wyłączeń

- Pracownicy organizacji i role inne niż `owner`.
- Przełączanie między organizacjami.
- Strony konta wędkarza, w tym „Moje konto” w nagłówku (zadanie 066).
- Właściwa treść procesu rejestracji na landingu: dziś placeholder.
- Wartość adresata „oba” dla wspólnej polityki prywatności (ADR-035, rekomendacja).
- Ponowna akceptacja dokumentów po zmianie wersji (ADR-028 §2): bez zmian, poza tym, że adresat jest cechą
  dokumentu.

## Zmiany dokumentacji

- [ ] `docs/conventions/autoryzacja.md`:
  - §6 „Rola nadawana przy zakładaniu konta” przepisana: rolę nadaje członkostwo;
  - §8: wejście do `/owner` = członkostwo;
  - §1/§4: sprawdzenie obu paneli.
- [ ] `docs/conventions/strona-publiczna.md`: nagłówek dla wędkarzy (logowanie i rejestracja gościa), „Dla łowisk”
      tylko w stopce, landing z wezwaniem „Załóż konto łowiska”, strona rejestracji łowiska.
- [ ] `docs/conventions/panel-wlasciciela.md`: brak rejestracji w panelu, przekierowanie konta bez organizacji.
- [ ] `docs/conventions/panel-admina.md`: akcja „Nadaj dostęp do panelu łowiska”, brak rejestracji w `/admin`,
      adresat dokumentów platformy.
- [ ] `docs/processes/05-logowanie-i-zakladanie-konta.md`: dwie ścieżki (konto wędkarza, konto łowiska) i ścieżka
      administratora.
- [ ] `docs/adr/ADR-035-adresat-dokumentow-platformy.md`: status `accepted` po decyzji.
- [ ] `docs/project/DECYZJE-I-TODO-BIZNESOWE.md`: TODO-6 zamknięte.
- [ ] `MANUAL.md`: rejestracja łowiska z landingu, akcja administratora, adresat dokumentów platformy.
- [ ] `CHANGELOG.md`: wpis w changelogu.

## Ograniczenia techniczne

- Pliki konwencji: `autoryzacja.md` (§1, §6, §8), `panel-wlasciciela.md`, `panel-admina.md`, `strona-publiczna.md`.
- ⚠️ Ustawienia bezpieczeństwa dodane do jednego panelu trzeba sprawdzić w drugim (`autoryzacja.md` §4).
- ⚠️ `OwnerRoleProvisioner::addOwnerRole()` nie ustawia uprawnień roli (`autoryzacja.md` §6). Przeniesienie wywołania
  do `OrganizationProvisioner` nie może przywrócić `syncPermissions()` w ścieżce żądania.
- Nowa strona rejestracji łowiska to formularz gościa: throttling jak przy `/register`, weryfikacja e-maila jak
  przy dzisiejszej rejestracji, `no-store` nie jest potrzebne (brak tokenu w adresie).
- Przekierowanie konta z sesji łączenia z łowiskiem (`AnglerLinkSession`) ma pierwszeństwo przed nowymi celami
  `PanelHome`, jak dziś.

## Rozstrzygnięcia

- **Właścicielem zostaje się przez publiczną rejestrację łowiska albo przez administratora** (decyzja autora,
  07.12.2026).
- **R1: konta z rolą `owner` bez organizacji tracą rolę** (migracja). Spójne z regułą „dostęp = członkostwo”.
  Nie powstają puste organizacje. Aplikacja nie działa produkcyjnie, a kto chce prowadzić łowisko, przejdzie ścieżkę
  rejestracji łowiska po zalogowaniu.
- **R2: rejestracja łowiska jest linkowana wyłącznie z landingu „Dla łowisk”, a landing ze stopki** (decyzja autora,
  07.12.2026). Przyciski rejestracji w portalu zakładają konto wędkarza. Landing to istniejąca strona
  `for-fisheries`, z placeholderem procesu i wezwaniem „Załóż konto łowiska”.
- **R3: jedna strona rejestracji łowiska, dwa stany (gość / zalogowany), poza panelem.** Rejestracja Filamenta jest
  wyłączona w obu panelach. Jeden formularz do utrzymania, a ekran logowania `/owner` przestaje proponować
  rejestrację. Google tylko przez logowanie: nowe konto Google powstaje jako konto wędkarza.
- **R4: administrator nadaje dostęp akcją na koncie w `/admin`** przez to samo `OrganizationProvisioner`, z którego
  korzysta ścieżka publiczna. Dostęp nie jest związany z tworzeniem firmy.
- **R5: rejestracja łowiska zbiera osobne dokumenty platformy dla łowisk już w tym zadaniu** (decyzja autora,
  07.12.2026). Model danych: [ADR-035](../../adr/ADR-035-adresat-dokumentow-platformy.md).
- **R6: konto bez organizacji trafia na stronę główną portalu**: po logowaniu i przy wejściu na `/owner`, wtedy
  z komunikatem i odsyłaczem do landingu. Zadanie 066 zmienia cel na „Moje konto” w `PanelHome`.
- **R7: konto może być jednocześnie wędkarzem i członkiem organizacji.** To dwie niezależne rzeczy (otwarte pytanie 3).
  Administrator wchodzi do `/owner` tylko z członkostwem, jak każde konto. Panel administratora ma własną bramkę
  `is_admin`.
- **R8: „Dla łowisk” tylko w stopce, nagłówek portalu jest dla wędkarzy.**
- **R9: nagłówek portalu dostaje w tym zadaniu „Zaloguj się” i „Załóż konto” dla gościa.** Zadanie 066 dodaje
  „Moje konto” dla zalogowanego.
- **Kryterium dostępu do panelu (otwarte pytanie 4)**: decyzja autora z wymagań. Zapisana jako aktualizacja
  ADR-030, nie jako nowy ADR.

## Powiązane ADR-y

- [ADR-030 — Właściciel jako byt](../../adr/ADR-030-wlasciciel-jako-byt.md) — sekcja „Aktualizacja (zadanie 065)”:
  dostęp do panelu = członkostwo
- [ADR-028 — Zapis zgód i dokumenty platformy](../../adr/ADR-028-zapis-zgod-i-dokumenty-platformy.md)
- [ADR-035 — Adresat dokumentów platformy](../../adr/ADR-035-adresat-dokumentow-platformy.md) — **Decyzja do
  wypełnienia**
