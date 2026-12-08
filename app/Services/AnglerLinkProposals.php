<?php

namespace App\Services;

use App\Enums\AnglerLinkStatus;
use App\Filament\Resources\FisheryResource;
use App\Mail\AnglerLinkRejectedMail;
use App\Models\Fishery;
use App\Models\FisheryAngler;
use App\Models\PermitPurchase;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Booking\ReservationBooking;
use App\Services\Permits\PermitSale;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Propozycje połączenia konta z łowiskami (zadanie 067, TODO-7) — „Do połączenia" w „Moich rezerwacjach".
 *
 * ⚠️ **JEDYNY dom reguły „co proponujemy kontu"** (`stillProposed()` i jej odpowiednik w SQL `query()`): relacja
 * bez konta, w stanie `unlinked`/`pending`, nieodrzucona, z adresem podanym łowisku RÓWNYM dokładnie adresowi konta
 * (kolacja `utf8mb4_unicode_ci` zrównuje akcenty — zapytanie jest pierwszym sitem, `autoryzacja.md` §6), konto
 * ze zweryfikowanym adresem, w łowisku, w którym konto nie ma jeszcze relacji (R79). Konto założone samodzielnie
 * NIGDY nie łączy się samo — dopiero „Przekaż dane do łowiska" (`AnglerLinking::linkFromAccount()`).
 *
 * Przed połączeniem wędkarz widzi WYŁĄCZNIE nazwę łowiska i liczby rezerwacji i pozwoleń (R11, R80) — nic
 * z danych rekordu. Id propozycji z adresu to dana od klienta: `find()` szuka tylko w zakresie konta (obca → 404).
 */
final class AnglerLinkProposals
{
    public function __construct(
        private readonly ReservationBooking $booking = new ReservationBooking,
        private readonly PermitSale $permits = new PermitSale,
    ) {}

    /**
     * Propozycje konta z liczbami rezerwacji i pozwoleń (wszystkie statusy — to, co wędkarz zobaczy po połączeniu, R80).
     * Konto z niezweryfikowanym adresem — pusto.
     *
     * @return Collection<int, FisheryAngler>
     */
    public function forUser(User $user): Collection
    {
        if (! self::verified($user)) {
            return new Collection;
        }

        return $this->query($user)
            ->with('fishery')
            ->withCount(['reservations', 'permitPurchases'])
            ->orderBy('id')
            ->get()
            ->filter(fn (FisheryAngler $angler): bool => self::sameAddress($angler, $user))
            ->values();
    }

    /** Propozycja konta po id z adresu — spoza zakresu: 404. */
    public function find(User $user, int|string $id): FisheryAngler
    {
        $angler = self::verified($user)
            ? $this->query($user)->with('fishery')->whereKey((int) $id)->first()
            : null;

        if ($angler === null || ! self::sameAddress($angler, $user)) {
            throw (new ModelNotFoundException)->setModel(FisheryAngler::class, [$id]);
        }

        return $angler;
    }

    /**
     * Czy relacja jest WCIĄŻ propozycją dla konta — sprawdzane na zablokowanym wierszu relacji przed połączeniem
     * i przed odrzuceniem (kryterium akceptacji 067): równoległe połączenie z innym kontem, poprawka adresu albo
     * wcześniejsze odrzucenie wygrywają.
     */
    public static function stillProposed(FisheryAngler $angler, User $user): bool
    {
        return self::verified($user)
            && $angler->user_id === null
            && in_array($angler->status, [AnglerLinkStatus::Unlinked, AnglerLinkStatus::Pending], true)
            && $angler->link_rejected_at === null
            && self::sameAddress($angler, $user)
            && $angler->fishery()->exists()
            && ! FisheryAngler::query()->where('fishery_id', $angler->fishery_id)->where('user_id', $user->getKey())->exists();
    }

