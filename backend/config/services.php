<?php

return [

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

    'ai' => [
        'driver' => env('AI_DRIVER', 'openai'),
        'provider' => env('AI_PROVIDER', 'openai'),
        'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
        'model' => env('OPENAI_MODEL', env('AI_MODEL', 'gpt-4.1-mini')),
        'model_food' => env('OPENAI_MODEL_FOOD', env('OPENAI_MODEL', 'gpt-4.1-mini')),
        'model_inbody' => env('OPENAI_MODEL_INBODY', 'gpt-4.1-mini'),
        'api_key' => env('OPENAI_API_KEY', env('AI_API_KEY')),
        // Absolute path preferred so PHP-FPM finds poppler even when PATH is minimal.
        'pdftoppm_path' => env('PDFTOPPM_PATH', '/opt/homebrew/bin/pdftoppm'),
        // SOCKS proxy for OpenAI is configured in Admin → Settings → AI (encrypted password)
    ],

    'sms' => [
        'driver' => env('SMS_DRIVER', 'shsms'),
        'provider' => env('SMS_PROVIDER', 'shsms'),
        'endpoint' => env('SHSMS_ENDPOINT', 'https://shsms.ir/api/v1/sendms'),
        'api_key' => env('SHSMS_API_TOKEN', env('SHSMS_TOKEN', env('SMS_API_KEY'))),
        'text_template' => env('SHSMS_TEXT_TEMPLATE', 'generic-text'),
        // SHSMS pattern name for client login OTP; overridable in panel settings (sms.otp_template).
        'otp_template' => env('SHSMS_OTP_TEMPLATE', 'app-otp'),
        'sandbox' => (bool) env('SMS_SEND_SANDBOX', true),
        'unit_cost_toman' => (int) env('SMS_UNIT_COST_TOMAN', 120),
    ],

    'payment' => [
        'driver' => env('PAYMENT_DRIVER', 'stub'),
        'provider' => env('PAYMENT_PROVIDER', 'zarinpal'),
        'merchant_id' => env('PAYMENT_MERCHANT_ID'),
        'sandbox' => (bool) env('PAYMENT_SANDBOX', true),
    ],

    // Web Push (VAPID). Keys: `php artisan push:vapid`. Sending goes through the AI SOCKS proxy when enabled.
    'webpush' => [
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        'subject' => env('VAPID_SUBJECT', 'https://maliheidari.ir'),
        'ttl' => (int) env('WEBPUSH_TTL', 86400),
        'timeout' => (int) env('WEBPUSH_TIMEOUT', 20),
    ],

    'clinic' => [
        'timezone' => env('CLINIC_TIMEZONE', 'Asia/Tehran'),
        'client_url' => env('CLIENT_APP_URL', 'http://127.0.0.1:5173'),
        'panel_url' => env('PANEL_APP_URL', 'http://127.0.0.1:5174'),
        'name' => env('CLINIC_NAME', 'Heidari Diet'),
        'phone' => env('CLINIC_PHONE', '021-88776655'),
        'address' => env('CLINIC_ADDRESS', 'تهران، سعادت‌آباد، بلوار فرهنگ، ساختمان پزشکان حیدری، طبقه ۳'),
        'instagram' => env('CLINIC_INSTAGRAM', '@heidari.clinic'),
    ],

];
