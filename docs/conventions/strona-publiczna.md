# Konwencje: strona publiczna (portal wędkarza)

Obowiązuje przy zmianach w `routes/**`, widokach Breeze i `resources/views/**` poza
`resources/views/filament/**` — w szczególności w portalu wędkarza (`resources/views/portal/**`,
`app/Http/Controllers/Portal/**`, `App\Services\Portal*`).

Zadania źródłowe: 029, 031, 032, 033, 034, 036, 037, 038, 040, 043, 046, 049, 055, 065, 075. Uzasadnienia: [ADR-020](../adr/ADR-020-tailwind-portalu-i-potok-zasobow.md)
(potok stylów), [ADR-021](../adr/ADR-021-schemat-adresow-portalu.md) (schemat adresów).
Specyfikacja: [portal-v3](../project/mockups/portal-v3/README.md).

---

## 1. Portal niczego nie liczy

- **Cena pobytu, sprzedawalność, zasady sprzedaży i dostępność pochodzą z warstwy oferty** (`StayOffer`,
  `SaleCalendar` — [`dostepnosc.md`](dostepnosc.md), [`cennik.md`](cennik.md)). Widok ani kontroler
  portalu nie składa odpowiedzi z niższych warstw i nie ma własnej reguły sprzedażowej — pierwsza taka
  reguła robi z portalu drugie źródło prawdy obok kalendarza podglądowego.
- **Lista pokazuje wyłącznie łowiska opublikowane** (`Fishery::published()`) **z województwem** — jeden
  dom: `PortalFisheries::listed()`. Kolejność: alfabetycznie po nazwie, polska kolacja (`Collator('pl_PL')`).
  ⚠️ Strona „Jak układamy listę" opisuje dokładnie tę kolejność; zmiana sortowania wymaga zmiany strony
  (obowiązek informacyjny o parametrach plasowania).
- ⚠️ **Trzeci stan parametru łowiska nie jest „nie".** `null` („nie podano") nie daje plakietki ani
  wypowiedzi w żadną stronę — no-kill pokazuje się wyłącznie przy jawnym `true`.
- **Treści operatora są jednojęzyczne** (D8): nazwa, opis, nazwy grup i dopłat idą po polsku także
  w wersji EN. Tłumaczy się wyłącznie interfejs (`lang/`).
