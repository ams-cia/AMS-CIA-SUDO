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
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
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

    /*
    |--------------------------------------------------------------------------
    | OTP otorisasi perubahan email
    |--------------------------------------------------------------------------
    |
    | Ganti VP_OTP_PHONE pada file .env ketika nomor VP berubah. Nomor ini
    | sengaja tidak diambil dari profil user yang sedang mengubah email.
    |
    */
    'vp_otp' => [
        'phone' => env('VP_OTP_PHONE'),
        'expires_in_minutes' => (int) env('VP_OTP_EXPIRES_IN_MINUTES', 10),
        'driver' => env('VP_OTP_SMS_DRIVER', 'log'),
        'url' => env('VP_OTP_SMS_URL'),
        'token' => env('VP_OTP_SMS_TOKEN'),
        'sender' => env('VP_OTP_SMS_SENDER', 'AMS'),

        // Dipakai bila VP_OTP_SMS_DRIVER=whatsapp_cloud (WhatsApp Cloud API / Meta).
        'whatsapp' => [
            'token' => env('WHATSAPP_CLOUD_TOKEN'),
            'phone_number_id' => env('WHATSAPP_CLOUD_PHONE_NUMBER_ID'),
            'api_version' => env('WHATSAPP_CLOUD_API_VERSION', 'v23.0'),
            'template' => env('WHATSAPP_CLOUD_OTP_TEMPLATE'),
            'language' => env('WHATSAPP_CLOUD_OTP_LANGUAGE', 'id'),
            'copy_code_button' => (bool) env('WHATSAPP_CLOUD_OTP_COPY_CODE_BUTTON', true),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Login akun Microsoft (Entra ID / Azure AD)
    |--------------------------------------------------------------------------
    |
    | Isi dari App Registration di portal Azure. MICROSOFT_TENANT_ID diisi
    | Directory (tenant) ID Citilink agar hanya akun organisasi Citilink yang
    | dapat masuk. Redirect URI di Azure harus sama dengan MICROSOFT_REDIRECT_URI.
    |
    */
    'microsoft' => [
        'client_id' => env('MICROSOFT_CLIENT_ID'),
        'client_secret' => env('MICROSOFT_CLIENT_SECRET'),
        'redirect' => env('MICROSOFT_REDIRECT_URI') ?: '/auth/microsoft/callback',
        'tenant' => env('MICROSOFT_TENANT_ID') ?: 'organizations',
    ],

];