    /**
     * „To nie moje" (R12, R77, R81): pod blokadą relacji — stan „odrzucone" (`link_rejected_at`), tokeny relacji
     * unieważnione (prośba o połączenie i „Zrezygnuj / to nie ja" jej rezerwacji i pozwoleń), aktywne rezerwacje
     * i żywe pozwolenia trafiają do „Do kontaktu". Po zatwierdzeniu — mail do łowiska (R82).
     *
     * @return bool czy propozycja została odrzucona
     */
    public function reject(FisheryAngler $angler, User $user): bool
    {
        $rejected = WriteTransaction::run(function () use ($angler, $user): ?FisheryAngler {
            $locked = FisheryAngler::query()->whereKey($angler->getKey())->lockForUpdate()->first();

            if ($locked === null || ! self::stillProposed($locked, $user)) {
                return null;
            }

            $locked->forceFill([
                'status' => AnglerLinkStatus::Unlinked,
                'link_token_hash' => null,
                'link_expires_at' => null,
                'link_email' => null,
                'link_rejected_at' => CarbonImmutable::now(),
            ])->save();

            $this->markForContact($locked);

            activity(FisheryAngler::LOG_NAME)->performedOn($locked)->event('link_rejected')->log('link_rejected');

            return $locked;
        });

        if ($rejected === null) {
            return false;
        }

        $this->notifyFishery($rejected);

        return true;
    }

    /**
     * Zapytanie propozycji — odpowiednik SQL `stillProposed()` bez porównania dokładnego adresu.
     *
     * @return Builder<FisheryAngler>
     */
    private function query(User $user): Builder
    {
        return FisheryAngler::query()
            ->whereNull('user_id')
            ->whereIn('status', [AnglerLinkStatus::Unlinked->value, AnglerLinkStatus::Pending->value])
            ->whereNull('link_rejected_at')
            ->where('given_email_normalized', mb_strtolower((string) $user->email))
            ->whereHas('fishery')
            // Konto ma już relację w tym łowisku — `unique(fishery_id, user_id)` (R79).
            ->whereNotIn('fishery_id', FisheryAngler::query()->where('user_id', $user->getKey())->select('fishery_id'));
    }

    /** Aktywne rezerwacje (pobyt się nie skończył) i żywe pozwolenia relacji → „Do kontaktu" (R81). */
    private function markForContact(FisheryAngler $angler): void
    {
        $now = CarbonImmutable::now();

        $angler->reservations()->whereNotNull('manage_token_hash')->update(['manage_token_hash' => null]);
        $angler->permitPurchases()->whereNotNull('manage_token_hash')->update(['manage_token_hash' => null]);

        $angler->reservations()->active()->where('ends_at', '>', $now->utc()->format('Y-m-d H:i:s'))->get()
            ->each(fn (Reservation $reservation) => $this->booking->markNeedsContact($reservation));

        // „Dziś" w strefie łowiska relacji — ważność pozwolenia to daty lokalne łowiska, nie serwera.
        $today = $now->setTimezone($angler->fishery?->timezoneName() ?? Fishery::DEFAULT_TIMEZONE)->toDateString();

        $angler->permitPurchases()->live()->whereDate('valid_to', '>=', $today)->get()
            ->each(fn (PermitPurchase $purchase) => $this->permits->markNeedsContact($purchase));
    }

    /**
     * Mail do łowiska na adres z sekcji „Kontakt" (R82), w języku domyślnym portalu. Brak adresu — tylko panel
     * i dziennik; błąd wysyłki nie cofa odrzucenia.
     */
    private function notifyFishery(FisheryAngler $angler): void
    {
        $fishery = $angler->fishery;

        if ($fishery === null || blank($fishery->email)) {
            return;
        }

        try {
            Mail::to($fishery->email)->send(new AnglerLinkRejectedMail(
                $angler,
                FisheryResource::getUrl('anglers', ['record' => $fishery], panel: 'owner'),
                PortalRoutes::DEFAULT_LOCALE,
            ));
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private static function verified(User $user): bool
    {
        return $user->hasVerifiedEmail() && filled($user->email);
    }

    private static function sameAddress(FisheryAngler $angler, User $user): bool
    {
        return $angler->given_email_normalized !== null
            && $angler->given_email_normalized === mb_strtolower((string) $user->email);
    }
}
