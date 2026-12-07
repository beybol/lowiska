<?php

namespace Tests\Unit;

use App\Enums\ReservationSource;
use App\Enums\SaleUnavailabilityReason;
use App\Enums\ServiceBillingUnit;
use App\Enums\TermsExceptionKind;
use App\Models\AdditionalService;
use App\Models\Position;
use App\Services\AnglerDetails;
use App\Services\Booking\BookingExceptions;
use App\Services\Booking\BookingRequest;
use App\Services\StayServiceLine;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/*
 * Jedna reguła wyjątków operatora (zadanie 061, R3). Różnice między naruszeniami są celowe (047, C2)
 * i przypięte tu wprost — wspólna reguła nie może ich wyrównać.
 */
uses(TestCase::class);

function previousException(TermsExceptionKind $kind, string $reason, array $details = []): array
{
    return array_merge(['kind' => $kind->value, 'reason' => $reason], $details);
}

function serviceLine(int $id, string $name = 'Boat'): StayServiceLine
{
    $service = new AdditionalService(['name' => $name]);
    $service->id = $id;

    return new StayServiceLine($service, false, [], ServiceBillingUnit::PerStay, 1, 1, 0, null, null, offered: false);
}

function agreedRequest(?int $agreed, ?string $reason = null): BookingRequest
{
    return new BookingRequest(new Position, '2027-05-01', 1, new AnglerDetails('Jan'), ReservationSource::Operator,
        agreedTotalCents: $agreed, agreedPriceReason: $reason);
}

test('only recomputed kinds without a collision decision drop out at the start', function () {
    $refund = previousException(TermsExceptionKind::Refund, 'goodwill');
    $kept = previousException(TermsExceptionKind::SaleBlocked, 'keep', ['block_id' => 7]);
    $rule = previousException(TermsExceptionKind::SaleRule, 'old', ['rule' => 'stay_too_short']);
    $agreed = previousException(TermsExceptionKind::AgreedPrice, 'deal');
    $service = previousException(TermsExceptionKind::Service, 'ok', ['service_id' => 3]);

    expect((new BookingExceptions([$refund, $rule, $kept, $agreed, $service]))->unaffected())->toBe([$refund, $kept]);
});

test('a sale exception needs a reason when nothing is carried over', function () {
    expect((new BookingExceptions)->forSale(SaleUnavailabilityReason::StayTooShort, '  ', null, null))->toBeNull();
});

test('a sale exception carries the same rule and does not repeat its reason', function () {
    $same = previousException(TermsExceptionKind::SaleRule, 'regular', ['rule' => 'stay_too_short']);
    $otherRule = previousException(TermsExceptionKind::SaleRule, 'other', ['rule' => 'stay_too_long']);
    $exceptions = new BookingExceptions([$same, $otherRule]);

    expect($exceptions->forSale(SaleUnavailabilityReason::StayTooShort, null, null, null))->toBe([$same])
        ->and($exceptions->forSale(SaleUnavailabilityReason::StayTooShort, 'regular', null, null))->toBe([$same]);

    $added = $exceptions->forSale(SaleUnavailabilityReason::StayTooShort, 'new one', null, CarbonImmutable::parse('2027-05-01'));

    expect($added)->toHaveCount(2)
        ->and($added[0])->toBe($same)
        ->and($added[1])->toMatchArray(['kind' => 'sale_rule', 'reason' => 'new one', 'rule' => 'stay_too_short', 'night' => '2027-05-01']);
});

test('a block kept by a collision decision covers a blocked night but is not carried as its exception', function () {
    $kept = previousException(TermsExceptionKind::SaleBlocked, 'keep', ['block_id' => 7, 'rule' => 'sale_blocked']);
    $exceptions = new BookingExceptions([$kept]);

    expect($exceptions->forSale(SaleUnavailabilityReason::SaleBlocked, null, null, null))->toBe([])
        ->and($exceptions->forSale(SaleUnavailabilityReason::StayTooShort, null, null, null))->toBeNull();
});

test('a service exception is matched by the service', function () {
    $boat = previousException(TermsExceptionKind::Service, 'regular', ['service_id' => 3]);
    $exceptions = new BookingExceptions([$boat]);

    expect($exceptions->forService(serviceLine(3), null, null))->toBe([$boat])
        ->and($exceptions->forService(serviceLine(4), null, null))->toBeNull();

    $added = $exceptions->forService(serviceLine(4, 'Tent'), 'agreed by phone', null);

    expect($added)->toHaveCount(1)
        ->and($added[0])->toMatchArray(['kind' => 'service', 'reason' => 'agreed by phone', 'service_id' => 4, 'service' => 'Tent']);
});

test('an unchanged agreed price carries every agreed price exception, a new one is added without comparing', function () {
    $first = previousException(TermsExceptionKind::AgreedPrice, 'deal');
    $second = previousException(TermsExceptionKind::AgreedPrice, 'deal again');
    $exceptions = new BookingExceptions([$first, previousException(TermsExceptionKind::Refund, 'x'), $second]);

    expect($exceptions->forAgreedPrice(agreedRequest(10000), true, 12000))->toBe([$first, $second])
        ->and($exceptions->forAgreedPrice(agreedRequest(null), false, 12000))->toBe([]);

    $added = $exceptions->forAgreedPrice(agreedRequest(9000, 'deal'), false, 12000);

    expect($added)->toHaveCount(1)
        ->and($added[0])->toMatchArray(['kind' => 'agreed_price', 'reason' => 'deal', 'computed_total_cents' => 12000, 'agreed_total_cents' => 9000]);
});

test('a permit exception carries the same refusal and drops one against another rule (064)', function () {
    $holdersOnly = previousException(TermsExceptionKind::Permit, 'regular', ['rule' => SaleUnavailabilityReason::PermitHoldersOnly->value]);
    $exceptions = new BookingExceptions([$holdersOnly]);

    expect($exceptions->forPermit(SaleUnavailabilityReason::PermitHoldersOnly, null, null))->toBe([$holdersOnly])
        ->and($exceptions->forPermit(SaleUnavailabilityReason::PermitLimitReached, null, null))->toBeNull()
        ->and($exceptions->forPermit(SaleUnavailabilityReason::PermitLimitReached, 'busy', null))
        ->toHaveCount(1)
        ->and($exceptions->forPermit(SaleUnavailabilityReason::PermitLimitReached, 'busy', null)[0])
        ->toMatchArray(['kind' => TermsExceptionKind::Permit->value, 'reason' => 'busy', 'rule' => SaleUnavailabilityReason::PermitLimitReached->value]);
});

test('a change that keeps the price carries every permit exception unchanged (064)', function () {
    $permit = previousException(TermsExceptionKind::Permit, 'regular', ['rule' => SaleUnavailabilityReason::PermitHoldersOnly->value]);
    $rule = previousException(TermsExceptionKind::SaleRule, 'old', ['rule' => 'stay_too_short']);

    expect((new BookingExceptions([$rule, $permit]))->keptPermit())->toBe([$permit]);
});
