<?php

use App\Http\Middleware\TwoFactorMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Spatie\LaravelFlare\Facades\Flare;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'two_factor' => TwoFactorMiddleware::class,
        ]);

        // Cloud Run terminuje TLS na froncie Google; do kontenera trafia zwykły HTTP (ADR-003).
        //
        // ⚠️ Ufamy WYŁĄCZNIE bieżącemu peerowi (REMOTE_ADDR), nie '*'. Front Google nie usuwa
        // X-Forwarded-For od klienta, tylko dokleja na końcu prawdziwy adres. Przy '*' Laravel
        // ufa 0.0.0.0/0, więc ip() zwracało PIERWSZY wpis — wybrany przez klienta — i każdy limit
        // prób per IP dawało się zerować jednym nagłówkiem (zadanie 055). Przy REMOTE_ADDR ip() to
        // najprawszy wpis. Założenie: peerem kontenera jest zawsze front Google; zmiana ingressu
        // (load balancer, CDN) wymaga przeglądu tej linijki.
        //
        // ⚠️ Maska celowo NIE zawiera HEADER_X_FORWARDED_HOST ani _PREFIX. Domyślna maska
        // Laravela je zawiera, a wtedy zaufany peer dyktuje host, z którego budowane są adresy
        // absolutne i podpisy URL-i (zatrucie hosta, CWE-644).
        // Nigdy nie wywołuj trustProxies() bez argumentu headers:.
        $middleware->trustProxies(at: ['REMOTE_ADDR'], headers: Request::HEADER_X_FORWARDED_FOR
            | Request::HEADER_X_FORWARDED_PORT
            | Request::HEADER_X_FORWARDED_PROTO);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        Flare::handles($exceptions);
    })->create();
