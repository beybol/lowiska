<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AnglerDataSharing;
use App\Services\AnglerLinking;
use App\Services\AnglerLinkProposals;
use App\Services\ConsentRegistry;
use App\Services\PortalRoutes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * „Do połączenia" w koncie wędkarza (zadanie 067): „Przekaż dane do łowiska" (zgody łowiska i telefon, ta sama logika
 * co połączenie z linku — `AnglerLinking::linkFromAccount()`) i „To nie moje" (`AnglerLinkProposals::reject()`).
 *
 * ⚠️ Id propozycji z adresu wyszukuje WYŁĄCZNIE `AnglerLinkProposals::find()` — zakres zweryfikowanego adresu
 * zalogowanego konta; obca relacja → 404. Zapis sprawdza propozycję ponownie pod blokadą wiersza relacji.
 */
class AccountLinkController extends Controller
{
    public function __construct(
        private readonly AnglerLinkProposals $proposals = new AnglerLinkProposals,
        private readonly AnglerLinking $linking = new AnglerLinking,
        private readonly ConsentRegistry $consents = new ConsentRegistry,
    ) {}

    public function link(Request $request, string $proposal): View
    {
        $user = $this->user($request);
        $angler = $this->proposals->find($user, $proposal);

        return view('portal.account.link', [
            'user' => $user,
            'angler' => $angler,
            'fishery' => $angler->fishery,
            'fisheryDocuments' => $this->consents->requiredFisheryDocuments($angler->fishery),
            // Sam FAKT rozbieżności — numeru podanego łowisku ten ekran nie pokazuje (R167): wędkarz wybiera numer z konta
            // albo „zostaw numer, który ma łowisko"; numer łowiska nie trafia też do profilu (`AnglerLinkAttempt`).
            'phoneConflict' => $this->linking->hasPhoneConflict($angler, $user),
            // Dane dodatkowe wymagane przez łowisko — połączenie je udostępnia (zadanie 072, R97).
            'requiredData' => AnglerDataSharing::linkPreview($user, $angler->fishery),
        ]);
    }

    public function linkSubmit(Request $request, string $proposal): RedirectResponse
    {
        $user = $this->user($request);
        $angler = $this->proposals->find($user, $proposal);
        $documents = $this->consents->requiredFisheryDocuments($angler->fishery);
        $data = $request->validate(
            ['phone' => ['nullable', 'in:profile,fishery'], ...ConsentRegistry::rules($documents)],
            ConsentRegistry::messages($documents),
        );

        $linked = $this->linking->linkFromAccount($angler, $user, $documents, $data['phone'] ?? 'profile', $request->ip());

        return redirect()->to(PortalRoutes::accountUrl('reservations'))
            ->with('account_notice', $linked !== null
                ? __('Your account is linked with :fishery. Its reservations and permits are now in your account.', ['fishery' => $angler->fishery->name])
                : __('This proposal is no longer available.'));
    }

    public function reject(Request $request, string $proposal): View
    {
        $user = $this->user($request);
        $angler = $this->proposals->find($user, $proposal);

        return view('portal.account.reject', [
            'user' => $user,
            'angler' => $angler,
            'fishery' => $angler->fishery,
        ]);
    }

    public function rejectSubmit(Request $request, string $proposal): RedirectResponse
    {
        $user = $this->user($request);
        $angler = $this->proposals->find($user, $proposal);
        $rejected = $this->proposals->reject($angler, $user);

        return redirect()->to(PortalRoutes::accountUrl('reservations'))
            ->with('account_notice', $rejected
                ? __('We have let :fishery know that the records saved under your address are not yours.', ['fishery' => $angler->fishery->name])
                : __('This proposal is no longer available.'));
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
