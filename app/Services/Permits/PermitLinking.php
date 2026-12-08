<?php

namespace App\Services\Permits;

use App\Enums\AnglerLinkStatus;
use App\Enums\ConfirmationSource;
use App\Enums\PermitPurchaseStatus;
use App\Enums\PermitSaleProblem;
use App\Mail\PermitNoticeMail;
use App\Mail\PermitRequestMail;
use App\Models\FisheryAngler;
use App\Models\PermitPurchase;
use App\Models\User;
use App\Services\AnglerLinking;
use App\Services\MailLocale;
use App\Services\PortalRoutes;
use App\Services\WriteTransaction;
use Illuminate\Support\Str;

/**
 * Maile i strony pod tokenem pozwolenia wędkarza (zadanie 062, R2) — mechanizmem rezerwacji (ADR-024).
 *
 * - Ustawienie łowiska „potwierdzanie ręcznych wpisów" włączone → pozwolenie oczekuje, mail z „Potwierdź"
 *   (token relacji, strona wspólna z rezerwacjami) i „Zrezygnuj / to nie ja" (token pozwolenia);
 *   wyłączone → pozwolenie aktywne od razu, mail-powiadomienie z samym „Zrezygnuj / to nie ja".
 * - Token zarządzania (`permit_purchases.manage_token_hash`, w bazie tylko hash) dotyczy JEDNEGO pozwolenia
 *   i działa, dopóki pozwolenie jest oczekujące albo aktywne. „Zrezygnuj" wyłącznie przed rozpoczęciem ważności.
 *
 * Limity wysyłki są wspólne z rezerwacjami (`AnglerLinking::sendLimited()`); przekroczenie, brak adresu i błąd
 * wysyłki kładą pozwolenie na liście „Do kontaktu".
 */
final class PermitLinking
{
    public function __construct(
        private readonly AnglerLinking $linking = new AnglerLinking,
        private readonly PermitSale $sale = new PermitSale,
        private readonly PermitMailer $mailer = new PermitMailer,
    ) {}

    /**
     * Mail po zapisie pozwolenia. Bez adresu e-mail — nic (jak przy rezerwacji: operator wie, że nie podał adresu).
     *
     * @return bool czy wiadomość wyszła
     */
    public function requestConfirmation(PermitPurchase $purchase): bool
    {
        $purchase->loadMissing(['angler.user', 'fishery']);
        $angler = $purchase->angler;
        $email = FisheryAngler::normalizeEmail($angler?->effectiveEmail());

        if ($angler === null || $email === null || $angler->status === AnglerLinkStatus::Revoked) {
            return false;
        }

        $fisheryId = (int) $purchase->fishery_id;

        if ($this->linking->sendLimited($angler, $email, $fisheryId)) {
            $this->sale->markNeedsContact($purchase);

            return false;
        }

        $manageToken = Str::random(48);
        $purchase->forceFill(['manage_token_hash' => AnglerLinking::hash($manageToken)])->save();
        $locale = MailLocale::forAngler($angler);
        $manageUrl = PortalRoutes::permitUrl('manage', $manageToken, $locale);

        $mail = $purchase->status === PermitPurchaseStatus::Pending
            ? new PermitRequestMail(
                $purchase,
                PortalRoutes::reservationUrl('confirm', $this->linking->issueLinkToken($angler, $email), $locale),
                $manageUrl,
                $locale,
            )
            : new PermitNoticeMail($purchase, $manageUrl, $locale);

        $this->linking->recordSend($fisheryId, $email);

        return $this->mailer->deliver($purchase, $mail);
    }

    /**
     * Pozwolenie po tokenie zarządzania — ważne, dopóki pozwolenie jest oczekujące albo aktywne.
     *
     * @return array{purchase: PermitPurchase|null, expired: bool}
     */
    public function findByManageToken(string $token): array
    {
        $purchase = PermitPurchase::query()->with(['fishery', 'angler'])
            ->where('manage_token_hash', AnglerLinking::hash($token))
            ->first();

        if ($purchase === null) {
            return ['purchase' => null, 'expired' => false];
        }

        $expired = ! $purchase->isLive();

        return ['purchase' => $expired ? null : $purchase, 'expired' => $expired];
    }

