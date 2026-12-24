<?php

namespace Tests\Feature;

use App\Models\AiPendingAction;
use App\Models\PizzaFlavor;
use App\Models\Product;
use App\Models\SaasPlan;
use App\Models\SaasTenant;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\AiAgentToolRegistry;
use App\Services\AiPendingActionExecutor;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnzoMenuActionsTest extends TestCase
{
    use RefreshDatabase;

    private SaasTenant $tenant;

    private User $admin;

    private StoreSetting $settings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $plan = SaasPlan::create([
            'name' => 'Plano Único',
            'slug' => 'plano-unico-'.uniqid(),
            'monthly_price' => 120,
            'trial_days' => 15,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->tenant = SaasTenant::create([
            'restaurant_name' => 'Pizzaria Enzo Teste',
            'slug' => 'pizzariaenzoteste',
            'owner_name' => 'Gestor Teste',
            'owner_email' => 'gestor@pizzariaenzoteste.com',
            'saas_plan_id' => $plan->id,
            'monthly_fee' => 120,
            'billing_day' => 10,
            'grace_period_days' => 5,
            'subscription_status' => 'active',
        ]);

        app(TenantContext::class)->set($this->tenant);

        $this->settings = StoreSetting::create([
            'store_name' => 'Pizzaria Enzo Teste',
            'is_open' => true,
        ]);

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'saas_tenant_id' => $this->tenant->id,
        ]);
    }

    public function test_enzo_can_propose_and_execute_pizza_price_range_increase(): void
    {
        $mussarela = PizzaFlavor::create(['name' => 'Mussarela', 'flavor_category' => 'salgada', 'base_price' => 70.00, 'is_active' => true, 'is_active_delivery' => true, 'show_on_digital_menu' => true]);
        $calabresa = PizzaFlavor::create(['name' => 'Calabresa', 'flavor_category' => 'salgada', 'base_price' => 75.00, 'is_active' => true, 'is_active_delivery' => true, 'show_on_digital_menu' => true]);
        $frango = PizzaFlavor::create(['name' => 'Frango com Catupiry', 'flavor_category' => 'salgada', 'base_price' => 80.00, 'is_active' => true, 'is_active_delivery' => true, 'show_on_digital_menu' => true]);
        $bacon = PizzaFlavor::create(['name' => 'Bacon', 'flavor_category' => 'salgada', 'base_price' => 85.00, 'is_active' => true, 'is_active_delivery' => true, 'show_on_digital_menu' => true]);
        $pepperoni = PizzaFlavor::create(['name' => 'Pepperoni', 'flavor_category' => 'salgada', 'base_price' => 90.00, 'is_active' => true, 'is_active_delivery' => true, 'show_on_digital_menu' => true]);

        $registry = app(AiAgentToolRegistry::class);

        // Verify Enzo has the new tools declared
        $enzoToolNames = array_column($registry->getToolDeclarationsForAgent('enzo', false), 'name');
        $this->assertContains('propose_adjust_menu_prices', $enzoToolNames);
        $this->assertContains('propose_toggle_menu_items', $enzoToolNames);

        // Catalog insights now returns grouped pizza price tiers
        $collector = ['tools_called' => []];
        $insights = $registry->executeToolCall('get_catalog_insights', [], 'enzo', $this->settings, $collector);
        $this->assertSame(5, $insights['active_pizza_flavors_count']);
        $this->assertNotEmpty($insights['pizza_flavors_by_price']);

        // Propose +R$ 10 for pizzas between R$ 75 and R$ 85
        $proposal = $registry->executeToolCall('propose_adjust_menu_prices', [
            'target' => 'pizza_flavors',
            'operation' => 'add_amount',
            'value' => 10,
            'min_price' => 75,
            'max_price' => 85,
        ], 'enzo', $this->settings, $collector);

        $this->assertTrue($proposal['pending_approval']);
        $this->assertSame(3, $proposal['matched_count']);
        $this->assertSame(3, $proposal['matched_flavors_count']);

        // Prices must NOT change before approval
        $this->assertEquals(75.00, (float) $calabresa->fresh()->base_price);

        // Approve and execute atomically
        $action = AiPendingAction::findOrFail($proposal['pending_action_id']);
        $exec = app(AiPendingActionExecutor::class)->approveAndExecute($action, $this->admin->id);

        $this->assertTrue($exec['success']);
        $this->assertSame('executed', $exec['action']->status);

        // Verify exact range updated and out-of-range untouched
        $this->assertEquals(70.00, (float) $mussarela->fresh()->base_price);
        $this->assertEquals(85.00, (float) $calabresa->fresh()->base_price);
        $this->assertEquals(90.00, (float) $frango->fresh()->base_price);
        $this->assertEquals(95.00, (float) $bacon->fresh()->base_price);
        $this->assertEquals(90.00, (float) $pepperoni->fresh()->base_price);
    }

    public function test_enzo_can_adjust_product_prices_by_percent_and_toggle_flavors(): void
    {
        $coca = Product::create([
            'name' => 'Coca-Cola 2L',
            'price' => 15.00,
            'category' => 'Bebidas',
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);
        $camarao = PizzaFlavor::create([
            'name' => 'Camarão',
            'flavor_category' => 'salgada',
            'base_price' => 100.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        $registry = app(AiAgentToolRegistry::class);
        $executor = app(AiPendingActionExecutor::class);
        $collector = ['tools_called' => []];

        // +10% on Bebidas
        $priceProp = $registry->executeToolCall('propose_adjust_menu_prices', [
            'target' => 'products',
            'operation' => 'percent',
            'value' => 10,
            'category' => 'Bebidas',
        ], 'enzo', $this->settings, $collector);

        $this->assertSame(1, $priceProp['matched_products_count']);
        $executor->approveAndExecute(AiPendingAction::findOrFail($priceProp['pending_action_id']), $this->admin->id);
        $this->assertEquals(16.50, (float) $coca->fresh()->price);

        // Pause Camarão on digital menu
        $toggleProp = $registry->executeToolCall('propose_toggle_menu_items', [
            'target' => 'pizza_flavors',
            'active' => false,
            'item_names' => ['Camarão'],
        ], 'enzo', $this->settings, $collector);

        $this->assertTrue($toggleProp['pending_approval']);
        $executor->approveAndExecute(AiPendingAction::findOrFail($toggleProp['pending_action_id']), $this->admin->id);

        $camarao->refresh();
        $this->assertFalse((bool) $camarao->is_active);
        $this->assertFalse((bool) $camarao->is_active_delivery);
        $this->assertFalse((bool) $camarao->is_active_pos);
        $this->assertTrue((bool) $camarao->show_on_digital_menu);
    }
}
