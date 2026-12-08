# 072 — Dane dodatkowe wędkarza i wymagania łowiska

## Opis problemu

Założenia pozwoleń ([POZWOLENIA-DLUGOOKRESOWE.md](../../project/POZWOLENIA-DLUGOOKRESOWE.md)) przewidują, że łowisko
może określić dodatkowe warunki zakupu, np. konieczność posiadania karty wędkarskiej z podaniem jej numeru albo zdjęcie
posiadacza. Do tej pory ich zakres i mechanizm były „do doprecyzowania”.

Ustalenie autora (07.12.2026): dane wymagane do zakupu żyją w **koncie wędkarza** („Dane dodatkowe”), a łowisko
wskazuje, których danych wymaga. Zadanie powstaje **przed etapem 7**, więc demo zakupu korzysta od razu z rozwiązania
docelowego.

## Wymagania

- **„Dane dodatkowe” — osobna pozycja menu konta** (066), obok „Moje rezerwacje”, „Pozwolenia” i „Profil”: numer karty
  wędkarskiej i zdjęcie (upload). Lista pól **zamknięta**. Wędkarz uzupełnia i zmienia je sam.
- **Lista udostępnień w koncie:** którym łowiskom wędkarz udostępnia które pole i od kiedy.
- **Blokada usunięcia:** pola udostępnianego połączonemu łowisku nie da się usunąć (komunikat z nazwą łowiska);
  zmiana na nową wartość dozwolona.
- **Wymagania łowiska — globalnie w łowisku:** w „Dane łowiska” nowa sekcja **„Wymagania dla wędkarzy”** pod
  „Zanim przyjedziesz” (nowy przypadek `FisherySection`, formularz i podgląd): przełączniki „Numer karty wędkarskiej”
  i „Zdjęcie wędkarza”. Wymagania obowiązują przy **każdym zakupie online** w łowisku — rezerwacji i pozwoleniu.
  Włączenie „Numer karty wędkarskiej” ustawia „Karta wędkarska: wymagana” w „Zanim przyjedziesz” i blokuje zmianę na
  „nie wymagana”. Pozwolenie na kilka łowisk — wymagania łowiska sprzedaży.
- **Portal:** na stronie łowiska, zakładka „Szczegóły”, ramka „Wymagania dla wędkarzy” obok „Zanim przyjedziesz”;
  znika, gdy łowisko niczego nie wymaga.
- **Udostępnienie:** wędkarz udostępnia łowisku wymagane pola przy połączeniu (049, 067 — ekran „Łowisko zobaczy dane
  z Twojego konta” wymienia je) albo przy zakupie (etap 7). Bez osobnej zgody. Przy relacji zapisujemy, **które pola
  udostępniono i kiedy** — to, a nie bieżące ustawienie łowiska, decyduje o wglądzie:
  - łowisko, które przestało wymagać pola, nadal widzi je u wędkarzy, którzy już je udostępnili;
  - nowe połączenia niosą tylko pola wymagane w chwili połączenia;
  - nowe wymaganie (albo pole nieuzupełnione przy połączeniu) nie udostępnia się samo — wędkarz uzupełnia i udostępnia
    je przy następnym zakupie online; do tego czasu operator widzi „nie udostępniono”, a połączenie przechodzi normalnie.
- **Wgląd łowiska:** łowisko widzi bieżące dane konta wyłącznie u wędkarza z relacją `linked` i wyłącznie pola
  udostępnione temu łowisku — przy wędkarzu i przy jego pozwoleniu. Tylko wgląd, bez weryfikacji.
- **Jedno miejsce odpowiedzi** „których danych brakuje wędkarzowi do zakupu w tym łowisku” — z niego korzysta etap 7
  (uzupełnienie w zakupie, zapis w koncie, kopia przy pozwoleniu).
- **Kopia przy pozwoleniu** (ADR-033): przy zakupie i przy wpisie operatora numer karty i zdjęcie trafiają do pozwolenia
  jako kopia zamrożona; widzi ją każde łowisko z zakresu pozwolenia.
- **Wpis przez operatora (062):** gdy łowisko wymaga numeru karty, formularz pokazuje pole z podpowiedzią z konta
  (jeśli udostępnione); wartość trafia do kopii przy pozwoleniu, nie do konta; zdjęcia operator nie wgrywa; brak danych
  nie blokuje wpisu. Operator może poprawić numer w kopii — wpis w dzienniku.
