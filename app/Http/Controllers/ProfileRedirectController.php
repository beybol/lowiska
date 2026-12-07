<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\PanelHome;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * `GET /profile` (zadanie 066, R3) — profilu Breeze nie ma; stary adres prowadzi do profilu właściwego dla konta.
 */
class ProfileRedirectController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        return redirect()->to(PanelHome::profileUrlFor($user));
    }
}
