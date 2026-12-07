<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\Auth\Login;
use App\Http\Middleware\TwoFactorMiddleware;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use Filament\Http\Middleware\Authenticate;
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

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            // Pełna szerokość treści: tabele łowiska mają obok siebie boczną sub-nawigację (`panel-wlasciciela.md` §2).
            ->maxContentWidth(Width::Full)
            ->id('admin')
            ->path('admin')
            ->login(Login::class)
            // Profil konta w panelu (zadanie 066, R3) — ta sama strona w obu panelach; `/profile` tu przekierowuje.
            ->profile(EditProfile::class, isSimple: false)
            // Bez rejestracji (zadanie 065, R3): konto zakłada się w portalu.
            ->emailVerification()
            // ⚠️ Pasek boczny panelu administratora da się zwinąć, bo sub-nawigacja
            // rekordu (`FisheryResource::getSubNavigationPosition()`) jest po lewej —
            // bez tego przy edycji łowiska dwa paski zjadały szerokość formularza.
            // Panel właściciela tego nie potrzebuje: ma `topNavigation()`, więc paska
            // bocznego w ogóle nie renderuje.
            // ⚠️ Kolejność GRUP ustawia się tutaj, a nie sortowaniem na zasobach —
            // `getNavigationSort()` porządkuje wyłącznie pozycje WEWNĄTRZ grupy.
            // Bez tego wpisu grupy idą alfabetycznie („Dostępy" przed „Słownikami").
            ->navigationGroups([
                __('Dictionaries'),
                __('Access'),
            ])
            ->sidebarCollapsibleOnDesktop()
            // ADR-016 A: jeden wspólny motyw dla obu paneli (resources/css/filament/theme.css).
            ->viteTheme('resources/css/filament/theme.css')
            // Znak Fisherya na karcie przeglądarki — ten sam plik co w portalu (zadanie 031). Adres w domknięciu:
            // provider działa przed `trustProxies`, więc `asset()` tutaj dałby `http://` za proxy Cloud Run (Mixed Content).
            ->favicon(fn (): string => asset('favicon.svg'))
            ->colors([
                'primary' => Color::Amber,
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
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
                TwoFactorMiddleware::class,
            ])
            ->plugins([
                // Role trafiają do grupy „Dostępy" razem z użytkownikami. Zasób jest
                // dostarczany przez wtyczkę, więc nawigację ustawia się na wtyczce,
                // a nie nadpisaniem metod na klasie zasobu.
                FilamentShieldPlugin::make()
                    ->navigationGroup(__('Access'))
                    ->navigationLabel(__('Roles'))
                    ->navigationSort(2),
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
