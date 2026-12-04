<?php

namespace App\Services;

use App\Models\SaasPlan;
use App\Models\SaasTenant;
use App\Models\StoreSetting;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Schema;

class SaasHqWorkspaceService
{
    public const HQ_SLUG = 'pedido-feito-hq';

    /**
     * Ensures the dedicated internal SaaS HQ workspace exists with isolated StoreSetting
     * and blank external integration credentials (never copying client restaurant keys).
     */
    public function ensureWorkspace(?User $superAdmin = null): ?SaasTenant
    {
        if (! Schema::hasTable('saas_tenants') || ! Schema::hasTable('saas_plans')) {
            return null;
        }

        $hq = SaasTenant::where('is_internal_hq', true)->first()
            ?? SaasTenant::where('slug', self::HQ_SLUG)->first();

        if (! $hq) {
            $plan = SaasPlan::orderBy('sort_order')->orderBy('monthly_price')->first();
            if (! $plan) {
                $plan = SaasPlan::create([
                    'name' => 'Plano Único',
                    'slug' => SaasPlan::makeUniqueSlug('Plano Único'),
                    'description' => 'Plano Único por faturamento: R$ 120 mínimo, 4% até R$ 7.500, teto R$ 300/mês.',
                    'monthly_price' => 120.00,
                    'trial_days' => 15,
                    'sort_order' => 1,
                    'is_active' => true,
                ]);
            }

            $hq = SaasTenant::create([
                'restaurant_name' => 'Pedido Feito HQ',
                'slug' => self::HQ_SLUG,
                'is_internal_hq' => true,
                'cnpj_cpf' => null,
                'segment' => 'SaaS Food-Service & Automação',
                'city' => 'Torres',
                'state' => 'RS',
                'menu_url' => '/planos',
                'owner_name' => $superAdmin?->name ?: 'Pixirica Tecnologias',
                'owner_email' => $superAdmin?->email ?: 'admin@pedidofeito.tech',
                'owner_phone' => $superAdmin?->phone ?: '5551997004458',
                'owner_user_id' => $superAdmin?->id,
                'saas_plan_id' => $plan->id,
                'monthly_fee' => 0.00,
                'billing_day' => 1,
                'grace_period_days' => 5,
                'subscription_status' => 'active',
                'started_at' => now()->toDateString(),
                'notes' => 'Workspace interno oficial da operação comercial do SaaS Pedido Feito (Pixirica Tecnologias).',
            ]);
        } elseif (! $hq->is_internal_hq) {
            $hq->forceFill(['is_internal_hq' => true])->save();
        }

        if ($superAdmin && (bool) ($superAdmin->is_super_admin ?? false) && empty($superAdmin->saas_tenant_id)) {
            $superAdmin->forceFill(['saas_tenant_id' => $hq->id])->save();
        }

        $this->ensureHqStoreSetting($hq);

        return $hq;
    }

    public function isHqTenant(?SaasTenant $tenant): bool
    {
        return $tenant !== null && ((bool) $tenant->is_internal_hq || $tenant->slug === self::HQ_SLUG);
    }

    private function ensureHqStoreSetting(SaasTenant $hq): void
    {
        if (! Schema::hasTable('store_settings')) {
            return;
        }

        $exists = StoreSetting::withoutGlobalScopes()
            ->where('saas_tenant_id', $hq->id)
            ->exists();

        if ($exists) {
            return;
        }

        app(TenantContext::class)->runForTenant($hq, function () use ($hq): void {
            StoreSetting::create([
                'saas_tenant_id' => $hq->id,
                'store_name' => 'Pedido Feito HQ',
                'description' => 'Operação comercial oficial do Pedido Feito 2.0 (Pixirica Tecnologias) — Marketing, Tráfego Pago, Social Media, Prospecção e Atendimento B2B com 11 IAs.',
                'is_open' => true,
                'phone' => '(51) 99700-4458',
                'whatsapp_phone_number' => '5551997004458',
                'full_address' => 'Torres - RS, Brasil',
                'whatsapp_ai_enabled' => true,
                'whatsapp_ai_agent_name' => 'Maya',
                'whatsapp_ai_greeting' => 'Olá! Sou a Maya, consultora comercial do Pedido Feito 2.0. Quer sair das taxas de 27% dos marketplaces e testar nossa plataforma completa grátis por 15 dias?',
                'ai_provider' => 'native_nlp',
                'meta_ads_daily_budget' => 50.00,
                'meta_ads_auto_pilot' => false,
                'cashback_enabled' => false,
                'points_enabled' => false,
                'daily_orders_goal' => 10,
                'daily_revenue_goal' => 1500.00,
                // Keep all external credentials intentionally blank so client keys never leak into HQ
                'mercadopago_access_token' => null,
                'mercadopago_public_key' => null,
                'google_maps_api_key' => null,
                'whatsapp_gateway_url' => null,
                'whatsapp_gateway_instance' => null,
                'whatsapp_gateway_token' => null,
                'ai_api_key' => null,
                'meta_access_token' => null,
                'meta_ad_account_id' => null,
                'meta_page_id' => null,
                'meta_ig_user_id' => null,
                'meta_pixel_id' => null,
                'meta_capi_token' => null,
                'tiktok_access_token' => null,
                'tiktok_open_id' => null,
                'google_business_account_id' => null,
                'google_business_location_id' => null,
                'google_oauth_client_id' => null,
                'google_oauth_client_secret' => null,
                'google_oauth_refresh_token' => null,
                'google_business_agent_token' => null,
            ]);
        });
    }
}
