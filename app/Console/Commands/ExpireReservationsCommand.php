<?php

namespace App\Console\Commands;

use App\Enums\ReservationStatus;
use App\Mail\ReservationExpiredMail;
use App\Models\Order;
use App\Models\Reservation;
use App\Services\Booking\ReservationBooking;
use App\Services\MailLocale;
use App\Services\Orders\OrderLifecycle;
use App\Services\ReservationMailer;
use Illuminate\Console\Command;

/**
 * `reservations:expire` — wygasza niepotwierdzone rezerwacje po `confirm_by` i zwalnia ich sloty
 * (ADR-024 pkt 7, zadanie 045). Uruchamiana harmonogramem co 5 minut (`routes/console.php`);
 * na Cloud Run wyzwala ją Cloud Scheduler (`docs/operations/obraz-produkcyjny.md` §13).
 *
 * ⚠️ **Idempotentna i bezpieczna przy równoległym uruchomieniu:** każde wygaszenie idzie przez
 * `ReservationBooking::expire()` — blokada wiersza rezerwacji i ponowne sprawdzenie stanu i terminu.
 * Drugie uruchomienie (albo drugi proces) nic nie zmienia. Potwierdzona rezerwacja nie wygasa.
 *
 * **Ta sama komenda wygasza zamówienia zakupu online** po terminie blokady (zadanie 074, R114) — przez
 * `OrderLifecycle::expire()`, też idempotentnie, pod blokadą wiersza zamówienia. Bez osobnej komendy i bez nowego
 * zadania harmonogramu w chmurze.
 *
 * Po wygaszeniu mail do wędkarza z adresem (decyzja autora, zadanie 045). Błąd wysyłki nie cofa
 * wygaszenia; rezerwacja bez adresu nie trafia do „Do kontaktu" — wygaśnięcie nie wymaga kontaktu.
 */
class ExpireReservationsCommand extends Command
{
    protected $signature = 'reservations:expire';

    protected $description = 'Expire unconfirmed reservations and unpaid online orders past their deadline and free their resources';

    public function handle(ReservationBooking $booking, ReservationMailer $mailer, OrderLifecycle $orderLifecycle): int
    {
        $expired = 0;

        Reservation::query()
            ->where('status', ReservationStatus::Pending->value)
            ->whereNotNull('confirm_by')
            ->where('confirm_by', '<=', now()->utc()->format('Y-m-d H:i:s'))
            ->orderBy('id')
            ->chunkById(100, function ($reservations) use ($booking, $mailer, &$expired): void {
                foreach ($reservations as $reservation) {
                    if (! $booking->expire($reservation)) {
                        continue;
                    }

                    $expired++;
                    $fresh = $reservation->fresh(['fishery', 'angler.user', 'terms', 'position']) ?? $reservation;
                    $mailer->deliver($fresh, new ReservationExpiredMail($fresh, MailLocale::forAngler($fresh->angler)), markOnFailure: false);
                }
            });

        $this->info("Expired reservations: {$expired}.");

        // Zamówienia zakupu online po terminie blokady (zadanie 074, R114). Blokada po terminie i tak nie zajmuje
        // niczego — tu zmienia się stan i znikają wiersze zajętości. Bez maila: wędkarz niczego nie kupił (R57).
        $expiredOrders = 0;

        Order::query()
            ->overdue()
            ->orderBy('id')
            ->chunkById(100, function ($orders) use ($orderLifecycle, &$expiredOrders): void {
                foreach ($orders as $order) {
                    $expiredOrders += (int) $orderLifecycle->expire($order);
                }
            });

        $this->info("Expired orders: {$expiredOrders}.");

        return self::SUCCESS;
    }
}
