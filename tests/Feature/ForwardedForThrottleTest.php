<?php

namespace Tests\Feature;

use App\Enums\DocumentType;
use App\Models\ConsentEvent;
use App\Models\PlatformDocument;
use App\Models\User;
use App\Services\AccountLoginThrottle;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Adres klienta i limity prób (zadanie 055, ADR-003 — aktualizacja z 2026-10-31).
 *
 * Przy `trustProxies(at: '*')` Laravel ufał 0.0.0.0/0, więc `ip()` zwracało PIERWSZY wpis `X-Forwarded-For`
 * — wybrany przez klienta. Każdy limit per IP dawał się zerować jednym nagłówkiem. Front Google dokleja prawdziwy
 * adres na KOŃCU, więc wiarygodny jest najprawszy wpis; testy zmieniają pierwszy wpis i trzymają ostatni.
 *
 * ⚠️ Zweryfikowane negatywnie: po powrocie do `at: '*'` w `bootstrap/app.php` czerwienieją testy limitów
 * i adresu zgody.
 */
const CLIENT_IP = '203.0.113.9';

function forwardedFor(string $spoofed): array
{
    return ['X-Forwarded-For' => $spoofed.', '.CLIENT_IP];
}

/** Komunikat limitu bez liczby sekund — liczba zależy od chwili, treść ma być jedna. */
function throttleMessageShape(?string $message): string
{
    return (string) preg_replace('/\d+/', 'N', (string) $message);
}

/** Sesja testowa trzyma błędy zserializowane — jako tablicę, nie `ViewErrorBag`. */
function portalLoginError(): ?string
{
    return data_get(session('errors'), 'default.messages.email.0');
}

/**
 * Logowanie panelu PRAWDZIWYM żądaniem HTTP do endpointu Livewire — tak jak w przeglądarce.
 *
 * ⚠️ Nie przez `Livewire::test()`: nagłówki z `Livewire::withHeaders()` docierają tylko do montowania,
 * a wywołanie `authenticate` widzi żądanie bez `X-Forwarded-For` (sprawdzone: limit Filamenta liczył się wtedy
 * na 127.0.0.1). Test przez `Livewire::test()` przechodził więc niezależnie od reguły adresu.
 *
 * @param  array<string, string>  $server
 * @return array{failed: bool, throttled: bool, redirected: bool}
 */
function panelLoginOverHttp(string $email, string $password, array $server, string $panel = 'admin'): array
{
    $html = test()->get("/{$panel}/login")->assertOk()->getContent();
    preg_match('/wire:snapshot="([^"]+)"/', $html, $match);

    $response = test()->withServerVariables($server)
        ->withHeaders(['X-Livewire' => '1'])
        ->postJson(app('livewire')->getUpdateUri(), ['components' => [[
            'snapshot' => html_entity_decode($match[1]),
            'updates' => ['data.email' => $email, 'data.password' => $password],
            'calls' => [['path' => '', 'method' => 'authenticate', 'params' => []]],
        ]]]);

    // Udane logowanie: `Login::authenticate()` przerywa żądanie przekierowaniem na 2FA.
    if ($response->isRedirect()) {
        return ['failed' => false, 'throttled' => false, 'redirected' => true];
    }

    $component = $response->json('components.0');
    $errors = json_decode($component['snapshot'], true)['memo']['errors'] ?? [];

    return [
        'failed' => isset($errors['data.email']),
        // Limit Filamenta i limit konta kończą się tym samym: powiadomieniem, bez błędu formularza.
        // ⚠️ Od Filamenta 5.12 powiadomienie nie jest zdarzeniem `notificationsSent` w `effects.dispatches`:
        // trafia do skrzynki (`NotificationMailbox`), a odpowiedź Livewire niesie identyfikator partii
        // w nagłówku `X-Filament-Notifications` i w polu `filamentNotificationBatch`.
        'throttled' => $errors === [] && filled($response->headers->get('X-Filament-Notifications')),
        'redirected' => false,
    ];
}

// ─── Adres klienta ───────────────────────────────────────────────────────────────

