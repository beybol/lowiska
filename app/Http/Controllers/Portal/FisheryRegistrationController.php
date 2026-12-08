<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\PhoneNumber;
use App\Services\ConsentRegistry;
use App\Services\FisheryAccountRegistration;
use App\Services\PortalLocale;
use App\Services\PortalRoutes;
use Filament\Facades\Filament;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Strona „Załóż konto łowiska" (zadanie 065, R3) — jedna strona, dwa stany:
 * - gość: formularz nowego konta z dokumentami Fisherya dla łowisk; „Zaloguj się" wraca tu po logowaniu
 *   (hasłem albo przez Google), bo `signIn()` zapisuje ten adres jako zamierzony;
 * - zalogowany bez organizacji: potwierdzenie dla bieżącego konta (zachowuje relacje z łowiskami).
 * Konto, które już należy do organizacji, trafia prosto do `/owner`.
 *
 * Wejście wyłącznie z landingu „Dla łowisk" (R2). Rejestracji w panelach Filamenta nie ma.
 */
class FisheryRegistrationController extends Controller
{
    public function __construct(private readonly FisheryAccountRegistration $registration = new FisheryAccountRegistration) {}

    public function show(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user instanceof User && $user->hasOrganization()) {
            return redirect()->to(Filament::getPanel('owner')->getUrl());
        }

        return view('portal.fishery-registration', [
            'user' => $user instanceof User ? $user : null,
            'documents' => $this->registration->documents(),
            'action' => route(PortalRoutes::fisheryRegistrationRouteName(app()->getLocale()).'.submit'),
            'signInUrl' => route(PortalRoutes::fisheryRegistrationRouteName(app()->getLocale()).'.sign-in'),
        ]);
    }

    /** „Masz już konto? Zaloguj się" — logowanie (hasło, Google, 2FA) wraca na tę stronę przez `intended()`. */
    public function signIn(): RedirectResponse
    {
        session()->put('url.intended', PortalRoutes::fisheryRegistrationUrl());

        return redirect()->route('login');
    }

    public function submit(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user instanceof User && $user->hasOrganization()) {
            return redirect()->to(Filament::getPanel('owner')->getUrl());
        }

        $documents = $this->registration->documents();
        $consentRules = ConsentRegistry::rules($documents);
        $messages = ConsentRegistry::messages($documents);

        if ($user instanceof User) {
            $request->validate($consentRules, $messages);
            $this->registration->grant($user, $documents, $request->ip());

            return redirect()->to($this->wizardUrl());
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'surname' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'phone' => ['nullable', 'string', 'max:30', new PhoneNumber],
            'password' => ['required', 'confirmed', Password::defaults()],
            ...$consentRules,
        ], $messages);

        $user = $this->registration->register([...$data, 'locale' => PortalLocale::forNewAccount($request)], $documents, $request->ip());

        event(new Registered($user));
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->to($this->wizardUrl());
    }

    /** Kreator łowiska w panelu właściciela — pierwszy krok konta łowiska. */
    private function wizardUrl(): string
    {
        return route('filament.owner.resources.fisheries.create');
    }
}
