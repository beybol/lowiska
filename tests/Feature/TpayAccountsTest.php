<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Services\Payments\Accounts\MerchantApiException;
use App\Services\Payments\Accounts\TpayAccounts;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\ReportedArguments;

/**
 * Klient API kont Tpay (zadanie 089): treść zgłoszenia, znaczenie kodów HTTP i kształt odpowiedzi. Przepływ zgłoszenia
 * sprawdza `CompanyPaymentAccountTest`.
 */
beforeEach(function () {
    config([
        'services.tpay.api_url' => 'https://tpay.test',
        'services.tpay.client_id' => 'client',
        'services.tpay.client_secret' => 'top-secret',
        'services.tpay.offer_code' => 'OFFER',
        'services.tpay.account_statuses' => [0 => 'in_verification'],
    ]);
    Http::preventStrayRequests();
});

function tpayAnswers(mixed $answer, int $status = 200): TpayAccounts
{
    Http::fake([
        'https://tpay.test/oauth/auth' => Http::response(['access_token' => 'token']),
        'https://tpay.test/*' => Http::response($answer, $status),
    ]);

    return new TpayAccounts;
}

function failureOf(callable $call): MerchantApiException
{
    try {
        $call();
    } catch (MerchantApiException $exception) {
        return $exception;
    }

    throw new \LogicException('The call did not fail.');
}

test('the application carries the company, its address and the contact person', function (?string $regon, ?string $flat) {
    $api = tpayAnswers(['id' => 'ACC-1']);
    $company = Company::factory()->make([
        'name' => str_repeat('ą', 130), 'tin' => '5261040828', 'renae' => $regon, 'street' => 'Polna', 'house_number' => '5',
        'flat_number' => $flat, 'postal_code' => '11-111', 'city' => 'Kraków',
    ]);
    $contact = User::factory()->make(['name' => 'Jan', 'surname' => 'Kowalski', 'phone' => '+48 600 100 200']);

    expect($api->create($company, $contact, 'jan@example.com'))->toBe('ACC-1');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://tpay.test/oauth/auth'
        && $request->data() === ['client_id' => 'client', 'client_secret' => 'top-secret']);
    Http::assertSent(function (Request $request) use ($regon, $flat): bool {
        if ($request->url() !== 'https://tpay.test/v1/accounts/merchant') {
            return false;
        }

        expect($request->header('Authorization'))->toBe(['Bearer token'])
            ->and($request->data())->toBe([
                'offerCode' => 'OFFER',
                'email' => 'jan@example.com',
                'taxId' => '5261040828',
                ...($regon === '123456785' ? ['regon' => $regon] : []),
                'address' => [[
                    'name' => str_repeat('ą', 128),
                    'street' => 'Polna',
                    'houseNumber' => '5',
                    ...($flat === '7' ? ['flatNumber' => '7'] : []),
                    'postalCode' => '11-111',
                    'city' => 'Kraków',
                    'country' => 'PL',
                    'isMain' => true,
                ]],
                'contactPerson' => [['name' => 'Jan', 'surname' => 'Kowalski', 'phone' => '+48 600 100 200', 'email' => 'jan@example.com']],
                'merchantApiConsent' => false,
            ]);

        return true;
    });
})->with(['complete' => ['123456785', '7'], 'REGON of a wrong length, empty flat' => ['12345678', ''], 'no REGON, no flat' => [null, null]]);

test('the HTTP code decides whether Tpay refused and whether it looks like an outage', function (int $status, bool $refused, bool $outage) {
    $api = tpayAnswers([], $status);
    $exception = failureOf(fn () => $api->status('ACC-1'));

    expect($exception->refused)->toBe($refused)
        ->and($exception->isOutage())->toBe($outage)
        ->and($exception->getMessage())->toBe($refused
            ? "Tpay accounts API: request refused (status, HTTP {$status})."
            : "Tpay accounts API: no usable answer (status, HTTP {$status}).");
})->with([
    [400, true, false], [401, true, true], [402, true, false], [403, true, true], [404, true, false], [407, true, false],
    [408, false, true], [409, true, false], [428, true, false], [429, false, true], [430, true, false], [500, false, true],
]);

test('a list of an unknown shape is an outage, not an empty list', function (mixed $answer, string $step) {
    $api = tpayAnswers($answer);

    expect(failureOf(fn () => $api->withTaxId('5261040828')))
        ->refused->toBeFalse()
        ->getMessage()->toBe("Tpay accounts API: no usable answer ({$step}).");
})->with([
    'not a list' => [['accounts' => 'none', 'pages' => 1], 'list: unknown shape'],
    'keyed' => [['accounts' => ['a' => ['id' => 'X']], 'pages' => 1], 'list: unknown shape'],
    'no pages' => [['accounts' => []], 'list: unknown shape'],
    'no id' => [['accounts' => [['taxId' => '5261040828']], 'pages' => 1], 'list: account without id'],
    'not JSON' => ['<html>', 'list: not JSON'],
]);

test('one token serves all questions and the identifier is encoded in the address', function () {
    $api = tpayAnswers(['verificationStatus' => 0]);
    $api->status('A/1');
    $api->status('A/1');

    Http::assertSentCount(3);
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://tpay.test/accounts/A%2F1');
});

test('every page of the list is read exactly once', function () {
    $api = tpayAnswers(['accounts' => [], 'pages' => 3]);
    $api->withTaxId('5261040828');

    $pages = Http::recorded(fn (Request $request): bool => str_contains($request->url(), '/accounts?'))
        ->map(fn (array $pair): string => (string) parse_url($pair[0]->url(), PHP_URL_QUERY))->values()->all();
    expect($pages)->toBe(['page=1&limit=100', 'page=2&limit=100', 'page=3&limit=100']);
});

test('an error report does not carry the account data in the call arguments', function () {
    $api = tpayAnswers(['accounts' => [['taxId' => '5261040828', 'pesel' => '44051401359']], 'pages' => 1]);
    $arguments = ReportedArguments::of(ReportedArguments::recorded(fn () => failureOf(fn () => $api->withTaxId('5261040828'))));

    expect($arguments)->toContain(\SensitiveParameterValue::class)
        ->not->toContain('44051401359')
        ->not->toContain('5261040828');
});

test('an answer cut off in the middle is an outage and does not carry the secret or the contact person', function (string $address) {
    // Tak Guzzle zgłasza odpowiedź błędną urwaną w trakcie; klient Laravela rzuca wtedy `RequestException`.
    Http::fake(fn (Request $request) => $request->url() === $address
        ? throw new RequestException('cURL error 18', $request->toPsrRequest(), new Response(502, [], '{"pesel":"44051401359"'))
        : Http::response(['access_token' => 'token']));
    $company = Company::factory()->make(['tin' => '5261040828']);
    $contact = User::factory()->make();
    $exception = ReportedArguments::recorded(fn () => failureOf(fn () => (new TpayAccounts)->create($company, $contact, 'jan@example.com')));

    expect($exception)
        ->isOutage()->toBeTrue()
        ->getPrevious()->toBeNull()
        ->getMessage()->not->toContain('44051401359')
        ->and(ReportedArguments::of($exception))
        ->toContain(\SensitiveParameterValue::class)
        ->not->toContain('top-secret')
        ->not->toContain('jan@example.com')
        ->not->toContain('5261040828');
})->with(['https://tpay.test/oauth/auth', 'https://tpay.test/v1/accounts/merchant']);