test('ip is the rightmost forwarded entry, the one appended by the platform', function (array $server, string $expected) {
    $this->withServerVariables($server)->get('/');

    expect(request()->ip())->toBe($expected);
})->with([
    'several entries' => [['HTTP_X_FORWARDED_FOR' => '1.2.3.4, 5.6.7.8, '.CLIENT_IP], CLIENT_IP],
    'entry with a port' => [['HTTP_X_FORWARDED_FOR' => '1.2.3.4, '.CLIENT_IP.':8080'], CLIENT_IP],
    'IPv6 entry' => [['HTTP_X_FORWARDED_FOR' => '1.2.3.4, 2001:db8::7'], '2001:db8::7'],
    'no header' => [['REMOTE_ADDR' => '198.51.100.4'], '198.51.100.4'],
]);

test('the consent evidence stores the address chosen by the platform', function () {
    $terms = PlatformDocument::query()->create([
        'type' => DocumentType::Terms,
        'title' => 'Regulamin Fisherya',
        'effective_from' => '2026-01-01',
        'content' => '<p>Treść</p>',
        'required_at_registration' => true,
    ]);

    $this->withHeaders(forwardedFor('1.2.3.4'))->post('/register', [
        'name' => 'Ola', 'surname' => 'Nowak', 'email' => 'ola@example.com',
        'password' => 'Haslo-Testowe-123', 'password_confirmation' => 'Haslo-Testowe-123', // gitleaks:allow
        'consents' => [$terms->id => '1'],
    ])->assertRedirect();

    expect(ConsentEvent::query()->sole()->ip_address)->toBe(CLIENT_IP);
});

// ─── Limity per IP nie zerują się od podrobionego nagłówka ───────────────────────

test('portal login limit survives a changed first forwarded entry', function () {
    $user = User::factory()->create();

    for ($i = 1; $i <= 5; $i++) {
        $this->withHeaders(forwardedFor("10.0.0.{$i}"))
            ->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
    }

    $response = $this->withHeaders(forwardedFor('10.0.0.99'))
        ->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);

    expect(portalLoginError())->not->toBe(trans('auth.failed'));
    expect(throttleMessageShape(portalLoginError()))
        ->toBe(throttleMessageShape(trans('auth.throttle', ['seconds' => 1, 'minutes' => 1])));
});

test('panel login limit survives a changed first forwarded entry', function () {
    $user = User::factory()->create();

    for ($i = 1; $i <= 5; $i++) {
        $result = panelLoginOverHttp($user->email, 'wrong-password', ['HTTP_X_FORWARDED_FOR' => "10.0.0.{$i}, ".CLIENT_IP]);
        expect($result['failed'])->toBeTrue();
    }

    // Limit per IP Filamenta (5 prób): bez błędu walidacji, za to z powiadomieniem o limicie.
    $result = panelLoginOverHttp($user->email, 'wrong-password', ['HTTP_X_FORWARDED_FOR' => '10.0.0.99, '.CLIENT_IP]);

    expect($result['throttled'])->toBeTrue();
});

test('reservation token pages limit survives a changed first forwarded entry', function () {
    $url = '/pl/rezerwacja/potwierdzenie/'.str_repeat('A', 32);

    for ($i = 1; $i <= 10; $i++) {
        $this->withHeaders(forwardedFor("10.0.0.{$i}"))->get($url)->assertNotFound();
    }

    $this->withHeaders(forwardedFor('10.0.0.99'))->get($url)->assertTooManyRequests();
});

test('portal registration has a request limit', function () {
    for ($i = 1; $i <= 6; $i++) {
        $this->post('/register', [])->assertRedirect();
    }

    $this->post('/register', [])->assertTooManyRequests();
});

// ─── Limit per konto ze wszystkich IP ────────────────────────────────────────────

test('ten failed portal logins from different addresses lock the account', function () {
    Event::fake([Lockout::class]);
    $user = User::factory()->create();

    for ($i = 1; $i <= AccountLoginThrottle::MAX_FAILED_ATTEMPTS; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => "10.1.0.{$i}"])
            ->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
    }

    // Poprawne hasło z nowego adresu — nadal zablokowane.
    $response = $this->withServerVariables(['REMOTE_ADDR' => '10.1.0.99'])
        ->post('/login', ['email' => $user->email, 'password' => 'password']);

    $this->assertGuest();
    expect(throttleMessageShape(portalLoginError()))
        ->toBe(throttleMessageShape(trans('auth.throttle', ['seconds' => 1, 'minutes' => 1])));
    // Limit konta jest widoczny dla słuchaczy tak samo jak limit e-mail|IP.
    Event::assertDispatched(Lockout::class);
});

