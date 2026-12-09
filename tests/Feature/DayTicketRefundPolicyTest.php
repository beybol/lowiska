<?php

namespace Tests\Feature;

use App\Enums\CancellationReason;
use App\Enums\RefundOutcome;
use App\Filament\Resources\FisheryResource\Pages\ManageRefundPolicy;
use App\Services\Booking\BookingRefund;
use App\Services\Booking\CancellationRequest;
use App\Services\RefundPolicy;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\Support\ReservationFixtures;
use Tests\Support\StayFixtures;

/**
 * Polityka zwrotu dniówek i wejściówek (zadanie 086, część C, 086-R4 i R7): osobny zestaw progów na ekranie „Polityka
 * zwrotu", progi liczone w dniach przed DNIEM (jak 021), brak progów = jawnie „bez zwrotu", zamrożenie w warunkach.
 *
 * „Teraz" = śr 01.04.2026 12:00 (Warszawa); łowisko z `ReservationFixtures::dayFishery()` — dzień 5:00–22:00.
 */
beforeEach(function () {
    Date::setTestNow(CarbonImmutable::parse('2026-04-01 12:00', 'Europe/Warsaw'));
    Mail::fake();
});

afterEach(function () {
    Date::setTestNow();
});

test('a day without tiers is refunded nothing — said explicitly, not as a policy not set', function () {
    [$fishery] = ReservationFixtures::dayFishery(['refund_policy' => [['days' => 1, 'percent' => 100]]]);

    $decision = RefundPolicy::forDays($fishery)->forCancellation('2026-05-13', CarbonImmutable::parse('2026-05-01 10:00', 'Europe/Warsaw'));

    expect($decision->outcome)->toBe(RefundOutcome::Refund)
        ->and($decision->percent)->toBe(0)
        ->and(RefundPolicy::lines([], day: true))->toBe([__('No refund after a day ticket or day pass is cancelled')])
        // Doba bez progów zostaje „polityką nieustawioną" (021).
        ->and(RefundPolicy::lines([]))->toBe([__('Refund policy not set')]);
});

test('day tiers count days before the day and stop when the day starts', function () {
    [$fishery] = ReservationFixtures::dayFishery(['day_sale_refund_policy' => [['days' => 3, 'percent' => 50], ['days' => 7, 'percent' => 100]]]);
    $policy = RefundPolicy::forDays($fishery);
    $at = fn (string $moment) => $policy->forCancellation('2026-05-13', CarbonImmutable::parse($moment, 'Europe/Warsaw'));

    expect($policy->tiers())->toBe([['days' => 7, 'percent' => 100], ['days' => 3, 'percent' => 50]])
        ->and($at('2026-05-06 12:00')->percent)->toBe(100)
        ->and($at('2026-05-10 12:00')->percent)->toBe(50)
        ->and($at('2026-05-12 23:00')->percent)->toBe(0)
        // Dzień zaczyna się o 5:00 — wcześniej jeszcze „przed dniem", potem anulowania nie ma.
        ->and($at('2026-05-13 04:59')->outcome)->toBe(RefundOutcome::Refund)
        ->and($at('2026-05-13 05:00')->outcome)->toBe(RefundOutcome::StayStarted)
        ->and(RefundPolicy::lines($policy->tiers(), day: true))->toBe([
            __(':percent% when cancelled at least :days days before the day', ['percent' => 100, 'days' => 7]),
            __(':percent% when cancelled at least :days days before the day', ['percent' => 50, 'days' => 3]),
        ]);
});

test('a booked day freezes the day tiers in its terms — a later change does not reach it', function () {
    [$fishery, $position] = ReservationFixtures::dayFishery([
        'refund_policy' => [['days' => 1, 'percent' => 100]],
        'day_sale_refund_policy' => [['days' => 2, 'percent' => 80]],
    ]);

    $reservation = ReservationFixtures::bookDay($fishery, $position, '2026-05-13');
    $fishery->update(['day_sale_refund_policy' => []]);

    $frozen = RefundPolicy::frozen($fishery->fresh(), $reservation->terms->refund_policy, $reservation->isDay());

    expect($reservation->terms->refund_policy)->toBe([['days' => 2, 'percent' => 80]])
        ->and($frozen->forCancellation('2026-05-13', CarbonImmutable::parse('2026-05-10 12:00', 'Europe/Warsaw'))->percent)->toBe(80);
});

test('the refund policy screen has a separate day set, only for a fishery selling days, saved normalized', function () {
    Filament::setCurrentPanel('owner');
    [$fishery, , $owner] = ReservationFixtures::dayFishery();
    $this->actingAs($owner);

    Livewire::test(ManageRefundPolicy::class, ['record' => $fishery->getRouteKey()])
        ->assertSee(__('Day tickets and day passes are not refunded'))
        ->fillForm(['day_sale_refund_policy' => [
            ['days' => '1', 'percent' => '30'],
            ['days' => '5', 'percent' => '100'],
        ]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($fishery->fresh()->day_sale_refund_policy)->toBe([['days' => 5, 'percent' => 100], ['days' => 1, 'percent' => 30]]);

    [$staysOnly, , $other] = StayFixtures::fisheryWithPosition();
    $this->actingAs($other);

    Livewire::test(ManageRefundPolicy::class, ['record' => $staysOnly->getRouteKey()])
        ->assertDontSee(__('At least this many days before the day'));
});

test('the day starts at its FROZEN hour for a refund — a later change of the fishery hours does not move it (review 081–087)', function () {
    [$fishery, $position] = ReservationFixtures::dayFishery(['day_sale_refund_policy' => [['days' => 0, 'percent' => 100]]]);
    $reservation = ReservationFixtures::bookDay($fishery, $position, '2026-05-13');

    // Dniówka sprzedana z dniem od 5:00; łowisko przesuwa potem początek dnia na 8:00.
    $fishery->update(['day_sale_start_time' => '08:00:00']);
    $reservation = $reservation->fresh(['fishery', 'terms']);
    $decide = fn (string $moment) => BookingRefund::decide(
        $reservation,
        new CancellationRequest(CancellationReason::Angler),
        CarbonImmutable::parse($moment, 'Europe/Warsaw'),
    );

    expect($decide('2026-05-13 04:59')->percent)->toBe(100)
        // 6:00 — po zamrożonym początku (5:00), choć przed nowym (8:00): odwołania już nie ma.
        ->and($decide('2026-05-13 06:00')->percent)->toBe(0);
});
