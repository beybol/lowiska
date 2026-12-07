<?php

namespace App\Services\Permits;

use App\Enums\AnglerLinkStatus;
use App\Enums\CancellationReason;
use App\Enums\PermitPurchaseStatus;
use App\Mail\PermitNoticeMail;
use App\Mail\PermitRequestMail;
use App\Models\FisheryAngler;
use App\Models\PermitPurchase;
use App\Services\AnglerLinking;
use App\Services\PortalRoutes;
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
        $manageUrl = PortalRoutes::permitUrl('manage', $manageToken, PortalRoutes::DEFAULT_LOCALE);

        $mail = $purchase->status === PermitPurchaseStatus::Pending
            ? new PermitRequestMail(
                $purchase,
                PortalRoutes::reservationUrl('confirm', $this->linking->issueLinkToken($angler, $email), PortalRoutes::DEFAULT_LOCALE),
                $manageUrl,
                PortalRoutes::DEFAULT_LOCALE,
            )
            : new PermitNoticeMail($purchase, $manageUrl, PortalRoutes::DEFAULT_LOCALE);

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
     * „Zrezygnuj" — anulacja przez wędkarza przed rozpoczęciem ważności. Zwrot wpłaty rozlicza łowisko poza
     * systemem, więc pozwolenie trafia też do „Do kontaktu"; operator oznacza je potem jako zwrócone.
     */
    public function resign(PermitPurchase $purchase, ?string $reason = null): PermitSaleOutcome
    {
        $outcome = $this->sale->cancel(
            $purchase,
            PermitPurchaseStatus::Cancelled,
            CancellationReason::Angler,
            message: filled($reason) ? $reason : null,
            needsContact: true,
        );

        if ($outcome->succeeded) {
            $purchase->forceFill(['manage_token_hash' => null])->save();
        }

        return $outcome;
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
}
