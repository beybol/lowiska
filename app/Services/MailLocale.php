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

        return self::forUser($user);
    }

    /**
     * Język konta odbiorcy — maile wysyłane wprost do KONTA (potwierdzenie zakupu online, zadanie 078, R153); konto bez
     * wybranego języka albo brak konta → język domyślny portalu.
     */
    public static function forUser(?User $user): string
    {
        return $user?->preferredLocale() ?? PortalRoutes::DEFAULT_LOCALE;
    }
}
