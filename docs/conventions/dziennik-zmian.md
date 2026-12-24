# Konwencje: dziennik zmian (activity log)

Obowiązuje przy zmianach w modelach z traitem `LogsActivity`
(`Spatie\Activitylog\Models\Concerns\LogsActivity`) i w `config/activitylog.php`.

Zadania źródłowe: 010, 020, 021, 039, 054, 056, 057, 072.

---

## 1. `getActivitylogOptions()` zostaje obowiązkowe, mimo że pakiet mówi inaczej

- **Każdy model z traitem `LogsActivity` musi implementować `getActivitylogOptions()`
  zwracające `LogOptions::defaults()->logOnly($this->fillable)`.** Od `spatie/laravel-activitylog`
  5.x ta metoda jest formalnie **opcjonalna** — bez niej pakiet i tak loguje zdarzenie
  (`created`/`updated`/`deleted`), tylko **bez śledzenia zmian atrybutów**.
- ⚠️ **Nie usuwaj tej metody „bo w v5 jest opcjonalna".** Skutek jest cichy: dziennik dalej
  zapisuje wiersze, tylko puste — `attribute_changes` zostaje `null`. Żaden test standardowy tego
  nie złapie, bo aplikacja nie rzuca błędu. Pilnuje tego wyłącznie
  [`tests/Feature/ActivityLoggingTest.php`](../../tests/Feature/ActivityLoggingTest.php),
  który sprawdza **treść** wpisu (`attribute_changes['old']`/`['attributes']`), nie sam fakt jego
  istnienia.
