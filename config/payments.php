<?php

/*
|--------------------------------------------------------------------------
| Płatności zakupu online (zadanie 075, ADR-037)
|--------------------------------------------------------------------------
|
| Sterownik operatora płatności. Pusta wartość = „brak konfiguracji" (R65):
|   - poza produkcją → tryb demonstracyjny (atrapa `fake`, płatność symulowana),
|   - `APP_ENV=production` → płatności wyłączone, zakup online niewidoczny.
|
| ⚠️ `PAYMENTS_DRIVER=fake` przy `APP_ENV=production` przerywa start aplikacji
| (`AppServiceProvider::assertPaymentDriverIsSafe()`), tak samo nazwa sterownika, którego aplikacja nie zna.
| O tym, który sterownik działa, rozstrzyga wyłącznie `App\Services\Payments\PaymentDrivers`.
|
*/

return [

    'driver' => env('PAYMENTS_DRIVER'),

];
