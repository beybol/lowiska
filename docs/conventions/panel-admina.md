# Konwencje: panel administratora

Obowiązuje przy zmianach w `app/Filament/Resources/**`,
`app/Providers/Filament/AdminPanelProvider.php`.

Zadania źródłowe: 005, 009, 011, 013, 014, 020, 021, 022, 028, 029, 030, 031, 054, 056, 057, 065. Uzasadnienia w ADR-0013/ADR-0014 (`gcp-foundation`, cross-repo).

---

## 1. Uploady (`FileUpload`)

- **Komponenty `FileUpload` nie przybijają dysku wywołaniem `->disk('...')`.** Dysk pochodzi
  wyłącznie z konfiguracji — `config('filament.default_filesystem_disk')`
  (zmienna `FILAMENT_FILESYSTEM_DISK`), którą Filament rozwiązuje sam, gdy `->disk()` nie jest
  wywołane (`BaseFileUpload::getDiskName()`). Przybite `->disk('public')` sprawiało, że zmienna
  środowiskowa nie przełączała niczego naprawdę — dokładnie ten stan zastany jest w bliźniaczym
  PunktachSzczepień i **nie wracaj do niego**.
- Lokalnie dysk domyślny to `public` (`FILESYSTEM_DISK=public`), na Cloud Run — `gcs`
  (`FILESYSTEM_DISK=gcs`, `FILAMENT_FILESYSTEM_DISK=gcs`). Pełny opis granicy lokalne/Cloud Run:
  `docs/operations/obraz-produkcyjny.md`.
- ⚠️ **`'visibility_handler' => \League\Flysystem\GoogleCloudStorage\UniformBucketLevelAccessVisibility::class`
  na dysku `gcs` (`config/filesystems.php`) jest obowiązkowy — nie usuwaj go.** Bucket fundamentu
  ma `uniform_bucket_level_access = true` bezwarunkowo; domyślny handler Flysystem próbuje ustawić
  legacy ACL przy każdym uploadzie i pęka błędem `Cannot insert legacy ACL for an object when
  uniform bucket-level access is enabled` — ujawnia się dopiero przy pierwszym realnym uploadzie
  na środowisku Cloud Run, nie lokalnie.
- Poza środowiskiem `local`/`testing` aplikacja **odmawia startu**, jeśli dysk uploadów rozwiązuje
  się do sterownika `local` (`AppServiceProvider::assertUploadDiskIsSafe()`) — to jest właściwa
  ochrona przed cichą utratą plików na efemerycznym kontenerze Cloud Run, nie odwrócony fallback
  konfiguracji. Rozstrzygnięcie i uzasadnienie w treści zadania 005.

### Zdjęcia łowiska — medialibrary (zadanie 036, ADR-023)

- **Galeria i mapa to kolekcje medialibrary** (`Fishery` implementuje `HasMedia`, kolekcje
  `FisheryImages::GALLERY` i `FisheryImages::MAP`), pole formularza — `SpatieMediaLibraryFileUpload`
  przez `FisheryResource::imageUpload()`. Kolumn `gallery_images` i `map_image_path` nie ma. Formularz łowiska
  jest wspólny dla obu paneli (także kreator), więc te same reguły obowiązują właściciela.
- **Dysk jak w każdym uploadzie — bez `->disk()`**: plugin bierze `filament.default_filesystem_disk`, a dodawanie
  poza formularzem `media-library.disk_name` (`MEDIA_DISK`, domyślnie ten sam dysk).
- **Kolejność ustawia operator przeciąganiem** (`reorderable()`, `order_column`); **pierwsze zdjęcie jest okładką**.
- **Typy wyłącznie JPEG, PNG, WebP** (`FisheryImages::ACCEPTED_MIME_TYPES`, w polu i w kolekcji) — `image()` sam
  przepuszcza SVG ze skryptem.
- ⚠️ **Każdy plik jest oczyszczany na serwerze, zanim trafi do bucketu** — `SanitizingMediaFilesystem` wpięta
  w kontenerze (`AppServiceProvider`), na obu drogach zapisu biblioteki: lokalnej (`add()`) i z innego dysku
  (`addRemote()`, przez plik tymczasowy). Obraca według EXIF, zmniejsza do 2560 px i usuwa metadane (GPS) —
  warianty na publicznym buckecie powstają z oryginału, więc bez tego niosłyby położenie. Skalowanie
  w przeglądarce (FilePond, 2560 px) to tylko optymalizacja — da się je ominąć; nie przenoś oczyszczania do formularza.
- **Oryginał na dysku prywatnym, warianty na publicznym** — kolekcje łowiska ustawiają dyski jawnie
  (`useDisk(FisheryImages::originalsDisk())`, `storeConversionsOnDisk(FisheryImages::variantsDisk())`), bo plugin
  bierze dysk z kolekcji przed `filament.default_filesystem_disk`. Podgląd zapisanego zdjęcia w polu to wariant
  (`->conversion()`) — oryginał nie ma publicznego adresu.
- ⚠️ **Pliki tymczasowe uploadu Livewire leżą na dysku prywatnym** (`config/livewire.php`,
  `temporary_file_upload.disk`): lokalnie `local`, na Cloud Run `gcs-private`. Nigdy na publicznym bucketcie: surowy
  plik z EXIF leżałby w `livewire-tmp/` do sprzątania (24 h), a endpoint uploadu przyjmuje dowolny plik przed
  walidacją formularza — samorejestrowany właściciel mógłby hostować w buckecie dowolną treść. I nie na dysku
  instancji Cloud Run — upload i zapis formularza mogą trafić na różne instancje.
