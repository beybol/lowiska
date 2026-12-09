<?php

use App\Enums\ReservationKind;
use App\Http\Controllers\AnglerPhotoController;
use App\Http\Controllers\MailPreviewController;
use App\Http\Controllers\Portal\AccountDetailsController;
use App\Http\Controllers\Portal\AccountLinkController;
use App\Http\Controllers\Portal\AccountPermitController;
use App\Http\Controllers\Portal\AccountProfileController;
use App\Http\Controllers\Portal\AccountReservationController;
use App\Http\Controllers\Portal\DayPurchaseController;
use App\Http\Controllers\Portal\FisheryRegistrationController;
use App\Http\Controllers\Portal\OrderPaymentController;
use App\Http\Controllers\Portal\OrderSummaryController;
use App\Http\Controllers\Portal\PermitLinkController;
use App\Http\Controllers\Portal\PermitPurchaseController;
use App\Http\Controllers\Portal\PortalController;
use App\Http\Controllers\Portal\ReservationLinkController;
use App\Http\Controllers\Portal\SeoController;
use App\Http\Controllers\Portal\StayPurchaseController;
use App\Http\Controllers\ProfileRedirectController;
use App\Http\Controllers\SocialAuthController;
use App\Http\Middleware\SetPortalLocale;
use App\Mail\MailPreviews;
use App\Services\PortalRoutes;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Portal wędkarza — zadanie 031, schemat adresów: ADR-021 (opcja B)
|--------------------------------------------------------------------------
|
| ⚠️ Kolejność ma znaczenie: strony informacyjne PRZED trasą łowiska — `/pl/dokumenty-prawne/regulamin`
| ma ten sam kształt co `/{język}/{województwo}/{slug}`.
|
| ⚠️ Krótki adres łowiska (`/{slug}`) obsługuje `Route::fallback()` na końcu pliku, NIGDY trasa
| `/{slug}`: tylko fallback jest zawsze ostatni względem tras pakietów (Filament, Livewire).
|
| ⚠️ Nowa trasa pierwszego poziomu → wpis w `PortalSlugs::RESERVED` (`strona-publiczna.md`).
*/

Route::get('/', [PortalController::class, 'root'])->name('portal.root');
Route::get('robots.txt', [SeoController::class, 'robots'])->name('portal.robots');
Route::get('sitemap.xml', [SeoController::class, 'sitemap'])->name('portal.sitemap');

