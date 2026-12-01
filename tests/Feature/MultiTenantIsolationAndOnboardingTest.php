<?php

namespace Tests\Feature;

use App\Application\Printing\PrintQueueService;
use App\Models\AiAgentConfig;
use App\Models\CashRegister;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PizzaSize;
use App\Models\PrinterSetting;
use App\Models\PrintJob;
use App\Models\Product;
use App\Models\SaasPlan;
use App\Models\SaasTenant;
use App\Models\StoreSetting;
use App\Models\TrialLead;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MultiTenantIsolationAndOnboardingTest extends TestCase
{
    use RefreshDatabase;

    private function createPlan(): SaasPlan
    {
        return SaasPlan::create([
            'name' => 'Completo Full + 11 IAs',
            'slug' => 'completo-full-ia',
            'description' => 'Operação completa multi-tenant',
            'monthly_price' => 397.00,
            'trial_days' => 15,
            'sort_order' => 1,
            'is_active' => true,
        ]);
    }

    public function test_full_multi_tenant_onboarding_catalog_orders_pin_print_agent_and_impersonation_isolation(): void
    {
        $plan = $this->createPlan();

        $masterSuperAdmin = User::factory()->create([
            'name' => 'Admin Master Pedido Feito',
            'email' => 'admin@pedidofeito.tech',
            'role' => 'admin',
            'is_super_admin' => true,
            'is_active' => true,
            'saas_tenant_id' => null,
        ]);

        // 1. Provision Tenant Alpha via /saas-admin/tenants
        $this->actingAs($masterSuperAdmin)->post('/saas-admin/tenants', [
            'restaurant_name' => 'Pizzaria Alpha',
            'cnpj_cpf' => '11.111.111/0001-11',
            'segment' => 'Pizzaria',
            'city' => 'Torres',
            'state' => 'RS',
            'owner_name' => 'Dono Alpha',
            'owner_email' => 'alpha@pedidofeito.tech',
            'owner_phone' => '(51) 99111-1111',
            'owner_password' => 'alpha1234',
            'saas_plan_id' => $plan->id,
            'monthly_fee' => 397.00,
            'billing_day' => 10,
            'grace_period_days' => 5,
            'subscription_status' => 'active',
            'show_in_carousel' => true,
            'create_first_invoice' => true,
        ])->assertRedirect()->assertSessionHas('success');

        // 2. Provision Tenant Beta via Lead Conversion (/saas-admin/leads/{lead}/convert)
        $betaLead = TrialLead::create([
            'name' => 'Dono Beta',
            'restaurant_name' => 'Burger Beta',
            'phone' => '51992222222',
            'email' => 'beta@pedidofeito.tech',
            'monthly_revenue' => 'R$ 30 - 60 mil',
            'status' => 'new',
        ]);

        $this->actingAs($masterSuperAdmin)->post("/saas-admin/leads/{$betaLead->id}/convert", [
            'saas_plan_id' => $plan->id,
            'monthly_fee' => 397.00,
            'billing_day' => 15,
            'owner_password' => 'beta1234',
        ])->assertRedirect()->assertSessionHas('success');

        $alpha = SaasTenant::where('slug', 'pizzaria-alpha')->firstOrFail();
        $beta = SaasTenant::where('slug', 'burger-beta')->firstOrFail();

        $this->assertSame('/pizzaria-alpha', $alpha->menu_url);
        $this->assertSame('/burger-beta', $beta->menu_url);

        $alphaAdmin = User::where('email', 'alpha@pedidofeito.tech')->firstOrFail();
        $betaAdmin = User::where('email', 'beta@pedidofeito.tech')->firstOrFail();

        $this->assertFalse((bool) $alphaAdmin->is_super_admin);
        $this->assertFalse((bool) $betaAdmin->is_super_admin);
        $this->assertSame($alpha->id, $alphaAdmin->saas_tenant_id);
        $this->assertSame($beta->id, $betaAdmin->saas_tenant_id);

        // Verify isolated StoreSetting, PizzaSizes, PrintAgent tokens, and 11 AI Agents per store
        $alphaStore = StoreSetting::withoutGlobalScopes()->where('saas_tenant_id', $alpha->id)->firstOrFail();
        $betaStore = StoreSetting::withoutGlobalScopes()->where('saas_tenant_id', $beta->id)->firstOrFail();
        $this->assertSame('Pizzaria Alpha', $alphaStore->store_name);
        $this->assertSame('Burger Beta', $betaStore->store_name);

        $this->assertSame(2, PizzaSize::withoutGlobalScopes()->where('saas_tenant_id', $alpha->id)->count());
        $this->assertSame(2, PizzaSize::withoutGlobalScopes()->where('saas_tenant_id', $beta->id)->count());
        $this->assertSame(11, AiAgentConfig::withoutGlobalScopes()->where('saas_tenant_id', $alpha->id)->count());
        $this->assertSame(11, AiAgentConfig::withoutGlobalScopes()->where('saas_tenant_id', $beta->id)->count());

        $alphaToken = (string) PrinterSetting::withoutGlobalScopes()
            ->where('saas_tenant_id', $alpha->id)
            ->where('key', 'print_agent_token')
            ->value('value');
        $betaToken = (string) PrinterSetting::withoutGlobalScopes()
            ->where('saas_tenant_id', $beta->id)
            ->where('key', 'print_agent_token')
            ->value('value');

        $this->assertNotEmpty($alphaToken);
        $this->assertNotEmpty($betaToken);
        $this->assertNotSame($alphaToken, $betaToken);

        // 3. Create isolated products, coupons with identical codes, category toggles, and supervisor PINs
        $this->flushSession();
        $this->actingAs($alphaAdmin)->post('/products', [
            'name' => 'Pizza Margherita Artesanal',
            'category' => 'Pizzas',
            'price' => 79.90,
            'is_active_delivery' => true,
            'is_active_pos' => true,
            'show_on_digital_menu' => true,
        ])->assertRedirect()->assertSessionHas('success');

        $this->flushSession();
        $this->actingAs($betaAdmin)->post('/products', [
            'name' => 'Smash Duplo Cheddar',
            'category' => 'Burgers',
            'price' => 36.90,
            'is_active_delivery' => true,
            'is_active_pos' => true,
            'show_on_digital_menu' => true,
        ])->assertRedirect()->assertSessionHas('success');

        // Both stores create coupon BEMVINDO10 and toggle category Bebidas without unique constraint clash
        $this->flushSession();
        $this->actingAs($alphaAdmin)->post('/marketing/coupons', [
            'code' => 'BEMVINDO10',
            'discount_type' => 'percentage',
            'discount_value' => 10,
            'min_order_amount' => 20,
        ])->assertRedirect()->assertSessionHas('success');

        $this->flushSession();
        $this->actingAs($betaAdmin)->post('/marketing/coupons', [
            'code' => 'BEMVINDO10',
            'discount_type' => 'percentage',
            'discount_value' => 20,
            'min_order_amount' => 20,
        ])->assertRedirect()->assertSessionHas('success');

        $this->flushSession();
        $this->actingAs($alphaAdmin)->post('/products/toggle-category', [
            'category' => 'Bebidas',
            'is_active' => true,
        ])->assertRedirect();

        $this->flushSession();
        $this->actingAs($betaAdmin)->post('/products/toggle-category', [
            'category' => 'Bebidas',
            'is_active' => false,
        ])->assertRedirect();

        $alphaAdmin->forceFill(['pin_hash' => Hash::make('4321')])->save();
        $betaAdmin->forceFill(['pin_hash' => Hash::make('9876')])->save();

        $alphaProduct = Product::withoutGlobalScopes()->where('saas_tenant_id', $alpha->id)->firstOrFail();
        $betaProduct = Product::withoutGlobalScopes()->where('saas_tenant_id', $beta->id)->firstOrFail();

        // 4. Verify public digital menu URLs /{slug} and API catalog isolation
        $this->flushSession();
        $this->get('/loja-que-nao-existe')->assertNotFound();

        $this->get('/pizzaria-alpha?lang=pt-BR')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('activeTenant.slug', 'pizzaria-alpha')
                ->where('storeSetting.store_name', 'Pizzaria Alpha')
            );

        $alphaCatalog = $this->withHeaders(['X-Store-Slug' => 'pizzaria-alpha'])
            ->getJson('/api/digital-menu')
            ->assertOk()
            ->json();

        $betaCatalog = $this->withHeaders(['X-Store-Slug' => 'burger-beta'])
            ->getJson('/api/digital-menu')
            ->assertOk()
            ->json();

        $this->assertSame(['Pizza Margherita Artesanal'], array_column($alphaCatalog['products'], 'name'));
        $this->assertSame(['Smash Duplo Cheddar'], array_column($betaCatalog['products'], 'name'));

        // Open cash registers independently in both stores
        app(TenantContext::class)->runForTenant($alpha, function () use ($alphaAdmin) {
            StoreSetting::current()->update(['opening_hours' => null, 'is_open' => true]);
            CashRegister::create([
                'user_id' => $alphaAdmin->id,
                'opening_balance' => 100,
                'status' => 'open',
                'opened_at' => now(),
            ]);
        });

        app(TenantContext::class)->runForTenant($beta, function () use ($betaAdmin) {
            StoreSetting::current()->update(['opening_hours' => null, 'is_open' => true]);
            CashRegister::create([
                'user_id' => $betaAdmin->id,
                'opening_balance' => 150,
                'status' => 'open',
                'opened_at' => now(),
            ]);
        });

        // Cross-tenant product injection into Alpha's checkout must be rejected (422)
        $this->flushSession();
        $this->withHeaders(['X-Store-Slug' => 'pizzaria-alpha'])
            ->postJson('/api/online-orders', [
                'customer_name' => 'Cliente Teste',
                'customer_phone' => '51998887777',
                'type' => 'pickup',
                'payment_method' => 'cash',
                'items' => [
                    ['type' => 'product', 'product_id' => $betaProduct->id, 'quantity' => 1],
                ],
            ])
            ->assertStatus(422);

        // Same customer phone orders from BOTH stores with zero unique-index collision
        $this->flushSession();
        $alphaOrderRes = $this->withHeaders(['X-Store-Slug' => 'pizzaria-alpha'])
            ->postJson('/api/online-orders', [
                'customer_name' => 'João Cliente',
                'customer_phone' => '51998887777',
                'type' => 'pickup',
                'payment_method' => 'cash',
                'coupon_code' => 'BEMVINDO10',
                'items' => [
                    ['type' => 'product', 'product_id' => $alphaProduct->id, 'quantity' => 1],
                ],
            ])
            ->assertStatus(201)
            ->json();

        $this->flushSession();
        $betaOrderRes = $this->withHeaders(['X-Store-Slug' => 'burger-beta'])
            ->postJson('/api/online-orders', [
                'customer_name' => 'João Cliente',
                'customer_phone' => '51998887777',
                'type' => 'pickup',
                'payment_method' => 'cash',
                'coupon_code' => 'BEMVINDO10',
                'items' => [
                    ['type' => 'product', 'product_id' => $betaProduct->id, 'quantity' => 2],
                ],
            ])
            ->assertStatus(201)
            ->json();

        $alphaOrderId = $alphaOrderRes['order_id'];
        $betaOrderId = $betaOrderRes['order_id'];

        $this->assertSame(2, Customer::withoutGlobalScopes()->where('phone', '51998887777')->count());

        // 5. Verify strict Kanban/Admin/PIN isolation
        $this->flushSession();
        $this->actingAs($alphaAdmin)->get('/orders')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('orders.data', 1)
                ->where('orders.data.0.id', $alphaOrderId)
            );

        $this->flushSession();
        $this->actingAs($betaAdmin)->get('/orders')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('orders.data', 1)
                ->where('orders.data.0.id', $betaOrderId)
            );

        // Beta cannot mutate Alpha's order (Global TenantScope returns 404)
        $this->flushSession();
        $this->actingAs($betaAdmin)
            ->post("/orders/{$alphaOrderId}/status", ['status' => 'accepted'])
            ->assertNotFound();

        // Alpha's supervisor PIN (4321) cannot delete Beta's order
        $this->flushSession();
        $this->actingAs($betaAdmin)
            ->postJson("/orders/{$betaOrderId}/delete-with-pin", [
                'supervisor_pin' => '4321',
                'reason' => 'Tentativa cruzada',
            ])
            ->assertStatus(422);

        // 6. Verify Print Agent Bearer Token Isolation
        app(TenantContext::class)->clear();
        PrintJob::withoutGlobalScopes()->delete();

        $alphaJob = app(TenantContext::class)->runForTenant($alpha, function () use ($alphaOrderId) {
            $order = Order::findOrFail($alphaOrderId);

            return app(PrintQueueService::class)->enqueueKitchenTicket($order, true);
        });

        $betaJob = app(TenantContext::class)->runForTenant($beta, function () use ($betaOrderId) {
            $order = Order::findOrFail($betaOrderId);

            return app(PrintQueueService::class)->enqueueKitchenTicket($order, true);
        });

        $this->assertNotNull($alphaJob);
        $this->assertNotNull($betaJob);

        $alphaPoll = $this->withHeaders(['Authorization' => "Bearer {$alphaToken}"])
            ->postJson('/api/print-agent/poll', ['version' => '2.0.0', 'platform' => 'win32'])
            ->assertOk()
            ->json();

        $this->assertCount(1, $alphaPoll['jobs']);
        $this->assertSame($alphaJob->id, $alphaPoll['jobs'][0]['id']);

        // Alpha's print agent cannot ACK Beta's print job
        $this->withHeaders(['Authorization' => "Bearer {$alphaToken}"])
            ->postJson("/api/print-agent/jobs/{$betaJob->id}/ack", ['success' => true])
            ->assertNotFound();

        $betaPoll = $this->withHeaders(['Authorization' => "Bearer {$betaToken}"])
            ->postJson('/api/print-agent/poll', ['version' => '2.0.0', 'platform' => 'linux'])
            ->assertOk()
            ->json();

        $this->assertCount(1, $betaPoll['jobs']);
        $this->assertSame($betaJob->id, $betaPoll['jobs'][0]['id']);

        $this->withHeaders(['Authorization' => "Bearer {$betaToken}"])
            ->postJson("/api/print-agent/jobs/{$betaJob->id}/ack", ['success' => true])
            ->assertOk();

        // 7. Verify Super Admin Support Impersonation
        $this->flushSession();
        $this->actingAs($masterSuperAdmin)
            ->post("/saas-admin/tenants/{$beta->id}/impersonate")
            ->assertRedirect('/dashboard');

        $this->actingAs($masterSuperAdmin)
            ->withSession(['impersonated_tenant_id' => $beta->id])
            ->get('/products')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('impersonatingTenant.slug', 'burger-beta')
                ->has('products', 1)
                ->where('products.0.name', 'Smash Duplo Cheddar')
            );

        $this->actingAs($masterSuperAdmin)
            ->withSession(['impersonated_tenant_id' => $beta->id])
            ->post('/saas-admin/stop-impersonation')
            ->assertRedirect('/saas-admin')
            ->assertSessionMissing('impersonated_tenant_id');
    }
}
