# 071 — Lokalizacja łowiska: opcjonalny adres, współrzędne geograficzne i dłuższe wskazówki dojazdu

## Opis problemu

Formularz danych łowiska (`FisheryResource::fisheryDetailComponents()`, sekcja `FisherySection::Address`)
wymaga województwa, miejscowości, **ulicy** i **kodu pocztowego**, a w bazie `fisheries.street`
i `fisheries.zip_code` są `NOT NULL`. Wiele łowisk komercyjnych takiego adresu nie ma:

- jezioro albo staw w lesie (przykład z konfiguracji: Jezioro Leśne w Puszczy Zielonce, gm. Murowana Goślina) —
  nie ma ani ulicy, ani numeru;
- obiekty we wsiach bez nazw ulic — adres ma postać „Łopuchówko 1" (miejscowość + numer), formularz
  wymusza jednak ulicę.

Operator nie jest w stanie przejść konfiguracji łowiska. Dodatkowo system nie zna położenia łowiska
inaczej niż przez tekst adresu: podgląd mapy (`map-preview.blade.php`) geokoduje adres po stronie
Google, a sam adres „Murowana Goślina" wskazałby środek miasta, nie jezioro kilka kilometrów dalej —
wędkarz pojechałby w złe miejsce.

## Wymagania

**Adres — pola opcjonalne**
- Wymagane w formularzu zostają wyłącznie **województwo** (`state_id`, bez zmian — wymóg publikacji
  z `konfiguracja-lowiska.md` §10) i **miejscowość** (`town`; dla łowiska poza miejscowością — najbliższa
  miejscowość).
- **Ulica** (`street`) i **kod pocztowy** (`zip_code`) stają się opcjonalne — w formularzu i w bazie
  (migracja na `nullable`, wzorem `2026_10_19_100000_make_building_number_nullable_in_fisheries_table`).
  Numer budynku jest opcjonalny już dziś.
- Adres bez ulicy, ale z numerem („Łopuchówko 1") jest poprawny i tak się wyświetla w podglądzie
  „Dane łowiska" (dziś `street_and_number` sklejałoby pusty string z numerem pod etykietą „Ulica").
- Adres firmy (`Company`) **bez zmian** — to dane rozliczeniowe.

**Współrzędne geograficzne**
- Nowe kolumny `fisheries.latitude` i `fisheries.longitude` — `decimal(10,7)`, `nullable`, w `$fillable`
  — dziennik zmian obejmuje je sam (`Fishery::getActivitylogOptions()` loguje `$fillable`).
- W sekcji adresu formularza operator podaje współrzędne **na jeden z dwóch sposobów**:
  1. **link do Google Maps** — pole pomocnicze (nie jest kolumną), z którego serwer wyciąga współrzędne
     i wpisuje je w pola szerokości i długości;
  2. **dwa osobne pola**: szerokość geograficzna i długość geograficzna.
- Parsowanie linku: najpierw para `!3d<lat>!4d<lng>` (położenie samego miejsca), a gdy jej brak —
  `@<lat>,<lng>` (środek widoku mapy). Parser i walidacja żyją w jednym miejscu (`app/Rules/`
  i/lub `app/Services/`), nie w zasobie Filamenta.
- **Krótkie linki** (`maps.app.goo.gl/…`, `goo.gl/maps/…`) i linki bez współrzędnych są **odrzucane**
  komunikatem z instrukcją: otwórz link w przeglądarce i wklej pełny adres z paska. Serwer **nie wykonuje**
  żadnego żądania HTTP pod adres podany przez użytkownika.
- Akceptowany link tylko z hostów Google Maps (host sprawdzany dokładnie, wzorem `FacebookUrl`).
- Walidacja zakresów: szerokość −90…90, długość −180…180; podane muszą być **obie albo żadna**.
- Pola przyjmują **przecinek i kropkę** dziesiętną; więcej niż 7 miejsc po przecinku **zaokrągla się** do 7
  (precyzja kolumny). Ta sama normalizacja dotyczy wartości wyciągniętych z linku.