    /**
     * „Zrezygnuj" — anulacja przez wędkarza przed rozpoczęciem ważności, z linku w mailu i z konta (068). Zwrot wpłaty
     * rozlicza łowisko poza systemem, więc pozwolenie trafia też do „Do kontaktu"; operator oznacza je potem jako
     * zwrócone. Odmowa (R84/R85): pozwolenie z oczekującymi albo potwierdzonymi rezerwacjami albo opłacone online
     * (`PermitPurchase::anglerResignProblem()`, sprawdzane pod blokadą wiersza w `PermitSale::resignByAngler()`).
     */
    public function resign(PermitPurchase $purchase, ?string $reason = null): PermitSaleOutcome
    {
        $outcome = $this->sale->resignByAngler($purchase, filled($reason) ? $reason : null);

        if ($outcome->succeeded) {
            $purchase->forceFill(['manage_token_hash' => null])->save();
        }

        return $outcome;
    }

    /**
     * „Potwierdź" z konta wędkarza (zadanie 068, R87) — pozwolenie oczekujące relacji połączonej z tym kontem.
     * Relację sprawdza się ponownie pod blokadą (wzór `AnglerLinking::confirmFromAccount()`).
     */
    public function confirmFromAccount(PermitPurchase $purchase, User $user): bool
    {
        return WriteTransaction::run(function () use ($purchase, $user): bool {
            $locked = $this->lockedForAccount($purchase, $user);

            return $locked !== null
                && $locked->status === PermitPurchaseStatus::Pending
                && $this->sale->confirm($locked, ConfirmationSource::Account)->succeeded;
        });
    }

    /** „To nie ja" z konta (068, R87) — ten sam skutek co z linku (`notMe()`), dla pozwolenia oczekującego. */
    public function notMeFromAccount(PermitPurchase $purchase, User $user): bool
    {
        return WriteTransaction::run(function () use ($purchase, $user): bool {
            $locked = $this->lockedForAccount($purchase, $user);

            if ($locked === null || $locked->status !== PermitPurchaseStatus::Pending) {
                return false;
            }

            $this->notMe($locked);

            return true;
        });
    }

    /** Rezygnacja z konta (068) — relacja sprawdzona pod blokadą, reguła i zapis jak z linku (`resign()`). */
    public function resignFromAccount(PermitPurchase $purchase, User $user, ?string $reason = null): PermitSaleOutcome
    {
        return WriteTransaction::run(function () use ($purchase, $user, $reason): PermitSaleOutcome {
            $locked = $this->lockedForAccount($purchase, $user);

            return $locked === null ? PermitSaleOutcome::refused(PermitSaleProblem::NotLive) : $this->resign($locked, $reason);
        });
    }

    /**
     * „To nie ja" — prośba o powiązanie przestaje działać, pozwolenie trafia do weryfikacji przez operatora
     * („Do kontaktu"), bez anulacji.
     */
    public function notMe(PermitPurchase $purchase): void
    {
        $this->linking->withdrawRequest($purchase->angler);

        $purchase->forceFill(['manage_token_hash' => null])->save();
        $this->sale->markNeedsContact($purchase);
    }

    /**
     * Pozwolenie zablokowane razem z relacją posiadacza — `null`, gdy relacja nie jest już połączona z tym kontem.
     * ⚠️ Kolejność blokad: pozwolenie → relacja, jak przy sprzedaży (pozwolenia opiekuna przed relacją,
     * `pozwolenia-wedkarzy.md` §2) — odwrotna zakleszczyłaby się z równoległą sprzedażą pozwolenia dziecka.
     */
    private function lockedForAccount(PermitPurchase $purchase, User $user): ?PermitPurchase
    {
        $locked = PermitPurchase::query()->with('fishery')->whereKey($purchase->getKey())->lockForUpdate()->first();
        $angler = $locked === null ? null : FisheryAngler::query()->whereKey($locked->fishery_angler_id)->lockForUpdate()->first();

        if ($locked === null || $angler === null || $angler->status !== AnglerLinkStatus::Linked || (int) $angler->user_id !== (int) $user->getKey()) {
            return null;
        }

        return $locked->setRelation('angler', $angler);
    }
}
