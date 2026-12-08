<?php

namespace App\Services;

use App\Mail\PasswordChangedMail;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Zmiana albo ustawienie hasła z profilu konta wędkarza (zadanie 066; poprawka po przeglądzie bezpieczeństwa, R265).
 *
 * Po zapisie hasła — tak samo dla konta z hasłem i bez (konto z Google, `has_password = false`):
 *  1. nowy `remember_token` — ciasteczka „Zapamiętaj mnie” na innych urządzeniach przestają działać;
 *  2. `Auth::logoutOtherDevices()` z NOWYM hasłem — sesje innych urządzeń w panelach (`AuthenticateSession`) wygasają;
 *  3. przy sterowniku sesji `database` — usunięcie pozostałych wierszy sesji konta (portal nie ma `AuthenticateSession`,
 *     więc bez tego inne sesje portalu przeżyłyby zmianę hasła);
 *  4. nowy identyfikator bieżącej sesji (stary wiersz niszczony) i świeży skrót hasła w sesji — bieżące urządzenie
 *     zostaje zalogowane także w panelach;
 *  5. mail „hasło zostało zmienione/ustawione” w języku konta; błąd wysyłki tylko `report()` — hasło jest już zmienione.
 *
 * ⚠️ Ponownego uwierzytelnienia przed ustawieniem hasła na koncie bez hasła NIE ma (decyzja do potwierdzenia, R266):
 * mail do właściciela adresu i unieważnienie pozostałych sesji wystarczają w wersji demonstracyjnej.
 */
final class AccountPasswordChange
{
    public static function apply(Request $request, User $user, #[\SensitiveParameter] string $password): void
    {
        $wasSet = ! $user->has_password;

        $user->update(['password' => Hash::make($password)]);
        $user->forceFill(['remember_token' => Str::random(60)])->save();

        $guard = Auth::guard();
        $guard->logoutOtherDevices($password);

        $session = $request->session();
        self::forgetOtherSessions($user, $session->getId());
        $session->regenerate(true);
        $session->put('password_hash_'.Auth::getDefaultDriver(), $guard->hashPasswordForCookie($user->getAuthPassword()));

        try {
            Mail::to($user->email)->send(new PasswordChangedMail($wasSet, MailLocale::forUser($user)));
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /** Usuwa pozostałe sesje konta, gdy sesje żyją w bazie — inne sterowniki nie dają się przeszukać po koncie. */
    private static function forgetOtherSessions(User $user, string $currentSessionId): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }

        $connection = config('session.connection');

        DB::connection(is_string($connection) ? $connection : null)
            ->table((string) config('session.table', 'sessions'))
            ->where('user_id', $user->getKey())
            ->where('id', '!=', $currentSessionId)
            ->delete();
    }
}
