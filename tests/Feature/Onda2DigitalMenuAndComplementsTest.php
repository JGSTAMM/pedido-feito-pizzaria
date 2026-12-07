<?php

namespace Tests\Feature;

use App\Application\Orders\CancelOrDeleteOrderAction;
use App\Models\CashRegister;
use App\Models\ComplementGroup;
use App\Models\ComplementOption;
use App\Models\MenuBanner;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\SaasPlan;
use App\Models\SaasTenant;
use App\Models\StoreSetting;
use App\Models\Table;
use App\Models\User;
use App\Support\TenantContext;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Onda2DigitalMenuAndComplementsTest extends TestCase
{
    use RefreshDatabase;

    private SaasTenant $tenantA;

    private SaasTenant $tenantB;

    private User $adminA;

    private User $adminB;

    private StoreSetting $settingsA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $plan = SaasPlan::create([
            'name' => 'Plano Único',
            'slug' => 'plano-unico',
            'monthly_price' => 120.00,
            'trial_days' => 15,
            'is_active' => true,
        ]);

        $this->tenantA = SaasTenant::create([
            'restaurant_name' => 'Açaí & Burger Alpha',
            'slug' => 'pizzaria-alpha',
            'owner_name' => 'Ana',
            'owner_email' => 'ana@alpha.test',
            'saas_plan_id' => $plan->id,
            'monthly_fee' => 120.00,
            'billing_day' => 10,
            'grace_period_days' => 5,
            'subscription_status' => 'active',
        ]);

        $this->tenantB = SaasTenant::create([
            'restaurant_name' => 'Burger Beta',
            'slug' => 'burger-beta',
            'owner_name' => 'Bruno',
            'owner_email' => 'bruno@beta.test',
            'saas_plan_id' => $plan->id,
            'monthly_fee' => 120.00,
            'billing_day' => 10,
            'grace_period_days' => 5,
            'subscription_status' => 'active',
        ]);

        $this->adminA = User::factory()->create([
            'email' => 'ana@alpha.test',
            'role' => 'admin',
            'saas_tenant_id' => $this->tenantA->id,
            'pin_hash' => Hash::make('1234'),
            'is_active' => true,
        ]);

        $this->adminB = User::factory()->create([
            'email' => 'bruno@beta.test',
            'role' => 'admin',
            'saas_tenant_id' => $this->tenantB->id,
            'is_active' => true,
        ]);

        $this->settingsA = StoreSetting::create([
            'saas_tenant_id' => $this->tenantA->id,
            'store_name' => 'Açaí & Burger Alpha',
            'is_open' => true,
            'opening_hours' => [],
        ]);

        StoreSetting::create([
            'saas_tenant_id' => $this->tenantB->id,
            'store_name' => 'Burger Beta',
            'is_open' => true,
            'opening_hours' => [],
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_complement_groups_crud_and_cross_tenant_isolation(): void
    {
        $product = Product::create([
            'saas_tenant_id' => $this->tenantA->id,
            'name' => 'Copo de Açaí 500ml',
            'category' => 'Açaí',
            'price' => 24.00,
            'is_active_delivery' => true,
            'is_active_pos' => true,
        ]);

        $this->actingAs($this->adminA)->post('/products/complement-groups', [
            'title' => 'Frutas e Caldas',
            'selection_type' => 'summable',
            'min_qty' => 1,
            'max_qty' => 4,
            'status' => 'active',
            'product_ids' => [$product->id],
            'options' => [
                ['name' => 'Morango', 'price' => 3.50, 'pdv_code' => 'MOR-01', 'max_qty_per_option' => 2],
                ['name' => 'Nutella', 'price' => 6.00, 'pdv_code' => 'NUT-02', 'max_qty_per_option' => 2],
            ],
        ])->assertRedirect();

        $group = ComplementGroup::withoutGlobalScopes()
            ->where('saas_tenant_id', $this->tenantA->id)
            ->first();

        $this->assertNotNull($group);
        $this->assertSame('summable', $group->selection_type);
        $this->assertCount(2, $group->options);
        $this->assertCount(1, $group->products);

        // Tenant B cannot update or delete Tenant A's complement group
        $this->actingAs($this->adminB)
            ->put("/products/complement-groups/{$group->id}", [
                'title' => 'Hack',
                'selection_type' => 'single',
                'min_qty' => 0,
                'max_qty' => 1,
            ])
            ->assertNotFound();

        $this->actingAs($this->adminB)
            ->delete("/products/complement-groups/{$group->id}")
            ->assertNotFound();
    }

    public function test_digital_menu_and_banners_inherit_schedule_and_stock_and_limit_three_banners(): void
    {
        // Monday 12:00
        Carbon::setTestNow(Carbon::parse('2026-12-07 12:00:00'));

        $lunchProduct = Product::create([
            'saas_tenant_id' => $this->tenantA->id,
            'name' => 'Prato Executivo Almoço',
            'category' => 'Almoço',
            'price' => 32.00,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
            'availability_schedule' => [
                ['days' => [1, 2, 3, 4, 5], 'start' => '11:00', 'end' => '14:30'],
            ],
        ]);

        $dinnerProduct = Product::create([
            'saas_tenant_id' => $this->tenantA->id,
            'name' => 'Combo Jantar Noturno',
            'category' => 'Jantar',
            'price' => 55.00,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        // Category schedule blocks Jantar at 12:00
        $this->actingAs($this->adminA)->post('/products/category-schedules', [
            'category' => 'Jantar',
            'schedule' => [
                ['days' => [0, 1, 2, 3, 4, 5, 6], 'start' => '18:00', 'end' => '23:30'],
            ],
        ])->assertRedirect();

        $bannerLunch = MenuBanner::create([
            'saas_tenant_id' => $this->tenantA->id,
            'product_id' => $lunchProduct->id,
            'title' => 'Almoço Especial',
            'price' => 32.00,
            'image_url' => 'https://example.com/lunch.jpg',
            'is_active' => true,
            'display_order' => 0,
        ]);

        MenuBanner::create([
            'saas_tenant_id' => $this->tenantA->id,
            'product_id' => $dinnerProduct->id,
            'title' => 'Jantar Especial',
            'price' => 55.00,
            'image_url' => 'https://example.com/dinner.jpg',
            'is_active' => true,
            'display_order' => 1,
        ]);

        // At 12:00: lunch visible (+ banner), dinner hidden (+ banner hidden automatically!)
        $noonRes = $this->getJson('/api/digital-menu?store=pizzaria-alpha');
        $noonRes->assertOk();
        $noonNames = collect($noonRes->json('products'))->pluck('name')->all();
        $noonBanners = collect($noonRes->json('banners'))->pluck('title')->all();
        $this->assertContains('Prato Executivo Almoço', $noonNames);
        $this->assertNotContains('Combo Jantar Noturno', $noonNames);
        $this->assertContains('Almoço Especial', $noonBanners);
        $this->assertNotContains('Jantar Especial', $noonBanners);

        // At 20:00: lunch hidden (+ banner hidden), dinner visible (+ banner visible!)
        Carbon::setTestNow(Carbon::parse('2026-12-07 20:00:00'));
        $nightRes = $this->getJson('/api/digital-menu?store=pizzaria-alpha');
        $nightRes->assertOk();
        $nightNames = collect($nightRes->json('products'))->pluck('name')->all();
        $nightBanners = collect($nightRes->json('banners'))->pluck('title')->all();
        $this->assertNotContains('Prato Executivo Almoço', $nightNames);
        $this->assertContains('Combo Jantar Noturno', $nightNames);
        $this->assertNotContains('Almoço Especial', $nightBanners);
        $this->assertContains('Jantar Especial', $nightBanners);

        // Max 3 active banners check + reorder endpoint
        $extra1 = MenuBanner::create([
            'saas_tenant_id' => $this->tenantA->id,
            'title' => 'Banner Extra 1',
            'image_url' => 'https://example.com/b1.jpg',
            'is_active' => true,
            'display_order' => 2,
        ]);
        $extra2 = MenuBanner::create([
            'saas_tenant_id' => $this->tenantA->id,
            'title' => 'Banner Extra 2',
            'image_url' => 'https://example.com/b2.jpg',
            'is_active' => false,
            'display_order' => 3,
        ]);

        $this->actingAs($this->adminA)
            ->post("/products/banners/{$extra2->id}/toggle", ['field' => 'is_active'])
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertFalse($extra2->fresh()->is_active);

        $this->actingAs($this->adminA)
            ->post('/products/banners/reorder', ['ordered_ids' => [$extra1->id, $bannerLunch->id]])
            ->assertRedirect();
        $this->assertSame(0, $extra1->fresh()->display_order);
        $this->assertSame(1, $bannerLunch->fresh()->display_order);
    }

    public function test_online_checkout_validates_complements_and_consumes_stock_atomically(): void
    {
        CashRegister::create([
            'saas_tenant_id' => $this->tenantA->id,
            'user_id' => $this->adminA->id,
            'opening_balance' => 100,
            'status' => 'open',
            'opened_at' => now(),
        ]);

        $product = Product::create([
            'saas_tenant_id' => $this->tenantA->id,
            'name' => 'Smash Burger Duplo',
            'category' => 'Burgers',
            'price' => 30.00,
            'is_active_delivery' => true,
            'is_active_pos' => true,
            'show_on_digital_menu' => true,
            'track_stock' => true,
            'stock_quantity' => 2,
            'stock_alert_threshold' => 1,
            'is_out_of_stock' => false,
        ]);

        $group = ComplementGroup::create([
            'saas_tenant_id' => $this->tenantA->id,
            'title' => 'Ponto da Carne',
            'selection_type' => 'single',
            'min_qty' => 1,
            'max_qty' => 1,
            'status' => 'active',
        ]);
        $optPoint = ComplementOption::create([
            'saas_tenant_id' => $this->tenantA->id,
            'complement_group_id' => $group->id,
            'name' => 'Ao Ponto',
            'price' => 0,
            'is_active' => true,
        ]);

        $extrasGroup = ComplementGroup::create([
            'saas_tenant_id' => $this->tenantA->id,
            'title' => 'Turbine seu Burger',
            'selection_type' => 'summable',
            'min_qty' => 0,
            'max_qty' => 3,
            'status' => 'active',
        ]);
        $optBacon = ComplementOption::create([
            'saas_tenant_id' => $this->tenantA->id,
            'complement_group_id' => $extrasGroup->id,
            'name' => 'Bacon Extra',
            'price' => 5.00,
            'max_qty_per_option' => 2,
            'is_active' => true,
        ]);

        $product->complementGroups()->sync([
            $group->id => ['saas_tenant_id' => $this->tenantA->id, 'sort_order' => 0],
            $extrasGroup->id => ['saas_tenant_id' => $this->tenantA->id, 'sort_order' => 1],
        ]);

        // Missing required group selection must fail 422
        $failRes = $this->postJson('/api/online-orders?store=pizzaria-alpha', [
            'customer_name' => 'Carlos',
            'customer_phone' => '51999990001',
            'type' => 'pickup',
            'payment_method' => 'cash',
            'items' => [
                ['type' => 'product', 'product_id' => $product->id, 'quantity' => 1],
            ],
        ]);
        $failRes->assertStatus(422);
        $this->assertSame(2, $product->fresh()->stock_quantity);

        // Valid order for 2 units + 2x Bacon Extra (5.00 * 2 = 10.00) -> 40.00 each * 2 = 80.00
        $okRes = $this->postJson('/api/online-orders?store=pizzaria-alpha', [
            'customer_name' => 'Carlos',
            'customer_phone' => '51999990001',
            'type' => 'pickup',
            'payment_method' => 'cash',
            'items' => [
                [
                    'type' => 'product',
                    'product_id' => $product->id,
                    'quantity' => 2,
                    'selected_complements' => [
                        ['group_id' => $group->id, 'option_id' => $optPoint->id, 'quantity' => 1],
                        ['group_id' => $extrasGroup->id, 'option_id' => $optBacon->id, 'quantity' => 2],
                    ],
                ],
            ],
        ]);
        $okRes->assertStatus(201);

        $order = Order::withoutGlobalScopes()->findOrFail($okRes->json('order_id'));
        $this->assertEquals(80.00, (float) $order->total_amount);

        /** @var OrderItem $orderItem */
        $orderItem = $order->items()->first();
        $this->assertNotNull($orderItem);
        $this->assertIsArray($orderItem->selected_complements);
        $this->assertCount(2, $orderItem->selected_complements);
        $this->assertStringContainsString('Ponto da Carne', (string) $orderItem->notes);
        $this->assertStringContainsString('2x Bacon Extra', (string) $orderItem->notes);

        // Stock hit 0 -> auto marked as out_of_stock
        $freshProduct = $product->fresh();
        $this->assertSame(0, $freshProduct->stock_quantity);
        $this->assertTrue($freshProduct->is_out_of_stock);

        // Second order blocked due to out-of-stock
        $secondRes = $this->postJson('/api/online-orders?store=pizzaria-alpha', [
            'customer_name' => 'Maria',
            'customer_phone' => '51999990002',
            'type' => 'pickup',
            'payment_method' => 'cash',
            'items' => [
                [
                    'type' => 'product',
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'selected_complements' => [
                        ['group_id' => $group->id, 'option_id' => $optPoint->id, 'quantity' => 1],
                    ],
                ],
            ],
        ]);
        $secondRes->assertStatus(422);
    }

    public function test_pos_floor_complements_stock_decrement_and_restore_on_cancel_plus_inline_patch(): void
    {
        CashRegister::create([
            'saas_tenant_id' => $this->tenantA->id,
            'user_id' => $this->adminA->id,
            'opening_balance' => 100,
            'status' => 'open',
            'opened_at' => now(),
        ]);

        $table = Table::create([
            'saas_tenant_id' => $this->tenantA->id,
            'name' => 'Mesa 05',
            'status' => 'available',
            'capacity' => 4,
        ]);

        $product = Product::create([
            'saas_tenant_id' => $this->tenantA->id,
            'name' => 'Brownie Artesanal',
            'category' => 'Sobremesas',
            'price' => 15.00,
            'is_active_delivery' => true,
            'is_active_pos' => true,
            'track_stock' => true,
            'stock_quantity' => 5,
            'stock_alert_threshold' => 2,
        ]);

        $group = ComplementGroup::create([
            'saas_tenant_id' => $this->tenantA->id,
            'title' => 'Sorvete Extra',
            'selection_type' => 'multiple',
            'min_qty' => 0,
            'max_qty' => 2,
            'status' => 'active',
        ]);
        $optScoop = ComplementOption::create([
            'saas_tenant_id' => $this->tenantA->id,
            'complement_group_id' => $group->id,
            'name' => 'Bola Creme',
            'price' => 4.50,
            'is_active' => true,
        ]);
        $product->complementGroups()->sync([
            $group->id => ['saas_tenant_id' => $this->tenantA->id, 'sort_order' => 0],
        ]);

        // 1. Floor table add-items with complement
        $this->actingAs($this->adminA)->post("/floor/{$table->id}/add-items", [
            'items' => [
                [
                    'id' => $product->id,
                    'type' => 'product',
                    'quantity' => 2,
                    'price' => 19.50,
                    'selected_complements' => [
                        ['group_id' => $group->id, 'option_id' => $optScoop->id, 'quantity' => 1],
                    ],
                ],
            ],
        ])->assertRedirect();

        $this->assertSame(3, $product->fresh()->stock_quantity);
        $floorOrder = Order::withoutGlobalScopes()->where('table_id', $table->id)->firstOrFail();
        $this->assertEquals(39.00, (float) $floorOrder->total_amount);

        // 2. POS counter order consumes remaining 3 units -> hits 0 and sets is_out_of_stock
        $this->actingAs($this->adminA)->post('/pos/order', [
            'customer_name' => 'Balcão Teste',
            'items' => [
                [
                    'id' => $product->id,
                    'type' => 'product',
                    'quantity' => 3,
                    'price' => 19.50,
                    'selected_complements' => [
                        ['group_id' => $group->id, 'option_id' => $optScoop->id, 'quantity' => 1],
                    ],
                ],
            ],
            'payments' => [
                ['method' => 'dinheiro', 'amount' => 58.50],
            ],
        ])->assertRedirect();

        $this->assertSame(0, $product->fresh()->stock_quantity);
        $this->assertTrue($product->fresh()->is_out_of_stock);

        // 3. Cancel Floor order -> restores 2 units & clears is_out_of_stock!
        app(TenantContext::class)->runForTenant($this->tenantA, function () use ($floorOrder): void {
            app(CancelOrDeleteOrderAction::class)->deleteOrder($floorOrder, '1234', $this->adminA, 'Cliente desistiu');
        });
        $this->assertSame(2, $product->fresh()->stock_quantity);
        $this->assertFalse($product->fresh()->is_out_of_stock);

        // 4. Inline stock patch sets stock directly
        $this->actingAs($this->adminA)
            ->patchJson("/products/{$product->id}/stock", [
                'track_stock' => true,
                'stock_quantity' => 12,
                'stock_alert_threshold' => 3,
            ])
            ->assertOk();
        $this->assertSame(12, $product->fresh()->stock_quantity);
    }
}