- Pole linku i dwa pola współrzędnych są widoczne **zawsze** (bez przełącznika): link nad polami; wklejenie
  poprawnego linku wypełnia oba pola, które operator może potem poprawić ręcznie. Pole linku nie jest zapisywane
  (`dehydrated(false)`).

**Wskazówki dojazdu — dłuższe pole**
- Dziś `fisheries.directions` to `string` (255), a `RichEditor::make('directions')` ma `->maxLength(255)`.
  Limit liczy się z zapisanego **HTML-a** (znaczniki `<ul><li><strong>` itd.), więc kilka punktów
  z pogrubieniem przekracza go szybko — opis dojazdu do łowiska w lesie (przykład z konfiguracji: cztery
  punkty listy) nie mieści się.
- Migracja kolumny `directions` na `text` (`nullable` bez zmian), wzorem `description`.
- W formularzu `maxLength(5000)` (liczone z zapisanego HTML-a). Limit zostaje, żeby pole nie stało się
  drugim opisem łowiska.
- `down()` migracji **obcina** `directions` do 255 znaków przed zmianą typu (cofnięcie zawsze się udaje;
  aplikacja nie działa produkcyjnie).
- Wyświetlanie bez zmian: podgląd „Dane łowiska" (`ManageFishery`) i portal
  (`portal/fishery.blade.php`, przez `$page->html()` — oczyszczanie HTML-a zostaje jak jest).

**Mapa w danych łowiska (formularz i podgląd)**
- Gdy są współrzędne — podgląd mapy i link „otwórz w Google Maps" używają **współrzędnych**
  (`q=<lat>,<lng>`).
- Gdy współrzędnych brak — mapa z adresu, ale tylko przy adresie wystarczającym (definicja niżej);
  przy samej miejscowości zamiast mapy komunikat zachęcający do podania współrzędnych.
- `FisheryResource::mapPreviewData()` pozostaje jednym domem tej logiki (zadanie 012 — liczenie
  serwerowe, bez stanu w Alpine).

**Publikacja — „współrzędne lub adres"**
- `FisheryPublicationReadiness` dostaje nowy brak `PublicationIssue::LocationMissing`: łowisko nie ma
  ani współrzędnych, ani adresu wystarczającego do dojazdu.
- **Brak lokalizacji blokuje publikację** (`blocksPublication()` → `true`), obok braku województwa —
  sprawdzane także w samej akcji „Opublikuj", nie tylko przez ukryty przycisk (§10 konwencji).
- Adres wystarczający = miejscowość + (ulica **lub** numer budynku). Kod pocztowy nie jest warunkiem.
  Ta sama definicja decyduje o mapie z adresu w podglądzie — jedna metoda, nie dwie.
- Etykieta istniejącego braku `MapMissing` (grafika z planem obiektu) zmienia się na „There is no fishery plan
  image." / „Brakuje grafiki z planem łowiska." — przypadek i kod zostają.
- Istniejące łowiska mają ulicę (dotąd wymaganą), więc żadne opublikowane łowisko nie zmienia statusu;
  zgodnie z §10 braki powstałe po publikacji nie wycofują łowiska.

## Kryteria akceptacji

- [ ] Łowisko z samym województwem i miejscowością zapisuje się w obu panelach i w kreatorze.
- [ ] Migracja zmienia `street` i `zip_code` na `nullable`, dodaje `latitude`/`longitude` i zmienia `directions`
      na `text`; `down()` odwracalne (`directions` obcinane do 255 znaków, puste `street`/`zip_code` uzupełniane `''`).
- [ ] Wskazówki dojazdu dłuższe niż 255 znaków (lista z kilkoma punktami) zapisują się i wyświetlają
      w podglądzie oraz w portalu; przekroczenie nowego limitu daje błąd walidacji.
- [ ] Wklejenie pełnego linku Google Maps (z `!3d/!4d` oraz wariant tylko z `@lat,lng`) wypełnia
      oba pola współrzędnych; krótki link, link spoza Google i link bez współrzędnych dają czytelny błąd.
