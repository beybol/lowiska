<?php

namespace App\Providers;

use App\Enums\OrderItemKind;
use App\Events\OrderPaid;
use App\Http\Middleware\SetPortalLocale;
use App\Http\Middleware\TwoFactorMiddleware;
use App\Mail\VerifyEmailMail;
use App\Services\FisheryReadCache;
use App\Services\Orders\Fulfilment\OrderItemFulfillers;
use App\Services\Orders\Fulfilment\PermitItemFulfiller;
use App\Services\Orders\Fulfilment\ReservationItemFulfiller;
use App\Services\Orders\OrderPaidMails;
use App\Services\Payments\FakePaymentDriver;
use App\Services\Payments\PaymentDrivers;
use App\Support\FisheryMediaActivity;
use App\Support\SanitizingMediaFilesystem;
use BezhanSalleh\LanguageSwitch\LanguageSwitch;
use Filament\Support\Assets\Css;
use Filament\Support\Facades\FilamentAsset;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Table;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use RuntimeException;
use Spatie\MediaLibrary\MediaCollections\Events\MediaHasBeenAddedEvent;
use Spatie\MediaLibrary\MediaCollections\Filesystem as MediaFilesystem;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Environments allowed to run on the local filesystem disk (zadanie 005).
     * `testing` must stay whitelisted: phpunit.xml forces APP_ENV=testing without
     * overriding FILESYSTEM_DISK, so without this exemption the guard would break
     * the entire test suite at boot.
     */
    private const ENVIRONMENTS_ALLOWING_LOCAL_DISK = ['local', 'testing'];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Każde zdjęcie dodane do medialibrary jest oczyszczane, zanim trafi do bucketu (ADR-023).
        $this->app->bind(MediaFilesystem::class, SanitizingMediaFilesystem::class);
        // Odczyty dostępności raz na żądanie (ADR-029) — `scoped`, nigdy `singleton`: instancja ginie z żądaniem
        // i z zadaniem kolejki; w trybie worker singleton stałby się po cichu trwałym buforem.
        $this->app->scoped(FisheryReadCache::class);
        // Rejestr realizatorów pozycji zamówienia (zadanie 074) — realizatory dopisują zadania 076 i 077 w `boot()`.
        $this->app->singleton(OrderItemFulfillers::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Zdjęcia łowiska nie są już polami `Fishery`, więc dziennik zmian zapisuje je jawnie (`dziennik-zmian.md` §5).
        Event::listen(MediaHasBeenAddedEvent::class, fn (MediaHasBeenAddedEvent $event) => FisheryMediaActivity::added($event->media));
        Media::deleted(fn (Media $media) => FisheryMediaActivity::removed($media));

        // Maile o opłaconym zamówieniu — raz, po zatwierdzeniu realizacji (zadanie 078, R151). Słuchacz żyje poza
        // `app/Listeners`, żeby automatyczne wykrywanie słuchaczy nie zarejestrowało go drugi raz.
        Event::listen(OrderPaid::class, [OrderPaidMails::class, 'handle']);

        // Komponenty Livewire portalu (zadanie 080, ADR-038, reguła 6): żądanie aktualizacji idzie własną trasą
        // Livewire, poza grupą tras portalu, więc język strony `/en/…` przepadłby po pierwszym kliknięciu. Trwałe
        // middleware Livewire odtwarza na tym żądaniu middleware strony, z której wyszło — jedna implementacja języka.
        // ⚠️ To samo dotyczy bramki 2FA: konfigurator rezerwacji pokazuje dane konta (pozwolenie posiadacza), a jego
        // trasa ma `two_factor` — bez odtworzenia sesja z nieprzepisanym kodem czytałaby je żądaniem aktualizacji.
        Livewire::addPersistentMiddleware([SetPortalLocale::class, TwoFactorMiddleware::class]);

        // Każdy dysk, na który trafiają pliki: domyślny, uploady Filamenta, oryginały i warianty zdjęć oraz pliki
        // tymczasowe Livewire. Brak zmiennej w jednym z nich spadałby po cichu na dysk instancji (038).
        foreach ([
            config('filesystems.default'),
            config('filament.default_filesystem_disk'),
            config('media-library.disk_name'),
            config('media-library.conversions_disk_name'),
            config('livewire.temporary_file_upload.disk') ?: config('filesystems.default'),
        ] as $disk) {
            static::assertUploadDiskIsSafe(app()->environment(), config('filesystems.disks.'.$disk.'.driver'));
        }

        // Płatności (zadanie 075, R65): atrapa nigdy na produkcji, nieznany sterownik nigdzie.
        $paymentDriver = config('payments.driver');
        static::assertPaymentDriverIsSafe(app()->environment(), is_string($paymentDriver) ? $paymentDriver : null);

        // Realizatory pozycji opłaconego zamówienia (ADR-036): pozwolenie — zadanie 077, rezerwacja — zadanie 076.
        $this->app->make(OrderItemFulfillers::class)->register(OrderItemKind::Permit, PermitItemFulfiller::class);
        $this->app->make(OrderItemFulfillers::class)->register(OrderItemKind::Reservation, ReservationItemFulfiller::class);

        // Wspólny layout maili (zadanie 040): powiadomienie wysyła wiadomość `PortalMailable`.
        VerifyEmail::toMailUsing(function ($notifiable, $url) {
            return (new VerifyEmailMail($url))->to($notifiable->getEmailForVerification());
        });
        // ⚠️ Adres arkusza liczony przy RENDERZE (`html()` w domknięciu): provider działa przed `trustProxies`, więc `asset()`
        // tutaj dawał `http://` za proxy Cloud Run i przeglądarka blokowała arkusz (Mixed Content). Ścieżka zostaje adresem
        // (`isRemote()`), żeby `filament:assets` nie próbował kopiować pliku, który już leży w `public/`.
        FilamentAsset::register([
            Css::make('custom-stylesheet', asset('css/filament-extend.css'))
                ->html(fn (): string => asset('css/filament-extend.css')),
        ]);
        // Akcje wiersza po LEWEJ stronie kolumn w każdej tabeli obu paneli: przy wąskim ekranie tabela się przewija,
        // a prawa strona z akcjami znikała poza kadrem (zadanie 048). Jedno miejsce, bez wyjątków per tabela.
        Table::configureUsing(fn (Table $table) => $table->recordActionsPosition(RecordActionsPosition::BeforeCells));
        LanguageSwitch::configureUsing(function (LanguageSwitch $switch) {
            $switch->locales(['pl', 'en']);
        });
    }

    /**
     * Refuse to start outside local/testing if uploads would silently land on the
     * container's ephemeral local disk — Cloud Run wipes it on every deploy, scale-to-zero
     * cold start, and crash restart (zadanie 005). Takes the RESOLVED disk driver, not the
     * raw env var or disk name, matching the pattern already used by the database gate in
     * tests/TestCase.php (ADR-001). Pure function — no config()/app() lookups inside — so it
     * is testable from tests/Unit without booting the framework.
     */
    public static function assertUploadDiskIsSafe(string $environment, ?string $resolvedDriver): void
    {
        if (in_array($environment, self::ENVIRONMENTS_ALLOWING_LOCAL_DISK, strict: true)) {
            return;
        }

        if ($resolvedDriver !== 'local') {
            return;
        }

        throw new RuntimeException(
            "Dysk uploadów rozwiązuje się do sterownika 'local' poza środowiskiem lokalnym/testowym "
            .'— pliki znikną przy najbliższym restarcie kontenera. '
            .'Ustaw FILESYSTEM_DISK=gcs-private, FILAMENT_FILESYSTEM_DISK=gcs, MEDIA_DISK=gcs-private, '
            .'LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK=gcs-private, GOOGLE_CLOUD_STORAGE_BUCKET '
            .'i GOOGLE_CLOUD_STORAGE_PRIVATE_BUCKET.'
        );
    }

    /**
     * Refuse to start when the payment driver is misconfigured (zadanie 075, R65, R159, R263):
     *  - the fake driver (simulated payments) explicitly enabled in an environment outside
     *    `PaymentDrivers::FAKE_ENVIRONMENTS` — orders would be "paid" for free;
     *  - a driver name the application does not know — online purchase would silently disappear.
     * An EMPTY value is a valid configuration: demo mode in the allowed environments, payments disabled anywhere else
     * (`PaymentDrivers::resolve()`). Pure function, like `assertUploadDiskIsSafe()` — testable from tests/Unit
     * without booting the framework.
     */
    public static function assertPaymentDriverIsSafe(string $environment, ?string $configuredDriver): void
    {
        $configuredDriver = trim((string) $configuredDriver);

        if ($configuredDriver === '') {
            return;
        }

        if (! PaymentDrivers::knows($configuredDriver)) {
            throw new RuntimeException(
                "Nieznany sterownik płatności '{$configuredDriver}' (PAYMENTS_DRIVER). "
                .'Usuń zmienną albo podaj nazwę sterownika, który aplikacja zna.'
            );
        }

        if ($configuredDriver === FakePaymentDriver::NAME && ! PaymentDrivers::allowsFake($environment)) {
            throw new RuntimeException(
                "Fake payment driver is not allowed in the '{$environment}' environment "
                .'(allowed: '.implode(', ', PaymentDrivers::FAKE_ENVIRONMENTS).'). '
                .'Atrapa płatności (PAYMENTS_DRIVER=fake) oznacza zamówienia jako opłacone bez pobrania pieniędzy — '
                .'usuń zmienną (płatności wyłączone) albo skonfiguruj prawdziwego operatora.'
            );
        }
    }
}
