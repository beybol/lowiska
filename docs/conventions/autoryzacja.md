# Konwencje: autoryzacja

Obowiązuje przy zmianach w `app/Policies/**`, rolach i uprawnieniach Shielda, `User`.

Zadania źródłowe: 008, 009, 012, 013, 015, 021, 025, 030, 031, 054, 056, 057, 065; security-review 2026-09-20.

---

## 1. Uprawnienia super admina

- ⚠️ **`users.is_admin` jest JEDYNYM źródłem prawdy o super adminie**
  ([ADR-018](../adr/ADR-018-is-admin-jako-zrodlo-prawdy-o-super-adminie.md)). Rola `super_admin`
  Shielda jest jej **pochodną** — kierunek zależności flaga → rola, nigdy odwrotnie. Zgrywa je
  **`php artisan admins:sync`** (`AdminPermissionSync`, jedyny dom tej reguły): generuje
  uprawnienia Shielda dla obu paneli, daje roli **wszystkie**, przypisuje ją każdemu kontu
  z `is_admin` i **zdejmuje** z kont bez flagi. `deploy.yml` uruchamia ją przy **każdym**
  wdrożeniu, po migracjach i przed wdrożeniem usługi — nowy zasób jest widoczny dla administratora
  od pierwszego żądania. Brak kont z `is_admin` to ostrzeżenie z kodem 0, nie błąd.
  - ⚠️ **Ręczna zmiana uprawnień roli `super_admin` w panelu Shielda jest cofana** przy następnym
    wdrożeniu. Nie ogranicza się administratora przez Shielda; administrator o węższych prawach,
    gdy będzie potrzebny, to **osobna rola**, a nie ograniczone `is_admin`.
  - Nowej flagi „super admin" na kontach nie ma i mieć nie ma — dublowałaby `is_admin`.
- **Rola super admina (`config('filament-shield.super_admin.name')`) musi mieć fizycznie
  przypisane uprawnienia** — `config/filament-shield.php` ma `super_admin.define_via_gate = false`,
  więc Shield **nie** rejestruje `Gate::before()` przepuszczającego wszystko. Pusta rola daje
  administratorowi zalogowanie bez dostępu do czegokolwiek: żadnej pozycji nawigacji, żadnego
  zasobu. Ten model jest świadomym wyborem, nie domyślnym zachowaniem Shielda — uzasadnienie
  odrzucenia `define_via_gate = true` w treści zadania 008.
- ⚠️ **Uprawnienia trzeba najpierw wygenerować, dopiero potem przypisać.** `shield:generate`
  nigdzie w tym projekcie nie uruchamia się samo (nie ma go w seederze ani w pipeline'u
  wdrożeniowym) — na świeżej bazie `Permission::all()` zwraca pustkę albo tylko uprawnienia
  nadane ręcznie gdzie indziej (`OwnerRoleProvisioner::addOwnerRole()`). `AdminPermissionSync`
  (wołane przez `admins:sync` i `MakeAdmin`) woła `shield:generate` dla obu paneli
  (`--option=permissions --silent`, bez nadpisywania istniejących polityk) **przed** synchronizacją
  roli — nie wracaj do samego `syncPermissions(Permission::all())` bez tego kroku.
- **Nazwa roli super admina ma jedno źródło prawdy: `config('filament-shield.super_admin.name')`.**
  Zarówno `AdminPermissionSync`, jak i `tests/TestCase.php::createSuperAdmin()` czytają tę samą
  wartość. Przed zadaniem 008 testy tworzyły osobną rolę `'Super Admin'` (literał), różną od
  produkcyjnej `'super_admin'` z konfiguracji — dwie różne role o zbliżonej nazwie, więc testy nie
  pokrywały tego, co robiła produkcja. Nie wprowadzaj drugiego miejsca z nazwą roli na sztywno.
- **`MakeAdmin` zakłada albo promuje konto** (ustawia `is_admin`), a rolę i uprawnienia deleguje do
  `AdminPermissionSync`. Obie komendy są **idempotentne**: na komplecie nie zmieniają stanu i mówią
  to wprost, na roli niepełnej uzupełniają braki bez duplikatów. Ręczne `MakeAdmin` jest dziś
  potrzebne wyłącznie do założenia (albo wskazania) konta administratora.

---

## 2. Nazwy uprawnień — jedno źródło formatu

- **Format klucza uprawnienia ustala WYŁĄCZNIE `config/filament-shield.php` → `permissions`**
  (`separator: ':'`, `case: 'lower_snake'`), a generator Shielda produkuje z niego
  `view_any:additional_service`, `update:fishery_type`, `delete_any:company`. Nie dopisuj nazw
  uprawnień „z głowy" w nowym kodzie — sprawdź, co realnie generuje `shield:generate`.
- ⚠️ **Polityki muszą pytać dokładnie o te nazwy, które generator tworzy.** Rozjazd nie wywala
  aplikacji ani nie loguje błędu — po prostu **odbiera dostęp do wszystkiego**, bo `$user->can()`
  pyta o uprawnienie, którego nie ma w bazie. To awaria cicha, więc pilnuje jej osobny test:
  [`tests/Feature/ShieldPermissionNamesTest.php`](../../tests/Feature/ShieldPermissionNamesTest.php)
  porównuje literały z `app/Policies/**` z faktycznym wynikiem `shield:generate`.
- ⚠️ **Zwykły pakiet testów tego rozjazdu NIE wykryje** — `tests/TestCase.php::createSuperAdmin()`
  zakłada uprawnienia ręcznie, z własnej listy literałów, więc panele świecą na zielono nawet przy
  całkowicie błędnym formacie. Zmieniając `permissions.separator`/`case`, zmieniasz **naraz**:
  konfigurację, wszystkie polityki, `OwnerRoleProvisioner::addOwnerRole()` i listy w `tests/TestCase.php`.
- Format zmienił się przy Shieldzie 4 (`view_any_fishery::type` → `view_any:fishery_type`) i
  **nie da się odtworzyć zapisu z 3.x** — separator `_` jest zabroniony przy case'ach snake.
  Szczegóły w zadaniu 009.

---

## 3. Polityki pisze człowiek, nie generator

