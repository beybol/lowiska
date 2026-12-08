<?php

namespace App\Http\Controllers\Portal;

use App\Enums\ConsentContext;
use App\Enums\ConsentSender;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\PhoneNumber;
use App\Services\AccountPasswordChange;
use App\Services\AnglerAccount;
use App\Services\ConsentRegistry;
use App\Services\NotificationPreferences;
use App\Services\PortalRoutes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Profil w koncie wędkarza (zadanie 066): karty Dane, Hasło, Zgody, Powiadomienia, Połączone łowiska — każda karta
 * zapisuje się osobno (własny formularz, worek błędów i komunikat), więc błąd hasła nie gubi zmian w danych.
 *
 * ⚠️ E-mail jest tożsamością — tylko do odczytu (zmiana: zadanie 069); formularz go nie przyjmuje. Telefon zmienia
 * się tylko w profilu (R5). Zgody marketingowe zapisuje wyłącznie `ConsentRegistry` (nowe zdarzenie, R6).
 */
class AccountProfileController extends Controller
{
    public function __construct(
        private readonly AnglerAccount $account = new AnglerAccount,
        private readonly ConsentRegistry $consents = new ConsentRegistry,
        private readonly NotificationPreferences $preferences = new NotificationPreferences,
    ) {}

    public function show(Request $request): View
    {
        $user = $this->user($request);
        $marketing = [];

        foreach (ConsentRegistry::PROFILE_MARKETING_CHANNELS as $channel) {
            $marketing[$channel->value] = $this->consents->marketingAllowed($user, ConsentSender::Fisherya, $channel);
        }

        $notifications = [];

        foreach (NotificationPreferences::PROFILE_CHANNELS as $channel) {
            $notifications[$channel->value] = $this->preferences->allows($user, $channel);
        }

        return view('portal.account.profile', [
            'user' => $user,
            'documents' => $this->consents->acceptedDocuments($user),
            'marketing' => $marketing,
            'notifications' => $notifications,
            'anglers' => $this->account->linkedAnglers($user),
        ]);
    }

    public function updateDetails(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('details', [
            'name' => ['required', 'string', 'max:255'],
            'surname' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30', new PhoneNumber],
            'locale' => ['required', Rule::in(PortalRoutes::LOCALES)],
        ]);

        $this->user($request)->update($data);

        return $this->saved(__('Your details have been saved.'));
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $user = $this->user($request);

        // Konto założone przez Google nie zna hasła (`has_password = false`, M8) — „Ustaw hasło" bez obecnego.
        $data = $request->validateWithBag('password', [
            'current_password' => $user->has_password ? ['required', 'current_password'] : ['exclude'],
            'password' => ['required', Password::defaults(), 'confirmed'],
        ]);

        // Inne sesje konta wygasają, a właściciel adresu dostaje mail o zmianie (R265).
        AccountPasswordChange::apply($request, $user, $data['password']);

        return $this->saved(__('Your password has been saved.'));
    }

    public function updateConsents(Request $request): RedirectResponse
    {
        $user = $this->user($request);

        foreach (ConsentRegistry::PROFILE_MARKETING_CHANNELS as $channel) {
            $this->consents->recordPlatformMarketing(
                $user,
                $channel,
                $request->boolean('marketing.'.$channel->value),
                ConsentContext::Profile,
                $request->ip(),
            );
        }

        return $this->saved(__('Your consents have been saved.'));
    }

    public function updateNotifications(Request $request): RedirectResponse
    {
        $user = $this->user($request);

        foreach (NotificationPreferences::PROFILE_CHANNELS as $channel) {
            $this->preferences->set($user, $channel, $request->boolean('notifications.'.$channel->value));
        }

        return $this->saved(__('Your notification preferences have been saved.'));
    }

    private function saved(string $message): RedirectResponse
    {
        return redirect()->to(PortalRoutes::accountUrl('profile'))->with('account_notice', $message);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