Route::middleware(SetPortalLocale::class)->group(function () {
    foreach (PortalRoutes::PAGES as $page => $slugs) {
        foreach ($slugs as $locale => $slug) {
            Route::get("{$locale}/{$slug}", [PortalController::class, 'page'])
                ->name(PortalRoutes::pageRouteName($page, $locale))
                ->defaults('page', $page)
                ->defaults('locale', $locale);
        }
    }

    // Strony pod tokenem z maila o rezerwacji (zadanie 043) — z limitem prób na adres IP. Bez zapisu w pamięci
    // podręcznej przeglądarki i pośredników (`no-store`): pokazują dane wędkarza (przegląd bezpieczeństwa 058–064).
    foreach (PortalRoutes::RESERVATION_PAGES as $page => $slugs) {
        foreach ($slugs as $locale => $slug) {
            Route::get("{$locale}/{$slug}/{token}", [ReservationLinkController::class, $page])
                ->where('token', '[A-Za-z0-9]{20,100}')
                ->middleware(['throttle:'.ReservationLinkController::ATTEMPTS_PER_MINUTE.',1', PortalRoutes::NO_STORE])
                ->name(PortalRoutes::reservationRouteName($page, $locale))
                ->defaults('locale', $locale);
            Route::post("{$locale}/{$slug}/{token}", [ReservationLinkController::class, $page.'Submit'])
                ->where('token', '[A-Za-z0-9]{20,100}')
                ->middleware('throttle:'.ReservationLinkController::ATTEMPTS_PER_MINUTE.',1')
                ->name(PortalRoutes::reservationRouteName($page, $locale).'.submit')
                ->defaults('locale', $locale);
        }
    }

    // Strona pod tokenem z maila o pozwoleniu wędkarza (zadanie 062) — ten sam limit prób co strony rezerwacji.
    foreach (PortalRoutes::PERMIT_PAGES as $page => $slugs) {
        foreach ($slugs as $locale => $slug) {
            Route::get("{$locale}/{$slug}/{token}", [PermitLinkController::class, $page])
                ->where('token', '[A-Za-z0-9]{20,100}')
                ->middleware(['throttle:'.ReservationLinkController::ATTEMPTS_PER_MINUTE.',1', PortalRoutes::NO_STORE])
                ->name(PortalRoutes::permitRouteName($page, $locale))
                ->defaults('locale', $locale);
            Route::post("{$locale}/{$slug}/{token}", [PermitLinkController::class, $page.'Submit'])
                ->where('token', '[A-Za-z0-9]{20,100}')
                ->middleware('throttle:'.ReservationLinkController::ATTEMPTS_PER_MINUTE.',1')
                ->name(PortalRoutes::permitRouteName($page, $locale).'.submit')
                ->defaults('locale', $locale);
        }
    }

    // Strona łączenia konta z łowiskiem (zadanie 049) — bez tokenu w adresie, relacja ze znacznika w sesji.
    // `two_factor`: sesja z nieprzepisanym jeszcze kodem 2FA nie może połączyć konta.
    foreach (PortalRoutes::RESERVATION_ACCOUNT_PAGE as $locale => $slug) {
        Route::get("{$locale}/{$slug}", [ReservationLinkController::class, 'account'])
            ->middleware(['two_factor', 'throttle:'.ReservationLinkController::ATTEMPTS_PER_MINUTE.',1', PortalRoutes::NO_STORE])
            ->name(PortalRoutes::reservationAccountRouteName($locale))
            ->defaults('locale', $locale);
        Route::post("{$locale}/{$slug}", [ReservationLinkController::class, 'accountSubmit'])
            ->middleware(['two_factor', 'throttle:'.ReservationLinkController::ATTEMPTS_PER_MINUTE.',1'])
            ->name(PortalRoutes::reservationAccountRouteName($locale).'.submit')
            ->defaults('locale', $locale);
    }

    // „Załóż konto łowiska" (zadanie 065) — gość albo zalogowane konto bez organizacji. `two_factor`: sesja
    // z nieprzepisanym kodem 2FA nie zakłada konta łowiska. Limit zapisu jak `POST /register`.
    foreach (PortalRoutes::FISHERY_REGISTRATION_PAGE as $locale => $slug) {
        $name = PortalRoutes::fisheryRegistrationRouteName($locale);

        Route::get("{$locale}/{$slug}", [FisheryRegistrationController::class, 'show'])
            ->middleware('two_factor')
            ->name($name)
            ->defaults('locale', $locale);
        Route::post("{$locale}/{$slug}", [FisheryRegistrationController::class, 'submit'])
            ->middleware(['two_factor', 'throttle:6,1'])
            ->name($name.'.submit')
            ->defaults('locale', $locale);
        Route::get("{$locale}/{$slug}/".($locale === 'pl' ? 'zaloguj' : 'sign-in'), [FisheryRegistrationController::class, 'signIn'])
            ->middleware('guest')
            ->name($name.'.sign-in')
            ->defaults('locale', $locale);
    }

    // Konto wędkarza (zadanie 066, R2) — PRZED regionem i stroną łowiska (ten sam kształt adresu). Dane konta,
    // więc bez cache; id rezerwacji w adresie szuka wyłącznie zakres konta (`AnglerAccount::find()`, obce → 404).
    foreach (PortalRoutes::LOCALES as $locale) {
        $paths = array_map(fn (array $slugs): string => $locale.'/'.$slugs[$locale], PortalRoutes::ACCOUNT_PAGES);

        Route::middleware(['auth', 'two_factor', PortalRoutes::NO_STORE])
            ->where(['reservation' => '[0-9]+', 'permit' => '[0-9]+'])
            ->group(function () use ($locale, $paths): void {
                Route::get($paths['reservations'], [AccountReservationController::class, 'index'])
                    ->name(PortalRoutes::accountRouteName('reservations', $locale))
                    ->defaults('locale', $locale)->defaults('account_page', 'reservations');
                Route::get($paths['reservation'], [AccountReservationController::class, 'show'])
                    ->name(PortalRoutes::accountRouteName('reservation', $locale))
                    ->defaults('locale', $locale)->defaults('account_page', 'reservation');
                Route::get($paths['resign'], [AccountReservationController::class, 'resignForm'])
                    ->name(PortalRoutes::accountRouteName('resign', $locale))
                    ->defaults('locale', $locale)->defaults('account_page', 'resign');
                Route::get($paths['profile'], [AccountProfileController::class, 'show'])
                    ->name(PortalRoutes::accountRouteName('profile', $locale))
                    ->defaults('locale', $locale)->defaults('account_page', 'profile');
                // „Dane dodatkowe" (zadanie 072) i własne zdjęcie — plik wyłącznie przez tę trasę (dysk prywatny, R94).
                Route::get($paths['details'], [AccountDetailsController::class, 'show'])
                    ->name(PortalRoutes::accountRouteName('details', $locale))
                    ->defaults('locale', $locale)->defaults('account_page', 'details');
                Route::get($paths['details'].'/photo', [AnglerPhotoController::class, 'account'])
                    ->name(PortalRoutes::accountRouteName('details', $locale).'.photo')
                    ->defaults('locale', $locale);

                // „Moje pozwolenia" (zadanie 068) — id pozwolenia szuka wyłącznie `AnglerAccount::findPermit()` (obce → 404).
                foreach (['permits' => 'index', 'permit' => 'show', 'permit-resign' => 'resignForm'] as $page => $method) {
                    Route::get($paths[$page], [AccountPermitController::class, $method])
                        ->name(PortalRoutes::accountRouteName($page, $locale))
                        ->defaults('locale', $locale)->defaults('account_page', $page);
                }
            });

        Route::middleware(['auth', 'two_factor', 'throttle:30,1'])
            ->where(['reservation' => '[0-9]+', 'permit' => '[0-9]+'])
            ->group(function () use ($locale, $paths): void {
                Route::post($paths['reservation'].'/confirm', [AccountReservationController::class, 'confirm'])
                    ->name(PortalRoutes::accountRouteName('reservation', $locale).'.confirm')
                    ->defaults('locale', $locale);
                Route::post($paths['resign'], [AccountReservationController::class, 'resign'])
                    ->name(PortalRoutes::accountRouteName('resign', $locale).'.submit')
                    ->defaults('locale', $locale);
                Route::post($paths['permit'].'/confirm', [AccountPermitController::class, 'confirm'])
                    ->name(PortalRoutes::accountRouteName('permit', $locale).'.confirm')
                    ->defaults('locale', $locale);
                Route::post($paths['permit'].'/not-me', [AccountPermitController::class, 'notMe'])
                    ->name(PortalRoutes::accountRouteName('permit', $locale).'.not-me')
                    ->defaults('locale', $locale);
                Route::post($paths['permit-resign'], [AccountPermitController::class, 'resign'])
                    ->name(PortalRoutes::accountRouteName('permit-resign', $locale).'.submit')
                    ->defaults('locale', $locale);

                foreach (['card' => 'updateCard', 'photo-save' => 'updatePhoto', 'photo-remove' => 'removePhoto'] as $form => $method) {
                    Route::post($paths['details'].'/'.$form, [AccountDetailsController::class, $method])
                        ->name(PortalRoutes::accountRouteName('details', $locale).'.'.$form)
                        ->defaults('locale', $locale);
                }

                foreach (PortalRoutes::ACCOUNT_PROFILE_FORMS as $form) {
                    Route::post($paths['profile'].'/'.$form, [AccountProfileController::class, 'update'.ucfirst($form)])
                        ->name(PortalRoutes::accountRouteName('profile', $locale).'.'.$form)
                        ->defaults('locale', $locale);
                }
            });

        // Propozycje połączenia z łowiskami (zadanie 067, R83) — wyłącznie konto ze ZWERYFIKOWANYM adresem (`verified`);
        // id propozycji w adresie szuka wyłącznie `AnglerLinkProposals::find()` (spoza zakresu konta → 404).
        foreach (['link', 'reject'] as $page) {
            Route::get($paths[$page], [AccountLinkController::class, $page])
                ->middleware(['auth', 'two_factor', 'verified', PortalRoutes::NO_STORE])
                ->where('proposal', '[0-9]+')
                ->name(PortalRoutes::accountRouteName($page, $locale))
                ->defaults('locale', $locale)->defaults('account_page', $page);
            Route::post($paths[$page], [AccountLinkController::class, $page.'Submit'])
                ->middleware(['auth', 'two_factor', 'verified', 'throttle:30,1'])
                ->where('proposal', '[0-9]+')
                ->name(PortalRoutes::accountRouteName($page, $locale).'.submit')
                ->defaults('locale', $locale);
        }
    }

    // Płatność zamówienia (zadanie 075, R160) — PRZED regionem i stroną łowiska (ten sam kształt adresu). Wyłącznie
    // zalogowane konto po 2FA; numer zamówienia szuka `AnglerOrders::find()` (cudze → 404). Stan zmienia tylko POST
    // z CSRF; strona stanu (adres powrotu z płatności) jest tylko do odczytu. Publicznego adresu powiadomień
    // operatora w wersji demonstracyjnej nie ma (R158).
    foreach (PortalRoutes::LOCALES as $locale) {
        $paths = array_map(fn (array $slugs): string => $locale.'/'.$slugs[$locale], PortalRoutes::ORDER_PAGES);

        Route::middleware(['auth', 'two_factor', PortalRoutes::NO_STORE])
            ->where(['order' => PortalRoutes::ORDER_NUMBER_PATTERN])
            ->group(function () use ($locale, $paths): void {
                Route::get($paths['status'], [OrderPaymentController::class, 'status'])
                    ->name(PortalRoutes::orderRouteName('status', $locale))
                    ->defaults('locale', $locale);
                Route::get($paths['demo-payment'], [OrderPaymentController::class, 'demo'])
                    ->name(PortalRoutes::orderRouteName('demo-payment', $locale))
                    ->defaults('locale', $locale);
            });

        // Wspólne podsumowanie zamówienia (zadanie 077) — zakup wymaga potwierdzonego adresu e-mail (073 R101).
        Route::get($paths['summary'], [OrderSummaryController::class, 'show'])
            ->middleware(['auth', 'two_factor', 'verified', PortalRoutes::NO_STORE])
            ->where(['order' => PortalRoutes::ORDER_NUMBER_PATTERN])
            ->name(PortalRoutes::orderRouteName('summary', $locale))
            ->defaults('locale', $locale);

        Route::middleware(['auth', 'two_factor', 'verified', 'throttle:30,1'])
            ->where(['order' => PortalRoutes::ORDER_NUMBER_PATTERN])
            ->group(function () use ($locale, $paths): void {
                Route::post($paths['details'], [OrderSummaryController::class, 'details'])
                    ->name(PortalRoutes::orderRouteName('details', $locale))
                    ->defaults('locale', $locale);
                Route::post($paths['abandon'], [OrderSummaryController::class, 'abandon'])
                    ->name(PortalRoutes::orderRouteName('abandon', $locale))
                    ->defaults('locale', $locale);
            });

        // Płatność zaczyna wyłącznie konto z potwierdzonym adresem (073 R101) — tak samo jak tworzenie zamówienia.
        Route::middleware(['auth', 'two_factor', 'verified', 'throttle:30,1'])
            ->where(['order' => PortalRoutes::ORDER_NUMBER_PATTERN])
            ->group(function () use ($locale, $paths): void {
                Route::post($paths['payment'], [OrderPaymentController::class, 'start'])
                    ->name(PortalRoutes::orderRouteName('payment', $locale))
                    ->defaults('locale', $locale);
                Route::post($paths['demo-payment'], [OrderPaymentController::class, 'demoPay'])
                    ->name(PortalRoutes::orderRouteName('demo-payment', $locale).'.pay')
                    ->defaults('locale', $locale);
            });
    }

    // Zakup samego pozwolenia (zadanie 077) — PRZED regionem i stroną łowiska (ten sam kształt adresu). Strona wyboru
    // jest publiczna i niczego nie zapisuje (stan w adresie, ADR-038); zamówienie tworzy wyłącznie POST zalogowanego
    // konta z potwierdzonym adresem. `…/zaloguj` zapisuje adres powrotu i odsyła do logowania albo rejestracji.
    foreach (PortalRoutes::PERMIT_PURCHASE_PAGE as $locale => $slug) {
        $name = PortalRoutes::permitPurchaseRouteName($locale);

        Route::get("{$locale}/{$slug}", [PermitPurchaseController::class, 'show'])
            ->where('fishery', '[a-z0-9-]+')
            ->middleware(['two_factor', PortalRoutes::NO_STORE])
            ->name($name)
            ->defaults('locale', $locale);
        Route::post("{$locale}/{$slug}", [PermitPurchaseController::class, 'store'])
            ->where('fishery', '[a-z0-9-]+')
            ->middleware(['auth', 'two_factor', 'verified', 'throttle:30,1'])
            ->name($name.'.store')
            ->defaults('locale', $locale);
        Route::get("{$locale}/{$slug}/".PortalRoutes::PERMIT_PURCHASE_SIGN_IN[$locale], [PermitPurchaseController::class, 'signIn'])
            ->where('fishery', '[a-z0-9-]+')
            ->middleware(['two_factor', 'throttle:30,1'])
            ->name($name.'.sign-in')
            ->defaults('locale', $locale);
    }

    // Konfigurator rezerwacji (zadanie 076) — PRZED regionem i stroną łowiska (ten sam kształt adresu). Jak zakup
    // pozwolenia: GET publiczny i bez zapisu (stan w adresie, ADR-038, 073 R36), zamówienie tworzy wyłącznie POST
    // zalogowanego konta z potwierdzonym adresem, `…/zaloguj` zapisuje adres powrotu.
    foreach (PortalRoutes::STAY_PURCHASE_PAGE as $locale => $slug) {
        $name = PortalRoutes::stayPurchaseRouteName($locale);

        Route::get("{$locale}/{$slug}", [StayPurchaseController::class, 'show'])
            ->where('fishery', '[a-z0-9-]+')
            ->middleware(['two_factor', PortalRoutes::NO_STORE])
            ->name($name)
            ->defaults('locale', $locale);
        Route::post("{$locale}/{$slug}", [StayPurchaseController::class, 'store'])
            ->where('fishery', '[a-z0-9-]+')
            ->middleware(['auth', 'two_factor', 'verified', 'throttle:30,1'])
            ->name($name.'.store')
            ->defaults('locale', $locale);
        Route::get("{$locale}/{$slug}/".PortalRoutes::PERMIT_PURCHASE_SIGN_IN[$locale], [StayPurchaseController::class, 'signIn'])
            ->where('fishery', '[a-z0-9-]+')
            ->middleware(['two_factor', 'throttle:30,1'])
            ->name($name.'.sign-in')
            ->defaults('locale', $locale);
    }

    // Konfigurator dnia — dniówka i wejściówka (zadanie 086): ten sam podział co konfigurator rezerwacji, typ niesie
    // trasa (`defaults['kind']`). Także PRZED regionem i stroną łowiska.
    foreach (PortalRoutes::DAY_PURCHASE_PAGE as $kind => $slugs) {
        foreach ($slugs as $locale => $slug) {
            $name = PortalRoutes::dayPurchaseRouteName(ReservationKind::from($kind), $locale);

            Route::get("{$locale}/{$slug}", [DayPurchaseController::class, 'show'])
                ->where('fishery', '[a-z0-9-]+')
                ->middleware(['two_factor', PortalRoutes::NO_STORE])
                ->name($name)
                ->defaults('locale', $locale)
                ->defaults('kind', $kind);
            Route::post("{$locale}/{$slug}", [DayPurchaseController::class, 'store'])
                ->where('fishery', '[a-z0-9-]+')
                ->middleware(['auth', 'two_factor', 'verified', 'throttle:30,1'])
                ->name($name.'.store')
                ->defaults('locale', $locale)
                ->defaults('kind', $kind);
            Route::get("{$locale}/{$slug}/".PortalRoutes::PERMIT_PURCHASE_SIGN_IN[$locale], [DayPurchaseController::class, 'signIn'])
                ->where('fishery', '[a-z0-9-]+')
                ->middleware(['two_factor', 'throttle:30,1'])
                ->name($name.'.sign-in')
                ->defaults('locale', $locale)
                ->defaults('kind', $kind);
        }
    }

    Route::prefix('{locale}')
        ->whereIn('locale', PortalRoutes::LOCALES)
        ->name('portal.')
        ->group(function () {
            Route::get('/', [PortalController::class, 'home'])->name('home');
            Route::get('{state}', [PortalController::class, 'region'])
                ->where('state', '[a-z0-9-]+')
                ->name('region');
            Route::get('{state}/{fishery}', [PortalController::class, 'fishery'])
                ->where(['state' => '[a-z0-9-]+', 'fishery' => '[a-z0-9-]+'])
                ->name('fishery');
        });
});