- **`config/filament-shield.php` → `policies.generate` musi zostać `false`.** Czternaście polityk
  w `app/Policies/**` niesie logikę widoczności danych właściciela (`forCurrentUser()`), której
  generator Shielda nie zna — włączony nadpisałby je zaślepkami. Shield ma tu tworzyć **wyłącznie
  uprawnienia**; stąd `--option=permissions` w `MakeAdminCommand`.
- **`discovery.discover_all_*` jest włączone**, bo aplikacja ma dwa panele. Odkrywanie ograniczone
  do panelu domyślnego pomija stronę `VerifyCompany` panelu właściciela — czyli częściowo odtwarza
  objaw naprawiany zadaniem 008. Uprawnienie nieprzypisane do żadnej roli jest bezczynne, więc
  nadmiar nic nie kosztuje.

---

## 4. Zasoby podrzędne łowiska — polityka NIE wystarcza

⚠️ **Wszystkie trzy warstwy niesie [`App\Services\FisheryAccess`](../../app/Services/FisheryAccess.php)**
(od zadania 013; wcześniej `App\Helpers\Helper`). Tam mieszkają też `isOwnerPanel()`
i `isAdminPanel()` — **celowo razem z bramkami**, bo `scopeToOwnedFisheries()` jest fail-closed
(`! isAdminPanel()`) i obie połowy tego niezmiennika muszą reagować identycznie na nierozpoznany
panel. Nie rozdzielaj ich między klasy.

⚠️ **Zawężenie danych pyta `! isAdminPanel()`, nigdy `isOwnerPanel()`.** Obie metody są publiczne
i łatwo je pomylić. Różnica ujawnia się przy panelu **zarejestrowanym, ale nie-adminowym**:
`! isAdminPanel()` wtedy zawęża, `isOwnerPanel()` nie. `isOwnerPanel()` jest wyłącznie do decyzji
o widoczności elementów interfejsu — `->hidden()`, gałąź kreatora, tytuł strony. Dotyczy to
`getEloquentQuery()` każdego zasobu widzącego dane wielu właścicieli; dziś stosują to
`FisheryResource` i `CompanyResource`.

⚠️ **Żaden z tych zapisów NIE jest fail-closed poza kontekstem panelu — i nie udawaj, że jest.**
`Filament::getCurrentOrDefaultPanel()` spada na panel **domyślny**, a domyślny to admin
(`AdminPanelProvider::panel()` woła `->default()`). W kolejce, komendzie konsolowej i na
przyszłej stronie publicznej `isAdminPanel()` zwraca więc `true` i **zawężenie nie działa**.
Zweryfikowane wprost: poza panelem `getCurrentOrDefaultPanel()` daje `admin`, a
`getCurrentPanel()` — `null`. Praktyczny skutek: `FisheryAccess::findFishery()` jest „domyślnie
zawężone" **tylko w panelu**; wołając je spoza panelu, podaj `$scopedToCurrentUser` jawnie.
Gdyby zawężenie miało obowiązywać także tam, trzeba pytać `getCurrentPanel()` bez fallbacku —
to zmienia zachowanie kolejek i komend, więc jest osobną decyzją, nie poprawką przy okazji.