- **Dzieci:** dla pozwolenia dla dziecka zbieramy wyłącznie imię i nazwisko — bez zdjęcia i numeru karty.

### Projekt

- Makieta przed implementacją: [`makieta-072-dane-dodatkowe.html`](../../project/mockups/makieta-072-dane-dodatkowe.html).

## Kryteria akceptacji

- [ ] Makieta zaakceptowana przez autora przed `/implement-task`. — zaakceptowana 08.12.2026 z poprawkami z przeglądu (R90).
- [ ] Wędkarz uzupełnia i zmienia dane dodatkowe; usunięcie pola udostępnianego połączonemu łowisku — odmowa z komunikatem.
- [ ] Łowisko widzi pole wyłącznie u wędkarza połączonego, który mu to pole udostępnił; w każdym innym przypadku brak
      dostępu, także do pliku zdjęcia przez bezpośredni adres (test negatywny).
- [ ] Wyłączenie wymagania w łowisku nie odbiera wglądu dotychczasowym udostępnieniom; nowe połączenie po wyłączeniu
      pola nie udostępnia (test).
- [ ] Jedno miejsce odpowiada, których danych brakuje do zakupu w łowisku (test).
- [ ] Sekcja „Wymagania dla wędkarzy” w formularzu i podglądzie łowiska oraz ramka w portalu.
- [ ] Operator wpisujący pozwolenie (062) może podać numer karty; kopia przy pozwoleniu zamrożona — zmiana w koncie jej
      nie zmienia; poprawka operatora w dzienniku.
- [ ] Zielony pełny pakiet testów (T3) i Pint.

## Zakres testów

- **Tier:** T3
- **Uruchamiamy:** `docker compose exec app php artisan test`
- **Uzasadnienie:** migracje (dane dodatkowe, wymagania łowiska, udostępnienia przy relacji, kopia przy pozwoleniu),
  upload plików z danymi osobowymi, zmiana łączenia konta i wpisu pozwolenia.

## Zakres wyłączeń

- Weryfikacja numeru karty w zewnętrznym rejestrze i weryfikacja zdjęcia przez łowisko — TODO-9.
- Dane dzieci poza imieniem i nazwiskiem.
- Ścieżka zakupu (etap 7).

## Zmiany dokumentacji

- [ ] `docs/project/POZWOLENIA-DLUGOOKRESOWE.md` — warunki zakupu rozstrzygnięte
- [ ] `docs/conventions/panel-admina.md` (sekcja łowiska), `konfiguracja-lowiska.md`, `strona-publiczna.md` (konto, strona łowiska)
- [ ] `docs/conventions/integracje.md` — przechowywanie zdjęć (prywatny magazyn)
- [ ] `docs/adr/ADR-024-…` — udostępnienie danych dodatkowych przy relacji
- [ ] `docs/conventions/pozwolenia-wedkarzy.md` (kopia przy pozwoleniu, poprawka numeru), `rezerwacje.md` §3 i §6
      (ekran połączenia, podgląd wędkarza), `dziennik-zmian.md`, `autoryzacja.md` (dostęp do zdjęcia)
- [ ] `docs/project/ROADMAPA.md` — wiersz 072 (wymagania w łowisku, nie w rodzaju pozwolenia — R21)
- [ ] `CHANGELOG.md` — wpis w changelogu

## Ograniczenia techniczne

- Po 066 i 067 (ekran połączenia), przed etapem 7.
- Zdjęcie to dane osobowe — prywatny magazyn (nie publiczne warianty zdjęć łowisk, ADR-023), dostęp przez autoryzowany
  odczyt; podstawa i okres przechowywania — TODO-3 (prawnik).

## Rozstrzygnięcia

- **Dane wymagane w koncie wędkarza, bez weryfikacji numeru karty** (decyzja autora, 07.12.2026).
- **Zadanie przed etapem 7** — demo zakupu korzysta z rozwiązania docelowego (decyzja autora, 07.12.2026).

Decyzje autora z 08.12.2026 (numeracja pytań z makiety):

- **Menu konta:** „Dane dodatkowe” jako osobna pozycja obok „Moje rezerwacje”, „Pozwolenia”, „Profil” — bez podzakładek
  w profilu.
