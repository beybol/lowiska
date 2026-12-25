<?php

namespace App\Services\Payments\Accounts;

use App\Enums\CompanyAccountStatus;
use App\Models\Company;
use App\Models\User;
use App\Services\CSOService;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;

/**
 * API kont sprzedawców Tpay (zadanie 089): zgłoszenie, lista, stan. Nie zna Filamenta ani bazy.
 *
 * ⚠️ Odpowiedź o koncie zawiera PESEL, dokumenty i numer rachunku. Wychodzą stąd wyłącznie identyfikator, NIP, e-mail
 * i stan; treści odpowiedzi nie wolno zapisać, zalogować ani włożyć do wyjątku — także w argumentach
 * wywołań, które niesie zgłoszenie błędu (`#[SensitiveParameter]`). Dlatego NIE używaj
 * `Response::throw()` ani `Http::…->throw()`.
 *
 * ⚠️ Odpowiedź o nieznanym kształcie to błąd (`unavailable`), nie „brak kont" — inaczej zgłoszenie założyłoby drugie
 * konto.
 */
final class TpayAccounts
{
    public const DRIVER = 'tpay';

    private const CONNECT_TIMEOUT_SECONDS = 3;

    private const TIMEOUT_SECONDS = 8;

    private const PAGE_SIZE = 100;

    /** Bezpiecznik stronicowania — przekroczenie to błąd, nie cicho ucięta lista. */
    private const MAX_PAGES = 100;

    private ?string $token = null;

    /** Czy środowisko ma KOMPLET danych dostępu do API kont (089-R16). */
    public static function configured(): bool
    {
        foreach (['api_url', 'client_id', 'client_secret', 'offer_code'] as $key) {
            if (blank(config("services.tpay.{$key}"))) {
                return false;
            }
        }

        return true;
    }

    /** Pobiera token — osobno, żeby przebieg komendy skończył się od razu, gdy operator nie odpowiada. */
    public function authorize(): void
    {
        $this->token ??= $this->fetchToken();
    }

