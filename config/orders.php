<?php

/*
|--------------------------------------------------------------------------
| Zakup online — zamówienie i czasowa blokada zasobów (zadanie 074, ADR-036)
|--------------------------------------------------------------------------
|
| Wartości bez ekranu w panelu (R58). Reguły: docs/conventions/zakup-online.md.
|
*/

return [

    // Zakup online w tym środowisku (073 R105). Warunek dla łowiska składa `App\Services\Orders\OnlineSale`.
    'online_sale_enabled' => (bool) env('ONLINE_SALE_ENABLED', false),

    // Blokada zasobów od utworzenia zamówienia (wejście na podsumowanie), w minutach (R37).
    'hold_minutes' => (int) env('ORDER_HOLD_MINUTES', 15),

    // O ile rozpoczęcie płatności przesuwa pierwotny termin blokady, w minutach — jednorazowo (R116).
    'payment_extension_minutes' => (int) env('ORDER_PAYMENT_EXTENSION_MINUTES', 15),

];
