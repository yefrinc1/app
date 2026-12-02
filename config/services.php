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

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'jumpseller' => [
        'api_login' => env('JUMPSELLER_API_LOGIN'),
        'api_token' => env('JUMPSELLER_API_TOKEN'),
        'offers_category_id' => env('JUMPSELLER_OFERTAS_CATEGORY_ID'),
        'webhook_token' => env('JUMPSELLER_WEBHOOK_TOKEN'),
        'store_code' => env('JUMPSELLER_STORE_CODE'),
        'system_user_id' => env('JUMPSELLER_SYSTEM_USER_ID'),
        'options' => [
            'account' => env('JUMPSELLER_CUENTA_OPTION_ID'),
            'primary' => env('JUMPSELLER_PRIMARIA_OPTION_VALUE_ID'),
            'secondary' => env('JUMPSELLER_SECUNDARIA_OPTION_VALUE_ID'),
            'console' => env('JUMPSELLER_CONSOLA_OPTION_ID'),
            'ps4' => env('JUMPSELLER_PS4_OPTION_VALUE_ID'),
            'ps5' => env('JUMPSELLER_PS5_OPTION_VALUE_ID'),
        ],
    ],

];