- [ ] Ręczne wpisanie współrzędnych działa; wartości poza zakresem i tylko jedna z pary są odrzucane.
- [ ] Podgląd mapy pokazuje miejsce ze współrzędnych, gdy są; z adresu — gdy adres jest wystarczający;
      komunikat — gdy jest tylko miejscowość.
- [ ] Podgląd „Dane łowiska" poprawnie wyświetla adres bez ulicy i współrzędne.
- [ ] Publikacja łowiska bez współrzędnych i bez wystarczającego adresu jest zablokowana (modal i akcja);
      ze współrzędnymi albo z adresem — przechodzi.
- [ ] Nowe klucze tłumaczeń w `lang/pl` i `lang/en`.
- [ ] Testy: parser linku i reguła współrzędnych (Unit), `FisheryMapPreviewTest`,
      `FisheryPublicationReadinessTest`, `FisheryPublicationTest`, `FisheryWizardTest`, `FisheryPageTest`
      rozszerzone o nowe przypadki.
- [ ] Zielony pełny pakiet testów (T3).
- [ ] `vendor/bin/pint` i PHPStan bez nowych naruszeń (baseline się nie powiększa).

## Zakres testów

- **Tier:** T3
- **Uruchamiamy:** `docker compose exec app php artisan test`
- **Uzasadnienie:** zadanie zawiera migrację (`fisheries`) — wyzwalacz T3 z `CLAUDE.md`, bez wyboru.
  Punktowo w trakcie: `docker compose exec app php artisan test --filter="FisheryMapPreviewTest|FisheryPublicationReadinessTest|FisheryPublicationTest|FisheryWizardTest|FisheryPageTest"`.

## Zakres wyłączeń

- Wybór miejsca **pinezką na mapie** (Maps JavaScript API, przeciąganie znacznika) — osobne zadanie.
- **Rozwijanie krótkich linków** (`maps.app.goo.gl`) po stronie serwera — świadomie pominięte (SSRF,
  zależność od przekierowań Google); do powrotu, jeśli operatorzy będą zgłaszać problem.
- **Odwrotne geokodowanie** (uzupełnianie adresu ze współrzędnych) i geokodowanie adresu do współrzędnych.
- Wyświetlanie lokalizacji / mapy dojazdu i wyszukiwanie po odległości w **portalu wędkarza** — portal
  dziś nie pokazuje adresu łowiska; zadanie przygotowuje dane.
- Adres firmy (`Company`) i dane z GUS (`CSOService`).

## Zmiany dokumentacji

- [ ] `docs/conventions/konfiguracja-lowiska.md` §10 — blokada publikacji: województwo **oraz** lokalizacja
      (współrzędne lub adres wystarczający); przepisać zdanie „blokuje wyłącznie brak województwa"
      (także docblock `PublicationIssue`). Nowy niezmiennik: współrzędne są główną lokalizacją łowiska,
      adres — opisem; link Google Maps to tylko sposób wprowadzenia, nie przechowywana wartość.
- [ ] `docs/conventions/dziennik-zmian.md` — nie dotyczy (nowe kolumny wchodzą do dziennika przez `$fillable`, bez nowej reguły).
- [ ] `docs/processes/` — nie dotyczy (brak opisu procesu konfiguracji/publikacji łowiska).
- [ ] `README.md` — nie dotyczy.
- [ ] `CLAUDE.md` — nie dotyczy.
- [ ] `CHANGELOG.md` — wpis w changelogu (skill `changelog`).

## Ograniczenia techniczne

- Laravel 13, Filament 5; pola adresu są `live(onBlur: true)`, a mapa liczy się serwerowo
  w `ViewField::viewData()` — nie wprowadzać stanu mapy w Alpine (komentarz w `map-preview.blade.php`).
