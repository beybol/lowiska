<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AnglerAccount;
use App\Services\AnglerLinkProposals;
use App\Services\Permits\AnglerPermitView;
use App\Services\Permits\PermitGuardians;
use App\Services\Permits\PermitLinking;
use App\Services\PortalRoutes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * „Moje pozwolenia" w koncie wędkarza (zadanie 068): lista w grupach, szczegóły z danych zamrożonych w zakupie,
 * „Potwierdź" / „To nie ja" dla oczekującego (R16, R87) i rezygnacja (ta sama reguła co link z maila, R84/R85).
 *
 * ⚠️ Id pozwolenia z adresu wyszukuje WYŁĄCZNIE `AnglerAccount::findPermit()` — zakres relacji `linked` zalogowanego
 * konta; obce pozwolenie → 404. Akcje sprawdzają relację ponownie pod blokadą (`PermitLinking::*FromAccount()`).
 */
class AccountPermitController extends Controller
{
    public function __construct(
        private readonly AnglerAccount $account = new AnglerAccount,
        private readonly PermitLinking $linking = new PermitLinking,
        private readonly AnglerLinkProposals $proposals = new AnglerLinkProposals,
    ) {}

    public function index(Request $request): View
    {
        $user = $this->user($request);

        return view('portal.account.permits', [
            'user' => $user,
            'groups' => AnglerPermitView::groups($this->account->permits($user)->get()),
        ]);
    }

    public function show(Request $request, string $permit): View
    {
        $user = $this->user($request);
        $purchase = $this->account->findPermit($user, $permit);

        return view('portal.account.permit', [
            'user' => $user,
            'permit' => $purchase,
            'fishery' => $purchase->fishery,
            'reservations' => $this->account->permitReservations($user, $purchase),
            'limits' => AnglerPermitView::limits($purchase),
            'resignProblem' => $purchase->anglerResignProblem(),
            // R17: łowiska zakresu z propozycją połączenia (067) — wyłącznie przy niepołączonym rekordzie na zweryfikowany adres.
            'unlinked' => AnglerPermitView::unlinkedScope($purchase, $this->proposals->forUser($user)),
        ]);
    }

    public function confirm(Request $request, string $permit): RedirectResponse
    {
        $user = $this->user($request);
        $purchase = $this->account->findPermit($user, $permit);
        $confirmed = $this->linking->confirmFromAccount($purchase, $user);

        return redirect()->back(fallback: PortalRoutes::accountUrl('permits'))
            ->with('account_notice', $confirmed ? __('Permit confirmed.') : __('This permit can no longer be confirmed.'));
    }

    public function notMe(Request $request, string $permit): RedirectResponse
    {
        $user = $this->user($request);
        $purchase = $this->account->findPermit($user, $permit);
        $reported = $this->linking->notMeFromAccount($purchase, $user);

        return redirect()->to(PortalRoutes::accountUrl('permits'))
            ->with('account_notice', $reported
                ? __('Thank you for letting us know. The fishery will check the permit.')
                : __('This permit can no longer be confirmed.'));
    }

    public function resignForm(Request $request, string $permit): View|RedirectResponse
    {
        $user = $this->user($request);
        $purchase = $this->account->findPermit($user, $permit);
        $problem = $purchase->anglerResignProblem();

        if ($problem !== null) {
            return $this->backToPermit($purchase->getKey(), AnglerPermitView::resignBlockedMessage($problem));
        }

        return view('portal.account.permit-resign', [
            'user' => $user,
            'permit' => $purchase,
            'fishery' => $purchase->fishery,
            // Rezygnacja opiekuna anuluje kaskadowo pozwolenia dzieci — jak na stronie z linku w mailu.
            'childrenNotice' => PermitGuardians::anglerNotice($purchase),
        ]);
    }

    public function resign(Request $request, string $permit): RedirectResponse
    {
        $user = $this->user($request);
        $purchase = $this->account->findPermit($user, $permit);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);

        $outcome = $this->linking->resignFromAccount($purchase, $user, $data['reason'] ?? null);

        return $this->backToPermit($purchase->getKey(), $outcome->succeeded
            ? __('Your permit has been cancelled. The fishery will contact you about the refund.')
            : AnglerPermitView::resignBlockedMessage($outcome->problem));
    }

    private function backToPermit(int $permitId, ?string $notice): RedirectResponse
    {
        return redirect()->to(PortalRoutes::accountUrl('permit', null, $permitId))
            ->with('account_notice', $notice ?? __('This permit can no longer be cancelled.'));
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