test('a successful portal login clears the account counter', function () {
    $user = User::factory()->create();

    for ($i = 1; $i <= AccountLoginThrottle::MAX_FAILED_ATTEMPTS - 1; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => "10.2.0.{$i}"])
            ->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.2.0.99'])
        ->post('/login', ['email' => $user->email, 'password' => 'password']);

    $this->assertAuthenticatedAs($user);
    expect(RateLimiter::attempts(AccountLoginThrottle::key($user->email)))->toBe(0);
});

test('unicode variants of an address share the account counter', function () {
    $user = User::factory()->create(['email' => 'john@example.com']);
    $variants = ['jöhn@example.com', 'jóhn@example.com', 'JOHN@example.com', 'jôhn@example.com', 'jõhn@example.com'];

    // Pełna szerokość — tej `Str::transliterate()` nie zbijał, a kolacja loguje nią do wiersza `john@…`.
    // (Miękki dywiz U+00AD kolacja odróżnia, więc nie loguje do konta i nie jest obejściem.)
    foreach ([...$variants, 'ｊohn@example.com'] as $variant) {
        expect(AccountLoginThrottle::key($variant))->toBe(AccountLoginThrottle::key($user->email));
    }

    for ($i = 1; $i <= AccountLoginThrottle::MAX_FAILED_ATTEMPTS; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => "10.3.0.{$i}"])
            ->post('/login', ['email' => $variants[$i % count($variants)], 'password' => 'wrong-password']);
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.3.0.99'])
        ->post('/login', ['email' => 'john@example.com', 'password' => 'password']);

    $this->assertGuest();
});

test('the limit message is the same for an address without an account', function () {
    $user = User::factory()->create();
    $messages = [];

    foreach ([$user->email, 'nobody@example.com'] as $email) {
        for ($i = 1; $i <= AccountLoginThrottle::MAX_FAILED_ATTEMPTS + 1; $i++) {
            $response = $this->withServerVariables(['REMOTE_ADDR' => "10.4.{$i}.".strlen($email)])
                ->post('/login', ['email' => $email, 'password' => 'wrong-password']);
        }

        $messages[] = throttleMessageShape(portalLoginError());
    }

    expect($messages[0])->toBe($messages[1])
        ->and($messages[0])->toBe(throttleMessageShape(trans('auth.throttle', ['seconds' => 1, 'minutes' => 1])));
});

test('ten failed panel logins from different addresses lock the account', function () {
    $user = User::factory()->create();

    for ($i = 1; $i <= AccountLoginThrottle::MAX_FAILED_ATTEMPTS; $i++) {
        $result = panelLoginOverHttp($user->email, 'wrong-password', ['REMOTE_ADDR' => "10.5.0.{$i}"], 'owner');
        expect($result['failed'])->toBeTrue();
    }

    // Poprawne hasło z nowego adresu — nadal zablokowane.
    $result = panelLoginOverHttp($user->email, 'password', ['REMOTE_ADDR' => '10.5.0.99'], 'owner');

    expect($result['throttled'])->toBeTrue();
    $this->assertGuest();
});

test('attempts rejected by the panel address limit do not use up the account pool', function () {
    $user = User::factory()->create();

    // 5 prób wyczerpuje limit IP Filamenta; kolejne z tego adresu odbija sam ten limit.
    for ($i = 1; $i <= 12; $i++) {
        panelLoginOverHttp($user->email, 'wrong-password', ['REMOTE_ADDR' => '10.7.0.1'], 'owner');
    }

    expect(RateLimiter::attempts(AccountLoginThrottle::key($user->email)))->toBe(5);
});

test('a successful panel login clears the account counter', function () {
    Notification::fake();
    $user = User::factory()->create();

    for ($i = 1; $i <= AccountLoginThrottle::MAX_FAILED_ATTEMPTS - 1; $i++) {
        panelLoginOverHttp($user->email, 'wrong-password', ['REMOTE_ADDR' => "10.6.0.{$i}"], 'owner');
    }

    // Panel właściciela wpuszcza każde konto; udane logowanie kończy się przekierowaniem na 2FA.
    expect(panelLoginOverHttp($user->email, 'password', ['REMOTE_ADDR' => '10.6.0.99'], 'owner')['redirected'])->toBeTrue();
    $this->assertAuthenticatedAs($user);
    expect(RateLimiter::attempts(AccountLoginThrottle::key($user->email)))->toBe(0);
});
