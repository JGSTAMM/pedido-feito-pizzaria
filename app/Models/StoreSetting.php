<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

class StoreSetting extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = [
        'saas_tenant_id',
        'store_name',
        'cnpj',
        'cover_image',
        'logo_image',
        'story_media',
        'description',
        'is_open',
        'allow_preorder_when_closed',
        'opening_hours',
        'receipt_header_1',
        'receipt_header_2',
        'receipt_footer',
        'receipt_show_cnpj',
        'phone',
        'full_address',
        'google_maps_embed_url',
        'google_maps_place_url',
        'payment_methods',
        'custom_info',
        'mercadopago_access_token',
        'mercadopago_public_key',
        'mercadopago_refresh_token',
        'mercadopago_token_expires_at',
        'mercadopago_user_id',
        'mercadopago_connected_at',
        'whatsapp_phone_number',
        'google_maps_api_key',
        'ifood_merchant_id',
        'high_demand_active',
        'high_demand_extra_minutes',
        'estimated_delivery_minutes',
        'min_order_amount',
        'cashback_enabled',
        'cashback_percentage',
        'points_enabled',
        'points_per_real',
        'points_reward_goal',
        'points_reward_name',
        'cashback_valid_days',
        'meta_ads_daily_budget',
        'meta_ads_auto_pilot',
        'whatsapp_ai_enabled',
        'whatsapp_ai_agent_name',
        'whatsapp_ai_greeting',
        'whatsapp_gateway_url',
        'whatsapp_gateway_instance',
        'whatsapp_gateway_token',
        'ai_provider',
        'ai_api_key',
        'instagram_handle',
        'facebook_page_url',
        'meta_pixel_id',
        'daily_orders_goal',
        'daily_revenue_goal',
        'cmv_initial_stock',
        'cmv_purchases',
        'cmv_final_stock',
        'meta_access_token',
        'meta_ad_account_id',
        'meta_page_id',
        'meta_ig_user_id',
        'meta_capi_token',
        'meta_token_expires_at',
        'meta_user_name',
        'meta_connected_at',
        'meta_available_assets',
        'store_latitude',
        'store_longitude',
        'meta_ads_radius_km',
        'whatsapp_auto_recovery_enabled',
        'whatsapp_recovery_delay_minutes',
        'whatsapp_order_updates_enabled',
        'ifood_webhook_secret',
        'ifood_client_id',
        'ifood_client_secret',
        'ifood_auto_accept',
        'google_business_account_id',
        'google_business_location_id',
        'google_oauth_client_id',
        'google_oauth_client_secret',
        'google_oauth_refresh_token',
        'google_business_agent_token',
        'google_business_connected_at',
        'google_business_account_name',
        'google_business_available_locations',
        'tiktok_access_token',
        'tiktok_open_id',
        'meta_webhook_verify_token',
        'delivery_base_fee',
        'delivery_fee_per_km',
        'smtp_host',
        'smtp_port',
        'smtp_username',
        'smtp_password',
        'smtp_encryption',
        'mail_from_address',
        'mail_from_name',
        'review_enabled',
        'review_frequency',
        'review_delay_minutes',
        'review_skip_when_closed',
        'review_ai_reply_policy',
        'review_message_format',
        'chat_recovery_enabled',
        'chat_recovery_delay_minutes',
        'chat_recovery_coupon_id',
        'chat_recovery_weekly_limit',
        'chat_recovery_skip_when_closed',
        'smart_dispatch_rules',
        'category_schedules',
    ];

    protected $hidden = [
        'mercadopago_access_token',
        'mercadopago_refresh_token',
        'google_maps_api_key',
        'ifood_merchant_id',
        'whatsapp_gateway_token',
        'ai_api_key',
        'meta_access_token',
        'meta_capi_token',
        'ifood_webhook_secret',
        'ifood_client_secret',
        'google_oauth_client_secret',
        'google_oauth_refresh_token',
        'google_business_agent_token',
        'tiktok_access_token',
        'meta_webhook_verify_token',
        'smtp_password',
    ];

    protected $casts = [
        'is_open' => 'boolean',
        'allow_preorder_when_closed' => 'boolean',
        'opening_hours' => 'array',
        'receipt_show_cnpj' => 'boolean',
        'payment_methods' => 'array',
        'story_media' => 'array',
        'high_demand_active' => 'boolean',
        'high_demand_extra_minutes' => 'integer',
        'estimated_delivery_minutes' => 'integer',
        'min_order_amount' => 'integer',
        'cashback_enabled' => 'boolean',
        'cashback_percentage' => 'float',
        'points_enabled' => 'boolean',
        'points_per_real' => 'integer',
        'points_reward_goal' => 'integer',
        'cashback_valid_days' => 'integer',
        'meta_ads_daily_budget' => 'float',
        'meta_ads_auto_pilot' => 'boolean',
        'whatsapp_ai_enabled' => 'boolean',
        'daily_orders_goal' => 'integer',
        'daily_revenue_goal' => 'float',
        'cmv_initial_stock' => 'float',
        'cmv_purchases' => 'float',
        'cmv_final_stock' => 'float',
        'store_latitude' => 'float',
        'store_longitude' => 'float',
        'meta_ads_radius_km' => 'integer',
        'whatsapp_auto_recovery_enabled' => 'boolean',
        'whatsapp_recovery_delay_minutes' => 'integer',
        'whatsapp_order_updates_enabled' => 'boolean',
        'ifood_auto_accept' => 'boolean',
        'delivery_base_fee' => 'float',
        'delivery_fee_per_km' => 'float',
        'smtp_port' => 'integer',
        'mercadopago_token_expires_at' => 'datetime',
        'mercadopago_connected_at' => 'datetime',
        'meta_token_expires_at' => 'datetime',
        'meta_connected_at' => 'datetime',
        'meta_available_assets' => 'array',
        'google_business_connected_at' => 'datetime',
        'google_business_available_locations' => 'array',
        'review_enabled' => 'boolean',
        'review_delay_minutes' => 'integer',
        'review_skip_when_closed' => 'boolean',
        'chat_recovery_enabled' => 'boolean',
        'chat_recovery_delay_minutes' => 'integer',
        'chat_recovery_weekly_limit' => 'integer',
        'chat_recovery_skip_when_closed' => 'boolean',
        'smart_dispatch_rules' => 'array',
        'category_schedules' => 'array',
    ];

    protected $appends = ['logo_url', 'cover_url'];

    protected function mercadopagoAccessToken(): Attribute
    {
        return $this->encryptedSecretAttribute();
    }

    protected function mercadopagoRefreshToken(): Attribute
    {
        return $this->encryptedSecretAttribute();
    }

    protected function googleMapsApiKey(): Attribute
    {
        return $this->encryptedSecretAttribute();
    }

    protected function ifoodMerchantId(): Attribute
    {
        return $this->encryptedSecretAttribute();
    }

    protected function metaAccessToken(): Attribute
    {
        return $this->encryptedSecretAttribute();
    }

    protected function metaCapiToken(): Attribute
    {
        return $this->encryptedSecretAttribute();
    }

    protected function ifoodWebhookSecret(): Attribute
    {
        return $this->encryptedSecretAttribute();
    }

    protected function aiApiKey(): Attribute
    {
        return $this->encryptedSecretAttribute();
    }

    protected function whatsappGatewayToken(): Attribute
    {
        return $this->encryptedSecretAttribute();
    }

    protected function ifoodClientSecret(): Attribute
    {
        return $this->encryptedSecretAttribute();
    }

    protected function googleOauthClientSecret(): Attribute
    {
        return $this->encryptedSecretAttribute();
    }

    protected function googleOauthRefreshToken(): Attribute
    {
        return $this->encryptedSecretAttribute();
    }

    protected function googleBusinessAgentToken(): Attribute
    {
        return $this->encryptedSecretAttribute();
    }

    protected function tiktokAccessToken(): Attribute
    {
        return $this->encryptedSecretAttribute();
    }

    protected function metaWebhookVerifyToken(): Attribute
    {
        return $this->encryptedSecretAttribute();
    }

    protected function smtpPassword(): Attribute
    {
        return $this->encryptedSecretAttribute();
    }

    public static function applyDynamicMailConfig(?self $settings = null): bool
    {
        try {
            $settings ??= static::first();
            $host = trim((string) ($settings?->smtp_host ?? ''));
            if ($host === '') {
                return false;
            }

            config([
                'mail.default' => 'smtp',
                'mail.mailers.smtp.transport' => 'smtp',
                'mail.mailers.smtp.host' => $host,
                'mail.mailers.smtp.port' => (int) ($settings->smtp_port ?: 587),
                'mail.mailers.smtp.username' => $settings->smtp_username ?: null,
                'mail.mailers.smtp.password' => $settings->smtp_password ?: null,
                'mail.mailers.smtp.encryption' => $settings->smtp_encryption ?: 'tls',
                'mail.from.address' => $settings->mail_from_address ?: config('mail.from.address', 'contato@pedidofeito.tech'),
                'mail.from.name' => $settings->mail_from_name ?: ($settings->store_name ?: 'Pedido Feito'),
            ]);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private function encryptedSecretAttribute(): Attribute
    {
        return Attribute::make(
            get: function ($value) {
                if ($value === null || $value === '') {
                    return $value;
                }
                try {
                    return Crypt::decryptString((string) $value);
                } catch (\Throwable) {
                    // Legacy plaintext fallback for existing production records until re-saved
                    return (string) $value;
                }
            },
            set: function ($value) {
                if ($value === null || $value === '') {
                    return $value;
                }

                return Crypt::encryptString((string) $value);
            },
        );
    }

    public function getLogoUrlAttribute()
    {
        if ($this->logo_image) {
            if (str_starts_with($this->logo_image, 'http')) {
                return $this->logo_image;
            }

            return asset('storage/'.$this->logo_image);
        }

        return null;
    }

    public function getCoverUrlAttribute()
    {
        if ($this->cover_image) {
            if (str_starts_with($this->cover_image, 'http')) {
                return $this->cover_image;
            }

            return asset('storage/'.$this->cover_image);
        }

        return null;
    }

    public function getStoryMediaAttribute($value)
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        if (! is_array($value)) {
            return [];
        }

        return array_map(function ($media) {
            if (isset($media['url']) && ! str_starts_with($media['url'], 'http')) {
                $media['url'] = asset('storage/'.$media['url']);
            }

            return $media;
        }, $value);
    }

    public static function current(): self
    {
        $existing = static::first();
        if ($existing) {
            return $existing;
        }

        $tenant = app(TenantContext::class)->tenant();

        return static::create([
            'store_name' => $tenant?->restaurant_name ?: 'Pedido Feito',
            'cnpj' => $tenant?->cnpj_cpf ?: '00.000.000/0001-00',
            'phone' => $tenant?->owner_phone ?: null,
            'whatsapp_phone_number' => $tenant?->owner_phone ?: null,
            'is_open' => true,
            'payment_methods' => ['PIX', 'Cartão de Crédito', 'Cartão de Débito', 'Dinheiro'],
            'opening_hours' => [
                'monday' => ['open' => '18:00', 'close' => '23:30', 'closed' => false],
                'tuesday' => ['open' => '18:00', 'close' => '23:30', 'closed' => false],
                'wednesday' => ['open' => '18:00', 'close' => '23:30', 'closed' => false],
                'thursday' => ['open' => '18:00', 'close' => '23:30', 'closed' => false],
                'friday' => ['open' => '18:00', 'close' => '00:00', 'closed' => false],
                'saturday' => ['open' => '18:00', 'close' => '00:00', 'closed' => false],
                'sunday' => ['open' => '18:00', 'close' => '23:30', 'closed' => false],
            ],
            'cashback_enabled' => false,
            'cashback_percentage' => 5.0,
            'cashback_valid_days' => 30,
            'points_enabled' => false,
            'points_per_real' => 1,
            'points_reward_goal' => 100,
            'points_reward_name' => 'Desconto no Próximo Pedido',
            'whatsapp_ai_enabled' => true,
            'whatsapp_ai_agent_name' => 'Bia',
            'meta_ads_daily_budget' => 0,
            'meta_ads_auto_pilot' => false,
            'daily_orders_goal' => 0,
            'daily_revenue_goal' => 0,
            'cmv_initial_stock' => 0,
            'cmv_purchases' => 0,
            'cmv_final_stock' => 0,
        ]);
    }

    protected static function booted()
    {
        static::saved(function ($setting) {
            Cache::forget(app(TenantContext::class)->cacheKey('printer_settings'));
        });

        static::deleted(function ($setting) {
            Cache::forget(app(TenantContext::class)->cacheKey('printer_settings'));
        });
    }
}
