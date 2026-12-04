<?php

namespace Tests\Feature;

use App\Models\SaasPlan;
use App\Models\SaasTenant;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\TenantProvisioningService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MultiTenantCreditCardKeyTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_tenant_stores_and_exposes_its_own_mercadopago_public_key_with_safe_fallback(): void
    {
        config(['services.mercadopago.public_key' => 'TEST-GLOBAL-FALLBACK-KEY']);

        $plan = SaasPlan::create([
            'name' => 'Plano Único',
            'slug' => 'plano-unico',
            'monthly_price' => 120.00,
            'trial_days' => 15,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $tenantA = SaasTenant::create([
            'restaurant_name' => 'Pizzaria Alfa',
            'slug' => 'pizzaria-alfa',
            'owner_name' => 'Admin Alfa',
            'owner_email' => 'alfa@test.local',
            'saas_plan_id' => $plan->id,
            'monthly_fee' => 120,
            'billing_day' => 10,
            'grace_period_days' => 5,
            'subscription_status' => 'active',
        ]);

        $tenantB = SaasTenant::create([
            'restaurant_name' => 'Burger Beta',
            'slug' => 'burger-beta',
            'owner_name' => 'Admin Beta',
            'owner_email' => 'beta@test.local',
            'saas_plan_id' => $plan->id,
            'monthly_fee' => 120,
            'billing_day' => 10,
            'grace_period_days' => 5,
            'subscription_status' => 'active',
        ]);

        $provisioning = app(TenantProvisioningService::class);
        $provisioning->provision($tenantA);
        $provisioning->provision($tenantB);

        $adminA = User::factory()->create([
            'email' => 'alfa@test.local',
            'role' => 'admin',
            'saas_tenant_id' => $tenantA->id,
        ]);

        // Admin A configures their own Mercado Pago Public Key via Settings
        $this->actingAs($adminA)
            ->post('/settings/integrations', [
                'mercadopago_public_key' => 'APP_USR-TENANT-A-PUBKEY-999',
                'mercadopago_access_token' => 'APP_USR-TENANT-A-TOKEN-SECRET',
            ])
            ->assertRedirect();

        app(TenantContext::class)->runForTenant($tenantA, function (): void {
            $settingA = StoreSetting::firstOrFail();
            $this->assertSame('APP_USR-TENANT-A-PUBKEY-999', $settingA->mercadopago_public_key);
        });

        // Public checkout & digital menu API for Tenant A deliver Tenant A's key
        $this->get('/pizzaria-alfa/checkout')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('mercadoPagoPublicKey', 'APP_USR-TENANT-A-PUBKEY-999')
                ->where('storeSetting.mercadopago_public_key', 'APP_USR-TENANT-A-PUBKEY-999')
            );

        $this->withHeaders(['X-Store-Slug' => 'pizzaria-alfa'])
            ->getJson('/api/digital-menu')
            ->assertOk()
            ->assertJsonPath('storeSetting.mercadopago_public_key', 'APP_USR-TENANT-A-PUBKEY-999');

        // Public checkout for Tenant B (no key saved) uses global fallback, NEVER Tenant A's key
        $this->get('/burger-beta/checkout')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('mercadoPagoPublicKey', 'TEST-GLOBAL-FALLBACK-KEY')
                ->where('storeSetting.mercadopago_public_key', 'TEST-GLOBAL-FALLBACK-KEY')
            );
    }
}
