<?php

namespace App\Filament\Pages\Auth;

use App\Notifications\SendTwoFactorCode;
use App\Services\AccountLoginThrottle;
use App\Services\SharedFormComponents;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\RateLimiter;

class Login extends \Filament\Auth\Pages\Login
{
    protected function getFormActions(): array
    {
        return [
            ...parent::getFormActions(),
            ...SharedFormComponents::getSocialAuthActions('login'),
        ];
    }

    /**
     * Logowanie na `/owner` przepuszcza konto bez organizacji (zadanie 065, R6): po 2FA trafia ono do portalu
     * z komunikatem (`OwnerPanelAuthenticate`), zamiast dostać mylące „nieprawidłowe dane logowania". Sesja jest ta
     * sama co po logowaniu w portalu, a wejście do panelu i tak rozstrzyga `User::canAccessPanel()`.
     * `/admin` zostaje ścisłe — konto bez `is_admin` nie loguje się tam wcale.
     */
    protected function isUserAllowedToAccessPanel(Authenticatable $user): bool
    {
        if (Filament::getCurrentOrDefaultPanel()->getId() === 'owner') {
            return true;
        }

        return parent::isUserAllowedToAccessPanel($user);
    }

    /** Lustro `rateLimit(5)` z `Filament\Auth\Pages\Login::authenticate()` — limit prób z jednego IP. */
    private const PANEL_IP_ATTEMPTS = 5;

    public function authenticate(): ?LoginResponse
    {
        // Limit na konto ze wszystkich IP (zadanie 055). ⚠️ Próba odrzucona już limitem IP Filamenta nie zużywa
        // puli konta — jak w portalu, gdzie `ensureIsNotRateLimited()` stoi przed licznikiem konta. Inaczej z jednego
        // IP blokowało się cudze konto w minutę, a nie w 10 prób (`autoryzacja.md` §6).
        $email = $this->data['email'] ?? null;
        $accountKey = AccountLoginThrottle::key(is_string($email) ? $email : '');
        $ipLimited = RateLimiter::tooManyAttempts($this->getRateLimitKey('authenticate'), self::PANEL_IP_ATTEMPTS);

        if (! $ipLimited && ! AccountLoginThrottle::attempt($accountKey)) {
            // Ten sam komunikat co przy limicie per IP Filamenta — nie zdradza, czy konto istnieje.
            $this->getRateLimitedNotification(new TooManyRequestsException(
                static::class,
                'authenticate',
                request()->ip(),
                AccountLoginThrottle::availableIn($accountKey),
            ))?->send();

            return null;
        }

        $response = parent::authenticate();

        $user = auth()->user();

        if ($user) {
            AccountLoginThrottle::clear($accountKey);

            $currentPanel = Filament::getCurrentOrDefaultPanel();
            $panelId = $currentPanel ? $currentPanel->getId() : 'admin';

            $user->generateTwoFactorCode();
            $user->notify(new SendTwoFactorCode);

            $source = $panelId === 'owner' ? 'filament_owner' : 'filament';
            session()->put('two_factor_source', $source);

            $redirectResponse = new RedirectResponse(route('verify.index'));

            throw new HttpResponseException($redirectResponse);
        }

        return $response;
    }
}
