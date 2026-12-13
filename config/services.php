<?php

$midtransEnvironment = env('MIDTRANS_ENVIRONMENT', 'sandbox');
$midtransApiBaseUrl = $midtransEnvironment === 'production'
    ? 'https://api.midtrans.com/v2'
    : 'https://api.sandbox.midtrans.com/v2';
$midtransSnapBaseUrl = $midtransEnvironment === 'production'
    ? 'https://app.midtrans.com'
    : 'https://app.sandbox.midtrans.com';

return [

    'frontend_url' => env('FRONTEND_URL', 'http://localhost:3000'),

    'admin' => [
        'email' => env('ADMIN_EMAIL'),
    ],

    'midtrans' => [
        'environment' => $midtransEnvironment,
        'server_key' => env('MIDTRANS_SERVER_KEY'),
        'snap_api_url' => $midtransSnapBaseUrl.'/snap/v1/transactions',
        'api_url' => $midtransApiBaseUrl,
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

    'brevo' => [
        'api_key' => env('BREVO_API_KEY'),
        'sender_email' => env('BREVO_SENDER_EMAIL'),
    ],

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

];
