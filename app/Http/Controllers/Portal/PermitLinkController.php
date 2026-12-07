<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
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

        return response()->view('portal.permit.manage', [
            'purchase' => $purchase,
            'fishery' => $purchase->fishery,
            'canResign' => $purchase->beforeValidity(),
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

        if (! $this->linking->resign($purchase, $data['reason'] ?? null)->succeeded) {
            return response()->view('portal.reservation.done', [
                'heading' => __('The permit can no longer be cancelled'),
                'message' => __('The permit is already valid. If you need to change it, contact the fishery.'),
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