- **„Cena od" pochodzi wyłącznie z `PriceFrom`** ([`cennik.md`](cennik.md) §5) — karta i box ją tylko
  formatują przez `AmountFormatter::forVisitor()` („od 70 zł / os. / doba"); `null` = „cennik
  w przygotowaniu". Opłata rezerwacyjna łowiska stoi pod nią **osobną linią** („+ opłata rezerwacyjna 20 zł /
  doba", `PortalFisheries::reservationFee()`, `data-reservation-fee`) — nie doliczaj jej do „ceny od" (zadanie 060).
- **Puste pole się nie pokazuje** — ani etykieta, ani „brak". Dane strony łowiska składa
  `PortalFisheryPage` i to ona odfiltrowuje pozycje bez wartości; widok niczego nie sprawdza.
- **Treść z edytora operatora** (opis, dojazd, rekordy) wychodzi wyłącznie przez `Str::sanitizeHtml()`
  (`PortalFisheryPage::html()`), stylowana klasą `.prose-portal` z `portal.css`.

## 2. Adresy i języki

- **Każda strona z treścią ma prefiks języka** (`/pl/…`, `/en/…`). Poza nim żyją wyłącznie wejścia
  przekierowujące (`/`, krótki adres łowiska) i trasy techniczne (`robots.txt`, `sitemap.xml`, panele,
  logowanie).
- **Strony informacyjne mają inny adres w każdym języku.** Slugi mają jeden dom — `PortalRoutes::PAGES`;
  trasa istnieje raz na język (`portal.page.{strona}.{język}`), a przełącznik języka prowadzi na
  **odpowiednik bieżącej strony** (`PortalRoutes::alternates()`), nie na stronę główną. Nie wpisuj
  adresu strony literałem w widoku — `PortalRoutes::pageUrl()`.
- **Wybór języka dla wejść bez prefiksu ma jedną implementację** — `PortalLocale::resolve()`: cookie
  `locale` → `Accept-Language` → PL. Cookie ustawia middleware `SetPortalLocale`, podpięty na **grupie
  tras w `routes/web.php`**, nie w `bootstrap/app.php` (panele mają własny przełącznik języka).
- **Adres kanoniczny łowiska** `/{język}/{slug-województwa}/{slug}`; łowisko szukane **wyłącznie po
  slugu**, zły segment województwa → 301. Buduje go wyłącznie `PortalRoutes::fisheryUrl()` — `null`,
  gdy łowisko nie ma województwa.
- **404 portalu z listą łowisk tylko dla przeglądarki:** adres z rozszerzeniem w ostatnim segmencie (brakujący
  obrazek, skrypt, `/storage/*`) albo żądanie bez `text/html` w `Accept` dostaje lekkie 404 tekstowe — lista kart
  to zapytania i warianty zdjęć na każde trafienie bota.
- ⚠️ **Strony informacyjne rejestruj PRZED trasą łowiska** — `/pl/dokumenty-prawne/regulamin` ma ten sam
  kształt trzech segmentów.

## 3. Krótki adres łowiska wprost pod domeną

- **`fisherya.com/{slug}` obsługuje `Route::fallback()`, nigdy trasa `/{slug}`** (ADR-021). Router bierze
  pierwsze dopasowanie, ale kolejności względem tras pakietów (Filament, Livewire, Breeze) nie
  kontrolujemy, a dopasowana trasa bez łowiska zwraca 404 **zamiast przepuścić żądanie dalej** —
  `/{slug}` przed Filamentem wyłączyłoby `/admin`. Fallback jest zawsze ostatni i obsługuje też 404
  portalu dla każdego nieznanego adresu.
- **Slug łowiska nie może zająć adresu aplikacji** — jedna reguła `PortalSlugs::collidesWithApplication()`:
  kształt `PortalSlugs::PATTERN` (bez kropki — pliki w `public/`), minimum 3 znaki (kody języków),
  lista `PortalSlugs::RESERVED` i pierwsze segmenty zarejestrowanych tras (z routera, nie z pliku —
  np. prefiks Livewire z haszem). Nadanie automatyczne dostaje sufiks, ręczna zmiana — błąd walidacji
  ([`panel-admina.md`](panel-admina.md) §11).
- ⚠️ **Nowa trasa pierwszego poziomu → wpis w `PortalSlugs::RESERVED`.** Router ją zobaczy, ale lista
  chroni też nazwy zajęte przed Laravelem (katalogi `public/`, które Caddy serwuje sam) i te, które
  zajmiemy później. Kierunek „nowa trasa kontra wydrukowany slug" łapie `portal:check-slugs` przy
  wdrożeniu — ostrzeżenie w logu, nie blokada; naprawa to zmiana nazwy NASZEJ trasy, nie sluga.
- **Trasy deweloperskie żyją pod `/dev/…` i tylko w `local`/`testing`** (podgląd maili, zadanie 040,
  [`integracje.md`](integracje.md) §2). Segment `dev` jest w `RESERVED`, bo na produkcji router go nie zna.
- **Nazwa łowiska ma co najmniej 3 znaki** (`Fishery::MIN_NAME_LENGTH`) — z niej powstaje slug.

## 4. Układ, style i skrypty zewnętrzne

- **Układ portalu to `portal.layout`** — ładuje wyłącznie wejście `resources/css/portal.css` (tokeny
  „Głębia", fonty hostowane u nas), nigdy stylów Filamenta ani Breeze (ADR-020). Nowy katalog widoków
  portalu → `@source` w `portal.css`, inaczej klasy nie dostaną CSS-u.
  ⚠️ **Nowa klasa w widoku wymaga przebudowania zasobów** (`docker compose exec app npm run build`) — środowisko
  domyślnie serwuje `public/build` (`docs/operations/docker.md` §5), więc bez przebudowy strona traci wygląd przy
  zielonych testach.
- **Portal stoi na BIAŁYM tle (`bg-white` na `<body>`), ramki informacyjne na `bg-surface`** — wyciąg
  zasad, box z ceną, nagłówek i wiersz „Pakiety" kalendarza, nagłówek listy na telefonie, opisy grup
  (makieta: `.browser{background:#fff}`, ramki na `--surface`). Ramki-karty (`.card`) zostają białe
  z `border-line`. ⚠️ **`bg-surface` na `<body>` to błąd** — każda ramka na `surface` ma wtedy dokładnie
  kolor strony i znika (zadanie 038). Cień tylko na dwóch elementach pracy: box z ceną `shadow-2`, ramka
  kalendarza `shadow-1`; karta łowiska na liście `hover:shadow-2`.
- **Dane tabelaryczne — `portal.partials.spec-table`** (`table.spec` makiety): od `sm` tabela z `<thead>`
  (11 px, wielkie litery, `text-faint`), poniżej `sm` te same wiersze jako lista z makiety telefonu —
  pierwsza kolumna i kwota w jednej linii, reszta drobnym `text-muted` pod spodem, `<thead>` jako `sr-only`.
  ⚠️ **Jeden znacznik, przełączany CSS-em** — nie dubluj treści osobnym blokiem dla telefonu (indeksacja)
  i nie udawaj tabeli `div`-ami z „nagłówkiem". Listami zostają opisy grup, dokumenty i „Łowisko w sieci".
- ⚠️ **W jednym pliku Blade nie mieszaj `@php(...)` w jednej linii z blokami `@php … @endphp`.** Blade
  łączy jednolinijkowy wpis z następnym blokiem w jedną całość i cała strona pada błędem składni (strona
  łowiska w zadaniu 038). Plik z blokiem używa wyłącznie bloków. W komentarzach `{{-- --}}` nie pisz nazw
  tych dyrektyw ze znakiem `@` — Blade wyłapuje bloki PHP przed usunięciem komentarzy.
- ⚠️ **Widoki portalu żyją w `resources/views/portal/`, nie w `resources/views/components/`** — tamten
  katalog jest źródłem klas arkusza Breeze (`app.css`), więc komponent portalu wniósłby tam swoje klasy.
- **Interakcję ze stanem obsługuje Livewire — i tylko na stronach, które mają komponent**
  ([ADR-038](../adr/ADR-038-livewire-w-portalu.md)). Komponenty żyją w `app/Livewire/Portal/`, ich widoki
  w `resources/views/livewire/portal/` (katalog ma `@source` w `portal.css`). Zasobów Livewire nie wpisuje się do
  układu — wstrzykują się same na stronie z komponentem; strona bez komponentu nie ładuje `livewire.js` (pilnuje
  `PortalRoutingTest`). `portal.js` nie zna komponentów: zostają w nim zakładki, galeria i nasłuch
  `portal-language-urls` — układ strony renderuje się raz, więc komponent po każdej zmianie podaje przełącznikowi
  języka aktualne adresy. Reguły wiążące każdy komponent portalu: §6.
- ⚠️ **Żądanie aktualizacji komponentu NIE przechodzi przez middleware trasy strony** — idzie własną trasą Livewire.
  To, co ma obowiązywać także na nim, jest trwałym middleware Livewire w `AppServiceProvider`: `SetPortalLocale`
  (inaczej strona `/en/…` po pierwszym kliknięciu odpowiada po polsku) i `TwoFactorMiddleware` (konfigurator
  rezerwacji pokazuje dane konta). **Nowe middleware chroniące stronę z komponentem → dopisz je tam.**
  `Livewire::test()` nie uruchamia middleware trasy, więc język i bramki na żądaniu aktualizacji testuje się
  PRAWDZIWYM żądaniem POST na adres aktualizacji, z migawką wyjętą ze strony (wzór: `PortalCalendarComponentTest`).
- **Strona z komponentem odpowiada bez cache** — Livewire dokłada `Cache-Control: no-cache, must-revalidate,
  no-store, private`. Test nagłówka sprawdza obecność `no-store`, nie dokładny ciąg.
- **Umami wyłącznie w układzie portalu** i wyłącznie przy komplecie `services.umami` — panele i widoki
  Breeze go nie ładują. Wartości podaje tylko wdrożenie produkcyjne (`deploy.yml`); staging nie liczy
  własnego ruchu.
- **Poza produkcją portal jest `noindex`** — `<meta name="robots">` w układzie i `robots.txt` z
  `Disallow: /`. ⚠️ `robots.txt` i `sitemap.xml` są **trasami**, nie plikami w `public/` — plik
  statyczny serwer podałby przed Laravelem, dla każdego środowiska ten sam. Nie przywracaj
  `public/robots.txt`.
- **Portal ustawia wyłącznie ciasteczka techniczne** (sesja, `XSRF-TOKEN`, `locale`) i dlatego nie ma
  banera zgód. Strona „Pliki cookie" je wymienia — **nowe ciasteczko → wpis na tej stronie** i ponowna
  ocena potrzeby banera.
- **Favicon i ikony aplikacji: jeden zestaw w `public/`** (`partials.favicons` w portalu i Breeze,
  `->favicon()` w obu panelach).

## 5. Strona łowiska

- **Zakładki w JEDNYM dokumencie HTML** — „Mapa i terminy" (domyślna), „Szczegóły", „Cennik",
  „Pozwolenia" (tylko gdy łowisko ma ofertę w zakupie online — niżej) i „Dokumenty"; treść wszystkich jest w HTML-u i indeksuje się pod adresem łowiska (027 pkt 9.4).
  Kotwice zależą od języka i mają jeden dom: `PortalRoutes::FISHERY_TABS` (`#szczegoly` / `#details`,
  `#cennik` / `#pricing`, `#dokumenty` / `#documents`); pierwsza zakładka nie zostawia kotwicy
  w adresie. ⚠️ **Nie rozbijaj zakładek na osobne adresy** — czwarty segment rozszerzyłby schemat
  z ADR-021, a każda zakładka potrzebowałaby własnego canonical i `hreflang`. Nowa zakładka to kolejna
  pozycja tej samej tablicy i kolejny panel; pasek zakładek przewija się poziomo na wąskim ekranie.
  ⚠️ Pasek ma `overflow-y-hidden` obok `overflow-x-auto` — podkreślenie aktywnej zakładki (`-mb-px`)
  wystaje o piksel, a bez tego Chrome na Windows pokazywał pionowy suwak.
- **Zakładka „Cennik" — odczyt konfiguracji, nie wycena.** Dane układa `PortalPriceList` (przez
  `PortalFisheryPage::pricing()`): stawki z okresami (bez dat = „cały rok", przyszły okres oznaczony),
  dopłaty pod nazwami łowiska z warunkiem (`PriceRule::conditionText()`), przedsprzedaż z tego samego
  wyciągu co nad kalendarzem (`FisheryRulesSummary`), usługi z jednostką, zasięgiem i wymaganymi cechami.
  Nad stawkami sekcja „Opłaty" (zadanie 060): opłata rezerwacyjna i wiersz „Posiadacze pozwoleń długookresowych"
  z opisem ceny posiadacza (przy cenie „pełnej" brak wiersza; sekcja *Opłata · Cena · Uwagi*).
  Po stawkach dób, przed usługami sekcja „Dniówki i wejściówki" (zadanie 083, `PortalPriceList::dayRates()`; tabela
  *Produkt · Łowiący · Towarzyszący · Uwagi* z godzinami dnia nad nią): wiersz ma wyłącznie produkt z włączoną sprzedażą
  i stawką łowiącego, a sama sekcja liczy się do „cennik w przygotowaniu" ([`cennik.md`](cennik.md) §5).
  Horyzont: **od dziś, bez górnej granicy** (przyszłe sezony widać). Nie pokazuje się: stawka zakończona,
  zawieszona i martwa (`PricingConfigurationAudit::deadRates($dziś)` — jedna implementacja z kalendarzem
  panelu), dopłata zawieszona i zakończona, usługa nieaktywna albo przypięta wyłącznie do stanowisk
  poza sprzedażą. ⚠️ **„Obowiązkowa" to własność przypięcia usługi do stanowiska**, nie usługi — przy
  części stanowisk widać „obowiązkowa na stanowiskach: …". **Bez przykładu wyceny**: cenę terminu liczy
  kalendarz, a przycisk `[data-tab-open]` do niego prowadzi. Jawny wyjątek od „portal pyta wyłącznie
  `StayOffer`" — [`cennik.md`](cennik.md) §5. Sekcje to `spec-table`: stawki *Okres · Cena · Uwagi*,
  dopłaty *Dopłata · Kwota · Kiedy*, usługi *Usługa · Cena · Gdzie i co jest potrzebne* (plakietka
  „obowiązkowa" przy nazwie).
- **Zakładka „Pozwolenia" (zadanie 077) — karty z `PermitOffer`**, przekazane widokowi przez kontroler
  (`permitOffer`); widok niczego nie liczy. Zakładka (`#pozwolenia` / `#permits`) i linia „Pozwolenia długookresowe"
  w „Cenniku" istnieją WYŁĄCZNIE przy niepustej ofercie — bez zakupu online strona wygląda jak dotąd. „Kup pozwolenie"
  to zwykły link (GET) do strony zakupu; strona łowiska niczego nie zapisuje. Stan „Masz to pozwolenie" zależy od
  zalogowanego konta ([`pozwolenia-wedkarzy.md`](pozwolenia-wedkarzy.md) §8). Opis rodzaju (HTML z edytora) —
  wyłącznie przez `PortalFisheryPage::html()`.
- **Zakładka „Dokumenty": dla każdego rodzaju WYŁĄCZNIE wersja obowiązująca dziś**
  (`PortalFisheryPage::documents()` → `FisheryDocuments::current()`), w kolejności rodzajów:
  regulamin, polityka prywatności, inne. Rodzaj bez wersji obowiązującej **nie ma sekcji**; łowisko
  bez żadnej — zakładka mówi to wprost. Wersji zaplanowanych i archiwalnych się nie pokazuje ani nie
  zapowiada. Treść jest w HTML-u, zwinięta w `<details>` (indeksowana, działa bez skryptu) i wychodzi
  przez `html()`; tytuł i data „obowiązuje od" są widoczne zawsze.
- **Liczba mnoga idzie przez `trans_choice()`, kluczem jest angielski tekst z formami po `|`**
  (`'up to :count angler|up to :count anglers'`), a polskie trzy formy (1 / 2–4 / 5+) leżą pod tym samym
  kluczem w `lang/pl.json`. ⚠️ **Język zapasowy aplikacji to `en`** (`config/app.php`, zadanie 037):
  `trans_choice()` dla klucza nieobecnego w bieżącym języku bierze język ZAPASOWY, a angielskiego pliku
  nie ma — przy `pl` liczba mnoga wychodziła po polsku na stronach EN. Nie zmieniaj `fallback_locale`
  z powrotem na `pl` i nie buduj klucza z liczbą w locie; `PluralTranslationsTest` pilnuje obu. Lokalny
  `.env` z `APP_FALLBACK_LOCALE=pl` przebija konfigurację — ustaw `en` albo usuń linię.
- **Przełącza je `resources/js/portal.js`** — wyłącznie w układzie portalu, bez Alpine. Kontrakt
  znaczników: `[data-tabs]`, `[data-tab-link]`, `[data-tab-panel]`, a odsyłacz do innej zakładki
  wewnątrz treści to **przycisk `[data-tab-open]`, nie kotwica** — przełącza bez przewijania (kotwica
  powodowała skok strony) i jest ukryty bez skryptu. ⚠️ **Bez skryptu wszystkie treści
  muszą być widoczne** (jedna pod drugą) — nie chowaj paneli klasą w HTML-u, chowa je dopiero skrypt.
- **Box z ceną i kontaktem** jest ten sam w każdej zakładce (`portal.partials.fishery-box`) i **stoi
  w miejscu** (nie jest przyklejony przy przewijaniu). Bez telefonu: e-mail łowiska albo nic — bez tekstu zastępczego; pasek „Zadzwoń"
  przyklejony do dołu telefonu istnieje tylko przy telefonie. Linki zewnętrzne: `target="_blank"
  rel="noopener"`, tylko wypełnione.
- **Kolejność na telefonie:** nazwa → zakładki → mapa → [kalendarz] → cena i telefon → opis → zdjęcia.
  Zdjęcia nad nazwą tylko na szerszym ekranie.
- **Stanowiska: tabela `spec-table` *Stanowisko · Grupa · Łowiących · Cechy*, tylko w sprzedaży,
  porządek naturalny etykiet** (2, 8, 15 — `strnatcasecmp`). Cechy wyłącznie **filtrowalne**
  z wypowiedzianą wartością (flaga „nie" i brak wartości się nie pokazują). Kolumna bez żadnej wartości
  w łowisku (np. brak grup) się nie pokazuje. Pod tabelą — grupy: nazwa, stanowiska grupy w sprzedaży
  i opis (HTML z edytora, przez `html()`); grupa bez stanowiska w sprzedaży się nie pokazuje.
- **„Wymagania dla wędkarzy” (zadanie 072)** — ramka w „Szczegółach” zaraz za „Zanim przyjedziesz”
  (`PortalFisheryPage::anglerRequirements()`); łowisko niczego nie wymaga — ramki nie ma.
- **„Łowisko w sieci": adres w Fisherya (link), potem strona WWW, potem Facebook** — dwa ostatnie
  tylko wypełnione.
- **Zdjęcia i mapa — wyłącznie warianty z `FisheryImages`** (zadanie 036, ADR-023): `url($media, szerokość)`,
  `srcset()` (prawdziwe szerokości plików) i `largest()` (wymiary dla podglądu). Widok nie składa ścieżek
  i nie woła `getUrl()` medialibrary sam. ⚠️ **Oryginał nigdy nie trafia do HTML-a**; zdjęcie bez żadnego
  wariantu się nie pokazuje. **Brakujący wariant powstaje przy wyświetleniu**, synchronicznie pod blokadą —
  to stan awaryjny, ścieżką podstawową jest generowanie przy zapisie. Bez powiększania: zdjęcie 800 px
  ma warianty 480 i 800, żądanie 1920 dostaje 800.
- **Nagłówek zdjęć (desktop):** ≥ 3 — 1 duże + 2 małe z „Wszystkie zdjęcia · N"; 2 — po połowie; 1 — pełna
  szerokość; **0 — nagłówka nie ma**. Kafelki o stałej wysokości z `object-cover`, pierwsze zdjęcie bez
  `loading="lazy"`. Na telefonie sekcja „Zdjęcia" na końcu strony: 2 kafelki, na drugim „+N".
  Okładka karty na stronie głównej = pierwsze zdjęcie (kolejność z panelu); bez zdjęcia — tło motywu, bez
  zaślepki udającej zdjęcie. `alt` = „{nazwa łowiska} — zdjęcie N".
- **Nieudane dogenerowanie wariantu nie wywraca strony** — `FisheryImages` zgłasza wyjątek przez `report()`
  i pokazuje to, co istnieje (bez oryginału). Warianty zdjęcia liczą się raz na żądanie, więc brakujący wariant
  dogenerowuje się najwyżej raz, choć widok pyta o `url()`, `srcset()` i `largest()`.
- **Podgląd pełnoekranowy: PhotoSwipe w `portal.js`**, wyłącznie w układzie portalu, moduł ładowany przy
  pierwszym otwarciu. Kontrakt: `[data-gallery]` + `a[href][data-pswp-width][data-pswp-height]` (odsyłacz
  do największego wariantu); zdjęcia spoza kafelków są w galerii jako ukryte odsyłacze, żeby licznik mówił
  „3 / 12". Mapa łowiska otwiera ten sam podgląd. Bez skryptu odsyłacz otwiera sam wariant.

## 6. Kalendarz strony łowiska

- **Mechanizm: komponent Livewire `Livewire\Portal\FisheryCalendar`**
  ([ADR-038](../adr/ADR-038-livewire-w-portalu.md)). Komponent niczego nie rozstrzyga: stan rozpoznaje
  `PortalCalendar` (te same reguły dla adresu i dla akcji), zaznaczenie — `PortalCalendarSelection`, cenę — warstwa
  oferty. Trzy reguły wiążą **każdy** komponent portalu:
  - **przełącznik i klikalna komórka to prawdziwy link** — `href` ze stanem PO kliknięciu (`PortalCalendar::url()`),
    `rel="nofollow"`, `data-calendar-link`, a `wire:click.prevent` woła akcję prowadzącą do tego samego stanu. Bez
    skryptu i dla robota działa przeładowaniem. ⚠️ Nie rób przełącznika z przycisku bez `href` ani akcji, której
    wyniku nie da się otworzyć adresem. Klik z Ctrl / Cmd / Shift albo środkowym przyciskiem należy do przeglądarki
    (nowa karta z `href`): korzeń komponentu dołącza `portal.partials.calendar-link-guard` — jedna kopia atrybutów;
  - **stan żyje w adresie** przez `queryString()` komponentu (nazwy z `PortalRoutes`, wartość domyślna nie trafia do
    adresu). Po każdym żądaniu właściwości niosą stan ROZPOZNANY (`fillState()` w `render()`), nigdy wartość
    przepisaną od klienta — błędna spada do domyślnej. ⚠️ Właściwość powiązana z adresem nie może być `#[Locked]`:
    ustawia ją przycisk „wstecz";
  - **żadnych modeli we właściwościach publicznych** — łowisko to `#[Locked]` identyfikator, a rekord pobiera się
    przy KAŻDYM żądaniu z zakresu widoczności (`PortalFisheries::published()`); wycofane z publikacji między
    żądaniami kończy się 404. Publiczne są wyłącznie akcje użytkownika, a ich argumenty to dane od klienta.
- **Stan w adresie, nazwy parametrów zależne od języka** — jeden dom: `PortalRoutes::CALENDAR_PARAMS`
  (PL `tydzien`/`lowiacych`/`grupa`/`cecha`/`doba`/`st`/`od`/`doby`/`dniowka`, EN `week`/`anglers`/`group`/`feature`/`night`/`pos`/`from`/`nights`/`day-ticket`).
  Okno „Kup wejściówkę" NIE ma parametrów w adresie kalendarza — jego wybór niesie adres strony zakupu (§12).
  Wartości grup i cech to slugi z nazw (`slug-cechy:slug-opcji` dla wyboru); nieznane i błędne
  wartości spadają do domyślnych — także tydzień spoza okna, do którego prowadzą linki (przed bieżącym
  tygodniem albo po końcu ostatniego okresu sprzedaży). Canonical i `hreflang` — bez parametrów (`PortalRoutes::alternates()`);
  przełącznik języka niesie stan pod nazwami drugiego języka (`PortalRoutes::switchUrls()`).
- **Przełączniki zamiast grupowania:** grupa jedna naraz (stanowisko w kilku grupach widać w każdej;
  aktywna grupa i aktywna cecha kliknięte ponownie się wyłączają),
  cechy filtrowalne łączone przez I (trzeci stan nie spełnia, cechy liczbowe nie są przełącznikiem);
  liczba przy grupie i cesze = stanowiska w sprzedaży w bieżącym wyborze.
  ⚠️ **„Wszystkie" to reset filtrów:** zawsze liczba WSZYSTKICH stanowisk w sprzedaży, czyści naraz
  grupę i cechy, aktywne tylko bez żadnego filtra; jest także przy łowisku z samymi cechami.
- **Układ: mapa z boxem obok, pod nimi opis „O łowisku" na CAŁĄ szerokość, pod opisem kalendarz na CAŁĄ szerokość**
  (siatka CSS: na telefonie kolejność z HTML — mapa → kalendarz → cena i telefon → opis). Opis nie wraca pod box —
  w wąskiej kolumnie zostawiał pustkę pod mapą. ⚠️ **Siatka bez stałej wysokości i bez własnego
  przewijania** — wysokość wynika z liczby stanowisk, a nagłówek dni przykleja się do okna. Kontener
  z `overflow` przyciągnąłby `sticky` do siebie i włączał przewijanie; w jednej kolumnie obok boxa
  siedem dób się nie mieściło.
- **Wiersze: stanowiska w sprzedaży**, naturalna kolejność etykiet; stanowisko o mniejszej pojemności
  niż wybrana liczba łowiących to komunikat na cały wiersz i nie jest pytane o werdykty.
  ⚠️ Filtrowanie idzie PRZED siatką — `SaleCalendar::grid(..., $onlyPositionIds)` — portal nie liczy
  werdyktów dla wierszy, których nie pokaże.
- **Komórka:** „cena · długość", „z dopłatą", „zacznij pt 12.06", krótki powód dla wędkarza (pełny ze słownika
  w `title`). **Komórka nie ma dymka ceny po najechaniu** — rozbicie widać po kliknięciu, w panelu zaznaczenia.
- **Zaznaczanie pobytu — reguła kliku z `StayRangeSelection`**, wspólna z kalendarzem panelu (`rezerwacje.md` §2);
  po stronie portalu (`PortalCalendarSelection`) zostaje źródło „doby wybieralnej" i pierwszy klik. Wybieralna jest
  doba, która SAMA nadaje się do pobytu: dostępna na stanowisku, w horyzoncie sprzedaży (albo w otwartej
  przedsprzedaży) i z ceną. Reguły POBYTU — długość, pakiet, minimum przedsprzedaży, wymóg pozwolenia — jej nie
  wykluczają: rozstrzyga je dopiero cały zakres. Niewybieralna: miniona, „Zajęte", blokada łowiska, poza sezonem,
  poza horyzontem, bez ceny. Pierwszy klik: komórka sprzedawalna → jej najkrótszy pobyt,
  „zacznij wcześniej" → cały pakiet od jego początku (także z poprzedniego tygodnia). Dalej: późniejszy dzień wiersza
  = wyjazd (zakres staje przed pierwszą dobą niewybieralną), bieżący dzień wyjazdu = jeszcze jedna doba, wcześniejszy
  = przyjazd, dzień przyjazdu = zdjęcie zaznaczenia, inny wiersz = nowe zaznaczenie. Stan to `st` + `od` + `doby`
  (pierwszy klik bez `doby` — długość dobiera warstwa oferty; najwyżej `StayPurchaseState::MAX_NIGHTS`); zaznaczenie
  przeżywa zmianę tygodnia, liczby łowiących i filtrów, dopóki wiersz stanowiska jest widoczny.
  ⚠️ O to, czy doba może DOŁĄCZYĆ do pobytu, pyta się warstwę oferty (`StayOffer::nightCanJoinStay()`), nie komórkę —
  komórka odpowiada wyłącznie na „czy pobyt może się tu ZACZĄĆ" — i nie `offer()` o pobyt jednodobowy: odmowa długości
  albo pakietu zasłoniłaby tam horyzont i brak ceny ([`dostepnosc.md`](dostepnosc.md) §4). Obcięcie zaznaczenia to
  wygoda; ostateczną odpowiedź o zakresie daje `StayOffer`.
- **Model połówek, jak w panelu:** kolumna to dzień kalendarzowy, a pasek zaznaczenia (i „Zajęte", §9) biegnie od
  połowy dnia przyjazdu do połowy dnia wyjazdu (`CalendarBarShape`), przycięty do widocznego tygodnia. Pod siatką
  stoi jednozdaniowe wyjaśnienie z godzinami doby — tą samą pozycją „Doba" co w wyciągu zasad.
- **Panel zaznaczenia — `PortalSelectionPanel`, jeden widok częściowy** (`calendar-selection`): na komputerze dymek
  przy zaznaczeniu, na telefonie pas przyklejony do dołu. Przyjazd i wyjazd z godzinami (`StayDescription`,
  `dostepnosc.md` §1), rozbicie ceny CAŁEGO zakresu z `StayPriceExplanation` (`cennik.md` §5) albo odmowa ze słownika
  powodów, usługi obowiązkowe pod sumą i „Rezerwuj" (`data-calendar-book`) do konfiguratora z dokładnie tym zakresem —
  tylko gdy `OnlineSale::stayUrl()` zwraca adres. `PortalCalendar` i panel tylko formatują kwoty dla wędkarza.
- **Dniówki w siatce — `PortalDayTickets`** (zadanie 086; logika dnia poza `PortalCalendar`, który jest ponad progiem
  złożoności — nie dokładaj mu gałęzi). W łowisku z dniówkami (`day_ticket_sale_enabled`):
  - **pierwszy klik zaznacza cały DZIEŃ** (`StayRangeSelection` w trybie dnia, stan `st` + `od` + `dniowka=1`, bez
    `doby`) — także dzień, w którym wolna jest tylko dniówka. Klik w inny dzień wiersza przechodzi w pobyt w połówkach
    (jak §6 wyżej), klik w ten sam dzień zdejmuje zaznaczenie. Bez sprzedaży dniówek flaga w adresie jest ignorowana;
  - **okno dnia — `PortalDayPanel`** (`calendar-day-selection`, dymek i pas na telefonie jak panel pobytu): „Kup dniówkę"
    z ceną (`DayOffer`, tryb zajętości siatki) albo wyłączona z powodem ze słownika odmów, i „Zarezerwuj dobę" — jedna
    doba od tego dnia albo najkrótszy sprzedawalny pobyt (`StayOffer::shortestOffer()`), z ceną; bez pobytu — informacja,
    że wolna jest tylko dniówka. Przyciski prowadzą do konfiguratorów (§12) tylko, gdy działa zakup online
    (`OnlineSale::dayUrl()` / `stayUrl()`);
  - **komórka** ma pod ceną doby „dzień N zł" (`data-day-price`, `DayTicketCellPrice` — wspólna z kalendarzem panelu,
    `dniowki.md` §7) — cena dniówki dla wybranej liczby łowiących, bez ulgi posiadacza, wyłącznie w dniu, który `DaySellability` sprzedaje; doba, której nie da się zacząć, nie ma ceny doby;
  - **dniówka sprzedana to prostokąt na całą komórkę dnia** (`data-day-ticket-bar`, bez ukosów), tylko przy publicznej
    dostępności i bez danych rezerwacji (§9). Doba zajęta WYŁĄCZNIE przez dniówki nie jest paskiem „Zajęte" (stan
    komórki `day_taken`) — to luka bez ceny. ⚠️ Werdykty i kwoty z warstwy dnia (`DaySellability`, `DayPricing`), sloty
    z relacji wczytanej przez siatkę — komórka nie pyta bazy.
- **Wejściówki nad siatką** (zadanie 086, łowisko z `day_pass_sale_enabled`): przycisk „Kup wejściówkę" to OSOBNY mały
  komponent `Livewire\Portal\DayPassPicker` — mały kalendarz czterech tygodni od dziś z dniami w sprzedaży
  (`DayPassDays`: okres sprzedaży, wyprzedzenie, dziś po godzinie granicznej wyłączone), dwa pola osób, cena na żywo
  i przejście do strony zakupu wejściówki; bez skryptu przycisk jest linkiem do strony zakupu. Dzień spoza listy
  `DayPassDays` komponent ignoruje, łowisko pobiera po zablokowanym id z łowisk opublikowanych (bez sprzedaży
  wejściówek — 404). W nagłówku dni liczba osób na wejściówkach (`DayPassCounter`, tylko opłacone — `zakup-online.md`
  §4) — wyłącznie przy publicznej dostępności. Na telefonie przycisk i liczba wybranej doby stoją w pasku nad listą
  stanowisk.
- **Telefon:** pasek dób i lista stanowisk dla doby (`doba`); dotknięcie stanowiska to pierwszy klik i otwiera kartę
  z **wierszem tygodnia tego stanowiska** — ten sam widok częściowy (`calendar-week-row`) i ta sama reguła kliku co
  siatka i konfigurator rezerwacji (§12). ⚠️ Nie pisz dla telefonu drugiej implementacji zaznaczania.
- **Strona łowiska liczy rzeczy wspólne RAZ:** „cenę od" i wyciąg zasad trzyma `PortalFisheryPage`
  (`priceFrom()`, `rules()`), a kalendarz i Cennik dostają tę samą instancję wyciągu; pozycje wyciągu liczą
  się leniwie i raz (`items($klucze)`). Każdy link siatki woła `PortalCalendar::url()`, więc domyślny tydzień
  i koniec ostatniego sezonu są w nim zapamiętane — ⚠️ nie wprowadzaj w `url()` niczego, co pyta bazę.
  Lista kart wczytuje okresy sprzedaży, cennik i terminy w całości jednym `with()` (strona łowiska — okresy
  sprzedaży w `PortalFisheryPage::load()`); `SaleCalendar`, `PriceFrom` i wyciąg czytają wczytane relacje zamiast
  nowych zapytań. ⚠️ **Relacje `salePeriods`, `priceRules` i `wholeTermPeriods` wczytuj wyłącznie BEZ ograniczeń**
  (`with('salePeriods')`, nie `with(['salePeriods' => fn ($q) => …])`) — te usługi traktują wczytaną relację
  jako komplet, więc zawężona zmieniłaby po cichu „cenę od", sezon i gotowość do publikacji.
- **Wyciąg zasad ma jeden dom — `FisheryRulesSummary`:** pełny nad siatką, skrócony na telefonie
  i linijka na karcie strony głównej (`cardLine()`). Pusta wartość parametru nie trafia do wyciągu.
  Nad siatką pozycje idą z `entries()` — ten sam tekst co `line()`, z pogrubioną etykietą („**Doba**
  15:00–15:00") i separatorem `·` w `text-faint`; etykieta jest pogrubiana tylko, gdy pozycja od niej się zaczyna.
- **Wygląd siatki (zadanie 038):** nagłówek dni i wiersz „Pakiety" na `bg-surface`, nazwa dnia drobna
  `text-faint` wielkimi literami; cena w komórce `text-b600`, najechanie `bg-b50` z obwódką `b400`; linie
  `border-line2` poziome i pionowe, kolumna stanowisk z prawą linią `border-line`. **Weekend (sobota,
  niedziela) wyłącznie w nagłówku dni** — `bg-a100`/`text-a800`, także na kafelku dnia w pasku na telefonie
  (dzień wybrany zostaje `bg-b700`). ⚠️ Nie barw komórek weekendu: kreskowanie `a100/a200` (pasek blokady łowiska) znaczy
  „niedostępne — powód od łowiska", a piątku nie wyróżniamy, bo kolor sugerowałby regułę sprzedaży.
- **Nagłówek sekcji:** tytuł po lewej; „Łowiących" (przełącznik segmentowy, aktywny `bg-b800`, zakres 1 … największa
  pojemność stanowiska w sprzedaży; stanowisko bez pojemności = bez limitu, więc zakres co najmniej 1–2) i nawigacja
  tygodnia (przyciski `‹` `›` z ramką, zakres pogrubiony) po prawej — na telefonie zawijają się pod tytuł.
  Aktywny chip grupy i cechy też `bg-b800`. **Legenda pod siatką pokazuje tylko to, co jest w widocznym
  tygodniu** — „zacznij wcześniej" przy pakiecie, kreskowanie przy niedostępności z powodu od łowiska.

## 7. Breeze po zadaniach 031 i 066

- **Pulpitu Breeze (`/dashboard`) nie ma.** Po logowaniu, rejestracji, weryfikacji adresu i 2FA
  administrator trafia do `/admin`, członek organizacji do `/owner`, konto wędkarza na „Moje konto" w portalu,
  w języku konta (§11) — jedna reguła `PanelHome::urlFor()` ([`autoryzacja.md`](autoryzacja.md) §6).
  `redirect()->intended()` zostaje: cel „zamierzony" nadal wygrywa. **Wyjątek: trwa łączenie konta z łowiskiem**
  (znacznik `AnglerLinkSession`, zadanie 049) — logowanie hasłem, Google, kod 2FA i rejestracja wracają na stronę
  łączenia (`PanelHome::redirectAfterSignIn()`, §8).
- **Rejestracja (`/register`) i ekran zgód przed kontem z Google (`auth/consents`) zakładają KONTO WĘDKARZA**
  (bez roli, bez organizacji — zadanie 065) i pokazują pola wymaganych dokumentów Fisherya **dla wędkarzy**
  (`auth.partials.consents`); trasa zgód stoi PRZED `auth/{provider}`. Ekrany Breeze nie linkują do rejestracji
  łowiska (§10).
- **`POST /register` ma `throttle:6,1`** (zadanie 055) — jak pozostałe trasy auth w `routes/auth.php` i zapis strony
  „Załóż konto łowiska". Panele nie mają rejestracji (zadanie 065). Limity per IP liczą się po adresie z [`autoryzacja.md`](autoryzacja.md) §6.
- **Regulamin i polityka prywatności portalu — dla wędkarzy (`terms`, `privacy`) i dla łowisk (`fishery-terms`,
  `fishery-privacy`)** — pokazują wersję obowiązującą dokumentu Fisherya danego adresata w języku odwiedzającego
  (`PortalController::platformDocument()`, treść przez `Str::sanitizeHtml()`), bez niej — „Treść w przygotowaniu".
  Para (rodzaj, adresat) → strona: jeden dom, `PortalRoutes::platformDocumentPage()` (z niego korzysta też
  `documentUrl()` w polach zgód).
- **Profilu Breeze nie ma** (zadanie 066, R3): `GET /profile` przekierowuje do profilu właściwego dla konta —
  `PanelHome::profileUrlFor()` (admin → profil panelu admina, członek organizacji → profil panelu łowiska, pozostali →
  profil w „Moim koncie"). Nie przywracaj widoków `profile/*`, tras `profile.*` ani `PUT /password` — każda odsłona
  profilu ma swój dom (portal albo panel). Zostają ekrany logowania, rejestracji, resetu hasła i weryfikacji.
- **Każda ścieżka zakładania konta zapisuje język konta** (`users.locale`) z bieżącego języka portalu —
  `PortalLocale::forNewAccount()` (prefiks adresu, a bez niego cookie / `Accept-Language`): `/register`, Google,
  konto z linku łowiska, „Załóż konto łowiska".
- `/` należy do portalu.

## 8. Strony pod tokenem z maila o rezerwacji (zadanie 043)

- **Adresy: `/{język}/{slug}/{token}`** ze slugami z `PortalRoutes::RESERVATION_PAGES` (pl:
  `rezerwacja/potwierdzenie`, `rezerwacja/rezygnacja`; en: `reservation/confirm`, `reservation/manage`) —
  cztery segmenty, więc nie kolidują ze stroną łowiska. Budowanie wyłącznie przez
  `PortalRoutes::reservationUrl()` (z adresu bazowego aplikacji). Trasy rejestrowane PRZED grupą `{locale}`.
- ⚠️ **GET tylko pokazuje, stan zmienia wyłącznie POST z CSRF** — skanery linków i podglądy w klientach
  pocztowych otwierają adres GET-em; potwierdzenie GET-em potwierdzałoby rezerwację bez wędkarza.
- **Limit prób**: `throttle` na wszystkich trasach tokenowych (`ReservationLinkController::ATTEMPTS_PER_MINUTE`
  na adres IP — najprawszy wpis `X-Forwarded-For`, [`autoryzacja.md`](autoryzacja.md) §6). Token nieznany albo zużyty → 404 z komunikatem, wygasły → 410.
- **Strony pod tokenem i strona łączenia konta mają `Cache-Control: no-store, private`** (`PortalRoutes::NO_STORE`
  na trasach GET) — pokazują dane wędkarza, więc nie zostają w pamięci podręcznej przeglądarki ani pośredników.
- **Widoki z `noCanonical`** — canonical i `hreflang` nie mogą nieść tokenu. Przełącznik języka zostaje na tej
  samej stronie (`PortalRoutes::counterpart()`).
- **Strona łączenia konta `/{język}/rezerwacja/konto` (en: `reservation/account`) NIE ma tokenu w adresie**
  (zadanie 049): relację wskazuje hash tokenu w sesji (`AnglerLinkSession`), zapisany przez „Połącz konto" na
  stronie potwierdzenia. Dzięki temu logowanie i rejestracja mogą na nią wrócić, a token nie trafia do adresu
  powrotu. Trzy segmenty — trasa rejestrowana przed trasą łowiska; budowanie przez
  `PortalRoutes::reservationAccountUrl()`; middleware `two_factor` i ten sam `throttle`. Brak znacznika albo
  nieważny token → 404 i usunięcie znacznika.
- **Adres konta zakładanego z linku nie jest polem formularza** — wyświetla się, a konto dostaje adres z prośby.
- Pola zgód w portalu — `portal.reservation.partials.consents` (nazwa `consents[<id wersji>]`, etykieta i komunikat
  z `ConsentRegistry`, link do dokumentu z `PortalRoutes::documentUrl()`).
- Logika (tokeny, konto, telefon, zgody, rezygnacja) mieszka w `AnglerLinking`, nie w kontrolerze —
  [`rezerwacje.md`](rezerwacje.md) §3.

## 9. Publiczna dostępność — stan „Zajęte" (zadanie 046)

- **Zajętość w portalu pokazuje się wyłącznie przy włączonym `fisheries.public_availability_enabled`**
  (`PortalCalendar::showsOccupancy()`, przełącznik na „Sprzedaż i sezony"). ⚠️ **Warunek uruchomienia:** obsługa
  wpisuje do systemu KAŻDĄ rezerwację telefoniczną — inaczej wędkarz zobaczy wolny termin, który już sprzedano.
- **Wyłączona = portal jak przed etapem 3**: siatka liczy się bez zajętości (`SaleCalendar::grid(..., includeOccupancy: false)`),
  zarezerwowana doba ma cenę jak wolna, nad siatką „Łowisko potwierdzi wolne terminy telefonicznie". ⚠️ Zajętość
  nie może przeciekać do widoku przy wyłączonym ustawieniu — ani jako odmowa, ani jako inny stan komórki. Dotyczy to
  także konfiguratora rezerwacji (podgląd `StayConfigurator` liczy ofertę bez zajętości) — przełącznik NIE wyłącza
  sprzedaży online ([`zakup-online.md`](zakup-online.md) §1), zajęty termin odrzuca dopiero zapis zamówienia.
  ⚠️ **Zużycie egzemplarzy usługi też jest zajętością**: w tym trybie usługa z limitem pokazuje limit łowiska, nie
  liczbę egzemplarzy, które zostały w dobach pobytu (`StayOffer` podaje tryb wycenie usług), a ich brak odrzuca
  dopiero zapis zamówienia. Nowy odczyt cudzych rezerwacji w widoku publicznym musi iść tym samym przełącznikiem.
  Warunek ma jeden dom: `Fishery::showsOccupancyInPortal()`.
- **Włączona**: zajętość w siatce to **pasek w modelu połówek, jak w kalendarzu panelu** (`rezerwacje.md` §2,
  kształt z `CalendarBarShape`): kolejne zajęte doby = jeden pasek „Zajęte" od połowy dnia przyjazdu do połowy dnia
  wyjazdu (`PortalCalendar::stayBars()`, komórka z zajętym rankiem — `morning_taken`, cena w prawym rogu).
  Neutralne `bg-line2`, **bez kreskowania** (kreskowanie znaczy „niedostępne — powód od łowiska"). **Blokada
  łowiska rysuje się tym samym kształtem**: kreskowany pasek z krótkim powodem i pełnym w `title` (`kind` =
  `blocked`, niezależnie od `showsOccupancy()`). Inne odmowy zostają w komórkach. Legenda „Zajęte" tylko, gdy taka doba jest w widocznym tygodniu;
  lista dnia na telefonie pokazuje stan doby („Zajęte"). Niepotwierdzona rezerwacja też jest zajęta (W10 — ryzyko przyjęte).
- ⚠️ **Prywatność: komórka „Zajęte" nie niesie ŻADNYCH danych rezerwacji** — ani wędkarza, ani numeru, ani statusu.
  Stan pochodzi z powodu `Occupied` warstwy oferty; widok nie liczy go sam. To samo dotyczy zaznaczonego pobytu:
  odmowa w panelu zaznaczenia mówi „doba jest już zajęta", nigdy czyja. Pilnuje tego `PortalOccupancyTest`
  (strona bez zaznaczenia i z zaznaczeniem przez zajętą dobę).
- ⚠️ **Zaznaczenie i wycena zakresu idą w tym samym trybie zajętości co siatka.** Przy wyłączonej publicznej
  dostępności zajęta doba jest wybieralna, a panel zaznaczenia pokazuje cenę, nie odmowę — inaczej klikanie po
  siatce ujawniałoby zajętość, której łowisko nie publikuje. Zamówienie i tak sprawdza zajętość przy „Dalej".
- Kalendarz portalu nie ma pamięci podręcznej — zmiana rezerwacji jest widoczna od razu, bez unieważniania.


## 10. Portal dla wędkarzy, rejestracja łowiska z landingu (zadanie 065)

- **Nagłówek portalu jest dla wędkarzy**: „Łowiska", „Jak to działa", język, a dla gościa „Zaloguj się" (`login`)
  i „Załóż konto" (`register` — konto wędkarza); zalogowany — menu „Moje konto" (§11). **„Dla łowisk" żyje wyłącznie w stopce** (grupa „Dla łowisk":
  landing, „Panel łowiska", „Regulamin dla łowisk"). Nie przywracaj go w nagłówku.
- ⚠️ **Odnośnik do strony „Załóż konto łowiska" jest WYŁĄCZNIE na landingu „Dla łowisk"** (`for-fisheries`) —
  nie w nagłówku, stopce, na ekranach Breeze ani w nawigacji Breeze. Landing ma sekcję „Jak przebiega rejestracja"
  (dziś placeholder) i wezwanie „Załóż konto łowiska"; „Napisz do nas" zostaje jako wezwanie dodatkowe.
- **Strona „Załóż konto łowiska"** (`PortalRoutes::FISHERY_REGISTRATION_PAGE`, `/pl/dla-lowisk/zaloz-konto`,
  `/en/for-fisheries/create-account`; trzy segmenty — rejestrowana przed trasą łowiska) ma dwa stany:
  gość — formularz nowego konta; zalogowany bez organizacji — potwierdzenie dla bieżącego konta. Konto
  z organizacją trafia do `/owner`. Zgody — dokumenty Fisherya **dla łowisk**. Bez przycisków Google: nowe konto
  Google powstaje w portalu jako konto wędkarza, a „Zaloguj się" (`…/zaloguj`, `…/sign-in`) zapisuje stronę jako
  `url.intended` i po logowaniu (hasło, Google, 2FA) wraca na nią. Zapis: `throttle:6,1`, obie trasy `two_factor`.
  Logika — `FisheryAccountRegistration`, nie kontroler. Po zapisie — kreator łowiska w `/owner`.
- **Komunikat portalu z sesji** — `portal.partials.notice` (klucz `PanelHome::NOTICE`). Dziś jeden: konto bez
  organizacji weszło na `/owner` → strona główna z „To konto nie ma dostępu do panelu łowiska" i odsyłaczem do
  landingu.

## 11. Konto wędkarza (zadania 066, 067, 068)

- **„Moje konto" to sekcja portalu z własną nawigacją** (`portal.account.partials.hero`: Moje rezerwacje, Pozwolenia,
  Dane dodatkowe, Profil — „Pozwolenia" widoczne zawsze, bez pozwoleń z pustym stanem; płatności i statystyki dochodzą jako kolejne
  zakładki), w układzie portalu, PL/EN. Ścieżki mają jeden
  dom — `PortalRoutes::ACCOUNT_PAGES` (`/pl/moje-konto`, `/pl/moje-konto/rezerwacje/{id}`, `…/{id}/rezygnacja`,
  `/pl/moje-konto/profil`, `/pl/moje-konto/lowiska/{id}/przekaz-dane`, `…/{id}/to-nie-moje`,
  `/pl/moje-konto/pozwolenia`, `…/pozwolenia/{id}`, `…/pozwolenia/{id}/rezygnacja`; `/en/my-account/…`),
  budowanie przez `PortalRoutes::accountUrl()` (id rezerwacji, propozycji albo pozwolenia — nazwę parametru daje ścieżka,
  `accountParameter()`), trasy `portal.account.{strona}.{język}` z `account_page` w `defaults` — po nim przełącznik
  języka znajduje odpowiednik (także z id). ⚠️ Dwa i trzy segmenty mają kształt regionu i strony łowiska — trasy konta rejestruj
  PRZED grupą `{locale}`.
- **Trasy konta: `auth`, `two_factor`, `Cache-Control: no-store`** (GET) i `throttle:30,1` (POST). Stan zmienia
  wyłącznie POST z CSRF. Widoki z `noCanonical`.
- ⚠️ **Zakres odczytu ma jeden dom — `AnglerAccount`**: rezerwacje i pozwolenia relacji `linked` z `user_id`
  zalogowanego (jeden warunek dla obu). Id z adresu szuka wyłącznie `AnglerAccount::find()` / `findPermit()` — cudzy
  rekord, relacja niepołączona albo z cofniętym dostępem → **404**, nie 403. Szczegóły czytają **zamrożone warunki** (ADR-026: stanowisko, obsada, rozbicie,
  usługi, polityka zwrotu, wersje dokumentów); z bieżących danych — wyłącznie kontakt łowiska (M4) i telefon podany
  łowisku, gdy różni się od profilu. **Nigdy** notatki łowiska, źródła, autora ani wyjątków operatora.
- **„Do połączenia” (zadanie 067)** — sekcja NAD listą „Moich rezerwacji” (`portal.account.partials.proposals`), bez banera
  i bez osobnej strony; znika, gdy propozycji nie ma. Dane wyłącznie z `AnglerLinkProposals::forUser()`
  ([`rezerwacje.md`](rezerwacje.md) §3). ⚠️ **Przed połączeniem — tylko nazwa łowiska i liczby rezerwacji i pozwoleń**
  (wszystkie statusy, R80): ani imienia, telefonu i notatek od operatora, ani terminów, stanowisk i kwot (pilnuje
  `AnglerLinkProposalsTest`). Formularz „Przekaż dane do łowiska” pokazuje dane KONTA, które łowisko zobaczy, dokumenty
  łowiska i — wyłącznie przy rozbieżności numerów — wybór między dwiema opcjami: „numer z konta” (`profile`) albo
  „zostaw numer podany łowisku” (`fishery`). ⚠️ **Numeru podanego łowisku formularz NIE pokazuje** (R167 — wpisał go
  operator, a konto dowiodło tylko adresu e-mail) i z tej samej przyczyny ścieżka z konta nigdy nie przenosi go do
  profilu ([`rezerwacje.md`](rezerwacje.md) §3). Konto z niezweryfikowanym
  adresem widzi zamiast sekcji zachętę do weryfikacji („Wyślij link ponownie”). Trasy propozycji mają dodatkowo
  `verified`; id propozycji szuka wyłącznie `AnglerLinkProposals::find()` — spoza zakresu konta **404**. GET pokazuje
  formularz / potwierdzenie, zapis tylko POST. Po zapisie powrót do „Moich rezerwacji” z komunikatem.
- **„Moje pozwolenia" (zadanie 068)** — własne pozwolenia i kupione dla dzieci (posiadaczem w bazie jest opiekun,
  ADR-033), w grupach: aktywne (karty z limitem), czekające na potwierdzenie, dla dzieci, historia (anulowane, po
  sezonie — „Wygasło") — `AnglerPermitView`. Nazwa, sezon, cena i zakres łowisk — z danych zamrożonych w zakupie.
  **Płatność (087)** — etykieta przy statusie (lista i szczegóły); pozwolenie żywe, ale nie „wpłacone”, pokazuje
  „Nie daje uprawnień do czasu opłacenia w łowisku” (`AnglerPermitView::unpaidNotice()`) i **nie pokazuje pasków limitów**
  (`limits()` zwraca `null`, karta nie mówi wtedy „bez limitu rezerwacji”).
  ⚠️ **Pozostały limit liczy wyłącznie `PermitLimits::standing()`** — to samo liczenie co zapis rezerwacji (miesiąc
  w strefie łowiska sprzedaży); rodzaj bez limitów — bez pasków, „bez limitu rezerwacji"; pozwolenie dla dziecka limitów
  nie pokazuje (nie uprawnia do rezerwacji). Rezerwacje w ramach pozwolenia — tylko z „Moich rezerwacji".
  „Zarezerwuj stanowisko" prowadzi do strony łowiska sprzedaży. Łowisko zakresu niepołączone z kontem dostaje kartę
  z przejściem do „Przekaż dane do łowiska" **wyłącznie** przy propozycji z `AnglerLinkProposals::forUser()` (niepołączony
  rekord na zweryfikowany adres). „Potwierdź" / „To nie ja" (oczekujące) i rezygnacja — POST, relacja sprawdzana
  ponownie pod blokadą, reguły w [`pozwolenia-wedkarzy.md`](pozwolenia-wedkarzy.md) §4.
- **„Dane dodatkowe” (zadanie 072)** — zakładka i pozycja menu konta (`/pl/moje-konto/dane-dodatkowe`,
  `AccountDetailsController`): numer karty i zdjęcie, każde osobnym formularzem (POST), oraz „Komu udostępniasz te dane”
  (`AnglerDataSharing::sharesFor()`). Usunięcie pola udostępnianego połączonemu łowisku — odmowa z nazwą łowiska,
  bez zdania o odłączeniu konta (R28, R90); zmiana dozwolona. Plik, którego nie da się odczytać jako zdjęcia, to błąd
  walidacji pola `photo` (`AnglerDataSharing::savePhoto()`), nie błąd 500. Zdjęcie wyłącznie przez trasę `…/dane-dodatkowe/photo`
  ([`autoryzacja.md`](autoryzacja.md) §9).
- **Statusy dla wędkarza** (`AnglerReservationView::statusLabel()`, `paymentLabel()`): „Czeka na Twoje potwierdzenie",
  „W trakcie", „Zakończona", „Anulowana", „Wygasła"; płatność „Do zapłaty" / „Opłacona" — bez „Do kontaktu" i bez
  „Zapłać". Wędkarz widzi **id rezerwacji** (M5). Rezerwacja opłacona online nie ma „Zrezygnuj" — w jego miejscu
  jest tekst z `AnglerReservationView::resignBlockedMessage()` ([`rezerwacje.md`](rezerwacje.md) §3).
- **„Nadchodzące"** = aktywna rezerwacja, której pobyt się nie skończył (także trwająca i oczekująca), od najbliższej;
  reszta to **historia**, od najnowszej, po `AnglerAccount::HISTORY_PER_PAGE` (20).
- **Profil: każda karta to osobny formularz** (dane, hasło, zgody, powiadomienia; osobny worek błędów) — błąd hasła
  nie gubi zmian w danych. **E-mail tylko do odczytu** — formularz go nie przyjmuje (zmiana: zadanie 069). Telefon
  zmienia się tylko w profilu (nie trafia do łowisk); każdy formularz przyjmujący telefon konta (profil portalu
  i paneli, podsumowanie zamówienia, „Załóż konto łowiska") waliduje go regułą `App\Rules\PhoneNumber`. Nazwy języków
  konta to endonimy z `PortalRoutes::LOCALE_NAMES` — jedna lista dla portalu i paneli. Konto bez hasła (Google) — „Ustaw hasło" bez obecnego.
  ⚠️ **Zmiana i ustawienie hasła idą wyłącznie przez `AccountPasswordChange::apply()`** (R265): nowy `remember_token`,
  `Auth::logoutOtherDevices()` z nowym hasłem (panele — `AuthenticateSession`), usunięcie pozostałych wierszy sesji
  konta przy sterowniku `database` (portal nie ma `AuthenticateSession`), nowy identyfikator bieżącej sesji ze świeżym
  skrótem hasła oraz mail `PasswordChangedMail` („zmienione” / „ustawione”) w języku konta. Ponownego uwierzytelnienia
  przed „Ustaw hasło” nie ma — decyzja do potwierdzenia (R266).
  **Zgody marketingowe Fisherya** (e-mail, SMS — `ConsentRegistry::PROFILE_MARKETING_CHANNELS`) zapisuje wyłącznie
  `ConsentRegistry::recordPlatformMarketing()` jako NOWE zdarzenie `granted`/`withdrawn` z wersją klauzuli
  (`PLATFORM_MARKETING_CLAUSE_VERSION` — zmiana treści klauzuli = nowa wersja); decyzja równa stanowi nie zapisuje
  niczego. Dokumenty — tylko do odczytu (`acceptedDocuments()`). **Preferencje powiadomień** — wyłącznie
  `NotificationPreferences::set()`; w profilu tylko SMS (`PROFILE_CHANNELS`), push dopiero z kanałem push (M10).
- **Język konta** (`users.locale`) zmienia wyłącznie profil. Przełącznik PL · EN w nagłówku zmienia język strony,
  nie konta (R4).
- **Menu „Moje konto" w nagłówku** — `<details>` bez skryptu, inicjały z imienia i nazwiska (bez nazwiska — pierwsza
  litera adresu); pozycje: Moje rezerwacje, Moje pozwolenia, Dane dodatkowe, Profil, „Panel łowiska" dla członka organizacji, „Panel administratora"
  dla administratora (M1), Wyloguj. Na telefonie te same pozycje w menu ☰.

## 12. Strony zamówienia — zakup pozwolenia, podsumowanie, płatność i stan (zadania 075, 077)

- **Adresy mają jeden dom — `PortalRoutes::ORDER_PAGES`** (`/pl/zamowienie/{numer}` — stan zamówienia i adres powrotu
  z płatności, `…/podsumowanie` — wspólne podsumowanie, `…/dane` i `…/zmien-wybor` — uzupełnienie braków
  i „Zmień wybór", wyłącznie POST, `…/platnosc` — rozpoczęcie płatności, wyłącznie POST, `…/platnosc-demo` — atrapa
  płatności; `/en/order/…`), budowanie przez `PortalRoutes::orderUrl()`, trasy `portal.order.{strona}.{język}`. Numer w adresie
  ma kształt `2027-K7Q2XM` (`Order::routeNumber()`). ⚠️ Trzy segmenty mają kształt strony łowiska — trasy rejestruj
  PRZED grupą `{locale}`.
- **`auth`, `two_factor`, `Cache-Control: no-store`** (GET) i `throttle:30,1` (POST); widoki z `noCanonical`. Numer
  z adresu szuka wyłącznie `AnglerOrders::find()` — cudze zamówienie i zły numer → **404**. Podsumowanie, jego zapisy
  i POST płatności wymagają dodatkowo `verified` (zakup wymaga potwierdzonego adresu); strona stanu — nie.
- **Strona zakupu pozwolenia — `PortalRoutes::PERMIT_PURCHASE_PAGE`** (`/pl/zakup-pozwolenia/{slug}?pozwolenie=ID&opiekun=ID`,
  `/en/buy-permit/{slug}?permit=…&guardian=…`; `permitPurchaseUrl()`, nazwy parametrów w `PERMIT_PURCHASE_PARAMS`).
  GET jest publiczny, bez cache, i **niczego nie zapisuje** — stan wyboru żyje w adresie, więc przełącznik
  języka i powrót po logowaniu go zachowują. Zamówienie tworzy POST pod tym samym adresem (`auth`, `verified`,
  `two_factor`). Gość dostaje `…/zaloguj` (`?register=1` — rejestracja): adres powrotu składa się z ROZPOZNANEGO stanu
  (`permitPurchaseStateFrom()`), nigdy z surowego żądania. ⚠️ Dane osobowe (imię dziecka) idą formularzem, nie adresem.
- **Konfigurator rezerwacji — `PortalRoutes::STAY_PURCHASE_PAGE`** (`/pl/rezerwuj/{slug}?st=ID&od=RRRR-MM-DD&doby=N…`,
  `/en/book/{slug}?pos=…&from=…&nights=…`; `stayPurchaseUrl()`, nazwy parametrów w `STAY_PURCHASE_PARAMS`, stan
  w `Orders\StayPurchaseState`). Te same zasady co strona zakupu pozwolenia: GET publiczny, bez cache, niczego nie
  zapisuje; POST pod tym samym adresem tworzy zamówienie (`auth`, `verified`, `two_factor`); `…/zaloguj` składa adres
  powrotu z rozpoznanego stanu. Adres bez stanowiska albo daty i stanowisko spoza łowiska → przekierowanie do
  kalendarza; łowisko bez zakupu online → 404. Wejście: „Rezerwuj" w panelu zaznaczenia kalendarza
  (`data-calendar-book`, §6) — tylko gdy `OnlineSale::stayUrl()` zwraca adres.
  **Ekran to komponent `Livewire\Portal\StayPurchase`** na regułach z §6 (łowisko — zablokowany slug pobierany przy
  każdym żądaniu przez `OnlineSale::fisheryBySlug()`, stanowisko — zablokowany identyfikator): termin podaje się
  datami „Przyjazd" i „Wyjazd" albo kliknięciem w wierszu tygodnia stanowiska, cena przelicza się bez przycisku.
  Bez skryptu ten sam widok jest formularzem GET z „Przelicz cenę" w `<noscript>`.
  ⚠️ **Dzień wyjazdu (`do` / `to`) jest parametrem wyłącznie WEJŚCIOWYM** — stan i adres kanoniczny to `od` + `doby`;
  adres z dniem wyjazdu kontroler przekierowuje na kanoniczny, a `StayPurchaseState::toQuery()` nigdy go nie emituje.
  „Zmień termin" wraca do kalendarza z tygodniem pierwszej doby, stanowiskiem, liczbą łowiących i zaznaczeniem —
  bez osób towarzyszących, usług i pozwolenia (wybór z kalendarza to nowy zakup); adres składa `PortalCalendar::url()`,
  więc wartości domyślne do niego nie trafiają. Reguły ekranu:
  [`zakup-online.md`](zakup-online.md) §8.
- **Konfigurator dniówki i wejściówki — `PortalRoutes::DAY_PURCHASE_PAGE`** (zadanie 086; `/pl/dniowka/{slug}`,
  `/pl/wejsciowka/{slug}`, `/en/day-ticket/{slug}`, `/en/day-pass/{slug}`; parametry w `DAY_PURCHASE_PARAMS` — `st`/`pos`,
  `dzien`/`day`, `lowiacych`/`anglers`, `towarzyszacych`/`companions`, `pozwolenie`/`permit`; stan w
  `Orders\DayPurchaseState`, `dayPurchaseUrl()`, trasy `portal.day-purchase.{typ}.{język}`). Typ dnia niesie trasa
  (`defaults('kind')`), nigdy adres ani formularz. Te same zasady co konfigurator rezerwacji: GET publiczny bez cache,
  POST tworzy zamówienie (`auth`, `verified`, `two_factor`), `…/zaloguj` z rozpoznanego stanu, łowisko bez zakupu online
  → 404. Ekran to komponent `Livewire\Portal\DayPurchase`; wejściówka nie ma stanowiska i mówi stałym tekstem, że nie
  gwarantuje miejsca. Bloki wspólne z konfiguratorem rezerwacji (pozwolenie, cena, logowanie i „Dalej") to widoki
  częściowe `portal.order.partials.*` — ⚠️ nie kopiuj ich do kolejnego konfiguratora. Reguły ekranu:
  [`zakup-online.md`](zakup-online.md) §8.
- **Wspólne podsumowanie** — jeden widok dla każdego składu zamówienia; co pokazuje i co sprawdza serwer:
  [`zakup-online.md`](zakup-online.md) §7. Termin blokady bez skryptu: godzina w strefie łowiska i `meta refresh`.
- ⚠️ **GET niczego nie zmienia — także powrót z płatności.** Strona stanu pokazuje to, co zapisała obsługa
  powiadomienia operatora ([`zakup-online.md`](zakup-online.md) §6); „płatność w toku” odświeża się bez skryptu
  (`meta refresh` przez stos `head` układu portalu). Opłacone zamówienie to na tej samej stronie **ekran potwierdzenia
  zakupu** (078 R156): pozycje z `OrderConfirmation::lines()` (numer i stan tego, co powstało, bez rozbicia na doby),
  kwota, adres maila z potwierdzeniem, linki do „Moich rezerwacji” i „Moich pozwoleń”. „Płatność w toku” istnieje
  wyłącznie tutaj — nie ma jej w „Moich rezerwacjach” (073 R100).
- **Oznaczenie trybu demonstracyjnego** — wyłącznie strona atrapy (ramka w kolorze akcentu, napis „Tryb
  demonstracyjny — płatność symulowana”) i podsumowanie zakupu. Strona stanu, konto wędkarza i maile go nie niosą.