- **R21 — wymagania globalnie w łowisku:** „Dane łowiska” → sekcja „Wymagania dla wędkarzy” pod „Zanim przyjedziesz”;
  w portalu w zakładce „Szczegóły” obok „Zanim przyjedziesz”. Zastępuje wcześniejszy pomysł flag na rodzaju pozwolenia.
- **R22 — lista pól zamknięta:** numer karty wędkarskiej i zdjęcie.
- **R23 — bez weryfikacji danych przez łowisko;** rozważenie na przyszłość — TODO-9.
- **R24 — dzieci:** tylko imię i nazwisko.
- **R25 — bez osobnej zgody:** udostępnienie wynika z połączenia i zakupu.
- **R26 — udostępnienie trwa:** wędkarze, którzy zgodzili się wcześniej, nadal udostępniają dane mimo zmiany zasad
  łowiska; nowe połączenia niosą tylko bieżące wymagania.
- **R27 — lista udostępnień w koncie:** tak.
- **R28 — usunięcie zablokowane** z komunikatem, gdy pole jest udostępniane połączonemu łowisku.
- **R29 — operator przy wpisie (062):** numer karty z podpowiedzią z konta, bez zdjęcia, brak danych nie blokuje.
- **R30 — poprawka kopii:** operator poprawia numer w kopii przy pozwoleniu, z wpisem w dzienniku.
- **R31 — „Karta wędkarska” i numer karty:** zostają oba pola; wymaganie numeru wymusza „Karta wędkarska: wymagana”.
- **R32 — wymagania dotyczą każdego zakupu online** w łowisku (rezerwacji i pozwolenia).
- **R33 — pozwolenie na kilka łowisk:** wymagania łowiska sprzedaży; pozostałe łowiska zakresu widzą kopię przy
  pozwoleniu, a dane konta tylko po własnym udostępnieniu.
- **R34 — wymaganie dodane później / brak danych przy połączeniu:** bez automatycznego udostępnienia; prośba przy
  następnym zakupie online, operator widzi „nie udostępniono”.

Rozstrzygnięcia z `/review-task` (08.12.2026):

- **R90 — makieta zaakceptowana z poprawkami** (decyzja autora): bez HEIC (format wg R93); komunikat blokady usunięcia
  bez zdania „Usunięcie będzie możliwe po odłączeniu konta” (069 poza serią).
- **R91 — model:** dane dodatkowe w osobnej tabeli 1:1 z kontem (nie kolumny `users`), z dziennikiem bez treści
  zdjęcia. Udostępnienia jako znaczniki czasu per pole na `fishery_anglers`. Kopia przy pozwoleniu: numer i **osobna
  kopia pliku** na `permit_purchases` — zmiana zdjęcia w koncie nie rusza kopii.
- **R92 — dysk zdjęć jawnie prywatny, ten sam co oryginały zdjęć łowisk** (`config('media-library.disk_name')`:
  lokalnie `local`, w chmurze `gcs-private`). Nie dysk domyślny (lokalnie `public`) i bez nowej zmiennej środowiskowej.
- **R93 — format:** JPG, PNG, WebP do 5 MB, przekodowanie z usunięciem EXIF. HEIC pomijamy (iOS konwertuje sam).
- **R94 — odczyt zdjęcia przez trasę z autoryzacją:** właściciel konta; łowisko z relacją `linked` i udostępnionym
  polem (zdjęcie bieżące); łowisko z zakresu pozwolenia (kopia). W każdym innym przypadku 404. Reguła w usłudze
  i polityce, nie w widoku.
- **R95 — jedna usługa** odpowiada „czego brakuje do zakupu” i „komu udostępniam”; lista w koncie i panel czytają z niej.
- **R96 — włączenie wymagania numeru karty** ustawia `fishing_license_required = true` i blokuje to pole; wyłączenie
  niczego nie cofa.
- **R97 — udostępnienie przy połączeniu** obejmuje wszystkie wejścia: link (049, także `registerAndLink()`),
  konto (067), zakup (etap 7).
- **R98 — poprawka numeru w kopii** — metoda w `PermitSale` (jedna ścieżka zapisu pozwoleń), uprawnienie jak edycja
  pozwolenia, wpis w kanale dziennika pozwoleń.
