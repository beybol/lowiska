<?php

namespace App\Filament\Pages\Auth;

use App\Notifications\SendTwoFactorCode;
use App\Services\AccountLoginThrottle;
use App\Services\SharedFormComponents;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Facades\Filament;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;

class Login extends \Filament\Auth\Pages\Login
{
    protected function getFormActions(): array
    {
        return [
            ...parent::getFormActions(),
            ...SharedFormComponents::getSocialAuthActions('login'),
        ];
    }

    public function authenticate(): ?LoginResponse
    {
        // Limit na konto ze wszystkich IP (zadanie 055) — przed limitem per IP Filamenta w `parent::authenticate()`.
        $email = $this->data['email'] ?? null;
        $accountKey = AccountLoginThrottle::key(is_string($email) ? $email : '');

        if (! AccountLoginThrottle::attempt($accountKey)) {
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
