<?php

/*
|--------------------------------------------------------------------------
| Płatności zakupu online (zadanie 075, ADR-037)
|--------------------------------------------------------------------------
|
| Sterownik operatora płatności. Pusta wartość = „brak konfiguracji" (R65, R263):
|   - `APP_ENV` = `local`, `testing`, `staging` → tryb demonstracyjny (atrapa `fake`, płatność symulowana),
|   - każde inne `APP_ENV` → płatności wyłączone, zakup online niewidoczny.
|
| ⚠️ `PAYMENTS_DRIVER=fake` poza tą listą (`PaymentDrivers::FAKE_ENVIRONMENTS`) przerywa start aplikacji
| (`AppServiceProvider::assertPaymentDriverIsSafe()`), tak samo nazwa sterownika, którego aplikacja nie zna.
| O tym, który sterownik działa, rozstrzyga wyłącznie `App\Services\Payments\PaymentDrivers`.
|
*/

return [

    'driver' => env('PAYMENTS_DRIVER'),

];
