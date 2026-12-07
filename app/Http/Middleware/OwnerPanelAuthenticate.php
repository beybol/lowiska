<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\PanelHome;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Uwierzytelnienie panelu właściciela (zadanie 065, R6): konto zalogowane, ale bez organizacji, nie dostaje 403,
 * tylko wraca do portalu z komunikatem i odsyłaczem do landingu „Dla łowisk".
 *
 * ⚠️ Reguła dostępu zostaje w `User::canAccessPanel()` — ta klasa zmienia wyłącznie ODPOWIEDŹ na odmowę.
 * Gościa i każdy inny przypadek obsługuje rodzic bez zmian.
 */
class OwnerPanelAuthenticate extends Authenticate
{
    /**
     * @param  array<string>  $guards
     */
    protected function authenticate($request, array $guards): void
    {
        $user = Filament::auth()->user();

        if ($user instanceof User && ! $user->canAccessPanel(Filament::getCurrentOrDefaultPanel())) {
            throw new HttpResponseException(PanelHome::withoutFisheryAccess());
        }

        parent::authenticate($request, $guards);
    }
}
