<?php

return [

    /*
    |--------------------------------------------------------------------------
    | SMS driver
    |--------------------------------------------------------------------------
    |
    | Supported: "log" (development), "twilio", "webhook" (generic HTTP POST).
    |
    */

    'driver' => env('SMS_DRIVER', 'log'),

    'templates' => [
        'login' => env('SMS_OTP_LOGIN_TEMPLATE', 'Your login code is :code. Valid for 10 minutes.'),
        'register' => env(
            'SMS_OTP_REGISTER_TEMPLATE',
            'BanglarChaka: Your account verification code is :code. Valid for 10 minutes.',
        ),
    ],

    'twilio' => [
        'account_sid' => env('TWILIO_ACCOUNT_SID'),
        'auth_token' => env('TWILIO_AUTH_TOKEN'),
        'from' => env('TWILIO_FROM'),
    ],

    'webhook' => [
        'url' => env('SMS_WEBHOOK_URL'),
        'timeout' => (int) env('SMS_WEBHOOK_TIMEOUT', 10),
        'bearer_token' => env('SMS_WEBHOOK_BEARER_TOKEN'),
    ],

];
