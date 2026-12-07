<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\Auth\Login;
use App\Filament\Resources\AdditionalServiceResource;
use App\Filament\Resources\AvailabilityBlockResource;
use App\Filament\Resources\CompanyResource;
use App\Filament\Resources\FisheryResource;
use App\Filament\Resources\LongTermPermitResource;
use App\Filament\Resources\PermitPurchaseResource;
use App\Filament\Resources\PositionGroupResource;
use App\Filament\Resources\PositionResource;
use App\Filament\Resources\ReservationResource;
use App\Http\Middleware\OwnerPanelAuthenticate;
use App\Http\Middleware\TwoFactorMiddleware;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class OwnerPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('owner')
            ->path('owner')
            ->login(Login::class)
            // Profil konta w panelu (zadanie 066, R3) — ta sama strona w obu panelach; `/profile` tu przekierowuje.
            ->profile(EditProfile::class, isSimple: false)
            // Bez rejestracji (zadanie 065, R3): konto łowiska zakłada strona „Załóż konto łowiska" w portalu.
            ->emailVerification()
            ->brandName(__('Fisherya owner panel'))
            ->topNavigation()
            // Pełna szerokość treści: tabele łowiska mają obok siebie boczną sub-nawigację (`panel-wlasciciela.md` §2).
            ->maxContentWidth(Width::Full)
            // ADR-016 A: jeden wspólny motyw dla obu paneli (resources/css/filament/theme.css).
            ->viteTheme('resources/css/filament/theme.css')
            // Znak Fisherya na karcie przeglądarki — ten sam plik co w portalu (zadanie 031). Adres w domknięciu:
            // provider działa przed `trustProxies`, więc `asset()` tutaj dałby `http://` za proxy Cloud Run (Mixed Content).
            ->favicon(fn (): string => asset('favicon.svg'))
            ->colors([
                'primary' => Color::Green,
            ])
            ->resources([
                CompanyResource::class,
                FisheryResource::class,
                LongTermPermitResource::class,
                AdditionalServiceResource::class,
                PositionResource::class,
                // ⚠️ Panel administratora odkrywa zasoby katalogiem, ten ma listę JAWNĄ —
                // bez tego wpisu grupy stanowisk byłyby u właściciela niewidoczne,
                // mimo że klasa zasobu istnieje (`panel-wlasciciela.md` §6).
                PositionGroupResource::class,
                AvailabilityBlockResource::class,
                // Rezerwacje (zadanie 041) — formularz i szczegóły; lista żyje w sub-nawigacji łowiska.
                ReservationResource::class,
                // Pozwolenia wędkarzy (zadanie 062) — formularz „Dodaj pozwolenie"; lista żyje w sub-nawigacji łowiska.
                PermitPurchaseResource::class,
            ])
            ->discoverResources(in: app_path('Filament/Owner/Resources'), for: 'App\\Filament\\Owner\\Resources')
            ->discoverPages(in: app_path('Filament/Owner/Pages'), for: 'App\\Filament\\Owner\\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Owner/Widgets'), for: 'App\\Filament\\Owner\\Widgets')
            ->widgets([
                AccountWidget::class,
                FilamentInfoWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                // ⚠️ Drugi składnik obowiązuje TAK SAMO jak w panelu administratora.
                // Bez tego `Login::authenticate()` wołało `parent::authenticate()`
                // PRZED rzuceniem wyjątku, więc sesja guarda `web` już istniała —
                // wystarczyło zignorować przekierowanie na `/verify` i wejść wprost
                // na `/owner/fisheries`. `TODO.md` odraczało to do upgrade'u na
                // Laravel 13 + najnowszego Filamenta; upgrade wszedł zadaniem 009,
                // więc warunek odroczenia wygasł (audyt bezpieczeństwa, zadanie 012).
                TwoFactorMiddleware::class,
            ])
            ->authMiddleware([
                // Konto bez organizacji wraca do portalu zamiast dostać 403 (zadanie 065, R6).
                OwnerPanelAuthenticate::class,
            ]);
    }
}
