<?php

$kkiaSandbox = filter_var(env('KKIAPAY_SANDBOX', true), FILTER_VALIDATE_BOOLEAN);

return [
    /*
    |--------------------------------------------------------------------------
    | Prestataires de paiement
    |--------------------------------------------------------------------------
    | PAYMENTS_PROVIDER=mock (défaut, démo locale) | fedapay | kkiapay
    | Les clés réelles (sandbox d'abord) ne vivent que dans l'environnement.
    */

    'default' => env('PAYMENTS_PROVIDER', 'mock'),

    'mock' => [
        // Le webhook mock n'est accepté que hors production, sauf opt-in explicite.
        'allow_webhook' => env('PAYMENTS_ALLOW_MOCK_WEBHOOK', true),
    ],

    'fedapay' => [
        'base_url' => env('FEDAPAY_BASE_URL', env('FEDAPAY_ENVIRONMENT', 'sandbox') === 'live'
            ? 'https://api.fedapay.com'
            : 'https://sandbox-api.fedapay.com'),
        'environment' => env('FEDAPAY_ENVIRONMENT', 'sandbox'), // sandbox | live
        'secret_key' => env('FEDAPAY_SECRET_KEY'),
        'webhook_secret' => env('FEDAPAY_WEBHOOK_SECRET'),
    ],

    'kkiapay' => [
        'base_url' => env('KKIAPAY_BASE_URL', $kkiaSandbox
            ? 'https://sandbox.kkiapay.me'
            : 'https://api.kkiapay.me'),
        'sandbox' => $kkiaSandbox,
        'public_key' => env('KKIAPAY_PUBLIC_KEY'),
        'secret_key' => env('KKIAPAY_SECRET_KEY'),
        'webhook_secret' => env('KKIAPAY_WEBHOOK_SECRET'),
    ],

    'frontend_return_url' => env('FRONTEND_URL', 'http://localhost:3000').'/payments/return',
];
