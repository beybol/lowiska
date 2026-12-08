<?php

namespace App\Http\Controllers\Portal;

use App\Enums\AnglerDataField;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AnglerDataSharing;
use App\Services\AnglerPhotos;
use App\Services\PortalRoutes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * „Dane dodatkowe" w koncie wędkarza (zadanie 072): numer karty wędkarskiej i zdjęcie (lista pól zamknięta, R22) oraz
 * lista udostępnień łowiskom (R27). Wędkarz uzupełnia i zmienia dane sam; łowisko ich nie edytuje.
 *
 * ⚠️ Reguły (blokada usunięcia, udostępnienia) liczy wyłącznie `AnglerDataSharing` — kontroler tylko waliduje wejście
 * i pokazuje wynik. Usunięcie pola udostępnianego połączonemu łowisku — odmowa z nazwą łowiska (R28, R90).
 */
class AccountDetailsController extends Controller
{
    public function show(Request $request): View
    {
        $user = $this->user($request);

        return view('portal.account.details', [
            'user' => $user,
            'profile' => $user->anglerProfile,
            'shares' => AnglerDataSharing::sharesFor($user),
        ]);
    }

    public function updateCard(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('card', [
            'card_number' => ['nullable', 'string', 'max:'.AnglerDataSharing::CARD_NUMBER_MAX],
        ]);

        $blocking = AnglerDataSharing::saveCardNumber($this->user($request), $data['card_number'] ?? null);

        return $blocking === []
            ? $this->saved(__('Your fishing card number has been saved.'))
            : $this->blocked(AnglerDataField::CardNumber, $blocking);
    }

    public function updatePhoto(Request $request): RedirectResponse
    {
        $request->validateWithBag('photo', [
            'photo' => ['required', ...AnglerPhotos::rules()],
        ], [
            'photo.mimetypes' => __('Choose a JPG, PNG or WebP photo.'),
            'photo.max' => __('The photo can be up to 5 MB.'),
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('photo');

        try {
            AnglerDataSharing::savePhoto($this->user($request), $file);
        } catch (ValidationException $exception) {
            // Plik nie do odczytania jako zdjęcie — błąd pola w worku tej karty, jak błędy walidacji wyżej.
            throw $exception->errorBag('photo');
        }

        return $this->saved(__('Your photo has been saved.'));
    }

    public function removePhoto(Request $request): RedirectResponse
    {
        $blocking = AnglerDataSharing::remove($this->user($request), AnglerDataField::Photo);

        return $blocking === []
            ? $this->saved(__('Your photo has been removed.'))
            : $this->blocked(AnglerDataField::Photo, $blocking);
    }

    /**
     * @param  list<string>  $fisheries
     */
    private function blocked(AnglerDataField $field, array $fisheries): RedirectResponse
    {
        $message = $field === AnglerDataField::Photo
            ? __('You cannot remove the photo. You share it with :fisheries. You can replace it with a new one.', ['fisheries' => implode(', ', $fisheries)])
            : __('You cannot remove the fishing card number. You share it with :fisheries. You can change it to a new one.', ['fisheries' => implode(', ', $fisheries)]);

        return redirect()->to(PortalRoutes::accountUrl('details'))->with('account_blocked', $message);
    }

    private function saved(string $message): RedirectResponse
    {
        return redirect()->to(PortalRoutes::accountUrl('details'))->with('account_notice', $message);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
