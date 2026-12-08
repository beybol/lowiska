<?php

/*
|--------------------------------------------------------------------------
| Zakup online — zamówienie i czasowa blokada zasobów (zadanie 074, ADR-036)
|--------------------------------------------------------------------------
|
| Wartości bez ekranu w panelu (R58). Reguły: docs/conventions/zakup-online.md.
| Czy zakup online w ogóle działa w środowisku, rozstrzyga sterownik płatności — config/payments.php (zadanie 075).
|
*/

return [

    // Blokada zasobów od utworzenia zamówienia (wejście na podsumowanie), w minutach (R37).
    'hold_minutes' => (int) env('ORDER_HOLD_MINUTES', 15),

    // O ile rozpoczęcie płatności przesuwa pierwotny termin blokady, w minutach — jednorazowo (R116).
    'payment_extension_minutes' => (int) env('ORDER_PAYMENT_EXTENSION_MINUTES', 15),

    // Limit NOWYCH zamówień w oknie godzinowym — zamówienie blokuje zasoby bez opłaty (R264, `OrderPlacementLimit`).
    'limits' => [
        'per_account_per_hour' => (int) env('ORDER_LIMIT_PER_ACCOUNT_PER_HOUR', 10),
        'per_ip_per_hour' => (int) env('ORDER_LIMIT_PER_IP_PER_HOUR', 30),
    ],

];
