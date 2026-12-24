<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

    'facebook' => [
        'client_id' => env('FACEBOOK_CLIENT_ID'),
        'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
        'redirect' => env('FACEBOOK_REDIRECT_URI'),
    ],

    'google_maps' => [
        'api_key' => env('GOOGLE_MAPS_API_KEY'),
    ],

    // Konta sprzedawców w Tpay (zadanie 089). Weryfikacja firm działa, gdy komplet czterech wartości jest ustawiony
    // (`CompanyVerification`) — niezależnie od PAYMENTS_DRIVER. Adres bez wartości domyślnej: domyślny adres testowy
    // na produkcji potwierdzałby firmy kontami z piaskownicy.
    'tpay' => [
        'api_url' => env('TPAY_API_URL'),
        'client_id' => env('TPAY_CLIENT_ID'),
        'client_secret' => env('TPAY_CLIENT_SECRET'),
        'offer_code' => env('TPAY_OFFER_CODE'),

        // `verificationStatus` z API → `CompanyAccountStatus` (in_verification, verified, rejected).
        // ⚠️ Tpay nie opisuje znaczenia wartości; znana jest tylko 0 (nowe konto). Pozostałe dopisz dopiero po
        // potwierdzeniu — wartość spoza listy nigdy nie weryfikuje firmy.
        'account_statuses' => [
            0 => 'in_verification',
        ],
    ],

    'cso' => [
        'key' => env('CSO_KEY'),
    ],

    // Statystyki odwiedzin portalu (zadanie 031). Skrypt ładuje się WYŁĄCZNIE w układzie portalu
    // i wyłącznie przy obu wartościach ustawionych — `deploy.yml` podaje je tylko produkcji.
    'umami' => [
        'script_url' => env('UMAMI_SCRIPT_URL'),
        'website_id' => env('UMAMI_WEBSITE_ID'),
    ],
];