- **Warianty powstają przy zapisie, w żądaniu** (`nonQueued()`, kolejka na Cloud Run to `sync`, ADR-004),
  silnikiem libvips (`IMAGE_DRIVER=vips`). Rozmiary i adresy zna wyłącznie `FisheryImages`.

ℹ️ **Zasoby z `app/Filament/Resources/**` są współdzielone z panelem właściciela** — zanim
zmienisz zachowanie zasobu, sprawdź [`panel-wlasciciela.md`](panel-wlasciciela.md), bo część
z nich rozgałęzia się przez `FisheryAccess::isOwnerPanel()` (m.in. kreator zakładania łowiska
i hub „Zarządzaj łowiskiem", ADR-006).

---

## 2. Formularze na Filamencie 5 (`Schema`)

- **Zasób deklaruje formularz jako `public static function form(Schema $schema): Schema`
  i wypełnia go `->components([...])`** — nie `form(Form $form)` ani `->schema([...])` na poziomie
  formularza. `Filament\Forms\Form` nie istnieje od wersji 4; formularze, infolisty i układ
  scalono we wspólny `Filament\Schemas\Schema`. Komponenty układu (`Section`, `Actions`, `Get`)
  żyją teraz w `Filament\Schemas\Components\**`, a akcje tabel w `Filament\Actions\**`.
- **Tabela używa `->recordActions([...])` i `->toolbarActions([...])**` zamiast `->actions()`
  i `->bulkActions()`.
- ⚠️ **Nazwa komponentu NIE MOŻE być równa kluczowi stanu, który ten komponent sam odczytuje.**
  `Placeholder::make('error')` z `->content(fn (Get $get) => $get('error'))` do Filamenta 3
  działało; od 4/5 komponent odpytuje sam siebie i wpada w **rekursję bez dna** — proces zjada
  kilka gigabajtów i ginie (w testach jako `Segmentation fault`, bo pcov maskuje wyczerpanie
  pamięci), zamiast rzucić czytelnym błędem. Stąd `Placeholder::make('cso_error_message')`
  czytający stan `error` w `CompanyResource`. Diagnoza w zadaniu 009.
- ⚠️ **Nie kopiuj widoków Blade Filamenta, żeby dołożyć własny kawałek strony.** Filament 5 nie
  ma już komponentów `<x-filament-panels::form>` ani `form.actions` — strony auth budują treść
  przez `content(Schema $schema)`. Własna kopia widoku przeżywa aktualizacje pakietu jako
  **martwy, niekompilowalny plik** i wywraca `view:cache`, czyli **start obrazu produkcyjnego** —
  a lokalnie nie widać tego wcale, bo Blade kompiluje leniwie (diagnoza w zadaniu 009).
  Pilnuje tego [`tests/Feature/ViewCompilationTest.php`](../../tests/Feature/ViewCompilationTest.php).
- ⚠️ **Wartość `bool` NIE JEST poprawnym stanem `Select`a z opcjami `1`/`0`.** Filament
  dopasowuje stan do kluczy opcji po rzutowaniu na string, a `(string) false` to **pusty
  łańcuch** — nie do odróżnienia od braku wyboru. Pole pokazuje wtedy placeholder zamiast
  „nie", a zapis takiego formularza **kasuje wartość**, bo pusty stan znaczy „nikt się nie
  wypowiedział". `true` działa, bo `(string) true` to `"1"`, więc **błąd widać wyłącznie
  dla jednej z dwóch wartości** i test sprawdzający samo „tak" przechodzi na zielono.
  Konwersję rób tam, gdzie powstaje stan formularza (`mutateFormDataBeforeFill`),
  nie przez `formatStateUsing()` — ten dostaje stan już po rzutowaniu, czyli za późno.
  Tak zgubiła się wartość „nie" cechy stanowiska ustawionej akcją zbiorczą.
- ⚠️ **Akcja osadzona w schemacie przez `Actions` wymaga jawnego `->key()`.** `Actions` nie ma
  ścieżki stanu, więc bez klucza komponent nie ma klucza w ogóle i Livewire nie odnajduje akcji
  na powrotnym żądaniu — **przycisk się renderuje**, a klik kończy się
  `ActionNotResolvableException` („Action [x] not found in schema at []"). Tak przestał działać
  przycisk „Przelicz listę" w `AvailabilityBlockResource`. Test musi wołać akcję przez
  `TestAction::make('x')->schemaComponent('<key>')` — wywołanie usługi pod spodem zieleni się
  także wtedy, gdy przycisk jest zepsuty.
- ⚠️ **Formularz zasobu ma domyślnie DWIE kolumny na najwyższym poziomie**, więc sekcje
  ustawiają się w nim **obok siebie**, a samotne pole przed nimi zabiera pół wiersza. Formularz
  zbudowany z sekcji-modułów deklaruje `->columns(1)` na schemacie i rozdaje kolumny wewnątrz
  każdej sekcji — inaczej układ rozjeżdża się tym bardziej, im szersza jest zawartość sekcji
  (lista `CheckboxList` w trzech kolumnach nie ma wtedy szerokości).
- ⚠️ **Strony autoryzacji Filamenta konfiguruje się przez nadpisanie `form(Schema $schema)`**,
  nie przez `getForms()` + `makeForm()` (metoda nie istnieje od wersji 5). Pozostawiony
  `getForms()` **nie jest wołany i nie zgłasza błędu** — strona zwraca 200 i po cichu renderuje
  wyłącznie domyślne pola rodzica. Własne pola rejestracji pilnuje
  [`tests/Feature/PanelRegistrationFormTest.php`](../../tests/Feature/PanelRegistrationFormTest.php),
  bo test samego kodu odpowiedzi tej awarii nie widzi.

### Formularz łowiska i podgląd „Dane łowiska" — jedna lista sekcji (zadanie 038)

- **Układ obu widoków wyznacza enum `App\Enums\FisherySection`**: kolejność przypadków = kolejność sekcji
  (Podstawowe → Opis → Adres i dojazd → Kontakt → Akwen → Zanim przyjedziesz → Wymagania dla wędkarzy (072) →
  Udogodnienia → Mapa → Galeria → Rozliczenia — jak zakładka „Szczegóły" portalu), `label()`, `columns()` (siatka od `md`, poniżej jedna
  kolumna) i `hasFrame()` (Podstawowe bez ramki). Sekcje składa `FisheryResource::layout()` — dla formularza
  (`fisheryDetailComponents()`: edycja w obu panelach i ostatni krok kreatora) i dla podglądu
  (`ManageFishery::infolist()`).
- ⚠️ **Nowe pole formularza → wpis w podglądzie w tej samej sekcji.** Pola i wpisy to osobne definicje
  (różne komponenty Filamenta), ale `layout()` rzuca wyjątek przy sekcji bez komponentów, a
  `FisherySectionTest` sprawdza kolejność sekcji w obu widokach.
- ⚠️ **Kontenery układu bez klucza i bez `statePath()`** — `->key()` na sekcji przedrostkuje klucze pól
  w środku i pole przestaje być znajdowane po nazwie (`assertFormFieldExists('gallery')` i podgląd mapy);
  `Group`/`Grid` w sekcji adresu zostawiają stan pod `street`, `town`… (`live()` podglądu mapy, zadanie 012).
- Podgląd pokazuje każde pole tylko do odczytu: puste → „Nie podano", flagi trzystanowe → „Tak / Nie /
  Nie podano", treści z edytora przez `Str::sanitizeHtml()`, listy wyboru jako plakietki, mapa i galeria jako
  miniatury z wariantów `FisheryImages` (oryginał nie trafia do HTML-a). Dane wyliczone (status w portalu,
  slug, stanowiska w sprzedaży) stoją w sekcji „Podstawowe". Dane podglądu mapy (współrzędne albo adres) liczy jedna
  metoda, `FisheryResource::mapPreviewData()`, dla formularza i podglądu — reguły lokalizacji:
  [`konfiguracja-lowiska.md`](konfiguracja-lowiska.md) §10.
- Galeria w formularzu jest kafelkami (`panelLayout('grid')`), mapa z podglądem ograniczonym wysokością.

---

## 3. Pola haseł w formularzach zasobów

- **`form()` zasobu jest współdzielone przez strony `Create*` i `Edit*`** — pole, które ma się
  zachowywać inaczej w każdej z nich, rozróżnia je przez `$operation`, nie przez osobne
  formularze. Wzorzec dla hasła (`UserResource`):
  ```php
  TextInput::make('password')
      ->password()
      ->revealable()
      ->required(fn (string $operation): bool => $operation === 'create')
      ->dehydrated(fn (?string $state): bool => filled($state)),
  ```
  `required()` tylko przy tworzeniu; `dehydrated()` wypuszcza wartość do modelu **wyłącznie gdy
  pole jest wypełnione**, więc edycja innych pól nie zeruje istniejącego hasła.
- ⚠️ **Nie wołaj `Hash::make()` w formularzu.** `User::$casts` ma `'password' => 'hashed'`,
  więc model haszuje przy zapisie sam — jawne haszowanie w komponencie daje **podwójny hash**
  i ciche zerwanie logowania (hasło przestaje pasować, bez żadnego błędu przy zapisie).
- ⚠️ Pole wymagane przez bazę, którego **nie ma w formularzu**, wywraca zapis błędem SQL
  (`Field 'x' doesn't have a default value`) dopiero przy realnym `create()` — nie przy
  otwarciu formularza. Formularz zasobu musi pokrywać wszystkie kolumny `NOT NULL` bez wartości
  domyślnej. Tak zniknęło pole `password` z `UserResource` i tworzenie użytkownika przez panel
  nie działało (diagnoza w zadaniu 011); pilnuje tego
  [`tests/Feature/UserResourceTest.php`](../../tests/Feature/UserResourceTest.php).

---

## 4. Redirect po utworzeniu rekordu — lista, nie edycja

- **Standardowy CRUD nadpisuje `getRedirectUrl(): string` na stronie `Create*`, żeby po
  zapisaniu wrócić na listę zasobu**, nie na domyślny widok edycji Filamenta (zadanie 011).
  Wzorzec — dla zasobów bez podziału po łowisku:
  ```php
  public function getRedirectUrl(): string
  {
      return XResource::getUrl('index');
  }
  ```
  a dla zasobów zagnieżdżonych pod łowiskiem (stanowiska, grupy, usługi dodatkowe, pozwolenia,
  blokady) celem jest **strona sekcji w sub-nawigacji łowiska**, nie samotna strona listy
  (zadanie 012, kształt zmieniony w zadaniu 016):
  ```php
  public function getRedirectUrl(): string
  {
      // Źródłem prawdy jest ZAPISANY rekord, nie parametr URL — przy właścicielu
      // dwóch łowisk rekord mógł wylądować w B, a przekierowanie prowadzić do A.
      $fisheryId = $this->record->fishery_id ?? request()->get('fishery');

      return self::sectionUrl($fisheryId);
  }

  private static function sectionUrl(int|string|null $fisheryId): string
  {
      return FisheryNavigation::fisherySectionUrl(
          XResource::class,
          ManageXxx::class,
          $fisheryId,
      );
  }
  ```
  Ta sama metoda obsługuje też `getBreadcrumbs()` i stronę `Edit*`, żeby zapis i okruszki
  prowadziły w to samo miejsce. Szczegóły w [`panel-wlasciciela.md`](panel-wlasciciela.md) §2.
- **Dzisiejsze wyjątki od tej reguły:**
  - **`CompanyResource` — świadomie wyłączony.** To jedna klasa współdzielona między panelami
    (patrz niżej), a panel właściciela ma pozostać bez zmian. Wprowadzenie rozgałęzienia
    `FisheryAccess::isOwnerPanel()` tylko po to, żeby admin zachowywał się inaczej niż owner, uznano
    za nieproporcjonalny koszt (zadanie 011, „Rozstrzygnięcia").
  - **`FisheryResource` — zgodny w adminie, odstępstwo tylko w panelu właściciela.**
    `CreateFishery::getRedirectUrl()` rozgałęzia jawnie: admin wraca na listę (czyli spełnia
    regułę), właściciel trafia do huba „Zarządzaj łowiskiem", bo kreator kończy tam proces
    zakładania (ADR-006, [`panel-wlasciciela.md`](panel-wlasciciela.md) §1).
    ⚠️ Dawny przepływ `?wizard=true` (Company → verify-company → Fishery) **już nie istnieje** —
    zadanie 012 usunęło `VerifyCompany` i parametr `wizard`.
  - `LongTermPermitResource` — pozwolenie nie ma `fishery_id`, więc cel liczy się z łowiska-kontekstu
    zweryfikowanego przy zapisie, nie z rekordu ([`konfiguracja-lowiska.md`](konfiguracja-lowiska.md) §11).
- ⚠️ **Zasób z `ManageRecords` nie ma czego przekierowywać** — `ManageRecords` obsługuje
  tworzenie i edycję w MODALU, więc zarejestrowana obok strona `create` jest nieosiągalna
  i jej `getRedirectUrl()` nigdy się nie wykona. Reguła: albo `ManageRecords` **bez** stron
  `create`/`edit`, albo `ListRecords` z pełnymi stronami — nie jedno i drugie naraz.
  - **`PositionAttributeResource` stoi po stronie `ListRecords`** (od przeglądu z 2026-09-20):
    formularz cechy niesie repeater opcji, który w modalu jest ściśnięty.
  - **Słowniki o jednym–dwóch prostych polach zostają przy `ManageRecords` i modalu**:
    `ConvenienceResource`, `FisheryTypeResource`, `FishResource`, `FishingMethodResource`
    (zadanie 022) — ich formularze nie mają repeaterów ani sekcji, więc argument, który
    przeniósł `PositionAttributeResource` na pełne strony, tutaj nie obowiązuje. Żaden z nich
    nie rejestruje stron `create`/`edit` obok indeksu.
  - ⚠️ **Testy tworzenia rekordu w słowniku na `ManageRecords` wołają akcję modalną, nie stronę:**
    ```php
    Livewire::test(ManageX::class)
        ->callAction('create', data: ['name' => 'Wartość'])
        ->assertHasNoActionErrors();
    ```
    `Livewire::test(CreateX::class)` na zasobie bez zarejestrowanej strony `create` testuje
    kod, którego operator nigdy nie odwiedza — dokładnie ta luka pozwoliła czterem stronom
    wyżej pozostać martwymi przez trzy zadania, mimo zielonych testów.
- ⚠️ **`AdditionalServiceResource` i `PositionResource` nie mają osobnych klas per panel** —
  `OwnerPanelProvider` rejestruje wprost te same klasy z `app/Filament/Resources/`, które widzi
  panel admina. Zmiana `getRedirectUrl()` dla tych dwóch zasobów obejmuje **automatycznie oba
  panele** — nie da się tu ustawić „inny redirect w adminie, inny w ownerze" bez jawnego
  rozgałęzienia analogicznego do `CompanyResource`/`FisheryResource`.
- **Redirect da się testować na dwa sposoby i oba są w użyciu:**
  - `new CreateX; $page->record = $record;` a potem `getRedirectUrl()` — sprawdza gałąź
    fallbacku `$this->record->fishery_id`, bez symulowania żądania
    ([`PositionResourceTest`](../../tests/Feature/PositionResourceTest.php),
    [`AdditionalServiceResourceTest`](../../tests/Feature/AdditionalServiceResourceTest.php)).
  - `Livewire::withQueryParams(['fishery' => $id])->test(CreateX::class)->instance()->getRedirectUrl()`
    — sprawdza gałąź `request()->get('fishery')`, czyli tę realnie używaną w przeglądarce
    ([`OwnerPanelTest`](../../tests/Feature/OwnerPanelTest.php)). Zadanie 011 zapisało tu, że
    `withQueryParams()` nie dowozi query stringa do `mount()`; po upgrade z zadania 009 **dowozi**
    — strona montuje się bez 404 z `assertFisheryAccessOrAbort()` i widzi parametr.

---

## 5. Słownik cech stanowisk

- **Cechy stanowisk (`position_attributes`) są słownikiem WSPÓLNYM dla całego portalu i wyłącznie
  w rękach administratora.** Zasób nie trafia na listę `OwnerPanelProvider`.
  ⚠️ To warunek, pod którym filtrowanie po cechach przez wszystkie łowiska ma sens — cecha musi
  znaczyć to samo wszędzie. **Cechy własne łowiska są odrzucone co do zasady, nie odłożone**, więc
  w tabeli nie ma nawet kolumny `fishery_id`: pusta furtka do czegoś, czego świadomie nie chcemy,
  z czasem zostałaby użyta.
- **Cecha ma jeden z trzech typów** (`flag`, `number`, `choice`), a typ decyduje, która z trzech
  kolumn wartości jest właściwa. Jednostka należy wyłącznie do typu liczbowego, a opcje wyboru —
  wyłącznie do typu `choice` i edytuje się je `Repeaterem` w formularzu cechy.
- ⚠️ **Reguła „wartość pasuje do typu" nie ma odpowiednika w schemacie** i jej jedynym domem jest
  `app/Rules/PositionAttributeValueMatchesType`. Druga kopia warunku jest defektem, nie
  zabezpieczeniem.
- ⚠️ **Bramką tej reguły jest `PositionAttributeWriter`, a NIE formularz.** Obie ścieżki zapisu
  (formularz stanowiska i akcja zbiorcza) przechodzą przez writer, więc sprawdzenie w nim jest
  jedynym, którego nie da się ominąć nowym wejściem.
  ⚠️ **`CreatePosition`/`EditPosition` NIE wołają `assertValid()` w `mutateFormDataBefore*`**
  (usunięte zadaniem 022) — sondy pokazały, że ta ścieżka jest **nieosiągalna**: Filament
  przelicza schemat cech przy zapisie, więc wartość niezgodną z typem odrzuca własną walidacją
  pola (`Select`/`TextInput` cechy), a klucz cechy usuniętej w międzyczasie ze słownika jest
  wycinany ze stanu, zanim dotrze do jakiegokolwiek kodu zapisu. Wywołanie w formularzu nie dawało
  nic ponad to, co i tak robi writer w `afterSave()`/`afterCreate()` — kosztowało tylko dodatkowe
  zapytanie do słownika przy każdym zapisie stanowiska.
  ⚠️ **Nie testuj tej reguły przez `callTableBulkAction()`** — pole opcji jest `Select` z zawężoną
  listą, więc walidacja Filamenta odrzuca obcą opcję sama z siebie i taki test przechodzi na
  zielono także z wyłączoną regułą. Testy celują w `applyAttributeAssignment()` i w writer
  ([`BulkAttributeActionTest`](../../tests/Feature/BulkAttributeActionTest.php)).
- **`is_filterable` jest znacznikiem na przyszłą wyszukiwarkę** — sam filtr nie powstaje tutaj.
- **Cechy powstają wyłącznie dla rzeczy NIEKUPOWALNYCH.** Wszystko, co wędkarz dokupuje, jest usługą
  dodatkową i korzysta z mechanizmu cen i limitów, a nie ze słownika cech.
- ⚠️ **Wartości cechy PRZEŻYWAJĄ jej miękkie usunięcie ze słownika — i tak ma zostać** (zadanie
  022). `PositionAttribute` kasuje się miękko, a `position_attribute_values` kaskaduje wyłącznie
  przy twardym usunięciu, więc wiersze wartości zostają w bazie. `PositionResource::getEloquentFormData()`
  odfiltrowuje wartości bez definicji, żeby formularz edycji stanowiska nie wywracał się na
  `->attribute->type` dla `null`. Miękkie usunięcie ma sens właśnie dlatego, że da się je cofnąć —
  `restore()` cechy przywraca też jej wartości, bez żadnej dodatkowej akcji. **Nie kasuj tych
  wartości "przy okazji porządków"** — to by odebrało `restore()` sens.

Uzasadnienie kształtu wartości: [ADR-011](../adr/ADR-011-ksztalt-wartosci-cech-stanowiska.md).

---

## 6. Nawigacja panelu: grupy i kolejność

- **Pozycje bez grupy są pierwsze i są celowo nieliczne**: Panel, Firmy, Łowiska, Zamówienia. To są ekrany
  codziennej pracy; reszta jest konfiguracją albo administracją i idzie do grup. „Zamówienia” (`OrderResource`,
  zadanie 074) to lista tylko do odczytu, bez stron tworzenia i edycji ([`zakup-online.md`](zakup-online.md) §5).
- **Pozwolenia długookresowe NIE mają pozycji w menu głównym** — także w `/admin`
  (`LongTermPermitResource::shouldRegisterNavigation()` zwraca `false`). Administrator, tak jak operator, tworzy
  i edytuje je wyłącznie z poziomu łowiska (sub-nawigacja); strony zasobu bez `?fishery` dają 404
  ([`konfiguracja-lowiska.md`](konfiguracja-lowiska.md) §11).
- **Grupa „Słowniki"** zbiera słowniki wspólne dla portalu (udogodnienia, rodzaje łowisk, metody
  łowienia, ryby, cechy stanowisk, kraje, województwa, waluty). **Grupa „Dostępy"** — użytkowników
  i role.
- ⚠️ **Kolejność GRUP ustawia `Panel::navigationGroups()` w `AdminPanelProvider`**, a nie
  sortowanie na zasobach. `Resource::getNavigationSort()` porządkuje wyłącznie pozycje **wewnątrz**
  grupy; bez wpisu w providerze grupy ustawiają się alfabetycznie, czyli „Dostępy" przed
  „Słownikami".
- ⚠️ **Nawigację zasobu ról ustawia się na WTYCZCE, nie na klasie zasobu.** `RoleResource`
  pochodzi z `bezhansalleh/filament-shield`, więc nadpisanie metod wymagałoby własnej klasy
  dziedziczącej. Wtyczka daje fluent API:
  `FilamentShieldPlugin::make()->navigationGroup(…)->navigationLabel(…)->navigationSort(…)`.
- **Pasek boczny jest zwijany** (`sidebarCollapsibleOnDesktop()`), bo sub-nawigacja rekordu
  łowiska jest po lewej — bez tego przy edycji dwa paski zjadały szerokość formularza.
  ⚠️ **Filament nie ma opcji „domyślnie zwinięty".** Stan paska to
  `Alpine.$persist(true).as('isOpen')` w `localStorage`, więc domyślnie jest OTWARTY, a wybór
  użytkownika zapamiętuje się per przeglądarka. Wymuszenie stanu początkowego wymagałoby
  podrzucenia klucza `localStorage` przed startem Alpine — czyli kodu opartego na szczególe
  implementacyjnym `$persist`, dokładnie tej klasy, która wywróciła podgląd mapy
  ([`panel-wlasciciela.md`](panel-wlasciciela.md) §4). Nie wprowadzaj tego bez świadomej decyzji.

---

## 7. Usługi dodatkowe — formularz wspólny dla obu paneli

- **`AdditionalServiceResource` jest jedną klasą dla obu paneli** (§4), więc pola z zadania 020 —
  jednostka rozliczenia, zasięg „Dostępna na", wymagane cechy stanowiska i cena od **0,00** —
  administrator i właściciel widzą identycznie. Reguły tych pól: [`panel-wlasciciela.md`](panel-wlasciciela.md) §3
  („Formularz usługi dodatkowej"), znaczenie — [`dostepnosc.md`](dostepnosc.md) §5
  i [`cennik.md`](cennik.md) §7.
- ⚠️ **Tabela usług czyta walutę łowiska i licznik przypięć na każdym wierszu** — `getEloquentQuery()`
  dokłada `with('fishery.currency')->withCount('positions')`, a strona sekcji łowiska to samo
  w `modifyQueryUsing()` (nie dziedziczy zapytania zasobu, [`panel-wlasciciela.md`](panel-wlasciciela.md) §2).
- **Wymagane cechy wybiera się ze słownika wspólnego** (§5) — bez zawężenia do łowiska, bo cechy
  go nie mają; zawężenie dotyczy wyłącznie flag.

---

## 8. Szablony dokumentów (zadanie 021)

- **`DocumentTemplateResource` żyje WYŁĄCZNIE w `/admin`** (grupa „Słowniki") — nie ma go na liście
  `OwnerPanelProvider`. Szablon to **typ** (ten sam enum co rodzaj dokumentu), **nazwa** i **treść**;
  dowolnie wiele. Pełne strony (`ListRecords` + `create`/`edit`), bo treść to długi tekst z edytora;
  zapis wraca na listę (§4).
- ⚠️ **Typ porządkuje i podpowiada, nie ogranicza** — przy nowej wersji dokumentu łowiska lista
  pokazuje najpierw szablony pasującego typu, ale wolno wybrać dowolny.
- ⚠️ **Zmiana i usunięcie szablonu NIE ruszają dokumentów łowisk** — wersja dostaje kopię treści,
  bez klucza obcego (ADR-017).
- **Roboczy szablon regulaminu** sieje `DocumentTemplateSeeder` (idempotentnie, po nazwie) — oznaczony
  jako **do weryfikacji prawnej**. Szablonu polityki prywatności celowo nie ma, dopóki prawnik nie
  rozstrzygnie ról w RODO (TODO-3).

### Dokumenty Fisherya (zadanie 049, ADR-028)

- **`PlatformDocumentResource` żyje WYŁĄCZNIE w `/admin`** (grupa „Słowniki", po szablonach) — wersje regulaminu
  i polityki prywatności portalu. Model `PlatformDocument` to ta sama tabela `documents` z zakresem
  `fishery_id IS NULL` (powód osobnej klasy: własna polityka — [`autoryzacja.md`](autoryzacja.md) §7).
- **Adresat — „Dla kogo": wędkarze albo łowiska** (`audience`, `PlatformAudience`, zadanie 065, ADR-035). Ustawiany
  przy tworzeniu, potem zablokowany (pole zamrożone jak rodzaj); lista grupuje wersje po adresacie. Każdy adresat ma
  własny komplet rodzajów i własną wersję obowiązującą — rejestracja wędkarza pyta o dokumenty wędkarzy, „Załóż konto
  łowiska" o dokumenty łowisk. Wiersz bez adresata dostaje przy tworzeniu „wędkarzy".
- **Reguły wersji jak u łowiska** (ADR-017): jedna wersja obowiązująca na parę (rodzaj, adresat), data najwcześniej
  jutro i wolna dla tej pary (`DocumentEffectiveDateIsAhead(null)`, `DocumentEffectiveDateIsFree(null, …)` — strefa domyślna
  portalu), nienaruszalność od dnia wejścia w życie razem z wariantami językowymi (`DocumentTranslation`) —
  pilnuje model. Usunąć wolno wyłącznie wersję zaplanowaną. Flaga „wymagany przy zakładaniu konta" jest
  edytowalna zawsze.
- Wersja ma **język wiążący** (`locale`), **rodzaj zmiany** i **datę ogłoszenia** (ADR-028 §2); warianty w innych
  językach to tłumaczenia tej samej treści (repeater po relacji `translations`). Zakres rynkowy
  (`market_country_id`) jest w schemacie, nie w formularzu.
- Dokumenty łowiska (`ManageDocuments`) też mają rodzaj zmiany i datę ogłoszenia, a flaga
  `required_at_registration` znaczy „wymagany przy połączeniu konta z łowiskiem".

---

## 9. Lista kont — sposób logowania (zadanie 028)

- **Kolumna i filtr „Logowanie" w `UserResource`** mają trzy wartości: **„Hasło"** (konto bez
  dostawcy), **„Google"** (dostawca, hasło nieznane użytkownikowi) i **„Google + hasło"** (dostawca
  i hasło ustawione przez człowieka). Reguła żyje w enumie `SignInMethod` (etykieta i zapytanie
  filtra) i wynika z dwóch kolumn: `provider` oraz `has_password`.
- **Akcja „Nadaj dostęp do panelu łowiska"** (`UserResource\GrantFisheryAccessAction`, lista i edycja konta,
  zadanie 065): zakłada kontu organizację, członkostwo i rolę `owner` przez `OrganizationProvisioner::forOwner()`.
  Widoczna tylko dla konta bez organizacji (lista ładuje `withExists('organizations')` — bez zapytania na wiersz),
  autoryzacja `update` na koncie. Panel administratora nie ma rejestracji.
- ⚠️ **Nie wyprowadzaj sposobu logowania z samego `provider`** — konto założone przez Google ma
  hasło losowe, więc bez `has_password` „Google" i „Google + hasło" są nie do odróżnienia
  ([`autoryzacja.md`](autoryzacja.md) §6).

---

## 10. Motyw panelu (zadanie 029)

- **Panel administratora ładuje ten sam motyw co panel właściciela** — `->viteTheme('resources/css/filament/theme.css')`
  w `AdminPanelProvider`. Jeden plik dla obu paneli: ekrany współdzielone (kalendarz 019) żyją w obu,
  a dwa pliki by się rozjechały. Granica stosowania klas Tailwinda i zasady `@source`:
  [`panel-wlasciciela.md`](panel-wlasciciela.md) §1 ([ADR-016](../adr/ADR-016-wlasny-motyw-panelu.md)).
- ⚠️ **Motyw to osobne wejście Vite** (`resources/css/filament/theme.css`), niezależne od `app.css`
  Breeze i `portal.css`. Nie importuj do niego arkuszy tamtych wejść ani odwrotnie — klasy jednego
  nie mają trafiać do drugiego ([ADR-020](../adr/ADR-020-tailwind-portalu-i-potok-zasobow.md)).

---

## 11. Slug łowiska i slug województwa (zadanie 030)

- **Slug łowiska jest STAŁY i unikalny w całym portalu.** Powstaje raz, przy utworzeniu, z nazwy
  (`Fishery::booted()` → `PortalSlugs::forFishery()`), z sufiksem `-2`, `-3`… przy kolizji. Zmiana nazwy
  go nie rusza. Historii slugów nie ma (027 pkt 9.3).
- ⚠️ **Slug łowiska jest też krótkim adresem wprost pod domeną** ([ADR-021](../adr/ADR-021-schemat-adresow-portalu.md),
  opcja B), więc **nie może zająć adresu aplikacji**: `PortalSlugs::collidesWithApplication()` — bez
  kropki, co najmniej 3 znaki, spoza `PortalSlugs::RESERVED`, spoza pierwszych segmentów tras. Nadanie
  automatyczne przy kolizji dostaje sufiks (`admin-2`), ręczna zmiana przez admina — błąd walidacji
  (`FisherySlugIsNotReserved`). Nazwa łowiska ma co najmniej 3 znaki. Szczegóły:
  [`strona-publiczna.md`](strona-publiczna.md) §3.
- ⚠️ **Unikalność obejmuje łowiska usunięte miękko** — `PortalSlugs` pyta surową tabelę, a pole formularza
  `unique(table: Fishery::class)`, nie model z `SoftDeletes`. Nie przepisuj tego na zapytanie przez model.
- **Ręczna zmiana sluga łowiska — wyłącznie admin, wyłącznie w formularzu edycji w panelu admina**
  (`FisheryResource::slugField()`: `operation === 'edit'`, `isAdminPanel()` i `FisheryPolicy::updateSlug()`).
  Format ma jedno źródło — `PortalSlugs::PATTERN`. Zmiana świadomie unieważnia stary adres, także krótki.
- **Slug województwa** (`states.slug`) jest **polski w obu językach portalu** i unikalny w obrębie kraju.
  ⚠️ Nazwy województw są w bazie **kluczami tłumaczeń po angielsku**, więc slug liczy się z tłumaczenia
  polskiego (`PortalSlugs::forState()`), nie z samej nazwy — inaczej wyszłoby `greater-poland`. Pole
  w formularzu województwa jest opcjonalne przy tworzeniu (powstaje samo) i wymagane przy edycji.

---

## 12. Firma i łowisko zakładane przez admina (zadania 054, 056)

- **Admin wybiera KONTO właściciela firmy, a zapis wyznacza jego organizację** (`CompanyResource`, tworzenie
  i edycja). Pole „Owner" (`CompanyResource::OWNER_FIELD`) nie jest kolumną: w edycji pokazuje konto z rolą
  `owner` w organizacji firmy, przy zapisie `CompanyResource::assignOrganization()` ustawia `organization_id`
  na organizację wybranego konta — zakładając ją, gdy konto jej nie ma ([`autoryzacja.md`](autoryzacja.md) §8).
  Konto, które już należy do organizacji firmy, firmy nie przenosi; inne konto przepina firmę razem z jej
  łowiskami. Od zadania 065 rola `owner` idzie z członkostwem, więc pole podpowiada w praktyce konta łowisk;
  dostęp kontu bez organizacji nadaje akcja w `UserResource` (§9). Pole jest wymagane, **bez wartości domyślnej** (domyślny „zalogowany admin" dawał łowiska
  niewidoczne dla operatora) i obejmuje wyłącznie konta z rolą `owner` (`OwnerRoleProvisioner::ROLE`),
  z wyszukiwaniem po nazwie i e-mailu. Ról się tu nie nadaje.
  ⚠️ Pole szuka przez `getSearchResultsUsing()` bez `options()`, więc przynależność wartości do listy sprawdza
  jawna reguła w polu, nie reguła `in` Filamenta — nie zdejmuj jej.
- W panelu właściciela pola nie ma, a firma trafia do organizacji zalogowanego (ta sama metoda).
- **Tworzenie łowiska w `/admin` nie zakłada firmy.** Admin wybiera dowolną istniejącą firmę z płaskiego
  formularza; gałąź „nowa firma" w `CreateFishery::handleRecordCreation()` działa wyłącznie w kreatorze
  panelu właściciela. Nową firmę admin zakłada w `CompanyResource`.
- **Pole właściciela łowiska jest tylko do odczytu**: przy tworzeniu go nie ma, w edycji jest zablokowane
  i pokazuje konto z rolą `owner` w organizacji łowiska (nie jest kolumną). Właściciel wynika z firmy
  ([`autoryzacja.md`](autoryzacja.md) §8). „Kto wprowadził rekord" nie ma kolumny —
  patrz [`dziennik-zmian.md`](dziennik-zmian.md) §7.

### NIP, usuwanie firmy i konto w Tpay (zadanie 089)

- **NIP jest wymagany w każdym trybie**: `App\Rules\TaxId` (cyfra kontrolna), a `stripCharacters()` zdejmuje kreski
  i odstępy przed walidacją, unikalnością i zapisem — w bazie są same cyfry.
- **NIP firmy zgłoszonej do Tpay zmienia tylko administrator** (`CompanyVerification::taxIdLocked()`): pole jest wyłączone,
  `EditCompany` odrzuca wartość drugi raz, a pobranie z GUS nie podstawi danych innej firmy. Zmiana przez admina zaczyna
  weryfikację od nowa i wycofuje łowiska.
- **Firmy zgłoszonej do Tpay albo z opublikowanym łowiskiem nie da się usunąć.** Bramką jest hak `deleting` w `Company`
  (`delete()` zwraca `false`), więc działa w obu panelach i w akcji zbiorczej; akcje dają tylko treść odmowy.
- **Stan konta w Tpay jest wyłącznie do odczytu.** Akcje „Sprawdź teraz", „Zgłoś ponownie", „Przypnij istniejące konto"
  ma tylko admin (`CompanyPolicy::managePaymentAccount()`). ⚠️ Nie wracaj do ręcznego przełącznika „Zweryfikowana".

## 13. Profil konta administratora (zadanie 066)

- **Profil w panelu admina to ta sama strona co w panelu łowiska** — `->profile(EditProfile::class, isSimple: false)`
  w obu providerach; zmiana ustawienia w jednym panelu wymaga sprawdzenia w drugim. Reguły strony (e-mail tylko do
  odczytu, hasło bez obecnego dla konta Google, język konta ≠ język panelu) —
  [`panel-wlasciciela.md`](panel-wlasciciela.md) §0. `/profile` przekierowuje tu administratora (`PanelHome::profileUrlFor()`).
