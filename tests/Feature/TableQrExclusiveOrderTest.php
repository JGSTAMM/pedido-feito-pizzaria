<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Order;
use App\Models\PizzaFlavor;
use App\Models\PizzaSize;
use App\Models\Product;
use App\Models\SaasPlan;
use App\Models\SaasTenant;
use App\Models\StoreSetting;
use App\Models\Table;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TableQrExclusiveOrderTest extends TestCase
{
    use RefreshDatabase;

    private function bootStoreFixture(string $slug = 'pizzaria-mesa-qr'): array
    {
        $plan = SaasPlan::firstOrCreate(
            ['slug' => 'pro-test'],
            ['name' => 'Pro Test', 'monthly_price' => 199.90, 'is_active' => true]
        );

        $tenant = SaasTenant::create([
            'saas_plan_id' => $plan->id,
            'restaurant_name' => 'Pizzaria Teste QR',
            'slug' => $slug,
            'owner_name' => 'Dono Teste',
            'owner_email' => "{$slug}@example.com",
            'owner_phone' => '51999990000',
            'subscription_status' => 'active',
            'monthly_fee' => 199.90,
            'is_internal_hq' => false,
        ]);

        app(TenantContext::class)->set($tenant);

        $cashier = User::factory()->create([
            'role' => 'admin',
            'saas_tenant_id' => $tenant->id,
        ]);

        CashRegister::create([
            'saas_tenant_id' => $tenant->id,
            'user_id' => $cashier->id,
            'status' => 'open',
            'opening_balance' => 100.00,
            'opened_at' => now(),
        ]);

        StoreSetting::create([
            'saas_tenant_id' => $tenant->id,
            'store_name' => 'Pizzaria Teste QR',
            'is_open' => true,
            'opening_hours' => [
                'sunday' => ['is_open' => true, 'open' => '00:00', 'close' => '23:59'],
                'monday' => ['is_open' => true, 'open' => '00:00', 'close' => '23:59'],
                'tuesday' => ['is_open' => true, 'open' => '00:00', 'close' => '23:59'],
                'wednesday' => ['is_open' => true, 'open' => '00:00', 'close' => '23:59'],
                'thursday' => ['is_open' => true, 'open' => '00:00', 'close' => '23:59'],
                'friday' => ['is_open' => true, 'open' => '00:00', 'close' => '23:59'],
                'saturday' => ['is_open' => true, 'open' => '00:00', 'close' => '23:59'],
            ],
        ]);

        $product = Product::create([
            'saas_tenant_id' => $tenant->id,
            'name' => 'Pizza Quatro Queijos',
            'price' => 75.00,
            'category' => 'Pizzas',
            'is_active_delivery' => true,
            'is_active_pos' => true,
            'show_on_digital_menu' => true,
        ]);

        $table = Table::create([
            'saas_tenant_id' => $tenant->id,
            'name' => 'Mesa 8',
            'status' => 'free',
        ]);

        return [$tenant, $product, $table];
    }

    public function test_scanning_exclusive_table_qr_locks_session_and_sends_orders_directly_to_kitchen_comanda(): void
    {
        [$tenant, $product, $table] = $this->bootStoreFixture();

        // 1. Scan exclusive QR Code URL for Mesa 8
        $scanRes = $this->get("/{$tenant->slug}/mesa/{$table->id}");
        $scanRes->assertRedirect("/{$tenant->slug}");
        $scanRes->assertSessionHas('qr_table_session.table_id', $table->id);
        $scanRes->assertSessionHas('qr_table_session.table_name', 'Mesa 8');

        // 2. Visiting the menu skips WelcomeLanguage and exposes qrTable prop
        $menuRes = $this->get("/{$tenant->slug}");
        $menuRes->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('CustomerMenu/Index')
                ->where('qrTable.id', $table->id)
                ->where('qrTable.name', 'Mesa 8')
            );

        // 3. Submit order with pay_at_table (no phone required, optional name)
        $orderRes = $this->postJson('/api/online-orders', [
            'customer_name' => '',
            'customer_phone' => '',
            'type' => 'dine_in',
            'table_id' => $table->id,
            'table_code' => $table->name,
            'payment_method' => 'pay_at_table',
            'items' => [
                [
                    'type' => 'product',
                    'product_id' => $product->id,
                    'quantity' => 1,
                ],
            ],
        ]);

        $orderRes->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('table_id', $table->id)
            ->assertJsonPath('payment.status', 'pay_at_table');

        $order = Order::findOrFail($orderRes->json('order_id'));
        $this->assertSame('salon', $order->type);
        $this->assertSame($table->id, $order->table_id);
        $this->assertSame(Order::STATUS_PENDING, $order->status);
        $this->assertSame('table_qr', $order->source_channel);
        $this->assertSame('Cliente (Mesa 8)', $order->customer_name);

        // Table automatically flips to occupied on Floor Map
        $this->assertSame('occupied', $table->fresh()->status);

        // 4. Second round on the same occupied table via its exclusive QR still succeeds
        $secondRes = $this->postJson('/api/online-orders', [
            'customer_name' => 'Maria',
            'customer_phone' => '',
            'type' => 'dine_in',
            'table_id' => $table->id,
            'table_code' => $table->name,
            'payment_method' => 'pay_at_table',
            'items' => [
                [
                    'type' => 'product',
                    'product_id' => $product->id,
                    'quantity' => 1,
                ],
            ],
        ]);

        $secondRes->assertStatus(201)
            ->assertJsonPath('table_id', $table->id);
    }

    public function test_pay_at_table_is_rejected_without_verified_table_qr_session(): void
    {
        [$tenant, $product, $table] = $this->bootStoreFixture('pizzaria-qr-sec');

        $res = $this->withHeader('X-Store-Slug', $tenant->slug)->postJson('/api/online-orders', [
            'customer_name' => 'Atacante',
            'customer_phone' => '51999991111',
            'type' => 'dine_in',
            'table_id' => $table->id,
            'table_code' => $table->name,
            'payment_method' => 'pay_at_table',
            'items' => [
                [
                    'type' => 'product',
                    'product_id' => $product->id,
                    'quantity' => 1,
                ],
            ],
        ]);

        $res->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_scanning_table_id_from_another_tenant_returns_404(): void
    {
        [$tenantA] = $this->bootStoreFixture('pizzaria-tenant-a');
        [, , $tableB] = $this->bootStoreFixture('pizzaria-tenant-b');

        $this->get("/{$tenantA->slug}/mesa/{$tableB->id}")->assertStatus(404);
    }

    public function test_table_qr_pizza_order_exposes_pizza_name_and_flavors_in_floor_and_waiter_orders_tabs(): void
    {
        [$tenant, , $table] = $this->bootStoreFixture('pizzaria-qr-flavors');
        $admin = User::where('saas_tenant_id', $tenant->id)->firstOrFail();

        $sizeGrande = PizzaSize::create([
            'name' => 'Grande',
            'slices' => 12,
            'max_flavors' => 3,
            'is_special_broto_rule' => false,
        ]);

        $cincoQueijos = PizzaFlavor::create([
            'name' => 'Cinco Queijos',
            'base_price' => 90.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        $lomboAbacaxi = PizzaFlavor::create([
            'name' => 'Lombo com Abacaxi',
            'base_price' => 95.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        // 1. Scan exclusive QR Code for table and place a 2-flavor pizza order
        $this->get("/{$tenant->slug}/mesa/{$table->id}")->assertRedirect("/{$tenant->slug}");

        $orderRes = $this->postJson('/api/online-orders', [
            'customer_name' => '',
            'customer_phone' => '',
            'type' => 'dine_in',
            'table_id' => $table->id,
            'table_code' => $table->name,
            'payment_method' => 'pay_at_table',
            'items' => [
                [
                    'type' => 'pizza',
                    'pizza_size_id' => $sizeGrande->id,
                    'flavor_ids' => [$cincoQueijos->id, $lomboAbacaxi->id],
                    'quantity' => 1,
                ],
            ],
        ]);
        $orderRes->assertStatus(201);

        $order = Order::with('items')->findOrFail($orderRes->json('order_id'));
        $this->assertSame('Pizza Grande', $order->items->first()->description);

        // Also test backward compatibility when an already-created QR row had description = null
        $order->items->first()->update(['description' => null]);

        // 2. Floor (/floor) "Pedidos" tab must show Pizza Grande + both flavors (never generic "Item" with empty flavors)
        $floorRes = $this->actingAs($admin)->get('/floor');
        $floorRes->assertOk()->assertInertia(fn ($page) => $page
            ->component('Floor/Index')
            ->where('tables.0.active_orders.0.items.0.is_pizza', true)
            ->where('tables.0.active_orders.0.items.0.name', 'Pizza Grande')
            ->where('tables.0.active_orders.0.items.0.size_name', 'Grande')
            ->has('tables.0.active_orders.0.items.0.flavor_names', 2)
        );
        $floorFlavors = $floorRes->original->getData()['page']['props']['tables'][0]['active_orders'][0]['items'][0]['flavor_names'];
        $this->assertEqualsCanonicalizing(['Cinco Queijos', 'Lombo com Abacaxi'], $floorFlavors);

        // 3. Waiter (/waiter) "Pedidos" tab must also show Pizza Grande + both flavors
        $waiterRes = $this->actingAs($admin)->get('/waiter');
        $waiterRes->assertOk()->assertInertia(fn ($page) => $page
            ->component('Waiter/Index')
            ->where('tables.0.active_orders.0.items.0.is_pizza', true)
            ->where('tables.0.active_orders.0.items.0.name', 'Pizza Grande')
            ->where('tables.0.active_orders.0.items.0.size_name', 'Grande')
            ->has('tables.0.active_orders.0.items.0.flavor_names', 2)
            ->where('tables.0.active_order.items.0.is_pizza', true)
            ->where('tables.0.active_order.items.0.name', 'Pizza Grande')
        );
        $waiterFlavors = $waiterRes->original->getData()['page']['props']['tables'][0]['active_orders'][0]['items'][0]['flavor_names'];
        $this->assertEqualsCanonicalizing(['Cinco Queijos', 'Lombo com Abacaxi'], $waiterFlavors);
    }

    public function test_verified_table_qr_orders_stay_open_when_online_store_is_closed_but_block_when_cash_register_closes(): void
    {
        [$tenant, $product, $table] = $this->bootStoreFixture('pizzaria-qr-closed-online');

        // Close the online store (e.g. 22:15 closing delivery/online while tables are still dining in)
        StoreSetting::first()->update(['is_open' => false]);

        // 1. Regular online pickup order MUST still be blocked (403 store_closed)
        $blockedOnline = $this->withHeader('X-Store-Slug', $tenant->slug)->postJson('/api/online-orders', [
            'customer_name' => 'Cliente Delivery',
            'customer_phone' => '51999991111',
            'type' => 'pickup',
            'payment_method' => 'cash',
            'items' => [
                [
                    'type' => 'product',
                    'product_id' => $product->id,
                    'quantity' => 1,
                ],
            ],
        ]);
        $blockedOnline->assertStatus(403)
            ->assertJsonPath('reason', 'store_closed');

        // 2. Customer at Mesa 8 scans exclusive QR Code -> menu exposes is_accepting_table_qr=true
        $this->get("/{$tenant->slug}/mesa/{$table->id}")->assertRedirect("/{$tenant->slug}");
        $this->get("/{$tenant->slug}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('storeAvailability.is_accepting_orders', false)
                ->where('storeAvailability.is_accepting_table_qr', true)
                ->where('qrTable.id', $table->id)
            );

        // 3. Verified Table QR order SUCCEEDS (201) even with online store closed!
        $qrOrderRes = $this->postJson('/api/online-orders', [
            'customer_name' => '',
            'customer_phone' => '',
            'type' => 'dine_in',
            'table_id' => $table->id,
            'table_code' => $table->name,
            'payment_method' => 'pay_at_table',
            'items' => [
                [
                    'type' => 'product',
                    'product_id' => $product->id,
                    'quantity' => 1,
                ],
            ],
        ]);
        $qrOrderRes->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('table_id', $table->id);

        // 4. Once the store cash register itself closes, even Table QR orders are blocked (403 cash_register_closed)
        CashRegister::query()->update(['status' => 'closed', 'closed_at' => now()]);

        $closedRegisterRes = $this->postJson('/api/online-orders', [
            'customer_name' => '',
            'customer_phone' => '',
            'type' => 'dine_in',
            'table_id' => $table->id,
            'table_code' => $table->name,
            'payment_method' => 'pay_at_table',
            'items' => [
                [
                    'type' => 'product',
                    'product_id' => $product->id,
                    'quantity' => 1,
                ],
            ],
        ]);
        $closedRegisterRes->assertStatus(403)
            ->assertJsonPath('reason', 'cash_register_closed');
    }
}
