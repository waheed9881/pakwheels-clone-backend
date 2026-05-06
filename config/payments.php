<?php

return [

    /*
    | When true, missing gateway credentials fall back to the testing stub (same as legacy behaviour).
    | Set false in production so misconfiguration fails loudly.
    */
    'stub_fallback' => env('PAYMENTS_STUB_FALLBACK', true),

    'sslcommerz' => [
        'store_id' => env('SSLCOMMERZ_STORE_ID'),
        'store_password' => env('SSLCOMMERZ_STORE_PASSWORD'),
        'sandbox' => env('SSLCOMMERZ_SANDBOX', true),
    ],

    'bkash' => [
        'sandbox' => env('BKASH_SANDBOX', true),
        'app_key' => env('BKASH_APP_KEY'),
        'app_secret' => env('BKASH_APP_SECRET'),
        'username' => env('BKASH_USERNAME'),
        'password' => env('BKASH_PASSWORD'),
        'base_url_sandbox' => 'https://tokenized.sandbox.bka.sh/v1.2.0-beta',
        'base_url_live' => 'https://tokenized.pay.bka.sh/v1.2.0-beta',
    ],

];