/*
|--------------------------------------------------------------------------
| Profil i logowanie społecznościowe
|--------------------------------------------------------------------------
|
| Pulpitu `/dashboard` nie ma (zadanie 031): po logowaniu użytkownik trafia do panelu albo na „Moje konto"
| (`PanelHome::urlFor()`). Profilu Breeze nie ma (zadanie 066): `/profile` przekierowuje do profilu właściwego
| dla konta (`PanelHome::profileUrlFor()`).
*/

Route::get('profile', ProfileRedirectController::class)->middleware(['auth', 'two_factor'])->name('account.profile-redirect');

// Zdjęcia wędkarzy w panelach łowisk (zadanie 072, R94) — wyłącznie przez autoryzowany odczyt, obce → 404.
// Pierwszy segment `panel` jest na liście `PortalSlugs::RESERVED`.
Route::middleware(['auth', 'two_factor', PortalRoutes::NO_STORE])->group(function () {
    Route::get('panel/angler-photos/{angler}', [AnglerPhotoController::class, 'angler'])
        ->whereNumber('angler')
        ->name('angler-photos.angler');
    Route::get('panel/permit-photos/{permit}', [AnglerPhotoController::class, 'permit'])
        ->whereNumber('permit')
        ->name('angler-photos.permit');
});