- Embed mapy dalej przez `services.google_maps.api_key` (Maps Embed API, `place?q=`).
- Brak żądań HTTP wychodzących przy parsowaniu linku.
- `FisheryFactory` — ulica i kod mogą zostać w domyślnym stanie; dodać stan fabryki bez adresu
  i stan ze współrzędnymi na potrzeby testów.

## Otwarte pytania (dla /review-task)

_Wszystkie rozstrzygnięte w przeglądzie — patrz `## Rozstrzygnięcia` (1 → pkt 1, 2 → 2, 3 → 3, 4 → 4,
5 → 5, 6 → 6 i 7)._

1. **Kandydat na ADR:** współrzędne jako główna lokalizacja łowiska (adres = opis, link Google = tylko wejście).
   Wiąże portal (mapa, nawigacja, przyszłe wyszukiwanie po odległości), wymaga migracji, a uzasadnienie
   nie wynika z kodu.
2. Definicja „adresu wystarczającego" do publikacji — miejscowość + (ulica lub numer budynku)?
3. Czy pole linku Google Maps jest widoczne zawsze, czy jako alternatywa (przełącznik „wklej link / wpisz
   współrzędne")?
4. Separator dziesiętny i liczba miejsc po przecinku przyjmowane w polach współrzędnych.
5. Czy obecny brak `PublicationIssue::MapMissing` (mapa-obrazek łowiska) wymaga przemianowania etykiety,
   żeby nie mylił się z nowym brakiem lokalizacji.
6. Limit `maxLength()` wskazówek dojazdu (propozycja 2000) i zachowanie `down()` migracji `directions`
   dla treści dłuższych niż 255 znaków.

## Rozstrzygnięcia

1. **Współrzędne jako główna lokalizacja łowiska — rozstrzygnięcie, nie ADR.** Kolumny są addytywne
   i `nullable`, aplikacja nie działa produkcyjnie, a dane dla portalu dopiero powstają — odwrócenie to jedna
   migracja bez przenoszenia danych (warunek 2 kryterium ADR niespełniony). Niezmiennik trafia do
   `konfiguracja-lowiska.md` §10: współrzędne są lokalizacją, adres — opisem, link Google Maps — wyłącznie
   sposobem wprowadzenia (nieprzechowywany). Gdy portal zacznie budować na współrzędnych (wyszukiwanie po
   odległości), tamto zadanie oceni ADR na nowo.
2. **Adres wystarczający** = miejscowość + (ulica lub numer budynku); kod pocztowy nie jest warunkiem — obejmuje
   adres wiejski „Łopuchówko 1", a sama miejscowość wymaga współrzędnych.
3. **Pole linku i pola współrzędnych zawsze widoczne**, bez przełącznika — wynik parsowania jest od razu widoczny
   i poprawialny.
4. **Format współrzędnych:** przecinek i kropka dziesiętna; nadmiar ponad 7 miejsc zaokrąglany (precyzja
   `decimal(10,7)` ≈ 1 cm).
5. **Etykieta `MapMissing`** → „Brakuje grafiki z planem łowiska." — żeby nie myliła się z brakiem lokalizacji.
6. **Limit wskazówek dojazdu: 5000** znaków zapisanego HTML-a.
7. **`down()` migracji obcina** `directions` do 255 znaków; puste `street`/`zip_code` uzupełnia `''` przed
   przywróceniem `NOT NULL` — cofnięcie zawsze się udaje (rozstrzygnięte w przeglądzie, wzorem decyzji autora
   dla `directions`).
8. **Podgląd mapy bez powrotu do rekordu dla pól opcjonalnych:** `viewData()` czyta dziś
   `$get('street') ?? $record?->street` i `$get('zip_code') ?? $record?->zip_code` — po zmianie na opcjonalne
   wyczyszczone pole pokazywałoby na mapie starą wartość. Ulica i kod idą jak `building_number` (sam `$get()`),
   współrzędne tak samo.

## Powiązane ADR-y

Brak — współrzędne jako główna lokalizacja rozstrzygnięte w treści zadania (Rozstrzygnięcia, pkt 1).
