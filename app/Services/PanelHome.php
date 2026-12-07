<?php

namespace App\Services;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;

/**
 * Dokąd trafia użytkownik po logowaniu, rejestracji, weryfikacji adresu i 2FA (zadanie 031).
 *
 * ⚠️ JEDYNE miejsce tej reguły. Pulpitu Breeze (`/dashboard`) nie ma. Administrator (`is_admin`, jedyne źródło
 * prawdy, ADR-018) trafia do panelu administratora, członek organizacji — do panelu właściciela, pozostałe konta
 * (konta wędkarzy, zadanie 065) — na „Moje konto" w portalu, w języku konta (zadanie 066). Ta sama kolejność
 * wyznacza profil konta (`profileUrlFor()`, następca Breeze `/profile`).
 *
 * ⚠️ Wyjątek (zadanie 049, R2): gdy w sesji jest znacznik łączenia konta z łowiskiem (`AnglerLinkSession`),
 * logowanie wraca na stronę łączenia — `redirectAfterSignIn()`, wołane przez logowanie hasłem, Google,
 * kod 2FA i rejestrację. Bez znacznika przekierowanie się nie zmienia.
 */
final class PanelHome
{
    /** Klucz komunikatu portalu w sesji (`portal.partials.notice`). */
    public const NOTICE = 'portal_notice';

    public static function urlFor(?User $user): string
    {
        if ($user?->is_admin) {
            return Filament::getPanel('admin')->getUrl();
        }

        if ($user?->hasOrganization()) {
            return Filament::getPanel('owner')->getUrl();
        }

        if ($user === null) {
            return PortalRoutes::homeUrl();
        }

        return PortalRoutes::accountUrl('reservations', self::accountLocale($user));
    }

    /**
     * Profil konta (zadanie 066, R3): administrator — profil w panelu admina, członek organizacji — w panelu łowiska,
     * pozostali — profil w „Moim koncie" portalu.
     */
    public static function profileUrlFor(User $user): string
    {
        if ($user->is_admin) {
            return (string) Filament::getPanel('admin')->getProfileUrl();
        }

        if ($user->hasOrganization()) {
            return (string) Filament::getPanel('owner')->getProfileUrl();
        }

        return PortalRoutes::accountUrl('profile', self::accountLocale($user));
    }

    /** Język konta, a bez wyboru — bieżący język portalu. */
    private static function accountLocale(User $user): string
    {
        $current = app()->getLocale();

        return $user->preferredLocale() ?? (in_array($current, PortalRoutes::LOCALES, true) ? $current : PortalRoutes::DEFAULT_LOCALE);
    }

    /**
     * Konto bez organizacji na `/owner` (zadanie 065, R6): strona główna portalu z komunikatem i odsyłaczem
     * do landingu „Dla łowisk".
     */
    public static function withoutFisheryAccess(): RedirectResponse
    {
        return redirect()->to(PortalRoutes::homeUrl())->with(self::NOTICE, 'no-fishery-access');
    }

    /**
     * Przekierowanie po udanym logowaniu: strona łączenia konta, gdy trwa łączenie; inaczej panel —
     * z `intended()` tam, gdzie ścieżka go używała.
     */
    public static function redirectAfterSignIn(?User $user, bool $intended = true): RedirectResponse
    {
        $linkUrl = AnglerLinkSession::pendingUrl();

        if ($linkUrl !== null) {
            return redirect()->to($linkUrl);
        }

        return $intended ? redirect()->intended(self::urlFor($user)) : redirect()->to(self::urlFor($user));
    }
}