// Zgody przed założeniem konta przez dostawcę logowania (zadanie 049) — PRZED `auth/{provider}`,
// które inaczej przechwyciłoby ten adres jako nazwę dostawcy.
Route::middleware('guest')->group(function () {
    Route::get('auth/consents', [SocialAuthController::class, 'consents'])->name('social.consents');
    Route::post('auth/consents', [SocialAuthController::class, 'consentsSubmit'])->name('social.consents.submit');
});

Route::get('auth/{provider}', [SocialAuthController::class, 'redirect'])
    ->name('social.redirect');
Route::get('auth/{provider}/callback', [
    SocialAuthController::class,
    'callback',
])->name('social.callback');

require __DIR__.'/auth.php';

/*
| Podgląd wiadomości bez wysyłki (zadanie 040) — WYŁĄCZNIE `local` i `testing` (`MailPreviews`).
| Segment `dev` jest na liście `PortalSlugs::RESERVED`, bo trasy nie ma na produkcji.
*/
if (MailPreviews::allowed()) {
    Route::get('dev/mail-preview', [MailPreviewController::class, 'index'])->name('dev.mail-preview.index');
    Route::get('dev/mail-preview/{mail}/{format?}', [MailPreviewController::class, 'show'])
        ->whereIn('format', ['html', 'text'])
        ->name('dev.mail-preview');
}

Route::fallback([PortalController::class, 'fallback'])->name('portal.fallback');
