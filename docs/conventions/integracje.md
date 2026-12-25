# Konwencje: integracje zewnętrzne

Obowiązuje przy zmianach w `app/Services/CSOService.php`, `app/Rules/IbanValidation.php`, `app/Services/AnglerPhotos.php`,
`app/Services/SharedFormComponents.php`, `app/Services/Payments/Accounts/**`, `app/Mail/**`, `resources/views/emails/**` i `resources/views/components/mail/**`.

Zadania źródłowe: 001, 012, 013, 040, 066, 072, 078, 089.

⚠️ **Granica między integracją a formularzem.** `CSOService` odpytuje rejestr GUS i **nie zna
Filamenta**. `SharedFormComponents::fetchDataFromCSO()` jest klejem formularza: przyjmuje
`Get`/`Set`, waliduje wejście, ustawia stan i komunikaty. Nie przenoś tej drugiej do
`CSOService` — nazwa kusi, ale wciągnęłaby zależność od Filamenta do klasy integracyjnej.

⚠️ **`app/Helpers/` nie istnieje od zadania 013.** Dawny `Helper` został rozbity na klasy
w `app/Services/`: `FisheryAccess` (bramki dostępu), `FisheryNavigation` (adresy i okruszki),
`SharedFormComponents` (pola formularzy), `DictionaryOptions` (listy słownikowe),
`AdditionalServiceSync`, `OwnerRoleProvisioner`. Bramki opisuje
[`autoryzacja.md`](autoryzacja.md) §4, adresy sekcji — [`panel-wlasciciela.md`](panel-wlasciciela.md) §2.

---

## 1. Konfiguracja tylko przez `config()`

- **Kod w `app/` czyta ustawienia wyłącznie przez `config()`, nigdy przez `env()`.** `env()`
  wolno wywoływać jedynie wewnątrz plików `config/**`. Powód: `php artisan config:cache` —
  standardowy krok obrazu produkcyjnego — przestaje ładować `.env` po zbudowaniu pamięci
  podręcznej konfiguracji, a `env()` wywołane poza `config/` zaczyna po cichu zwracać `null`.
- Klucz rejestru GUS: `config('services.cso.key')` (`CSOService::fetchAddress()`).
- Adres administratora: `config('app.admin_email')` (`SharedFormComponents::fetchDataFromCSO()`).
- **Nazwy zmiennych środowiskowych zapisujemy w całości WIELKIMI literami** (`CSO_KEY`,
  `ADMIN_EMAIL`) — konwencja obowiązująca w całym `.env`; wcześniejsze `CSO_Key` było wyjątkiem
  i zostało wyrównane. Zmiana nazwy zmiennej wymaga korekty w `.env`, `.env.example` **oraz**
  w konfiguracji wdrożenia (sekrety w GCP).
- ⚠️ **Strażnikiem tej reguły jest test `tests/Unit/NoEnvInAppTest.php`**, nie statyczna analiza —
  skanuje katalog `app/` w poszukiwaniu wywołania `env(`. Nie dziedziczy po `Tests\TestCase`
  (nie potrzebuje aplikacji ani bazy). Nie wracaj do wprowadzania PHPStan/Larastan tylko po to,
  by zdublować to, co już egzekwuje ten test — to osobna decyzja z własnym kosztem
  (nowa zależność w `composer.json`, poziom ścisłości, komenda w workflow).

---

## 2. Maile — wyłącznie przez wspólny layout i komponenty

Zadanie źródłowe: 040.

