<?php

namespace Tests\Feature;

use App\Models\AbandonedCart;
use App\Models\SaasInvoice;
use App\Models\SaasPlan;
use App\Models\SaasTenant;
use App\Services\TenantProvisioningService;
use App\Services\WhatsAppDispatchService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class MultiTenantAutomationsCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_pf_run_automations_processes_multiple_tenants_with_tenant_slug_links_and_syncs_overdue_billing(): void
    {
        config(['app.url' => 'https://www.pedidofeito.tech']);

        $plan = SaasPlan::create([
            'name' => 'Plano Único',
            'slug' => 'plano-unico-auto',
            'monthly_price' => 120.00,
            'trial_days' => 15,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $tenantA = SaasTenant::create([
            'restaurant_name' => 'Pizzaria Cron Alfa',
            'slug' => 'pizzaria-cron-alfa',
            'owner_name' => 'Dono A',
            'owner_email' => 'cron-a@test.local',
            'saas_plan_id' => $plan->id,
            'monthly_fee' => 120.00,
            'billing_day' => 10,
            'grace_period_days' => 5,
            'subscription_status' => 'active',
            'next_due_date' => now()->addDays(10)->toDateString(),
        ]);

        $tenantB = SaasTenant::create([
            'restaurant_name' => 'Hamburgueria Cron Beta',
            'slug' => 'hamburgueria-cron-beta',
            'owner_name' => 'Dono B',
            'owner_email' => 'cron-b@test.local',
            'saas_plan_id' => $plan->id,
            'monthly_fee' => 120.00,
            'billing_day' => 10,
            'grace_period_days' => 5,
            'subscription_status' => 'active',
            'next_due_date' => now()->subDays(2)->toDateString(),
        ]);

        $provisioning = app(TenantProvisioningService::class);
        $provisioning->provision($tenantA);
        $provisioning->provision($tenantB);

        $ctx = app(TenantContext::class);
        $cartA = $ctx->runForTenant($tenantA, fn () => AbandonedCart::create([
            'session_id' => 'sess-a-1',
            'customer_name' => 'Cliente Alfa',
            'customer_phone' => '51991110001',
            'items_json' => [['name' => 'Pizza Marguerita', 'quantity' => 1]],
            'total_amount' => 55.00,
            'status' => 'abandoned',
            'last_heartbeat_at' => now()->subMinutes(20),
        ]));

        $cartB = $ctx->runForTenant($tenantB, fn () => AbandonedCart::create([
            'session_id' => 'sess-b-1',
            'customer_name' => 'Cliente Beta',
            'customer_phone' => '51991110002',
            'items_json' => [['name' => 'Burger Duplo', 'quantity' => 2]],
            'total_amount' => 78.00,
            'status' => 'abandoned',
            'last_heartbeat_at' => now()->subMinutes(20),
        ]));

        // Pending overdue invoice for Tenant B
        $overdueInvoice = SaasInvoice::create([
            'saas_tenant_id' => $tenantB->id,
            'reference_month' => now()->format('Y-m'),
            'amount' => 120.00,
            'due_date' => now()->subDays(2)->toDateString(),
            'payment_method' => 'pix',
            'status' => 'pending',
        ]);

        // Verify WhatsAppDispatchService resolves tenant-specific slug links
        $renderedA = $ctx->runForTenant($tenantA, fn () => app(WhatsAppDispatchService::class)->renderTemplate('Peça em {link_cardapio}'));
        $renderedB = $ctx->runForTenant($tenantB, fn () => app(WhatsAppDispatchService::class)->renderTemplate('Peça em {link_cardapio}'));
        $this->assertSame('Peça em https://www.pedidofeito.tech/pizzaria-cron-alfa', $renderedA);
        $this->assertSame('Peça em https://www.pedidofeito.tech/hamburgueria-cron-beta', $renderedB);

        $exitCode = Artisan::call('pf:run-automations', ['--force-sync' => true]);
        $this->assertSame(0, $exitCode);

        $output = Artisan::output();
        $this->assertStringContainsString('carts=2', $output);
        $this->assertStringContainsString('overdue_invoices=1', $output);
        $this->assertStringContainsString('past_due_tenants=1', $output);

        $this->assertNotNull($cartA->fresh()->recovery_message_sent_at);
        $this->assertNotNull($cartB->fresh()->recovery_message_sent_at);
        $this->assertSame('overdue', $overdueInvoice->fresh()->status);
        $this->assertSame('past_due', $tenantB->fresh()->subscription_status);
        $this->assertSame('active', $tenantA->fresh()->subscription_status);
    }
}
