<?php

namespace App\Http\Controllers\Portal;

use App\Enums\PermitSaleProblem;
use App\Http\Controllers\Controller;
use App\Services\Permits\AnglerPermitView;
use App\Services\Permits\PermitGuardians;
use App\Services\Permits\PermitLinking;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Strona portalu pod tokenem z maila o pozwoleniu wędkarza (zadanie 062, R2): „Zrezygnuj" (tylko przed
 * rozpoczęciem ważności) albo „To nie ja" dla JEDNEGO pozwolenia. Potwierdzenie idzie wspólną stroną
 * rezerwacji (`ReservationLinkController::confirm`, token relacji wędkarza).
 *
 * ⚠️ Stan zmienia wyłącznie POST (formularz z CSRF) — GET tylko pokazuje; klient pocztowy i skaner linków
 * otwierają adres GET-em. Limit prób na adres IP wspólny ze stronami rezerwacji (`routes/web.php`).
 */
class PermitLinkController extends Controller
{
    public function __construct(private readonly PermitLinking $linking = new PermitLinking) {}

    public function manage(string $token): Response
    {
        ['purchase' => $purchase, 'expired' => $expired] = $this->linking->findByManageToken($token);

        if ($purchase === null) {
            return $this->invalid($expired);
        }

        // Reguła rezygnacji wspólna z kontem (068, R84/R85) — przy rezerwacjach na pozwoleniu i płatności online strona
        // wyjaśnia, dlaczego przycisku nie ma.
        $problem = $purchase->anglerResignProblem();

        return response()->view('portal.permit.manage', [
            'purchase' => $purchase,
            'fishery' => $purchase->fishery,
            'canResign' => $problem === null,
            'resignBlocked' => in_array($problem, [PermitSaleProblem::HasReservations, PermitSaleProblem::PaidOnline], true)
                ? AnglerPermitView::resignBlockedMessage($problem)
                : null,
            // Rezygnacja opiekuna anuluje kaskadowo pozwolenia dzieci (przegląd 058–064) — wędkarz widzi to przed kliknięciem.
            'childrenNotice' => $problem === null ? PermitGuardians::anglerNotice($purchase) : null,
            'token' => $token,
        ]);
    }

    public function manageSubmit(Request $request, string $token): Response
    {
        ['purchase' => $purchase, 'expired' => $expired] = $this->linking->findByManageToken($token);

        if ($purchase === null) {
            return $this->invalid($expired);
        }

        $data = $request->validate([
            'action' => ['required', 'in:resign,not_me'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($data['action'] === 'not_me') {
            $this->linking->notMe($purchase);

            return response()->view('portal.reservation.done', [
                'heading' => __('Thank you for letting us know'),
                'message' => __('The request has been withdrawn. The fishery will check the permit — your address will not receive further messages about it.'),
                'fishery' => $purchase->fishery,
            ]);
        }

        $outcome = $this->linking->resign($purchase, $data['reason'] ?? null);

        if (! $outcome->succeeded) {
            // Tekst z powodu odmowy — pozwolenie mogło zostać anulowane przez łowisko między otwarciem strony a kliknięciem.
            return response()->view('portal.reservation.done', [
                'heading' => __('The permit can no longer be cancelled'),
                'message' => AnglerPermitView::resignBlockedMessage($outcome->problem)
                    ?? __('The permit is already valid. If you need to change it, contact the fishery.'),
                'fishery' => $purchase->fishery,
            ], 409);
        }

        return response()->view('portal.reservation.done', [
            'heading' => __('Permit cancelled'),
            'message' => __('Your permit has been cancelled. The fishery will contact you about the refund.'),
            'fishery' => $purchase->fishery,
        ]);
    }

    private function invalid(bool $expired): Response
    {
        return response()->view('portal.reservation.done', [
            'heading' => $expired ? __('This link has expired') : __('This link is no longer valid'),
            'message' => __('The link has already been used or is incorrect. If you need to change the permit, contact the fishery.'),
            'fishery' => null,
        ], $expired ? 410 : 404);
    }
}
