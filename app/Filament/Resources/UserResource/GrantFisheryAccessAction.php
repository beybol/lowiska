<?php

namespace App\Filament\Resources\UserResource;

use App\Models\User;
use App\Services\OrganizationProvisioner;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

/**
 * „Nadaj dostęp do panelu łowiska" (zadanie 065, R4) — administrator zakłada wskazanemu kontu organizację,
 * członkostwo i rolę `owner` przez `OrganizationProvisioner`, to samo miejsce co publiczna rejestracja łowiska.
 * Konto z organizacją akcji nie widzi.
 *
 * Autoryzacja: `update` na koncie (`UserPolicy`) — ta sama co edycja konta, w tym ról.
 */
final class GrantFisheryAccessAction
{
    public static function make(): Action
    {
        return Action::make('grantFisheryAccess')
            ->label(__('Grant fishery panel access'))
            ->icon('heroicon-o-key')
            ->requiresConfirmation()
            ->modalDescription(fn (User $record): string => __('The account :email gets its own organization and access to the fishery panel.', ['email' => $record->email]))
            ->visible(fn (User $record): bool => ! self::hasOrganization($record))
            ->authorize(fn (User $record): bool => auth()->user()?->can('update', $record) ?? false)
            ->action(function (User $record): void {
                OrganizationProvisioner::forOwner($record);

                Notification::make()
                    ->title(__('Fishery panel access granted'))
                    ->success()
                    ->send();
            });
    }

    /** Lista ładuje `organizations_exists` (`withExists`) — bez zapytania na wiersz. */
    private static function hasOrganization(User $record): bool
    {
        $exists = $record->getAttribute('organizations_exists');

        return $exists === null ? $record->hasOrganization() : (bool) $exists;
    }
}