- **Każda wiadomość aplikacji dziedziczy z [`App\Mail\PortalMailable`](../../app/Mail/PortalMailable.php)**
  i ma DWA widoki: HTML na komponentach `x-mail.*` (`resources/views/components/mail/`: `layout`, `button`,
  `notice`, `details`, `fishery-message`, `text`) oraz wariant tekstowy na `emails.text.layout`. Klasa bazowa
  daje temat z prefiksem marki („Fisherya · nazwa łowiska — temat"), multipart, nagłówek `X-Fisherya-Mail`
  z kluczem wiadomości i język odbiorcy (jeden z `PortalRoutes::LOCALES`, inaczej bieżący).
- ⚠️ **Kolory i czcionka mają jeden dom — `App\Mail\MailTheme`** (tokeny „Głębi" z `portal.css` przepisane jako
  literały, bo poczta nie czyta arkuszy ani zmiennych CSS). Styl wpisany w widok wiadomości albo nowy kolor
  w komponencie to drugi dom tej samej stałej. Komponenty piszą style **inline**, tabelami, bez Flexboxa,
  Grida i klas Tailwinda.
- **Powiadomienia też idą przez layout:** `VerifyEmail::toMailUsing()` (`AppServiceProvider`) i
  `SendTwoFactorCode::toMail()` zwracają `PortalMailable` z `->to(...)`, nie `MailMessage` — domyślny szablon
  Laravela nie jest używany.
- **Tekst operatora w mailu** (komunikat łowiska) wyłącznie przez `x-mail.fishery-message` — escapuje treść
  i zachowuje akapity. Wariant tekstowy wypisuje wartości bez escapowania (`{!! !!}`), bo to czysty tekst.
- **Logo i linki z `config('app.url')`**, nie z żądania — mail czyta się poza aplikacją (`MailTheme::logoUrl()`).
- **Nowa wiadomość → wpis w [`App\Mail\MailPreviews`](../../app/Mail/MailPreviews.php)** z danymi przykładowymi
  bez zapisu w bazie. Podgląd: `/dev/mail-preview` (HTML i `…/text`), wyłącznie w `local` i `testing` — trasa
  nie istnieje gdzie indziej, a kontroler sprawdza środowisko drugi raz. `MailTemplateTest` renderuje oba
  warianty każdej wiadomości z rejestru.

Przykład nowej wiadomości:

```php
class ReservationCancelledMail extends PortalMailable
{
    public function __construct(Fishery $fishery, public readonly Reservation $reservation, ?string $locale = null)
    {
        parent::__construct($fishery, $locale);
    }

    public static function key(): string { return 'reservation-cancelled'; }
    protected function subjectLine(): string { return __('Your reservation was cancelled'); }
    protected function htmlView(): string { return 'emails.reservation-cancelled'; }
    protected function textView(): string { return 'emails.reservation-cancelled-text'; }
}
```

```blade
<x-mail.layout :title="$subjectLine" :fishery="$fishery" :reason="$reason">
    <x-mail.text>{{ __('...') }}</x-mail.text>
    <x-mail.details :rows="[__('Position') => $reservation->position->name]" />
    <x-mail.button :href="$url">{{ __('...') }}</x-mail.button>
</x-mail.layout>
```

- **Wiadomość OD portalu DO łowiska** („To nie moje” — `AnglerLinkRejectedMail`, zadanie 067; „Nowa sprzedaż online” —
  `OrderSoldMail`, zadanie 078) nie przekazuje
  łowiska do layoutu (`parent::__construct(null, …)`): ramka „Wiadomość od łowiska” i stopka „kontakt do łowiska” są dla
  wędkarza. Nazwa łowiska idzie w treści i temacie. Adresat — e-mail z sekcji „Kontakt” łowiska (`fisheries.email`);
  brak adresu = brak maila (stan i tak widać w panelu), błąd wysyłki tylko `report()`, bez cofania zapisu. Język —
  domyślny portalu (adresat nie ma konta z językiem). Link do panelu — `FisheryResource::getUrl(…, panel: 'owner')`.

- **Pozycje zamówienia z kwotami** — komponent `x-mail.lines`; odnośnik w treści — `x-mail.link` (kolor z `MailTheme`).
  Maile zakupu online (`OrderPaidMail`, `OrderSoldMail`) — [`zakup-online.md`](zakup-online.md) §9.

⚠️ **Nie nazywaj danych widoku maila `$message`.** Laravel wstrzykuje pod tą nazwą obiekt
`Illuminate\Mail\Message` i nadpisuje nią zmienną z `viewData()` — widok dostaje obiekt zamiast tekstu
(błąd `htmlspecialchars()` dopiero przy renderze w wysyłce). Komunikat łowiska to `fisheryMessage`.

## 3. Język wiadomości — język konta odbiorcy

Zadanie źródłowe: 066 (R4).

- **Odbiorca z kontem dostaje wiadomość w języku konta** (`users.locale`, `pl`/`en`; `null` = brak wyboru).
  `User` implementuje `HasLocalePreference`, więc powiadomienia przez `$user->notify()` (kod 2FA, weryfikacja adresu)
  biorą język konta same — `PortalMailable` bez jawnego języka czyta język bieżący, który Laravel ustawia na czas
  budowy powiadomienia.
- ⚠️ **Maile z rekordu łowiska (rezerwacje, pozwolenia) biorą język z jednego miejsca — `MailLocale::forAngler()`**:
  relacja `linked` → język konta (bez wyboru — domyślny portalu); relacja niepołączona (sam adres podany łowisku)
  → język domyślny portalu, bo języka takiego odbiorcy nie znamy, a dane wpisuje operator pracujący we własnym
  języku. Ten sam język mają linki w wiadomości (strony pod tokenem). Nie przekazuj `PortalRoutes::DEFAULT_LOCALE`
  wprost w nowym miejscu wysyłki do wędkarza.
- **Mail wysyłany wprost do KONTA** (potwierdzenie zakupu online, zadanie 078; „hasło zmienione/ustawione” —
  `PasswordChangedMail`, R265) bierze język z `MailLocale::forUser()` — ta sama reguła: język konta, bez wyboru →
  domyślny portalu.
- Język konta zmienia wyłącznie profil (portal albo panel). Język interfejsu paneli to osobny przełącznik.

## 4. Zdjęcia wędkarzy — prywatny magazyn (zadanie 072)

- **Dysk jawnie prywatny, ten sam co oryginały zdjęć łowisk** — `AnglerPhotos::disk()` = `media-library.disk_name`
  (lokalnie `local`, w chmurze `gcs-private`, R92). Nie dysk domyślny (lokalnie `public`) i bez nowej zmiennej
  środowiskowej — ochronę przed dyskiem instancji daje już `AppServiceProvider::assertUploadDiskIsSafe()`.
- **Zdjęcie konta** (`angler-photos/`) i **osobna kopia przy pozwoleniu** (`permit-photos/`) pod losową nazwą (UUID),
  bez danych wędkarza w ścieżce. Zmiana zdjęcia usuwa stary plik po zapisie.
- **Format (R93):** JPG, PNG, WebP do 5 MB (`AnglerPhotos::rules()`), typ sprawdzany ponownie z treści pliku
  i **przekodowanie tym samym oczyszczaczem co zdjęcia łowisk** (`FisheryImages::sanitizeOriginal()`: obrót wg EXIF,
  najwyżej 2560 px, bez metadanych). HEIC pomijamy (iOS konwertuje sam).
- Odczyt wyłącznie przez trasę z autoryzacją ([`autoryzacja.md`](autoryzacja.md) §9), odpowiedź `private, no-store`
  i `nosniff`. ⚠️ Podstawa i okres przechowywania — TODO-3 (prawnik); usunięcie konta kasuje wiersz danych, plików
  jeszcze nie sprząta.

## 5. Tpay — konta sprzedawców (zadanie 089, ADR-041)

- **„Czy firma jest zweryfikowana" ma jeden dom: `CompanyVerification`.** `allows()` pyta publikacja, sprzedaż online
  i przepięcie firmy; `active()` — czy firmy są zgłaszane. Nie czytaj stanu konta wprost, żeby coś odblokować.

  | Dostęp do API kont (`TPAY_*`) | Płatności | Zgłoszenia | Warunek weryfikacji |
  |---|---|---|---|
  | komplet | dowolne, także demo | działają | obowiązuje |
  | brak | demo | nie wychodzą | uznany za spełniony |
  | brak | wyłączone albo operator | nie wychodzą | obowiązuje — publikacja zablokowana |

- **Stan konta zmienia wyłącznie `CompanyPaymentAccounts`.** Wiersz `company_payment_accounts` powstaje na każde
  zgłoszenie; bieżący ma najwyższy `sequence`, starsze to historia odbiorców wpłat.
- ⚠️ **Odpowiedź Tpay o koncie zawiera PESEL, dokumenty i numer rachunku.** `TpayAccounts` wypuszcza tylko identyfikator,
  NIP, e-mail i stan. Nie zapisuj ani nie loguj treści odpowiedzi i nie używaj `Response::throw()` — wkleja ją do komunikatu
  wyjątku. Błędy niosą krok i kod HTTP (`MerchantApiException`).
  Zgłoszenia do Flare niosą też argumenty wywołań, więc parametr z treścią odpowiedzi, NIP-em albo e-mailem dostaje
  `#[SensitiveParameter]`, a KAŻDY wyjątek klienta HTTP jest zamieniany na `MerchantApiException` bez wyjątku źródłowego —
  jego ślad ma sekret klienta.
- ⚠️ **API nie ma klucza idempotencji.** Każde zgłoszenie najpierw szuka konta po NIP, a lista o nieznanym kształcie to
  błąd, nie „brak kont" — inaczej powstałoby drugie konto. Także lista bez liczby stron.
- ⚠️ **Zgłoszenie wychodzi po zatwierdzeniu zapisu**, dlatego strony zakładające firmę mają transakcję
  (trait `WritesInTransaction`; sama flaga Filamenta zostawia odczyty sprzed blokady). Wynik zapisuje się pod blokadą wiersza firmy i tylko, gdy w trakcie nie
  zmienił się NIP i nikt nie przypiął konta. O awarii operatora świadczą trzy błędy z rzędu, nie jeden.
- **Odmowa zdejmuje ślad wyłącznie własnej próby.** Wcześniejsza, o nieznanym wyniku, nadal blokuje NIP i usunięcie firmy.
- ⚠️ **Zgodność samego NIP nie wystarcza do przypięcia konta** — NIP jest jawny. System przypina sam tylko przy zgodnym
  NIP i e-mailu zgłoszenia, gdy konto nie należy do żadnej firmy; resztę rozstrzyga administrator.
- **Znaczenie `verificationStatus` ma jedno miejsce: `config('services.tpay.account_statuses')`.** Dziś znana jest tylko
  wartość `0`. Wartość spoza listy niczego nie zmienia i trafia do `report()` — nie dopisuj znaczeń bez potwierdzenia w Tpay.
- **Testy nie łączą się z Tpay**: `phpunit.xml` wymusza puste `TPAY_*`, odpowiedzi podstawia `Tests\Support\TpayAccountsFake`.
- Maile wychodzą z przejścia stanu, przez `CompanyAccountMails`, na adres zgłoszenia; po zmianie właściciela firmy — na
  adres nowego. Przebieg: [`08-weryfikacja-firmy.md`](../processes/08-weryfikacja-firmy.md).
