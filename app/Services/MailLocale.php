<?php

namespace App\Services;

use App\Enums\AnglerLinkStatus;
use App\Models\FisheryAngler;
use App\Models\User;

/**
 * Język wiadomości do wędkarza (zadanie 066, R4) — JEDYNE miejsce tej reguły dla maili wysyłanych z rekordu łowiska.
 *
 * Relacja połączona z kontem (`linked`) → język konta (`User::preferredLocale()`); konto bez wybranego języka albo
 * odbiorca bez konta (sam adres podany łowisku) → język domyślny portalu, bo języka takiego odbiorcy nie znamy,
 * a dane wpisuje operator pracujący we własnym języku. Powiadomienia do konta (`$user->notify()`) dostają język konta
 * przez `HasLocalePreference` bez tej klasy.
 */
final class MailLocale
{
    public static function forAngler(?FisheryAngler $angler): string
    {
        $user = $angler?->status === AnglerLinkStatus::Linked ? $angler->user : null;

        return $user instanceof User ? ($user->preferredLocale() ?? PortalRoutes::DEFAULT_LOCALE) : PortalRoutes::DEFAULT_LOCALE;
    }
}
