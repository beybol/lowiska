<?php

namespace App\Services\Orders\Fulfilment;

use App\Enums\AnglerLinkStatus;
use App\Models\Fishery;
use App\Models\FisheryAngler;
use App\Models\Order;
use App\Models\User;
use App\Services\AnglerDataSharing;
use App\Services\AnglerLinking;

/**
 * Relacja wędkarza z łowiskiem sprzedaży dla REALIZOWANEGO zamówienia (zadanie 077, ADR-036, R137, R138) — wspólna
 * dla realizatorów obu rodzajów pozycji (pozwolenie — 077, rezerwacja — 076). Do opłacenia zamówienie wskazuje
 * wyłącznie konto; łowisko poznaje wędkarza dopiero tutaj.
 *
 * Która relacja, w tej kolejności:
 * 1. zapisana już na zamówieniu (`orders.fishery_angler_id`) — wcześniejsza pozycja tej samej realizacji;
 * 2. relacja konta w łowisku sprzedaży (`unique(fishery_id, user_id)`): połączona zostaje, a niepołączona
 *    (np. z cofniętym dostępem) łączy się ponownie — zakup jest zgodą na przekazanie danych;
 * 3. relacja BEZ konta na adres konta — „dane od łowiska", także odrzucona przez „To nie moje" z 067 (R74, R138):
 *    zostaje połączona, druga relacja nie powstaje. Wyłącznie dla konta ze zweryfikowanym adresem — zakup go wymaga;
 * 4. nowa relacja, od razu `linked`, z danymi konta z chwili zakupu.
 *
 * Każde połączenie idzie przez `AnglerLinking::linkFromPurchase()` (wspólny rdzeń: osoba w organizacji, dane dodatkowe
 * z 072). Relacja połączona wcześniej dostaje tylko udostępnienie pól wymaganych dziś (`AnglerDataSharing::shareRequired()`).
 *
 * ⚠️ Woła się WEWNĄTRZ transakcji `OrderFulfilment`, po blokadach stanowiska i rodzajów pozwoleń — relacja jest
 * w kolejności blokad za nimi, przed organizacją (`pozwolenia-wedkarzy.md` §2). Odmowa to `OrderItemRefused`.
 */
final class PurchaseRelation
{
    public function __construct(private readonly AnglerLinking $linking) {}

    public function for(Order $order): FisheryAngler
    {
        $fishery = $order->fishery;
        $user = $order->user;

        if (! $fishery instanceof Fishery || ! $user instanceof User) {
            throw new OrderItemRefused('the order has no fishery or no account');
        }

        if ($order->fishery_angler_id !== null) {
            return FisheryAngler::query()->whereKey($order->fishery_angler_id)->lockForUpdate()->first()
                ?? throw new OrderItemRefused('the angler relation of the order is gone');
        }

        $angler = $this->linked($this->candidate($fishery, $user), $user);
        $order->update(['fishery_angler_id' => $angler->getKey()]);

        return $angler;
    }

    /** Relacja konta, relacja bez konta na adres konta albo nowa — zablokowana, jeszcze niekoniecznie połączona. */
    private function candidate(Fishery $fishery, User $user): FisheryAngler
    {
        $own = FisheryAngler::query()
            ->where('fishery_id', $fishery->getKey())
            ->where('user_id', $user->getKey())
            ->lockForUpdate()
            ->first();

        if ($own !== null) {
            return $own;
        }

        $email = FisheryAngler::normalizeEmail($user->email);
        $byEmail = $email === null ? null : FisheryAngler::query()
            ->where('fishery_id', $fishery->getKey())
            ->where('given_email_normalized', $email)
            ->lockForUpdate()
            ->first();

        // Kolacja bazy zrównuje akcenty — adres musi być równy DOKŁADNIE (jak propozycje połączenia, 067).
        if ($byEmail !== null && $byEmail->user_id === null && $byEmail->given_email_normalized === $email && $user->hasVerifiedEmail()) {
            return $byEmail;
        }

        // Adres zajęty w tym łowisku przez inną relację (`unique(fishery_id, given_email_normalized)`) — nowa relacja
        // powstaje bez adresu; łowisko i tak widzi dane konta, dopóki relacja jest połączona.
        return FisheryAngler::query()->create([
            'fishery_id' => $fishery->getKey(),
            'status' => AnglerLinkStatus::Unlinked,
            'given_name' => trim($user->name.' '.($user->surname ?? '')),
            'given_email' => $byEmail === null ? $user->email : null,
            'given_phone' => $user->phone,
        ]);
    }

    private function linked(FisheryAngler $angler, User $user): FisheryAngler
    {
        if ($angler->status === AnglerLinkStatus::Linked && (int) $angler->user_id === (int) $user->getKey()) {
            AnglerDataSharing::shareRequired($angler, $user);

            return $angler;
        }

        $linked = $this->linking->linkFromPurchase($angler, $user)
            ?? throw new OrderItemRefused('the angler relation was linked to another account in the meantime');

        if ($linked->revoked_at !== null) {
            $linked->forceFill(['revoked_at' => null])->save();
        }

        return $linked;
    }
}