    /**
     * Konta z podanym NIP spośród zarejestrowanych przez Fisherya.
     *
     * @return list<MerchantAccount>
     */
    public function withTaxId(#[SensitiveParameter] string $taxId): array
    {
        return array_values(array_filter($this->all(), fn (MerchantAccount $account): bool => $account->taxId === $taxId));
    }

    public function find(string $id): ?MerchantAccount
    {
        foreach ($this->all() as $account) {
            if ($account->id === $id) {
                return $account;
            }
        }

        return null;
    }

    /** Zgłasza sprzedawcę i zwraca identyfikator konta. */
    public function create(Company $company, User $contact, #[SensitiveParameter] string $email): string
    {
        $body = $this->decode('create', $this->send('create', fn (PendingRequest $http) => $http
            ->post('/v1/accounts/merchant', self::application($company, $contact, $email))));

        return self::text($body['id'] ?? null) ?? throw MerchantApiException::unavailable('create: no account id');
    }

    /** Stan konta; `null` — wartość, której nie znamy (nigdy nie oznacza weryfikacji). */
    public function status(string $id): ?CompanyAccountStatus
    {
        $body = $this->decode('status', $this->send('status', fn (PendingRequest $http) => $http->get('/accounts/'.rawurlencode($id))));

        return self::mapStatus($body['verificationStatus'] ?? null);
    }

    /**
     * JEDYNE miejsce tłumaczące `verificationStatus` na nasz stan. Wartości: `config('services.tpay.account_statuses')`.
     */
    public static function mapStatus(mixed $raw): ?CompanyAccountStatus
    {
        if (! is_int($raw) && ! is_string($raw)) {
            return null;
        }

        $mapped = config('services.tpay.account_statuses', [])[$raw] ?? null;
        $status = is_string($mapped) ? CompanyAccountStatus::tryFrom($mapped) : null;

        // Pozostałe stany są nasze, operator ich nie zgłasza.
        return in_array($status, [CompanyAccountStatus::InVerification, CompanyAccountStatus::Verified, CompanyAccountStatus::Rejected], true)
            ? $status
            : null;
    }

    /**
     * @return list<MerchantAccount>
     */
    private function all(): array
    {
        $accounts = [];

        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $body = $this->decode('list', $this->send('list', fn (PendingRequest $http) => $http->get('/accounts', ['page' => $page, 'limit' => self::PAGE_SIZE])));
            $items = $body['accounts'] ?? null;
            $pages = filter_var($body['pages'] ?? null, FILTER_VALIDATE_INT);

            // Bez liczby stron nie wiadomo, czy lista jest cała.
            if (! is_array($items) || ! array_is_list($items) || $pages === false) {
                throw MerchantApiException::unavailable('list: unknown shape');
            }

            // Pętla, nie `array_map` — jego argumenty (cała lista) trafiłyby do zgłoszenia błędu.
            foreach ($items as $item) {
                $accounts[] = self::account($item);
            }

            if ($page >= $pages) {
                return $accounts;
            }
        }

        throw MerchantApiException::unavailable('list: too many pages');
    }

    private static function account(#[SensitiveParameter] mixed $item): MerchantAccount
    {
        $item = is_array($item) ? $item : [];

        return new MerchantAccount(
            self::text($item['id'] ?? null) ?? throw MerchantApiException::unavailable('list: account without id'),
            CSOService::digits(self::text($item['taxId'] ?? null)) ?: null,
            self::text($item['email'] ?? null),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function application(Company $company, User $contact, #[SensitiveParameter] string $email): array
    {
        $regon = CSOService::digits($company->renae);

        return array_filter([
            'offerCode' => (string) config('services.tpay.offer_code'),
            'email' => $email,
            'taxId' => $company->tin,
            'regon' => CSOService::isValidRENAE($regon) ? $regon : null,
            'address' => [array_filter([
                'name' => mb_substr((string) $company->name, 0, 128),
                'street' => $company->street,
                'houseNumber' => $company->house_number,
                'flatNumber' => $company->flat_number,
                'postalCode' => $company->postal_code,
                'city' => $company->city,
                'country' => 'PL',
                'isMain' => true,
            ], fn (mixed $value): bool => $value !== null && $value !== '')],
            'contactPerson' => [[
                'name' => $contact->name,
                'surname' => $contact->surname,
                'phone' => $contact->phone,
                'email' => $email,
            ]],
            // ⚠️ Zgoda zwróciłaby klucze API sprzedawcy — nie potrzebujemy ich i nie chcemy ich trzymać.
            'merchantApiConsent' => false,
        ], fn (mixed $value): bool => $value !== null);
    }

    private function fetchToken(): string
    {
        $body = $this->decode('token', $this->attempt('token', fn (): Response => $this->http()->post('/oauth/auth', [
            'client_id' => (string) config('services.tpay.client_id'),
            'client_secret' => (string) config('services.tpay.client_secret'),
        ])));

        return self::text($body['access_token'] ?? null) ?? throw MerchantApiException::unavailable('token: missing');
    }

    /**
     * @param  callable(PendingRequest): Response  $request
     */
    private function send(string $step, callable $request): Response
    {
        $this->authorize();

        return $this->attempt($step, fn (): Response => $request($this->http()->withToken((string) $this->token)));
    }

    /**
     * @param  callable(): Response  $request
     */
    private function attempt(string $step, callable $request): Response
    {
        try {
            $response = $request();
        } catch (HttpClientException|TransferException) {
            // Nie tylko `ConnectionException`: odpowiedź 4xx/5xx urwana w trakcie daje `RequestException` także bez
            // `throw()`. Bez wyjątku źródłowego — jego ślad niesie sekret klienta i treść zgłoszenia.
            throw MerchantApiException::unavailable($step);
        }

        if ($response->successful()) {
            return $response;
        }

        $status = $response->status();

        throw $response->clientError() && ! in_array($status, [408, 429], true)
            ? MerchantApiException::refused($step, $status)
            : MerchantApiException::unavailable($step, $status);
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl((string) config('services.tpay.api_url'))
            ->acceptJson()
            ->asJson()
            ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
            ->timeout(self::TIMEOUT_SECONDS);
    }

    /**
     * @return array<array-key, mixed>
     */
    private function decode(string $step, Response $response): array
    {
        $body = $response->json();

        return is_array($body) ? $body : throw MerchantApiException::unavailable("{$step}: not JSON");
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) || is_int($value) ? (trim((string) $value) ?: null) : null;
    }
}
