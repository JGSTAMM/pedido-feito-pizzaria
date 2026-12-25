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

    'mercadopago' => [
        'access_token' => env('MERCADOPAGO_ACCESS_TOKEN'),
        'public_key' => env('MERCADOPAGO_PUBLIC_KEY'),
        'client_id' => env('MERCADOPAGO_CLIENT_ID'),
        'client_secret' => env('MERCADOPAGO_CLIENT_SECRET'),
        'redirect_uri' => env('MERCADOPAGO_REDIRECT_URI'),
        'webhook_url' => env('MERCADOPAGO_WEBHOOK_URL', env('APP_URL').'/api/payments/webhook'),
        'webhook_secret' => env('MERCADOPAGO_WEBHOOK_SECRET'),
    ],

    'whatsapp' => [
        'support_number' => env('WHATSAPP_SUPPORT_NUMBER'),
    ],

    'whatsapp_bridge' => [
        'url' => env('WHATSAPP_BRIDGE_URL', 'http://127.0.0.1:3010'),
        'secret' => env('WHATSAPP_BRIDGE_SECRET'),
        'webhook_base_url' => env('WHATSAPP_BRIDGE_WEBHOOK_BASE_URL', env('APP_URL')),
    ],

    'coexy' => [
        'base_url' => env('COEXY_BASE_URL', 'https://api.coexy.com.br/functions/v1'),
        'meta_proxy_url' => env('COEXY_META_PROXY_URL', 'https://api.coexy.com.br/functions/v1/meta-proxy'),
        'api_key' => env('COEXY_API_KEY'),
        'channel_token' => env('COEXY_CHANNEL_TOKEN'),
        'phone_number_id' => env('COEXY_PHONE_NUMBER_ID'),
        'waba_id' => env('COEXY_WABA_ID'),
        'hmac_secret' => env('COEXY_HMAC_SECRET'),
    ],

    'ai' => [
        'provider' => env('AI_PROVIDER', 'native_nlp'),
        'master_provider' => env('AI_MASTER_PROVIDER', 'gemini'),
        'gemini_key' => env('GEMINI_API_KEY'),
        'gemini_model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
        'openai_key' => env('OPENAI_API_KEY'),
        'openai_model' => env('OPENAI_MODEL', 'gpt-4o-mini'),
        'default_monthly_quota' => (int) env('AI_MONTHLY_QUOTA_PER_TENANT', 1000),
    ],

    'meta' => [
        'graph_url' => env('META_GRAPH_URL', 'https://graph.facebook.com/v22.0'),
        'app_id' => env('META_APP_ID'),
        'app_secret' => env('META_APP_SECRET'),
        'config_id' => env('META_LOGIN_CONFIG_ID'),
        'redirect_uri' => env('META_REDIRECT_URI'),
        'access_token' => env('META_ACCESS_TOKEN'),
        'ad_account_id' => env('META_AD_ACCOUNT_ID'),
        'page_id' => env('META_PAGE_ID'),
        'ig_user_id' => env('META_IG_USER_ID'),
        'pixel_id' => env('META_PIXEL_ID'),
        'capi_token' => env('META_CAPI_TOKEN'),
        'webhook_verify_token' => env('META_WEBHOOK_VERIFY_TOKEN'),
    ],

    'ifood' => [
        'base_url' => env('IFOOD_BASE_URL', 'https://merchant-api.ifood.com.br'),
        'client_id' => env('IFOOD_CLIENT_ID'),
        'client_secret' => env('IFOOD_CLIENT_SECRET'),
        'merchant_id' => env('IFOOD_MERCHANT_ID'),
        'webhook_secret' => env('IFOOD_WEBHOOK_SECRET'),
    ],

    'google_business' => [
        'account_id' => env('GOOGLE_BUSINESS_ACCOUNT_ID'),
        'location_id' => env('GOOGLE_BUSINESS_LOCATION_ID'),
        'client_id' => env('GOOGLE_OAUTH_CLIENT_ID'),
        'client_secret' => env('GOOGLE_OAUTH_CLIENT_SECRET'),
        'redirect_uri' => env('GOOGLE_OAUTH_REDIRECT_URI'),
        'refresh_token' => env('GOOGLE_OAUTH_REFRESH_TOKEN'),
        'agent_token' => env('GOOGLE_BUSINESS_AGENT_TOKEN'),
    ],

    'tiktok' => [
        'access_token' => env('TIKTOK_ACCESS_TOKEN'),
        'open_id' => env('TIKTOK_OPEN_ID'),
    ],

    'google_maps' => [
        'api_key' => env('GOOGLE_MAPS_API_KEY'),
    ],

    'seo' => [
        'google_site_verification' => env('GOOGLE_SITE_VERIFICATION'),
        'google_ads_id' => env('GOOGLE_ADS_TAG_ID', 'AW-18593867153'),
        'ga4_measurement_id' => env('GA4_MEASUREMENT_ID', 'G-XHTKGFQRKW'),
        'gtm_container_id' => env('GTM_CONTAINER_ID'),
        'gbp_maps_url' => env('GOOGLE_BUSINESS_MAPS_URL', 'https://share.google/lkUcH95lusGhLCYgf'),
        'gbp_street' => env('GOOGLE_BUSINESS_STREET'),
        'gbp_postal_code' => env('GOOGLE_BUSINESS_POSTAL_CODE'),
        'gbp_city' => env('GOOGLE_BUSINESS_CITY', 'Torres'),
        'gbp_state' => env('GOOGLE_BUSINESS_STATE', 'RS'),
        'gbp_lat' => env('GOOGLE_BUSINESS_LAT', '-29.3389'),
        'gbp_lng' => env('GOOGLE_BUSINESS_LNG', '-49.7267'),
        'social_same_as' => env('SEO_SOCIAL_SAME_AS'),
    ],

];
