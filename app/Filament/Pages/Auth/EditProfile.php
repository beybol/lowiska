<?php

namespace App\Filament\Pages\Auth;

use App\Models\User;
use App\Rules\PhoneNumber;
use App\Services\PortalRoutes;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use SensitiveParameter;

/**
 * Profil konta w panelu admina i w panelu łowiska (zadanie 066, R3) — ta sama strona w obu providerach: imię,
 * nazwisko, telefon, język konta, hasło. Profil wędkarza żyje w portalu („Moje konto").
 *
 * ⚠️ E-mail jest tożsamością — pole wyłączone i NIE dehydrowane, a `mutateFormDataBeforeSave()` usuwa go także
 * wtedy, gdyby trafił do stanu (stan komponentu to dane od klienta). Zmiana e-maila — zadanie 069.
 * ⚠️ Język konta ≠ język interfejsu panelu (ten zmienia przełącznik w menu) — język konta steruje mailami.
 * Konto bez hasła (Google, `has_password = false`, M8) ustawia hasło bez pola „obecne hasło".
 */
class EditProfile extends BaseEditProfile
{
    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->getNameFormComponent(),
                TextInput::make('surname')
                    ->label(__('Surname'))
                    ->required()
                    ->maxLength(255),
                $this->getEmailFormComponent(),
                TextInput::make('phone')
                    ->label(__('Phone'))
                    ->tel()
                    ->maxLength(30)
                    ->rules([new PhoneNumber]),
                Select::make('locale')
                    ->label(__('Account language'))
                    ->options(PortalRoutes::LOCALE_NAMES)
                    ->in(PortalRoutes::LOCALES)
                    ->required()
                    ->selectablePlaceholder(false)
                    ->helperText(__('Language of emails. The panel language is changed with the switch in the menu.')),
                $this->getPasswordFormComponent(),
                $this->getPasswordConfirmationFormComponent(),
                $this->getCurrentPasswordFormComponent(),
            ]);
    }

    protected function getNameFormComponent(): Component
    {
        return TextInput::make('name')
            ->label(__('Name'))
            ->required()
            ->maxLength(255)
            ->autofocus();
    }

    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('email')
            ->label(__('Email'))
            ->disabled()
            ->dehydrated(false);
    }

    protected function getCurrentPasswordFormComponent(): Component
    {
        return parent::getCurrentPasswordFormComponent()
            ->visible(fn (Get $get): bool => $this->profileUser()->has_password && filled($get('password')));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['locale'] ??= in_array(app()->getLocale(), PortalRoutes::LOCALES, true) ? app()->getLocale() : PortalRoutes::DEFAULT_LOCALE;

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(#[SensitiveParameter] array $data): array
    {
        unset($data['email']);

        return $data;
    }

    private function profileUser(): User
    {
        /** @var User $user */
        $user = $this->getUser();

        return $user;
    }
}
