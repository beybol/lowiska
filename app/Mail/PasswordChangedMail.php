<?php

namespace App\Mail;

use App\Services\PortalRoutes;

/**
 * Do KONTA (poprawka po przeglądzie bezpieczeństwa, R265): hasło zostało zmienione albo ustawione (konto bez hasła,
 * np. z Google) w profilu portalu. Ostrzeżenie dla właściciela adresu — gdyby to nie on, ma drogę „Nie pamiętasz
 * hasła?”. Wysyła `AccountPasswordChange` w języku konta (`MailLocale::forUser()`).
 */
class PasswordChangedMail extends PortalMailable
{
    public function __construct(public readonly bool $wasSet = false, ?string $mailLocale = null)
    {
        parent::__construct(null, $mailLocale);
    }

    public static function key(): string
    {
        return 'password-changed';
    }

    protected function subjectLine(): string
    {
        return $this->wasSet ? __('A password was set for your account') : __('Your password was changed');
    }

    protected function htmlView(): string
    {
        return 'emails.password-changed';
    }

    protected function textView(): string
    {
        return 'emails.password-changed-text';
    }

    protected function reason(): string
    {
        return __('You are receiving this message because the password of your Fisherya account changed.');
    }

    protected function viewData(): array
    {
        return [
            'body' => $this->wasSet
                ? __('A password was just set for your Fisherya account. From now on you can also sign in with your e-mail address and this password.')
                : __('The password of your Fisherya account was just changed.'),
            'signedOut' => __('For your safety we signed out your account on all other devices.'),
            'notYou' => __('If it was not you, reset your password right away with "Forgot your password?" and check your account.'),
            'resetUrl' => route('password.request'),
            'accountUrl' => PortalRoutes::accountUrl('profile', $this->locale),
        ];
    }
}