Stanowiska i usługi dodatkowe należą do łowiska (pozwolenia długookresowe — niżej, „Zasób bez `fishery_id`"),
a ich polityki **przy tworzeniu nie widzą rekordu nadrzędnego** — `PositionPolicy::create()` dostaje sam typ i przepuszcza każdego
z rolą `owner`. Dlatego przynależność do łowiska pilnują trzy warstwy naraz i **żadnej nie wolno
zdejmować pojedynczo** (zadanie 012, sekcje 15 i 16):

1. **Zawężenie zapytania zasobu** — `FisheryAccess::scopeToOwnedFisheries($query)` w `getEloquentQuery()`.
   To jedyna warstwa działająca na **odczycie pojedynczego rekordu** (`resolveRecordRouteBinding()`
   na stronie edycji), więc bez niej da się wejść na cudzy rekord wprost z URL-a. Nowy zasób
   podrzędny wobec łowiska dostaje ją jedną linijką — **nie przeklejaj warunku**.
   ⚠️ To zawężenie **nie obejmuje zapytań o opcje w formularzu** (`Select`, `CheckboxList`).
   Te liczą się z `$get('fishery_id')`, czyli z pola `Hidden` — danych od klienta — i muszą
   przejść przez `scopeToOwnedFisheries()` osobno, inaczej podmiana stanu wyświetli nazwy
   z cudzego łowiska. Zapis pozostaje bezpieczny, ale to i tak wyciek odczytowy.
   ⚠️ **Dotyczy to także wartości wyliczanych z tych pól przy zapisie**, nie tylko list opcji.
   `AvailabilityBlockResource::withSelectionLabel()` zapisuje do `selection_label` nazwę
   wybranej grupy — wyszukanie tej grupy musi mieć `where('fishery_id', …)`, bo samo
   zawężenie opcji nie obejmuje wartości przysłanej w żądaniu. Cechy stanowisk zawężeniu
   **nie podlegają i podlegać nie mogą**: ich słownik jest wspólny dla całego portalu.
   ⚠️ **`scopeToOwnedFisheries()` zawęża WYŁĄCZNIE zasoby podrzędne** — dokłada warunek na
   kolumnie `fishery_id`. Nałożone na `Fishery::query()` wywala zapytanie błędem SQL
   („Unknown column 'fishery_id'"), czyli awarią, nie dziurą. Bramką dla samego łowiska jest
   `FisheryAccess::findFishery()`, domyślnie zawężone do łowisk bieżącego użytkownika.
2. **Bramka na każdym żądaniu listy** — `FisheryAccess::assertFisheryAccessOrAbort($this->fisheryId)`
   w `getTableQuery()`, nie tylko w `mount()`. ⚠️ `$fisheryId` jest publiczną właściwością
   komponentu wiązaną z query stringiem, więc kolejne żądanie Livewire może przynieść inną
   wartość — albo `null`, przy którym warunkowy filtr nie dokładał **żadnego** ograniczenia.
3. **Bramka przy zapisie** — `FisheryAccess::forceVerifiedFishery($data)` w
   `mutateFormDataBeforeCreate()` **oraz** `mutateFormDataBeforeSave()`. ⚠️ Obie, nie jedna:
   `mount()` strony edycji sprawdza łowisko rekordu **sprzed** zmiany, a `fishery_id` jest
   w formularzu polem `Hidden`, więc bez tego dało się przenieść własny rekord pod cudze łowisko.

⚠️ **Bramka przy zapisie musi być bezstanowa.** Nie zapamiętuj zweryfikowanego ID we właściwości
strony: Livewire utrwala między żądaniami **wyłącznie właściwości publiczne**, a żądanie zapisu
leci na `/livewire/update` i nie niesie ani `?fishery`, ani niczego z `protected`. Pierwsza wersja
tej poprawki właśnie tak wyglądała i przerywała zapis błędem 404 — złapały to testy, nie przegląd.

⚠️ **Polityka bez sprawdzenia właściciela na rekordzie jest zerową warstwą, nie pierwszą.**
`OwnerRoleProvisioner::addOwnerRole()` nadaje roli `owner` **pełny** zestaw `*:fishery` i `*:company`, więc
samo `$user->can('update:fishery')` zwraca `true` dla cudzego rekordu. Polityka zasobu należącego
do właściciela musi sprawdzić **organizację rekordu**: `$user->belongsToOrganization($fishery->organization_id)`
(zasób podrzędny — przez `->fishery->organization_id`) — wzorzec w `FisheryPolicy`/`CompanyPolicy`/`PositionPolicy`,
§8. Administrator (`is_admin`) zostaje poza zawężeniem także wtedy, gdy ma dodatkowo rolę `owner`.

⚠️ **Nazwa cudzego rekordu też jest danymi.** Okruszki i tytuły stron `Create*` czytają `?fishery`
wprost z żądania, a Filament przelicza je przy **każdym** renderze Livewire — bramka z `mount()`
biegnie tylko przy pierwszym GET-cie. Dlatego `FisheryAccess::findFishery()` jest **domyślnie zawężone**,
a wariant nieograniczony trzeba wybrać świadomie. Nie odwracaj tej domyślności.

⚠️ **Ustawienie bezpieczeństwa dodane do jednego panelu trzeba dodać do drugiego.**
`TwoFactorMiddleware` żył w stosie `/admin` i nie żył w `/owner` przez dwa zadania i trzy tury
przeglądu kodu — wyłapał to dopiero audyt czytający oba providery obok siebie. Konfiguracja
per panel nie dziedziczy się sama; przy każdej zmianie w `AdminPanelProvider` sprawdź
`OwnerPanelProvider` i odwrotnie.

`TwoFactorMiddleware` jest też **trwałym middleware Livewire** (`AppServiceProvider`, zadanie 080): żądanie
aktualizacji komponentu ze strony, której trasa je niesie — portalu i **obu paneli** — przechodzi przez tę
samą bramkę co pierwsze wejście. Zdjęcie go z tej listy otwiera odczyt żądaniem aktualizacji sesji
z nieprzepisanym kodem ([`strona-publiczna.md`](strona-publiczna.md) §4).

### Warstwa 4 — relacje wiele-do-wielu mają regułę na WARTOŚCIACH, nie tylko zawężone opcje

⚠️ **Zawężenie `options()` nie jest walidacją.** Wartość pola wielokrotnego wyboru (`Select
->multiple()`, `CheckboxList`, repeater) jest stanem komponentu Livewire i da się ją podmienić
w żądaniu; **Filament nie sprawdza, czy przysłane identyfikatory pochodzą z listy, którą
wyrenderował**. Sprawdzone wprost, nie założone (security-review 2026-09-20): bez reguły
właściciel podpinał stanowiska **cudzego** łowiska do własnej grupy, a stamtąd akcja zbiorcza
„Ustaw cechę" zapisywała wiersze na tych stanowiskach.

⚠️ To **nie dotyczy** pojedynczego `Select` z `options()` w akcji — tam Filament wartość
odrzuca. Różnica jest w polu relacyjnym i łatwo się na niej przejechać: test przez
`callTableBulkAction()` na zwykłym `Select` przechodzi na zielono nawet z wyłączoną regułą.

Dom reguły: [`RecordsBelongToFishery`](../../app/Rules/RecordsBelongToFishery.php) — generyczna,
pustą wartość przepuszcza. Gdy zbiór ma być **niepusty**, użyj
[`PositionsBelongToFishery`](../../app/Rules/PositionsBelongToFishery.php), która dokłada ten
warunek i deleguje samą przynależność do tej pierwszej. Dzisiejsze zastosowania:
`PositionGroupResource::positions`, `PositionResource::groups`, `AvailabilityBlockResource::positions`.
Zakres łowisk pozwolenia ma własną regułę — [`FisheriesBelongToOrganization`](../../app/Rules/FisheriesBelongToOrganization.php)
(niżej).

⚠️ **Repeater nie ma pola, do którego dałoby się przypiąć błąd** — dla usług dodatkowych bramka
stoi w [`AdditionalServiceSync`](../../app/Services/AdditionalServiceSync.php), czyli w jedynym
wejściu zapisu tej relacji, i **pomija** pozycje spoza łowiska zamiast wywracać cały zapis.

### Zasób bez `fishery_id`: pozwolenia długookresowe (zadanie 057, ADR-031)

Pozwolenie należy do **organizacji** (`organization_id`) i obejmuje **zakres** łowisk (N:M,
`fishery_long_term_permit`), więc trzy warstwy wyżej mają tu inny kształt — wszystkie cztery obowiązują naraz:

1. **Zawężenie zapytania zasobu** — `LongTermPermitResource::getEloquentQuery()`: poza panelem admina
   `LongTermPermit::forCurrentUser()` (po `organization_id`, zbiór z `User::organizationIds()`, §8), **nie**
   `scopeToOwnedFisheries()` — pozwolenie nie ma kolumny `fishery_id`.
2. **Łowisko-kontekst** (`?fishery`) to dane od klienta: na tworzeniu i edycji przechodzi przez
   `assertFisheryAccessOrAbort()`, a w edycji musi dodatkowo należeć do **bieżącego** zakresu pozwolenia
   (`LongTermPermitScope::covers()`), inaczej 404. Kontekst jest obowiązkowy w obu panelach — także administrator
   pracuje na pozwoleniach wyłącznie z poziomu łowiska. Lista zawęża przez `forFishery()` na każdym żądaniu,
   jak warstwa 2.
3. **Bramka przy zapisie, bezstanowa** — kontekst z pola formularza (`LongTermPermitScope::CONTEXT`) jest
   weryfikowany **ponownie** w `mutateFormDataBeforeCreate`/`BeforeSave`. Organizację pozwolenia przy tworzeniu
   ustawia serwer z tego łowiska; w edycji się nie zmienia. `organization_id` z danych formularza jest odrzucane.
4. **Reguła na wartościach zakresu** — `FisheriesBelongToOrganization`: zbiór niepusty, każde łowisko
   (nieusunięte) należy do organizacji pozwolenia, łowisko-kontekst — gdy jest — należy do zbioru. Sprawdzana na
   zakresie **złożonym** do zapisu (`LongTermPermitScope::resolve()` → `validate()`), więc obejmuje też łowisko-kontekst,
   którego nie ma w polu wyboru.

Polityka `LongTermPermitPolicy` sprawdza organizację pozwolenia (`belongsToOrganization($permit->organization_id)`).
Testy: `LongTermPermitResourceTest`.

### Rola nadawana z członkostwem, uprawnienia definiowane osobno

- **Rolę `owner` nadaje wyłącznie założenie członkostwa w organizacji** — `OrganizationProvisioner::forOwner()`
  woła `OwnerRoleProvisioner::addOwnerRole()` w tej samej transakcji (zadanie 065, ADR-030 „Aktualizacja").
  Rejestracja (`/register`), logowanie i nowe konto Google tworzą **konto wędkarza** — bez roli i bez organizacji.
  Nie dopisuj `addOwnerRole()` w innym miejscu.
- ⚠️ **`addOwnerRole()` NIE ustawia uprawnień roli.** Woła je obsługa żądania nieuprzywilejowanego użytkownika
  (strona „Załóż konto łowiska"), a wcześniej metoda kończyła się `syncPermissions()` — dowolny użytkownik jednym
  żądaniem przywracał uprawnienia globalnej roli `owner` do literałów z kodu, kasując zmiany administratora.
  Uprawnienia ustawia `provisionRole()` — wołane z bootstrapu, gdy roli **jeszcze nie ma**.

### Inline editable columns

⚠️ `ToggleColumn`/`TextInputColumn` z `->hidden()` **są** chronione po stronie serwera —
`HasColumns::updateTableColumnState()` sprawdza `isHidden()` i przerywa. Ale ta ścieżka **nie
pyta polityki**: ochroną jest zawężenie zapytania tabeli plus `hidden()`. Filament ostrzega
o tym we własnym źródle przy `callTableColumnMethod()` („Inline editable columns called through
here bypass Model Policies"). Kolumna edytowalna inline, której widoczność nie jest zawężona
zapytaniem, wymaga `->updateStateUsing()` z jawną autoryzacją.

⚠️ **Testy tych warstw weryfikuj negatywnie** — zepsuj bramkę i sprawdź, że test czerwienieje.
Asercje typu „nie zawiera nazwy cudzego rekordu" łatwo przechodzą z niewłaściwego powodu: kolumny
opisowe mają `limit(20)`, więc losowa treść z fabryki i tak nie trafia do HTML-a w całości.
Wzorzec: `tests/Feature/OwnerPanelTest.php`, przypadki „Owner can not…".

---

## 5. Polityka odpowiada zasobowi Filamenta; model bez zasobu autoryzuje się przez rodzica

- **Niezmiennik:** plik w `app/Policies/` istnieje dla modelu, który ma **zarejestrowany zasób
  Filamenta**. Dziś dwadzieścia dwie polityki odpowiadają dwudziestu jeden zasobom z `app/Filament/Resources/`
  **plus zasobowi ról dostarczanemu przez Shielda** (stąd `RolePolicy` bez pliku w katalogu
  zasobów) — licznik zgadza się dopiero z tą dwudziestą drugą. Ostatnie zasoby to `PlatformDocumentResource`
  (zadanie 049), `PermitPurchaseResource` (zadanie 062) i `OrderResource` (zadanie 074 — tylko `/admin`, tylko odczyt:
  `OrderPolicy` pyta wyłącznie o `view_any:order` i `view:order`, a metody zapisu zwracają `false` bez pytania
  o uprawnienie, bo zamówienie żyje wyłącznie przez usługi; `OrderItem`, `Payment` i `PaymentEvent` autoryzują się
  przez zamówienie — szczegóły zamówienia z płatnościami pyta `view:order`, zadanie 075).
- **Model bez własnego zasobu autoryzuje się przez rodzica.** `SalePeriod` istnieje wyłącznie
  przez łowisko: edytuje się go `Repeaterem` na stronie ustawień, a dostępu pilnuje
  `FisheryPolicy` — kto może edytować łowisko, ten edytuje jego sezony.
- ⚠️ **Dlaczego nie „na wszelki wypadek własna polityka":** `shield:generate` wyprowadza
  uprawnienia z **zarejestrowanych zasobów**, a `ShieldPermissionNamesTest` skanuje
  `app/Policies/*.php` po literałach uprawnień i porównuje je z faktycznym wynikiem generatora.
  Polityka pytająca o `'view_any:sale_period'` nazwałaby uprawnienie, którego generator nigdy
  nie utworzy — i wywróciłaby ten test. To nie jest uproszczenie do posprzątania później, tylko
  jedyny spójny kształt przy dzisiejszej konfiguracji Shielda.
- **Co to znaczy dzisiaj, wprost:** kto może edytować łowisko, ten może zmienić jego sezony
  sprzedaży. Rozróżnienia uprawnień nie ma, dopóki ktoś go świadomie nie wprowadzi.
- **Droga wyjścia, gdy uprawnienia trzeba będzie zróżnicować** (np. pracownik łowiska zarządza
  stanowiskami, ale nie rusza sezonów i cen) — decyzja NIE jest jednokierunkowa:
  1. **Podstawowa:** dodać metodę do istniejącej polityki (`FisheryPolicy::updateSaleSettings()`)
     i wołać ją ze strony ustawień. Jeśli reguła daje się wyrazić bez **nowego literału
     uprawnienia** — rolą, istniejącym uprawnieniem, warunkiem na rekordzie — to cała robota:
     zero zmian w Shieldzie, `ShieldPermissionNamesTest` nietknięty.
  2. **Tylko gdy potrzebne jest nazwane uprawnienie Shielda** (żeby dało się je klikać przy roli):
     dopisać klucz do `custom_permissions` w `config/filament-shield.php` (dziś pusta tablica)
     i przegenerować. `shield:generate` tworzy uprawnienia **bez zasobu** —
     robi to `generateCustomPermissions()` wołane z `GenerateCommand`. Dopiero wtedy polityka
     może pytać o ten literał i nadal przechodzić test.
- ⚠️ **Test czerwienieje TYLKO od nowego literału uprawnienia**, nie od nowej metody w polityce.
  Sama metoda niczego nie wyzwala.
- **Dzisiejsze metody z tej drogi** (bez nowego literału): `FisheryPolicy::publish()` = reguła
  `update()` — kto edytuje łowisko, ten je publikuje i wycofuje z portalu; `FisheryPolicy::updateSlug()`
  = `is_admin` **i** `update()` — slug łowiska zmienia wyłącznie administrator (zadanie 030);
  `CompanyPolicy::managePaymentAccount()` — ta sama reguła dla akcji konta firmy w Tpay (zadanie 089).
  `CompanyPaymentAccount` autoryzuje się przez firmę.
- **`ReservationPolicy`** (zadanie 041) — wzorzec `AvailabilityBlockPolicy`: właściciel po organizacji łowiska
  (§8), admin po uprawnieniu Shielda. `update` obejmuje zmianę warunków, potwierdzenie, płatność, anulację
  i „do kontaktu". Rezerwacji się nie usuwa (historia), więc `delete` wymaga uprawnienia, którego rola
  `owner` nie ma. `FisheryAngler`, `ReservationSlot`, `ReservationTerms`, `ReservationServiceItem` polityk nie mają.
- **`PermitPurchasePolicy`** (zadanie 062) — ten sam wzorzec dla pozwoleń wędkarzy: właściciel po organizacji
  ŁOWISKA SPRZEDAŻY, admin po uprawnieniu Shielda (`*:permit_purchase`, wpis w `tests/TestCase.php`). `update` obejmuje
  potwierdzenie, anulację, zwrot i „do kontaktu"; `delete` wymaga uprawnienia, którego rola `owner` nie ma (historia).
  Zasób rejestruje jawnie `OwnerPanelProvider`. Strony łowiska bez własnej polityki — „Pozwolenia wędkarzy"
  (`ManageRelatedRecords`) i „Do kontaktu" (`ManageToContact`, `mount()` pyta `view` na łowisku) — autoryzują się przez
  `FisheryPolicy`; akcje na wierszach pytają `update` na rekordzie w `visible()` i w `action()`.
- **Wędkarze innych łowisk organizacji (zadanie 063, ADR-034)** — granicą widoczności wędkarzy jest organizacja
  łowiska, nie samo łowisko, ale wyłącznie przez `FisheryAngler::sharedWith()` i `sharedContact()` (bez notatek,
  rezerwacji, pozwoleń, zgód i nadpisanego telefonu innego łowiska; [`rezerwacje.md`](rezerwacje.md) §7). Id wędkarza
  z formularza sprawdza jedno miejsce — `OrganizationAnglers::selectable()` (relacja łowiska albo `sharedWith()` łowiska
  formularza). Usługa zapisu odrzuca relację spoza organizacji wyjątkiem, nie odmową. Zakładka „Z innych łowisk
  właściciela" na stronie „Wędkarze" ma własne zapytanie tabeli z tego zakresu, a jedyny zapis strony („Dodaj do
  łowiska") pyta `FisheryPolicy::update` w `visible()` i w `action()`.
- **Zawężenie widoczności bierze się z rodzica.** Strona ustawień jest stroną `FisheryResource`,
  więc wiązanie rekordu przechodzi przez `getEloquentQuery()` z `forCurrentUser()`, a
  `EditRecord::authorizeAccess()` pyta `FisheryPolicy::update()`. Cudze łowisko **nie istnieje**
  dla tej strony (404), nie „istnieje, ale zabronione".

---

## 6. Uwierzytelnianie: drugi składnik i logowanie społecznościowe

⚠️ **Drugi składnik ma licznik prób, nie tylko `throttle`.** Kod jest sześciocyfrowy i żyje
dziesięć minut, a sesja guarda `web` istnieje **już** w momencie wyzwania (Breeze uwierzytelnia
przed przekierowaniem na `/verify`) — więc bez licznika napastnik z samym hasłem przechodził
przez przestrzeń kodów w pętli. Obowiązują **obie** warstwy naraz i żadnej nie wolno zdjąć
pojedynczo:

1. `throttle` na `verify.store` **i** `verify.resend` (`routes/auth.php`) — bez tej drugiej
   wyczerpanie licznika obchodziło się przez zamówienie nowego kodu;
2. licznik nieudanych prób w `TwoFactorController` (`RateLimiter`, klucz per użytkownik), który
   po pięciu pudłach **unieważnia kod**, a nie tylko odracza kolejną próbę.

⚠️ **Adres klienta wyłącznie przez `$request->ip()` — i jest nim najprawszy wpis `X-Forwarded-For`**
([ADR-003, aktualizacja z 2026-10-31](../adr/ADR-003-zaufanie-do-proxy-i-maska-naglowkow.md), zadanie 055).
`bootstrap/app.php` ufa tylko bieżącemu peerowi (`trustProxies(at: ['REMOTE_ADDR'])`), bo front Google dokleja
prawdziwy adres na końcu nagłówka, a wpisy przed nim podaje klient. **Nie wracaj do `at: '*'`** — Laravel ufa wtedy
`0.0.0.0/0` i `ip()` zwraca pierwszy wpis, podrobiony. Nie czytaj nagłówka ręcznie. Zmiana ingressu (load
balancer, CDN) dokłada hop i wymaga przeglądu tej reguły.

⚠️ **Limit nieudanych logowań per KONTO** — [`AccountLoginThrottle`](../../app/Services/AccountLoginThrottle.php),
jedyny dom reguły, wołany z `LoginRequest` (portal) i `App\Filament\Pages\Auth\Login` (oba panele): 10 prób
na 15 minut ze wszystkich adresów IP, udane logowanie zeruje. Działa **obok** limitów per IP (portal: `e-mail|IP`,
panele: `rateLimit()` Filamenta), nie zamiast nich.
- **Klucz to konto dopasowane w bazie**, nie wpisany tekst — kolacja `utf8mb4_unicode_ci` loguje `ｊohn@…`
  i `jöhn@…` do wiersza `john@…`, więc klucz z tekstu dawał każdemu wariantowi świeży licznik. Adres bez konta
  dostaje hash i **ten sam komunikat** co konto zablokowane.
- Licznik rośnie **przed** próbą (`RateLimiter::hit()`), nie „sprawdź, potem zwiększ".
  ⚠️ **Próba odrzucona już limitem per IP NIE zużywa puli konta** — w portalu `ensureIsNotRateLimited()` stoi przed
  licznikiem konta, w panelu `Login::authenticate()` pomija licznik, gdy limit IP Filamenta jest wyczerpany. Bez tego
  jeden adres blokował cudze konto w minutę.
- ⚠️ **Świadomie przyjęty kompromis:** licznik rośnie także przed poprawnym hasłem i wtedy je blokuje, więc obcy, który
  zna adres e-mail, może zablokować konto (także administratora) 10 złymi hasłami co 15 minut — z co najmniej dwóch
  adresów, bo jeden wcześniej zatrzyma limit per IP. Wzór WorkSnapa: chwilowa niedostępność logowania jest tańsza niż
  nieograniczone zgadywanie hasła z wielu adresów. Gdyby blokowanie cudzych kont stało się realnym problemem,
  odpowiedzią jest osobna decyzja (np. CAPTCHA po progu), nie zdjęcie limitu.
- ⚠️ **Testy logowania panelu z innym adresem IP — prawdziwym żądaniem do endpointu Livewire**, nie przez
  `Livewire::test()`: nagłówki z `Livewire::withHeaders()` nie docierają do wywołań metod. Wzorzec:
  `panelLoginOverHttp()` w [`ForwardedForThrottleTest`](../../tests/Feature/ForwardedForThrottleTest.php).

⚠️ **Logowanie społecznościowe rozpoznaje konto najpierw po TOŻSAMOŚCI DOSTAWCY**
(`users.provider` + `users.provider_id`, **unikalny indeks**, jedno powiązanie na konto), a adres
e-mail służy wyłącznie **dowiązaniu** do konta, które dostawcy jeszcze nie ma
([ADR-019](../adr/ADR-019-dowiazanie-dostawcy-logowania-do-istniejacego-konta.md)).
`provider`, `provider_id` i `has_password` **nie są w `$fillable`** i mają tam nie trafić — to
powierzchnia mass-assignment; zapis wyłącznie przez `forceFill`. Kontroler:

- odrzuca payload bez `id` albo bez adresu;
- odrzuca `email_verified` różne od `true`, jeśli dostawca tę flagę podaje;
- **dowiązuje dostawcę do konta bez dostawcy o tym samym adresie** (bez rozróżniania wielkości
  liter), ale **wyłącznie przy JAWNYM `email_verified === true`**. ⚠️ Kolacja
  `utf8mb4_unicode_ci` ignoruje też **akcenty** (`josé@` = `jose@`), więc zapytanie jest tylko
  pierwszym sitem — adres musi się zgadzać **dokładnie** po `mb_strtolower`, inaczej odmowa;
  brak klucza (dostawca się nie wypowiada, np. Facebook) blokuje dowiązanie:
  - konto **zweryfikowane** → dostawca zapisany, hasło zostaje (konto hybrydowe);
  - konto **niezweryfikowane** → dostawca zapisany, weryfikacja ustawiona, hasło zastąpione losowym
    (`has_password = false`), komunikat na ekranie 2FA o ustawieniu hasła przez reset;
- odmawia, gdy adres ma już **innego** dostawcę;
- zapisuje dowiązanie w dzienniku zmian **z nazwą dostawcy, bez `provider_id`**;
- **nie nadaje żadnej roli** — nowe konto to konto wędkarza (zadanie 065);
- **nowe konto jest zweryfikowane wyłącznie przy JAWNYM `email_verified === true`** (Google podaje tę flagę jako
  wartość logiczną w `oauth2/v3/userinfo`). Dostawca milczący w tej sprawie (Facebook) daje konto z
  `email_verified_at = null` i standardowy mail weryfikacyjny (zdarzenie `Registered`) — jak rejestracja hasłem (R262).
  Flaga przechodzi przez sesję ekranu zgód (`emailVerified`); jej brak = konto niezweryfikowane.

⚠️ **Dowiązanie po adresie jest bezpieczne wyłącznie dzięki TRZEM warunkom naraz** (ADR-019):
jawne potwierdzenie adresu u dostawcy, `->emailVerification()` w **obu** panelach (konto
niezweryfikowane jest martwe dla swojego twórcy) i **2FA wysyłane na adres konta** (konto u dostawcy
na adres, do którego ktoś stracił skrzynkę, nie przejdzie drugiego kroku). **Zmiana kanału 2FA,
wyłączenie 2FA na tej ścieżce albo zdjęcie weryfikacji adresu z któregoś panelu wymaga ponownej oceny
ADR-019** — inaczej dowiązanie staje się przejęciem konta, także `is_admin`, bo konta administratorów
dowiązują się na tych samych zasadach.

- **`users.has_password` mówi, czy użytkownik ZNA hasło** — konto założone przez dostawcę ma hasło
  losowe (kolumna `password` jest NOT NULL). Jeden dom reguły: hak `saving` w `User` — zmiana
  `password` bez jawnego `has_password` ustawia `true` (reset, profil, administrator). Losowe hasło
  ustawia wyłącznie `SocialAuthController`, razem z `has_password = false`.

⚠️ **2FA obowiązuje na tej ścieżce tak samo jak przy haśle** — `TwoFactorMiddleware` nie wyłapie
braku, bo pusty kod traktuje jako „brak oczekującego wyzwania".

- **Dokąd po logowaniu — jedna reguła: `PanelHome::urlFor()`** (zadania 031, 065, 066). Pulpitu Breeze nie ma;
  po logowaniu hasłem, rejestracji, weryfikacji adresu, potwierdzeniu hasła, logowaniu Google i 2FA
  z ekranu Breeze konto z `is_admin` trafia do `/admin`, członek organizacji do `/owner`, pozostałe konta
  (wędkarze) na „Moje konto" w portalu, w języku konta. Ta sama kolejność wyznacza profil konta —
  `PanelHome::profileUrlFor()` (następca Breeze `/profile`, zadanie 066). Ścieżki startujące
  z paneli (`two_factor_source` = panel) wracają do swojego panelu jak dotąd. `redirect()->intended()`
  zostaje wszędzie, gdzie było. Nie wpisuj adresu panelu w kontrolerze — to drugi literał tej reguły.

- ⚠️ **Konto zakłada wyłącznie sam użytkownik — hasłem albo przez dostawcę logowania** (zadanie 049, ADR-024
  aktualizacja 2026-10-11). Nie ma ścieżki zakładającej konto „po cichu" z linku: potwierdzenie rezerwacji linkiem
  nie dotyka `users` (`AnglerLinking::confirmReservations()`), a połączenie relacji z istniejącym kontem wymaga
  **zalogowania na konto o adresie równym adresowi z prośby** (`AnglerLinking::link()`, porównanie dokładne po
  `mb_strtolower`). Link z maila nie jest kluczem do konta: zapis telefonu w profilu (ADR-024 pkt 5) jest możliwy
  wyłącznie w kroku połączenia, po zalogowaniu. Konto założone z linku hasłem (`registerAndLink()`) dostaje adres
  z prośby — nigdy z żądania — `email_verified_at` (kliknięcie zweryfikowało skrzynkę) i **żadnej roli**.
  Losowe hasło (`has_password = false`) ustawia wyłącznie `SocialAuthController` (pilnuje tego test
  w `AccountLinkingConsentsTest`).
- ⚠️ **Konto nie powstaje bez wymaganych dokumentów Fisherya** (049, ADR-028): `/register`, nowe konto przez
  Google i konto z linku łowiska pytają o obowiązujące wersje dokumentów **dla wędkarzy**
  (`ConsentRegistry::requiredPlatformDocuments()`), strona „Załóż konto łowiska" — o dokumenty **dla łowisk**
  (`requiredPlatformDocuments(PlatformAudience::Fishery)`, kontekst zgody `FisheryRegistration`, ADR-035).
  Panele nie mają rejestracji (zadanie 065). Przy Google dane od dostawcy czekają w sesji, a konto zakłada
  ekran zgód (`social.consents`) — także gdy nowy użytkownik kliknął Google na stronie logowania. Brak wersji
  obowiązującej = brak pola.
- ⚠️ **Strona łączenia konta ma middleware `two_factor`** — sesja z nieprzepisanym kodem 2FA nie połączy konta.
  Powrót po logowaniu na stronę łączenia: znacznik w sesji (`AnglerLinkSession`, hash tokenu), sprawdzany przez
  `PanelHome::redirectAfterSignIn()` i `TwoFactorController` (R2).
- ⚠️ **Wejście do panelu: `User::canAccessPanel()`** (zadanie 065) — `/admin`: `is_admin`; `/owner`: członkostwo
  w organizacji (`hasOrganization()`), także dla administratora; nieznany panel — odmowa. Sama rola `owner` panelu
  nie otwiera. Konto bez organizacji na `/owner` dostaje przekierowanie do portalu z komunikatem
  (`OwnerPanelAuthenticate`, `PanelHome::withoutFisheryAccess()`), a logowanie na `/owner/login` je przepuszcza
  (`Login::isUserAllowedToAccessPanel()`), żeby nie dostało mylącego „nieprawidłowe dane". `/admin/login` zostaje
  ścisłe. Reguła dostępu zostaje w `canAccessPanel()` — middleware zmienia tylko odpowiedź na odmowę.
- **Konto łowiska zakłada** strona „Załóż konto łowiska" (`FisheryRegistrationController`, `FisheryAccountRegistration`
  — gość albo zalogowane konto wędkarza, które zachowuje relacje z łowiskami) albo administrator akcją „Nadaj dostęp
  do panelu łowiska" w `UserResource` (`update` na koncie). Obie drogi przez `OrganizationProvisioner::forOwner()`.
  `FisheryAccountRegistration::grant()` blokuje wiersz konta i dopiero pod blokadą sprawdza, czy konto ma organizację
  — dwa równoległe żądania nie zakładają dwóch organizacji ani dwóch kompletów zgód.

- ⚠️ **Token prośby o powiązanie jest związany z adresem z chwili wysyłki** (`fishery_anglers.link_email`,
  zadanie 047 D2): link działa tylko, gdy adres relacji (efektywny) jest wciąż tym, na który poszedł mail.
  Zmiana adresu przez operatora dodatkowo zeruje token i cofa relację do `Unlinked`. `AnglerLinking::confirm()`
  sprawdza token, ważność i adres PONOWNIE na zablokowanym wierszu (D3) — „To nie ja" wysłane równolegle albo
  poprawka adresu wygrywa z potwierdzeniem. Kolumna jest ukryta (`$hidden`) i nie trafia do dziennika.
  Te same warunki pod blokadą sprawdza połączenie z kontem (`link()`, `registerAndLink()`).
- ⚠️ **Połączenie z konta bez tokenu (zadanie 067) wymaga ZWERYFIKOWANEGO adresu konta** (weryfikacja przez Google
  wystarcza) i adresu relacji równego mu DOKŁADNIE — `AnglerLinkProposals::stillProposed()` porównuje
  `given_email_normalized` z `mb_strtolower(users.email)` w PHP, bo zapytanie pod kolacją `utf8mb4_unicode_ci` zrównuje
  `josé@` z `jose@`. Bez weryfikacji ktoś, kto założył konto na cudzy adres, zobaczyłby łowiska tej osoby — dlatego
  propozycje i ich trasy (`verified`) są dla konta niezweryfikowanego puste, a zapis sprawdza warunek ponownie pod
  blokadą wiersza relacji. Relacja połączona z kontem (`user_id`) nie jest proponowana nigdy.

Zadania źródłowe: 012, 028, 043, 047, 049, 055; security-review 2026-09-20.

---

## 7. Szablony i dokumenty łowiska (zadanie 021)

- **`DocumentTemplatePolicy`** odpowiada zasobowi szablonów w `/admin`. ⚠️ **Rola `owner` dostaje
  wyłącznie `view_any:document_template` i `view:document_template`** (lista przy nowej wersji
  i podgląd); tworzenie, edycja i usuwanie zostają przy administratorze.
  ⚠️ `provisionRole()` ustawia uprawnienia tylko roli, której nie ma (§4 — „Rola nadawana z członkostwem, uprawnienia
  definiowane osobno"), więc istniejącej roli `owner` dokłada je migracja przez
  `OwnerRoleProvisioner::grantDocumentTemplateReading()` — bez ruszania pozostałych uprawnień.
  Kolejne uprawnienie dla istniejącej roli idzie tą samą drogą, nie przez `syncPermissions()`.
- **`Document` nie ma polityki** — nie ma zasobu (§5). Stronę „Dokumenty" i każdą jej akcję
  autoryzuje `FisheryPolicy::update()`, podgląd szablonu — `FisheryPolicy::view()` plus
  `DocumentTemplatePolicy::viewAny()`. Nienaruszalność wersji to reguła **danych**, nie dostępu —
  pilnuje jej model, także wobec administratora.
- **Dokumenty Fisherya to osobna klasa `PlatformDocument`** (ta sama tabela, zakres `fishery_id IS NULL`,
  zadanie 049) — po to, żeby zasób `/admin` miał własną politykę (`PlatformDocumentPolicy`, uprawnienia
  `*:platform_document`) bez nadawania polityki `Document`. ⚠️ Polityka na `Document` objęłaby też akcje strony
  „Dokumenty" łowiska i odebrałaby je roli `owner` — nie dodawaj jej. Rola `owner` uprawnień dokumentów Fisherya
  nie dostaje.

---

## 8. Właścicielem łowisk i firm jest organizacja (zadania 054, 056; ADR-030)

- **Właścicielem jest `Organization`, nie konto.** Łowisko i firma mają `organization_id` (NOT NULL); kolumn
  `user_id` w `fisheries` i `companies` nie ma. Konto należy do organizacji przez członkostwo (`organization_user`,
  rola — dziś tylko `Organization::ROLE_OWNER`). Organizacja nie ma nazwy, ekranu ani polityki (§5).
- ⚠️ **Jeden dom pytania „czy konto ma dostęp do rekordu": `User::organizationIds()`** i oparte na nim
  `User::belongsToOrganization()`. Korzystają z nich wyłącznie polityki, `FisheryAccess` (przez `forCurrentUser()`)
  i zakresy `forCurrentUser()` w `Fishery`/`Company`. Nie porównuj w nowym kodzie konta z rekordem inaczej.
  - Odpowiedź to **zbiór** organizacji (`whereIn`), nie „jedna organizacja konta" — konto będzie należeć do kilku
    i przełączać się między nimi. Zawężenie do organizacji bieżącej, gdy dojdzie przełącznik, zmienia tę metodę,
    nie klucze ani polityki. W bazie unikalna jest tylko para (`organization_id`, `user_id`).
  - Wynik jest pamiętany na instancji `User` (polityka pyta o każdy wiersz tabeli). Kod zakładający członkostwo
    woła `forgetOrganizationIds()` — robi to `OrganizationProvisioner`.
- **Rola członkostwa i rola Shielda `owner` to dwa pojęcia**: Shield mówi, co wolno robić w panelu, członkostwo —
  czyje dane **i czy konto w ogóle wchodzi do `/owner`** (zadanie 065). Polityka zasobu właściciela sprawdza oba:
  `hasRole('owner')` **i** organizację rekordu. Rolę nadaje wyłącznie założenie członkostwa (§4, „Rola nadawana
  z członkostwem").
- **Organizację wyznacza i zakłada wyłącznie `OrganizationProvisioner::forOwner()`** — jedyne miejsce, które zakłada
  „konto ma najwyżej jedną organizację". Firmie przypisuje ją `CompanyResource::assignOrganization()` (oba panele
  i gałąź „nowa firma" kreatora): poza panelem admina — organizacja zalogowanego (pyta `! isAdminPanel()`), w `/admin`
  — organizacja konta z pola „Owner" ([`panel-admina.md`](panel-admina.md) §12). `organization_id` przysłane
  w danych formularza jest odrzucane.
- ⚠️ **`fisheries.organization_id` = `companies.organization_id` firmy łowiska.** Kolumnę liczy hak `saving`
  w `Fishery::booted()` z firmy odczytanej z bazy po `company_id`. **Nie ustawiaj `organization_id` łowiska
  ręcznie** — zostanie nadpisany, a wartość przysłana z formularza nie ma wpływu na wynik.
- **Zmiana organizacji firmy przepina jej łowiska**, także usunięte miękko — hak `updated` w `Company::booted()`.
- Łowisko bez firmy (`company_id = NULL`, `set null` po usunięciu firmy) zachowuje dotychczasową organizację.
- ⚠️ **Po tej regule `company_id` łowiska decyduje o właścicielu.** W panelu właściciela wybór firmy musi zostać
  zawężony do firm zalogowanego operatora (`FisheryResource::companyField()`) — podmiana `company_id` na cudzą
  firmę oddawałaby łowisko obcej organizacji. Pilnuje tego `FisheryOwnershipTest` — w kreatorze i w edycji
  łowiska w panelu właściciela.
  ⚠️ Zawężenie działa jako walidacja tylko dlatego, że pole ma `options()` — Filament dokłada wtedy regułę `in`
  (sprawdzone w `Select::getInValidationRuleValues()`). Przeróbka na `searchable()` z `getSearchResultsUsing()` bez
  `options()` tę regułę zdejmuje: wtedy dopisz jawną walidację przynależności firmy do zalogowanego (tak robi pole
  „Owner" firmy w `/admin`).
- Fabryki trzymają tę samą spójność: `Company::factory()->forUser($user)` i `Fishery::factory()->forUser($user)`
  dają rekordy w organizacji konta (przez `OrganizationProvisioner`); domyślnie — w organizacji nowego konta.
  Testy dostępu: `OrganizationAccessTest`, `FisheryOwnershipTest`.

## 9. Zdjęcia wędkarzy — wyłącznie autoryzowany odczyt (zadanie 072, R94)

- Plik na dysku prywatnym bez publicznego adresu ([`integracje.md`](integracje.md) §4); jedyna droga —
  `AnglerPhotoController`: własne zdjęcie konta (`portal.account.details.{język}.photo`), zdjęcie wędkarza w panelu
  (`angler-photos.angler`: `FisheryPolicy::view` łowiska relacji **i** `AnglerDataSharing::visibleValue()` — relacja
  `linked` z udostępnionym polem), kopia przy pozwoleniu (`angler-photos.permit`: `PermitPurchasePolicy::viewHolderData`
  — łowisko z zamrożonego zakresu). ⚠️ W każdym innym przypadku **404**, nie 403; reguła w usłudze i polityce, nie
  w widoku. Pilnuje `AnglerAdditionalDataTest` (także bezpośredni adres pliku).
