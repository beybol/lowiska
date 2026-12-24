<?php

namespace Tests\Support;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * API kont Tpay w pamięci (zadanie 089): zapamiętuje założone konta, więc ponowne zgłoszenie widzi pierwsze.
 * Kształt odpowiedzi — według dokumentacji i biblioteki Tpay; do potwierdzenia na koncie testowym.
 */
final class TpayAccountsFake
{
    /** @var array<string, array<string, mixed>> konto po identyfikatorze */
    public array $accounts = [];

    /** @var list<array<string, mixed>> treści zgłoszeń sprzedawcy */
    public array $applications = [];

    /** Odpowiedź zamiast założenia konta: `timeout` (konto MIMO TO powstaje), `refuse`; `null` — sukces. */
    public ?string $onCreate = null;

    /** Odpowiedź na każde inne pytanie: `down`; `null` — zwykła. */
    public ?string $everything = null;

    /** Kont na stronie listy. */
    public int $pageSize = 100;

    /** @var list<string> konta, o których stan operator odpowiada błędem 500 */
    public array $broken = [];

    /** Lista bez pola `pages`. */
    public bool $withoutPages = false;

    /** Zdarzenie w trakcie pytania o listę (np. zmiana NIP przez kogoś innego). */
    public ?Closure $duringList = null;

    public static function start(): self
    {
        config([
            'services.tpay.api_url' => 'https://tpay.test',
            'services.tpay.client_id' => 'client',
            'services.tpay.client_secret' => 'top-secret',
            'services.tpay.offer_code' => 'OFFER',
            // Wartości umowne testów — prawdziwe znaczenia poza 0 nie są jeszcze potwierdzone.
            'services.tpay.account_statuses' => [0 => 'in_verification', 1 => 'verified', 2 => 'rejected'],
        ]);

        $fake = new self;
        Http::preventStrayRequests();
        Http::fake(['https://tpay.test/*' => fn (Request $request) => $fake->answer($request)]);

        return $fake;
    }

    public function account(string $taxId, string $email, int $status = 0, ?string $id = null): string
    {
        $id ??= 'ACC-'.(count($this->accounts) + 1);
        // Dane wrażliwe są w prawdziwej odpowiedzi — testy sprawdzają, że nigdzie nie zostają.
        $this->accounts[$id] = ['id' => $id, 'taxId' => $taxId, 'email' => $email, 'verificationStatus' => $status, 'person' => [['pesel' => '44051401359']]];

        return $id;
    }

    public function setStatus(mixed $status): void
    {
        foreach (array_keys($this->accounts) as $id) {
            $this->accounts[$id]['verificationStatus'] = $status;
        }
    }

    private function answer(Request $request): mixed
    {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);

        if ($this->everything === 'down') {
            throw new ConnectionException('timeout');
        }

        return match (true) {
            $path === '/oauth/auth' => Http::response(['access_token' => 'token']),
            $path === '/v1/accounts/merchant' => $this->create($request),
            $path === '/accounts' => $this->list($request),
            in_array(basename($path), $this->broken, true) => Http::response([], 500),
            default => Http::response($this->accounts[basename($path)] ?? [], isset($this->accounts[basename($path)]) ? 200 : 404),
        };
    }

    private function list(Request $request): mixed
    {
        $during = $this->duringList;
        $this->duringList = null;
        $during !== null && $during();

        $pages = array_chunk(array_values($this->accounts), $this->pageSize);

        return Http::response([
            'accounts' => $pages[(int) $request['page'] - 1] ?? [],
            ...($this->withoutPages ? [] : ['pages' => max(1, count($pages))]),
        ]);
    }

    private function create(Request $request): mixed
    {
        $this->applications[] = $request->data();

        if ($this->onCreate === 'refuse') {
            return Http::response(['errors' => [['pesel' => '44051401359']]], 400);
        }

        $id = $this->account($request['taxId'], $request['email']);

        if ($this->onCreate === 'timeout') {
            throw new ConnectionException('timeout');
        }

        return Http::response(['id' => $id, 'verified' => false, 'activationLink' => 'https://tpay.test/activate/secret']);
    }
}