- **R99 — numer karty:** tekst do 50 znaków, bez walidacji formatu.

Rozstrzygnięcia z `/implement-task` (08.12.2026):

- **R182 — przekodowanie zdjęcia tym samym oczyszczaczem co zdjęcia łowisk** (`FisheryImages::sanitizeOriginal()`:
  libvips, obrót wg EXIF, najwyżej 2560 px, bez metadanych, format zachowany) — bez nowej zależności i drugiego
  domu tej reguły. **(decyzja implementacyjna — do potwierdzenia)**
- **R183 — zakres kopii przy pozwoleniu:** pola wymagane DZIŚ przez łowisko sprzedaży; numer z wpisu zapisuje się
  tylko, gdy łowisko go wymaga; zdjęcie kopiuje się tylko, gdy łowisko sprzedaży je widzi (relacja `linked`
  i udostępnienie). **(decyzja implementacyjna — do potwierdzenia)**
- **R184 — trasy zdjęć w panelu:** `/panel/angler-photos/{id}` i `/panel/permit-photos/{id}` (segment `panel` jest już
  zastrzeżony w `PortalSlugs::RESERVED`), własne zdjęcie konta `/{język}/moje-konto/dane-dodatkowe/photo`. Kopii przy
  pozwoleniu nie widzi przez trasę sam wędkarz — R94 tego nie wymienia. **(decyzja implementacyjna — do potwierdzenia)**
- **R185 — „Dane posiadacza” i „Popraw numer karty” to akcje wiersza listy pozwoleń (modale)** — pozwolenie nie ma
  strony szczegółów; w podglądzie wędkarza lista pozwoleń osoby ma kolumnę numeru z kopii (z odnośnikiem do zdjęcia
  kopii). **(decyzja implementacyjna — do potwierdzenia)**
- **R186 — usunięcie numeru karty = zapis pustego pola** (bez osobnego „Usuń”, jak w makiecie); blokada R28 działa
  tak samo jak dla zdjęcia. **(decyzja implementacyjna — do potwierdzenia)**
- **R187 — lista udostępnień w koncie pokazuje też pola wymagane, a jeszcze nieudostępnione** („udostępnisz przy
  następnym zakupie online”) — odpowiednik „nie udostępniono” operatora (R34). **(decyzja implementacyjna — do potwierdzenia)**
- **R188 — dziennik udostępnienia:** jawny wpis `additional_data_shared` na relacji (kanał `reservations`) z listą pól;
  dane konta (`angler_profiles`) logują się w kanale domyślnym — numer, ścieżka i moment zmiany zdjęcia, bez treści.
  **(decyzja implementacyjna — do potwierdzenia)**
- **R189 — pliki zdjęć nie są sprzątane przy usunięciu konta** (wiersz danych znika kaskadowo) — okres przechowywania
  rozstrzygnie TODO-3 / zadanie 069. **(decyzja implementacyjna — do potwierdzenia)**

Poprawki po przeglądzie implementacji serii 065–078 (08.12.2026):

- **R250 — plik, którego nie da się odczytać jako zdjęcia, to błąd pola, nie błąd serwera (poprawka po przeglądzie — decyzja do potwierdzenia)** `AnglerDataSharing::savePhoto()` zamienia błąd przetwarzania obrazu na `ValidationException` pola `photo` (z `report()`), a świeżo zapisany plik usuwa, gdy zapis profilu się nie uda. `remove()` i `write()` biegną przez `WriteTransaction::run()`; profil powstaje (`firstOrCreate`) przed transakcją.
- **R251 — kopia zdjęcia posiadacza nie zostaje po wycofanej transakcji (poprawka po przeglądzie — decyzja do potwierdzenia)** `PermitSale::holderCopy()` rejestruje usunięcie kopii pliku przez `DB::afterRollBack()` — odmowa dalszej pozycji zamówienia albo błąd zapisu nie zostawia osieroconego pliku na dysku prywatnym.

## Powiązane ADR-y

- [ADR-033 — Posiadacz pozwolenia wędkarza](../../adr/ADR-033-posiadacz-pozwolenia-wedkarza.md)
- [ADR-028 — Zapis zgód i dokumenty platformy](../../adr/ADR-028-zapis-zgod-i-dokumenty-platformy.md)
