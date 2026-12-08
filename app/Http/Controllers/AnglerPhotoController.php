<?php

namespace App\Http\Controllers;

use App\Enums\AnglerDataField;
use App\Models\FisheryAngler;
use App\Models\PermitPurchase;
use App\Models\User;
use App\Services\AnglerDataSharing;
use App\Services\AnglerPhotos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Odczyt zdjęć wędkarzy (zadanie 072, R94) — JEDYNA droga do pliku: dysk prywatny, bez publicznego adresu.
 *
 * - `account` — właściciel konta, własne zdjęcie (bieżące);
 * - `angler` — łowisko relacji: dostęp do łowiska (`FisheryPolicy::view`) i zdjęcie udostępnione temu łowisku przy
 *   relacji `linked` (`AnglerDataSharing::visibleValue()`) — zdjęcie bieżące z konta;
 * - `permit` — kopia przy pozwoleniu: łowisko z zamrożonego zakresu pozwolenia (`PermitPurchasePolicy::viewHolderData`).
 *
 * ⚠️ W każdym innym przypadku **404**, nie 403 — adres nie zdradza, czy rekord albo zdjęcie istnieje.
 */
class AnglerPhotoController extends Controller
{
    public function account(Request $request): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();

        return AnglerPhotos::response($user->anglerProfile?->photo_path);
    }

    public function angler(Request $request, string $angler): StreamedResponse
    {
        $record = FisheryAngler::query()->with(['fishery', 'user.anglerProfile'])->find((int) $angler);

        abort_if($record === null || $record->fishery === null || Gate::denies('view', $record->fishery), 404);

        return AnglerPhotos::response(AnglerDataSharing::visibleValue($record, AnglerDataField::Photo));
    }

    public function permit(Request $request, string $permit): StreamedResponse
    {
        $purchase = PermitPurchase::query()->with('coveredFisheries')->find((int) $permit);

        abort_if($purchase === null || Gate::denies('viewHolderData', $purchase), 404);

        return AnglerPhotos::response($purchase->holder_photo_path);
    }

    /** Adres zdjęcia wędkarza w panelu — z wersją, żeby po zmianie zdjęcia przeglądarka nie pokazała starego. */
    public static function anglerUrl(FisheryAngler $angler): string
    {
        return route('angler-photos.angler', [
            'angler' => $angler->getKey(),
            'v' => $angler->user?->anglerProfile?->photo_updated_at?->getTimestamp(),
        ]);
    }

    public static function permitUrl(PermitPurchase $purchase): string
    {
        return route('angler-photos.permit', ['permit' => $purchase->getKey()]);
    }
}
