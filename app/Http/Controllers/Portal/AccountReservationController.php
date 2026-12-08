<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Models\User;
use App\Services\AnglerAccount;
use App\Services\AnglerLinking;
use App\Services\AnglerLinkProposals;
use App\Services\AnglerReservationView;
use App\Services\PortalRoutes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * „Moje rezerwacje" w koncie wędkarza (zadanie 066): lista, szczegóły z zamrożonych warunków, „Potwierdź" (M2)
 * i rezygnacja (R1 — ta sama ścieżka co „Zrezygnuj" z maila, `AnglerLinking::resign()`).
 *
 * ⚠️ Id rezerwacji z adresu wyszukuje WYŁĄCZNIE `AnglerAccount::find()` — zakres relacji `linked` zalogowanego konta;
 * obca rezerwacja → 404.
 */
class AccountReservationController extends Controller
{
    public function __construct(
        private readonly AnglerAccount $account = new AnglerAccount,
        private readonly AnglerLinking $linking = new AnglerLinking,
        private readonly AnglerLinkProposals $proposals = new AnglerLinkProposals,
    ) {}

    public function index(Request $request): View
    {
        $user = $this->user($request);

        return view('portal.account.reservations', [
            'user' => $user,
            'upcoming' => $this->account->upcoming($user),
            'history' => $this->account->history($user)->withPath(PortalRoutes::accountUrl('reservations')),
            'fisheries' => $this->account->linkedAnglers($user)->map(fn ($angler) => $angler->fishery?->name)->filter()->values(),
            // „Do połączenia" nad listą (zadanie 067, R11) — nazwa łowiska i liczby, nic z rekordu.
            'proposals' => $this->proposals->forUser($user),
        ]);
    }

    public function show(Request $request, string $reservation): View
    {
        $user = $this->user($request);
        $record = $this->account->find($user, $reservation);

        return view('portal.account.reservation', [
            'user' => $user,
            'reservation' => $record,
            'fishery' => $record->fishery,
            'angler' => $record->angler,
        ]);
    }

    public function confirm(Request $request, string $reservation): RedirectResponse
    {
        $user = $this->user($request);
        $record = $this->account->find($user, $reservation);

        $confirmed = AnglerReservationView::canConfirm($record) && $this->linking->confirmFromAccount($record, $user);

        return redirect()->back(fallback: PortalRoutes::accountUrl('reservations'))
            ->with('account_notice', $confirmed ? __('Reservation confirmed.') : __('This reservation can no longer be confirmed.'));
    }

    public function resignForm(Request $request, string $reservation): View|RedirectResponse
    {
        $user = $this->user($request);
        $record = $this->account->find($user, $reservation);

        if (! AnglerReservationView::canResign($record)) {
            return $this->cannotResign($record);
        }

        return view('portal.account.resign', [
            'user' => $user,
            'reservation' => $record,
            'fishery' => $record->fishery,
            'refund' => AnglerReservationView::refundPreview($record),
        ]);
    }

    public function resign(Request $request, string $reservation): RedirectResponse
    {
        $user = $this->user($request);
        $record = $this->account->find($user, $reservation);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);

        if (! AnglerReservationView::canResign($record)) {
            return $this->cannotResign($record);
        }

        // Relacja sprawdzana ponownie pod blokadą — zakres odczytu konta widział ją przed kliknięciem.
        $outcome = $this->linking->resignFromAccount($record, $user, $data['reason'] ?? null);

        return redirect()->to(PortalRoutes::accountUrl('reservation', null, $record->getKey()))
            ->with('account_notice', $outcome->succeeded
                ? __('Your reservation has been cancelled. The fishery sees the cancellation in its reservation list.')
                : __('This reservation can no longer be cancelled.'));
    }

    /** Rezerwacja opłacona online dostaje wyjaśnienie z odesłaniem do łowiska (076 R142), każda inna — „już nie można". */
    private function cannotResign(Reservation $reservation): RedirectResponse
    {
        return redirect()->to(PortalRoutes::accountUrl('reservation', null, $reservation->getKey()))
            ->with('account_notice', AnglerReservationView::resignBlockedMessage($reservation) ?? __('This reservation can no longer be cancelled.'));
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
