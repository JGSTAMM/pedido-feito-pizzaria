<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\SaasInvoice;
use App\Models\SaasPlan;
use App\Models\SaasTenant;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\PaymentGatewayService;
use App\Services\SaasBillingService;
use App\Services\TenantProvisioningService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class SaasRevenueBillingAndPixTest extends TestCase
{
    use RefreshDatabase;

    public function test_single_plan_pricing_formula_covers_minimum_percentage_and_cap_boundaries(): void
    {
        $billing = app(SaasBillingService::class);

        $r0 = $billing->calculateSinglePlanFee(0);
        $this->assertSame(120.0, $r0['suggested_fee']);
        $this->assertSame('minimum', $r0['tier']);

        $r3000 = $billing->calculateSinglePlanFee(3000.00);
        $this->assertSame(120.0, $r3000['suggested_fee']);
        $this->assertSame('minimum', $r3000['tier']);

        $r3500 = $billing->calculateSinglePlanFee(3500.00);
        $this->assertSame(140.0, $r3500['suggested_fee']);
        $this->assertSame('percentage', $r3500['tier']);

        $r5000 = $billing->calculateSinglePlanFee(5000.00);
        $this->assertSame(200.0, $r5000['suggested_fee']);
        $this->assertSame('percentage', $r5000['tier']);

        $r7500 = $billing->calculateSinglePlanFee(7500.00);
        $this->assertSame(300.0, $r7500['suggested_fee']);
        $this->assertSame('cap', $r7500['tier']);

        $r25000 = $billing->calculateSinglePlanFee(25000.00);
        $this->assertSame(300.0, $r25000['suggested_fee']);
        $this->assertSame('cap', $r25000['tier']);
    }

    public function test_generate_monthly_batch_calculates_each_tenant_fee_from_real_previous_month_revenue(): void
    {
        $superAdmin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
        ]);

        $plan = SaasPlan::create([
            'name' => 'Plano Único',
            'slug' => 'plano-unico',
            'monthly_price' => 120.00,
            'trial_days' => 15,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $makeTenant = function (string $name, float $prevMonthSales) use ($plan): SaasTenant {
            $tenant = SaasTenant::create([
                'restaurant_name' => $name,
                'slug' => SaasTenant::makeUniqueSlug($name),
                'owner_name' => 'Dono '.$name,
                'owner_email' => SaasTenant::makeUniqueSlug($name).'@test.local',
                'saas_plan_id' => $plan->id,
                'monthly_fee' => 120.00,
                'billing_day' => 10,
                'grace_period_days' => 5,
                'subscription_status' => 'active',
            ]);

            app(TenantProvisioningService::class)->provision($tenant);

            if ($prevMonthSales > 0) {
                $prevMonthDate = now()->copy()->subMonthNoOverflow()->startOfMonth()->addDays(5);
                app(TenantContext::class)->runForTenant($tenant, function () use ($prevMonthSales, $prevMonthDate): void {
                    $order = Order::create([
                        'short_code' => strtoupper(substr(md5((string) $prevMonthSales), 0, 5)),
                        'type' => 'delivery',
                        'status' => 'delivered',
                        'customer_name' => 'Cliente Mensal',
                        'total_amount' => $prevMonthSales,
                    ]);
                    $order->timestamps = false;
                    $order->forceFill(['created_at' => $prevMonthDate, 'updated_at' => $prevMonthDate])->save();

                    // Cancelled order must be ignored
                    $cancelled = Order::create([
                        'short_code' => 'CANC1',
                        'type' => 'delivery',
                        'status' => 'cancelled',
                        'customer_name' => 'Cancelado',
                        'total_amount' => 9000.00,
                    ]);
                    $cancelled->timestamps = false;
                    $cancelled->forceFill(['created_at' => $prevMonthDate, 'updated_at' => $prevMonthDate])->save();
                });
            }

            return $tenant;
        };

        $smallTenant = $makeTenant('Pizzaria Pequena', 1800.00);   // <= 3000 -> R$ 120
        $midTenant = $makeTenant('Pizzaria Média', 5000.00);       // 4% -> R$ 200
        $bigTenant = $makeTenant('Pizzaria Grande', 15000.00);     // >= 7500 -> R$ 300

        $refMonth = now()->format('Y-m');
        $this->actingAs($superAdmin)
            ->post('/saas-admin/invoices/batch', [
                'reference_month' => $refMonth,
                'pricing_mode' => 'revenue_auto',
            ])
            ->assertRedirect();

        $invSmall = SaasInvoice::where('saas_tenant_id', $smallTenant->id)->where('reference_month', $refMonth)->firstOrFail();
        $invMid = SaasInvoice::where('saas_tenant_id', $midTenant->id)->where('reference_month', $refMonth)->firstOrFail();
        $invBig = SaasInvoice::where('saas_tenant_id', $bigTenant->id)->where('reference_month', $refMonth)->firstOrFail();

        $this->assertSame(120.0, (float) $invSmall->amount);
        $this->assertSame(200.0, (float) $invMid->amount);
        $this->assertSame(300.0, (float) $invBig->amount);
        $this->assertStringContainsString('4%', (string) $invMid->notes);
    }

    public function test_saas_pix_never_falls_back_to_blocked_tenants_own_mercadopago_token_and_admin_can_generate_pix(): void
    {
        // Platform token intentionally empty
        config(['services.mercadopago.access_token' => '']);

        $plan = SaasPlan::create([
            'name' => 'Plano Único',
            'slug' => 'plano-unico-pix',
            'monthly_price' => 120.00,
            'trial_days' => 15,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $tenant = SaasTenant::create([
            'restaurant_name' => 'Loja Bloqueada Com MP Proprio',
            'slug' => 'loja-bloqueada-mp',
            'owner_name' => 'Dono Bloqueado',
            'owner_email' => 'bloqueado@test.local',
            'saas_plan_id' => $plan->id,
            'monthly_fee' => 200.00,
            'billing_day' => 5,
            'grace_period_days' => 5,
            'subscription_status' => 'suspended',
            'suspended_at' => now(),
        ]);

        app(TenantProvisioningService::class)->provision($tenant);

        // Tenant has its OWN Mercado Pago token saved in StoreSetting
        app(TenantContext::class)->runForTenant($tenant, function (): void {
            StoreSetting::firstOrFail()->update([
                'mercadopago_access_token' => 'APP_USR-TENANT-OWN-SECRET-TOKEN',
            ]);
        });

        $blockedOwner = User::factory()->create([
            'email' => 'bloqueado@test.local',
            'role' => 'admin',
            'saas_tenant_id' => $tenant->id,
            'is_super_admin' => false,
        ]);

        // Blocked screen MUST report hasMercadoPago = false when platform token is missing!
        $this->actingAs($blockedOwner)
            ->get('/subscription-blocked')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('hasMercadoPago', false)
            );

        // Calling generate-pix MUST fail cleanly instead of charging via tenant's own MP account
        $this->actingAs($blockedOwner)
            ->postJson('/subscription-blocked/generate-pix')
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        // Now test Super Admin generating PIX when platform gateway returns QR code
        $invoice = SaasInvoice::where('saas_tenant_id', $tenant->id)->firstOrFail();
        $superAdmin = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);

        $mockGateway = Mockery::mock(PaymentGatewayService::class);
        $mockGateway->shouldReceive('createSaasInvoicePixPayment')
            ->once()
            ->andReturn([
                'success' => true,
                'data' => [
                    'gateway_payment_id' => '9988776655',
                    'status' => 'pending',
                    'qr_code' => '00020126580014BR.GOV.BCB.PIX-MOCK-SAAS',
                    'qr_code_base64' => 'iVBORw0KGgo=',
                ],
            ]);
        $this->app->instance(PaymentGatewayService::class, $mockGateway);

        $this->actingAs($superAdmin)
            ->postJson("/saas-admin/invoices/{$invoice->id}/generate-pix")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.qr_code', '00020126580014BR.GOV.BCB.PIX-MOCK-SAAS');
    }
}