- **Przestrzenie nazw v5**: `Spatie\Activitylog\Models\Concerns\LogsActivity` (nie `Traits\…`)
  i `Spatie\Activitylog\Support\LogOptions` (nie bez `Support\`). Zmiana z v4 była mechaniczna,
  ale łatwa do przeoczenia przy dopisywaniu traita do nowego modelu przez kopiowanie starego kodu
  ze starej dokumentacji/przykładu.

## 2. Migracje dziennika nie czytają konfiguracji pakietu

- **Tabela dziennika to na sztywno `activity_log`, bez pośrednictwa
  `config('activitylog.table_name')`.** Klucze `table_name` i `database_connection` **nie
  istnieją** w `config/activitylog.php` od zadania 010 — v5 sam ich już nie czyta (własny model
  `Activity` ma `protected $table = 'activity_log'` zaszyte w kodzie pakietu), a stare migracje
  tego projektu zostały przepisane analogicznie (literał zamiast `config()`).
- ⚠️ **Nie publikuj migracji z pakietu** (`vendor:publish --tag=activitylog-migrations`). v5
  dostarcza jedną skonsolidowaną migrację zakładającą tabelę od zera — w tym projekcie tabela już
  istnieje z własną historią migracji; publikacja próbowałaby założyć ją drugi raz.
- **Transformacja danych między formatami schematu ma mieszkać w klasie w `app/`, nie w ciele
  migracji.** Wzorzec: [`app/Services/ActivityLogSchemaMigrator.php`](../../app/Services/ActivityLogSchemaMigrator.php),
  wołany z migracji, testowany bezpośrednio w
  [`tests/Unit/ActivityLogSchemaMigratorTest.php`](../../tests/Unit/ActivityLogSchemaMigratorTest.php).
  Powód: `RefreshDatabase` uruchamia migracje w `setUp()`, więc logiki zaszytej w ciele migracji
  nie da się przetestować na zasianych danych — test zawsze startuje po tym, jak migracja już
  przeszła.

## 3. Zakres logowania

- **`logOnly($this->fillable)` obejmuje wszystkie pola wypełnialne modelu**, bez wykluczeń —
  to świadomie zachowany zakres z czasów 4.x, nie nowa decyzja tego zadania. Obejmuje też pola
  z danymi osobowymi (np. `User.phone`).
  ⚠️ **Zawężenie zakresu (`config('activitylog.default_except_attributes')` albo
  `logExcept()` per model) to osobna decyzja produktowa, celowo poza tym zadaniem** — nie
  wprowadzaj jej przy okazji niepowiązanej zmiany w modelu.

## 4. Relacje wiele-do-wielu nie logują się same

- ⚠️ **`LogsActivity` widzi wyłącznie kolumny modelu** — `sync()`/`attach()`/`detach()` na relacji
  wiele-do-wielu nie zostawiają żadnego wpisu. Gdy zmiana relacji ma być w dzienniku, zapis
  robi to **jawnie**, w tym samym miejscu co zapis relacji:
  `activity()->performedOn($model)->event('updated')->withChanges(['old' => [...], 'attributes' => [...]])`.
  Format `old`/`attributes` jest ten sam co we wpisach automatycznych, więc czyta się je jednakowo.
  Wzorce: wymagane cechy usługi (`AdditionalServiceSync::syncRequiredAttributes()`), odpięcie
  usługi przy zmianie zasięgu (`AdditionalService::dropPins()`) oraz przypięcie i odpięcie akcją
  zbiorczą (`AdditionalServiceSync::pin()`/`unpin()` — wpis na stanowisku, tylko przy zmianie),
  zadanie 020; zakres łowisk pozwolenia długookresowego (`LongTermPermitScope::sync()` — wpis `updated`
  na pozwoleniu pod kluczem `fisheries`, lista ID z łowiskami usuniętymi miękko, tylko przy zmianie; zadanie 057);
  wymóg pozwolenia stanowiska (`PositionPermitRequirement` — wpis `updated` na stanowisku pod kluczem
  `required_permits`, posortowana lista ID wymogu obowiązującego, z formularza i z akcji zbiorczych, tylko przy zmianie;
  zadanie 058); wymóg pozwolenia usługi (`AdditionalServiceSync::syncRequiredPermits()` — wpis `updated` na usłudze
  pod kluczem `required_permit_ids`, ten sam kształt; zadanie 059).
- Kolumny pozwolenia długookresowego (`name`, `is_for_child`, `organization_id`, limity rezerwacji
  `max_active_reservations`/`max_nights_per_month` i pozostałe z `$fillable`) logują się automatycznie.
- **Nowe modele z danymi operatora dostają `LogsActivity`** z `getActivitylogOptions()` wg §1 —
  tak jest przy `Document` i `DocumentTemplate` (zadanie 021): dziennik pokazuje, kto zapisał wersję
  dokumentu. Wariant językowy wersji (`DocumentTranslation`, zadanie 049) — tak samo.
- **Rejestr zgód (`consent_events`) NIE ma `LogsActivity`** — sam jest dziennikiem: tylko dopisywanie, edycja
  i usunięcie rzucają wyjątek (ADR-028). Preferencje powiadomień (`notification_preferences`) to stan bieżący bez
  historii — świadomie (to nie zgoda).

- **Konto firmy w Tpay (`CompanyPaymentAccount`, zadanie 089)** loguje zmiany stanu (`logOnlyDirty`). Kolumny sprawdzeń,
  prób i przypomnień są celowo poza `$fillable` — inaczej cogodzinna komenda zaśmiecałaby dziennik.

## 5. Zdjęcia łowiska (medialibrary)

- **Zdjęcia łowiska mieszkają w tabeli `media`, nie w kolumnach `Fishery`**, więc `LogsActivity` łowiska ich
  nie widzi (zadanie 036). Dodanie i usunięcie zdjęcia zapisuje jawnie `FisheryMediaActivity` na łowisku,
  w formacie `old`/`attributes` z nazwą kolekcji jako kluczem (`gallery`, `map`) — wywoływane z
  `MediaHasBeenAddedEvent` i zdarzenia `deleted` modelu `Media` (`AppServiceProvider`). Zmiana kolejności
  się nie loguje: zmienia układ, nie treść.

## 6. Kanał `reservations` — trwały

- **Rezerwacje, ich warunki i relacje z wędkarzami logują się w osobnym kanale `reservations`**
  (`Reservation::LOG_NAME`, `useLogName()` w `getActivitylogOptions()` modeli `Reservation`,
  `ReservationTerms`, `FisheryAngler`, a od zadania 062 także `PermitPurchase`) — zadanie 039, ADR-026 pkt 4.
  `organization_angler_id` relacji jest wypełnialne, więc przepięcie osoby (scalenie przy połączeniu z kontem, zmiana
  organizacji łowiska — zadanie 063) zapisuje się przez model i trafia do wpisu relacji. Sama osoba
  (`OrganizationAngler`, klucz bez danych) dziennika nie ma.
  Zdarzenia przepływów wędkarza na relacji (połączenie z linku i z konta, „To nie ja”, „To nie moje” — `link_rejected`,
  zadanie 067) zapisują się jako jawne wpisy `activity()->event()`; kolumny tokenów i `link_rejected_at` nie są
  wypełnialne, więc same w sobie wpisów nie dają.
  Pozwolenie wędkarza loguje wypełnialne kolumny (`logOnlyDirty`, bez pustych wpisów); zamrożony zakres
  (`permit_purchase_fishery`) zapisuje się raz, przy wpisie, więc nie ma osobnego wpisu relacji. Jawna zmiana warunków
  (`ReservationBooking::rebook()`) dokłada wpis `terms_changed` z powodem w `properties`.
- **Dane dodatkowe (zadanie 072):** udostępnienie pól łowisku przy połączeniu to jawny wpis `additional_data_shared`
  na relacji z listą pól w `properties` (kolumny `*_shared_at` nie są wypełnialne); poprawka numeru karty w kopii przy
  pozwoleniu (`holder_card_number`, wypełnialna) to zwykły wpis `updated` pozwolenia. Dane konta (`AnglerProfile`)
  logują się w kanale domyślnym (`logOnlyDirty`) — numer, ścieżka pliku i moment zmiany zdjęcia, **nigdy treść zdjęcia**.
- ⚠️ **Kanał nie podlega czyszczeniu.** `activitylog:clean` idzie przez
  `App\Actions\CleanActivityLogKeepingRetained` (`config/activitylog.php`, `actions.clean_log`), który
  pomija `CleanActivityLogKeepingRetained::RETAINED_LOGS` — także przy jawnym `activitylog:clean reservations`.
  Warunki rezerwacji nie mają tabeli wersji; ich historię niesie wyłącznie ten kanał. Nie przywracaj
  akcji pakietu w konfiguracji.
- **Zamówienia zakupu online logują się w osobnym kanale `orders`** (`Order::LOG_NAME`; `Order` i `OrderItem`,
  wypełnialne kolumny, `logOnlyDirty`) — zadanie 074. Kanał jest na liście `RETAINED_LOGS`, więc tak samo nie podlega
  czyszczeniu: wygasłe, porzucone i nieudane zamówienia zostają wyłącznie tu i na liście admina.
- Sloty i egzemplarze usług (`ReservationSlot`, `ReservationServiceItem`) **nie** mają dziennika — są czystą
  zajętością, a historię niesie rezerwacja. Tokeny (`link_token_hash`, `manage_token_hash` rezerwacji
  i pozwolenia) nie są wypełnialne, więc nie trafiają do wpisów.

## 7. Właściciel i „kto wprowadził" łowisko i firmę (zadania 054, 056)

- **Własność to `organization_id`** łowiska i firmy — kolumna jest w `$fillable`, więc każda jej zmiana trafia do
  dziennika rekordu (`old`/`attributes`). Członkostwo w organizacji (`organization_user`) dziennika nie ma.
- **Kolumny „kto wprowadził” nie ma.** Autora odtwarza się z dziennika: `causer` wpisu `created` danego rekordu.
- ⚠️ **Przepięcie łowisk przy zmianie organizacji firmy idzie przez `save()` na każdym łowisku**
  (`Company::booted()`), nie masowym `UPDATE` — inaczej zmiana `organization_id` łowiska nie trafiłaby do dziennika.
