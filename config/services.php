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

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'whatsapp' => [
        'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
        'app_secret' => env('WHATSAPP_APP_SECRET'),
        'access_token' => env('WHATSAPP_ACCESS_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'api_version' => env('WHATSAPP_API_VERSION', 'v27.0'),
        'review_number' => env('WHATSAPP_REVIEW_NUMBER'),
        'admin_phone' => env('WHATSAPP_ADMIN_PHONE', env('WHATSAPP_REVIEW_NUMBER')),
        'stock_check_template' => [
            'enabled' => filter_var(env('WHATSAPP_STOCK_CHECK_TEMPLATE_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
            'name' => env('WHATSAPP_STOCK_CHECK_TEMPLATE_NAME', 'cek_stok_produk_mitra'),
            'language' => env('WHATSAPP_STOCK_CHECK_TEMPLATE_LANGUAGE', 'id'),
        ],
        'admin_escalation_template' => [
            'enabled' => filter_var(env('WHATSAPP_ADMIN_ESCALATION_TEMPLATE_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
            'name' => env('WHATSAPP_ADMIN_ESCALATION_TEMPLATE_NAME', 'eskalasi_pertanyaan_admin'),
            'language' => env('WHATSAPP_ADMIN_ESCALATION_TEMPLATE_LANGUAGE', 'id'),
        ],
        'customer_reply_template' => [
            'enabled' => filter_var(env('WHATSAPP_CUSTOMER_REPLY_TEMPLATE_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
            'name' => env('WHATSAPP_CUSTOMER_REPLY_TEMPLATE_NAME', 'info_balasan_floragate'),
            'language' => env('WHATSAPP_CUSTOMER_REPLY_TEMPLATE_LANGUAGE', 'id'),
        ],
        'delivery_quote_template' => [
            'enabled' => filter_var(
                env('WHATSAPP_DELIVERY_QUOTE_TEMPLATE_ENABLED', false),
                FILTER_VALIDATE_BOOLEAN
            ),
            'name' => env('WHATSAPP_DELIVERY_QUOTE_TEMPLATE_NAME', 'cek_ongkir_mitra'),
            'language' => env('WHATSAPP_DELIVERY_QUOTE_TEMPLATE_LANGUAGE', 'id'),
        ],
        'first_bot_response_delay_seconds' => (int) env('WHATSAPP_FIRST_BOT_RESPONSE_DELAY_SECONDS', 90),
        'next_bot_response_delay_seconds' => (int) env('WHATSAPP_NEXT_BOT_RESPONSE_DELAY_SECONDS', 120),
    ],

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_VISION_MODEL', env('GEMINI_MODEL', 'gemini-2.5-flash')),
    ],

    'openstreetmap' => [
        'nominatim_url' => env(
            'OPENSTREETMAP_NOMINATIM_URL',
            'https://nominatim.openstreetmap.org/search'
        ),
        'nominatim_reverse_url' => env(
            'OPENSTREETMAP_NOMINATIM_REVERSE_URL',
            'https://nominatim.openstreetmap.org/reverse'
        ),
    ],

];
