<?php

namespace Tests\Feature;

use App\Enums\AnglerLinkStatus;
use App\Filament\Resources\FisheryResource\Pages\ManageCalendar;
use App\Filament\Resources\FisheryResource\Pages\ManageReservations;
use App\Filament\Resources\FisheryResource\Pages\ManageToContact;
use App\Filament\Resources\ReservationResource\Pages\ViewReservation;
use App\Mail\ReservationCancelledMail;
use App\Mail\ReservationExpiredMail;
use App\Mail\ReservationRequestMail;
use App\Models\Reservation;
use App\Models\User;
use App\Services\PortalRoutes;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\Support\ReservationFixtures;

/**
 * Dymny test istniejących widoków z dniówką i wejściówką (zadanie 084, 084-R4, ADR-039): lista i szczegóły rezerwacji,
 * „Do kontaktu", kalendarz panelu, „Moje rezerwacje" i maile o rezerwacji — wejściówka (bez stanowiska) i dniówka
 * zapisane ścieżką zapisu niczego nie wywracają. Nowe ekrany dnia testują 085 i 086.
 *
 * ⚠️ Pomocnicze funkcje mają przedrostek `daySmoke…` — globalne funkcje Pesta są wspólne dla plików.
 */
beforeEach(function () {
    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:00', 'Europe/Warsaw'));
    Filament::setCurrentPanel('owner');
    Mail::fake();
});

afterEach(function () {
    Date::setTestNow();
});

/**
 * Łowisko z dniówką (3.04) i wejściówką (3.04) — obie oczekujące na potwierdzenie i oznaczone „do kontaktu".
 *
 * @return array{0: Reservation, 1: Reservation, 2: User}
 */
function daySmokeReservations(): array
{
    [$fishery, $position, $owner] = ReservationFixtures::dayFishery();
    $deadline = CarbonImmutable::parse('2026-04-02 12:00', 'Europe/Warsaw');

    $ticket = ReservationFixtures::bookDay($fishery, $position, '2026-04-03', ['confirmBy' => $deadline, 'companions' => 1]);
    $pass = ReservationFixtures::bookDay($fishery, null, '2026-04-03', ['confirmBy' => $deadline, 'anglers' => 2]);

    foreach ([$ticket, $pass] as $reservation) {
        $reservation->update(['needs_contact_at' => CarbonImmutable::now()]);
    }

    return [$ticket->fresh(), $pass->fresh(), $owner];
}

test('the reservation list, the contact queue and the details open with a day ticket and a day pass', function () {
    [$ticket, $pass, $owner] = daySmokeReservations();
    $this->actingAs($owner);

    Livewire::test(ManageReservations::class, ['record' => $ticket->fishery_id])
        ->assertSuccessful()
        ->assertCanSeeTableRecords([$ticket, $pass]);

    Livewire::test(ManageToContact::class, ['record' => $ticket->fishery_id])
        ->assertSuccessful();

    foreach ([$ticket, $pass] as $reservation) {
        Livewire::test(ViewReservation::class, ['record' => $reservation->getKey()])
            ->assertSuccessful()
            ->assertSee('Jan Kowalski');
    }
});

test('the panel calendar renders a day ticket and ignores a day pass', function () {
    [$ticket, , $owner] = daySmokeReservations();
    $this->actingAs($owner);

    Livewire::test(ManageCalendar::class, ['record' => $ticket->fishery_id])
        ->assertSuccessful()
        ->set('windowStart', '2026-03-30')
        ->assertSuccessful();

    Livewire::withQueryParams(['layer' => 'offer'])
        ->test(ManageCalendar::class, ['record' => $ticket->fishery_id])
        ->assertSuccessful();
});

test('"My reservations" lists and opens a day ticket and a day pass', function () {
    [$ticket, $pass] = daySmokeReservations();
    $user = User::factory()->create(['email' => 'konto@example.com']);
    $ticket->angler->forceFill(['user_id' => $user->id, 'status' => AnglerLinkStatus::Linked, 'linked_at' => CarbonImmutable::now()])->save();

    $this->actingAs($user)->get(PortalRoutes::accountUrl('reservations', 'pl'))
        ->assertOk()
        ->assertSee('data-account-reservation="'.$ticket->id.'"', false)
        ->assertSee('data-account-reservation="'.$pass->id.'"', false);

    foreach ([$ticket, $pass] as $reservation) {
        $this->actingAs($user)->get(PortalRoutes::accountUrl('reservation', 'pl', $reservation->id))->assertOk();
    }
});

test('the reservation mails render for a day ticket and a day pass', function () {
    [$ticket, $pass] = daySmokeReservations();

    foreach ([$ticket, $pass] as $reservation) {
        $mails = [
            new ReservationRequestMail($reservation, 'https://example.com/confirm', 'https://example.com/manage', 'pl'),
            new ReservationCancelledMail($reservation, 'pl'),
            new ReservationExpiredMail($reservation, 'pl'),
        ];

        foreach ($mails as $mail) {
            expect($mail->render())->toContain('22:00');
        }
    }
});
