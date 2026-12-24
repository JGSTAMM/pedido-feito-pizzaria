<?php

namespace Tests\Feature;

use App\Application\Checkout\ProcessOnlineCheckoutAction;
use App\Models\AiConversation;
use App\Models\CashRegister;
use App\Models\Neighborhood;
use App\Models\Order;
use App\Models\PizzaFlavor;
use App\Models\PizzaSize;
use App\Models\SaasPlan;
use App\Models\SaasTenant;
use App\Models\StoreSetting;
use App\Models\Table;
use App\Models\User;
use App\Services\OmnichannelAiService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UnavailablePizzaFlavorTest extends TestCase
{
    use RefreshDatabase;

    private SaasTenant $tenant;

    private User $admin;

    private User $waiter;

    private PizzaSize $grande;

    private PizzaFlavor $calabresa;

    private PizzaFlavor $camarao;

    private PizzaFlavor $camarao4Queijos;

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
            'restaurant_name' => 'Pizzaria Falta Teste',
            'slug' => 'pizzariafaltateste',
            'owner_name' => 'Gestor Teste',
            'owner_email' => 'gestor@pizzariafaltateste.com',
            'saas_plan_id' => $plan->id,
            'monthly_fee' => 120,
            'billing_day' => 10,
            'grace_period_days' => 5,
            'subscription_status' => 'active',
        ]);

        app(TenantContext::class)->set($this->tenant);

        StoreSetting::create([
            'store_name' => 'Pizzaria Falta Teste',
            'is_open' => true,
            'whatsapp_ai_enabled' => true,
        ]);

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'saas_tenant_id' => $this->tenant->id,
        ]);

        $this->waiter = User::factory()->create([
            'role' => 'waiter',
            'saas_tenant_id' => $this->tenant->id,
        ]);

        $this->grande = PizzaSize::create([
            'name' => 'Grande',
            'slices' => 12,
            'max_flavors' => 3,
            'is_special_broto_rule' => false,
        ]);

        $this->calabresa = PizzaFlavor::create([
            'name' => 'Calabresa',
            'flavor_category' => 'salgada',
            'base_price' => 85.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'is_active_pos' => true,
            'show_on_digital_menu' => true,
        ]);

        $this->camarao = PizzaFlavor::create([
            'name' => 'Camarão',
            'flavor_category' => 'salgada',
            'base_price' => 130.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'is_active_pos' => true,
            'show_on_digital_menu' => true,
        ]);

        $this->camarao4Queijos = PizzaFlavor::create([
            'name' => 'Camarão ao 4 Queijos',
            'flavor_category' => 'salgada',
            'base_price' => 135.00,
            'is_active' => false,
            'is_active_delivery' => false,
            'is_active_pos' => false,
            'show_on_digital_menu' => true,
        ]);
    }

    public function test_toggle_status_syncs_all_flags_and_keeps_flavor_visible_as_out_of_stock_on_digital_menu(): void
    {
        $this->actingAs($this->admin)
            ->patch("/flavors/{$this->camarao->id}/toggle-status")
            ->assertRedirect();

        $this->camarao->refresh();
        $this->assertFalse($this->camarao->is_active);
        $this->assertFalse($this->camarao->is_active_delivery);
        $this->assertFalse($this->camarao->is_active_pos);
        $this->assertTrue($this->camarao->show_on_digital_menu);

        $response = $this->getJson('/api/digital-menu')->assertOk();
        $flavors = collect($response->json('pizza_flavors'));

        $calabresaData = $flavors->firstWhere('id', $this->calabresa->id);
        $camaraoData = $flavors->firstWhere('id', $this->camarao->id);
        $camarao4qData = $flavors->firstWhere('id', $this->camarao4Queijos->id);

        $this->assertNotNull($calabresaData);
        $this->assertTrue($calabresaData['is_available']);
        $this->assertFalse($calabresaData['is_out_of_stock']);

        $this->assertNotNull($camaraoData);
        $this->assertFalse($camaraoData['is_available']);
        $this->assertTrue($camaraoData['is_out_of_stock']);

        $this->assertNotNull($camarao4qData);
        $this->assertFalse($camarao4qData['is_available']);
        $this->assertTrue($camarao4qData['is_out_of_stock']);
    }

    public function test_online_checkout_rejects_unavailable_flavor_with_clear_message(): void
    {
        CashRegister::create([
            'user_id' => $this->admin->id,
            'opening_balance' => 100.00,
            'status' => 'open',
            'opened_at' => now(),
        ]);

        $result = app(ProcessOnlineCheckoutAction::class)->execute([
            'customer_name' => 'Cliente Teste',
            'customer_phone' => '51999990000',
            'type' => 'pickup',
            'payment_method' => 'cash',
            'items' => [[
                'type' => 'pizza',
                'pizza_size_id' => $this->grande->id,
                'flavor_ids' => [$this->camarao4Queijos->id],
                'quantity' => 1,
            ]],
        ]);

        $this->assertSame(422, $result['status']);
        $this->assertFalse($result['payload']['success']);
        $this->assertStringContainsString('Camarão ao 4 Queijos', (string) ($result['payload']['error'] ?? ''));
        $this->assertStringContainsStringIgnoringCase('em falta', (string) ($result['payload']['error'] ?? ''));
        $this->assertSame(0, Order::count());
    }

    public function test_whatsapp_ai_detects_out_of_stock_flavor_with_longest_match_and_blocks_cart_and_confirmation(): void
    {
        Neighborhood::create([
            'name' => 'Centro',
            'city' => 'Caxias do Sul',
            'delivery_fee' => 10.00,
        ]);

        $conversation = AiConversation::create([
            'channel' => 'whatsapp',
            'external_id' => '5551999991111',
            'customer_name' => 'Maria Silva',
            'customer_phone' => '5551999991111',
            'status' => 'bot_attending',
            'ai_enabled' => true,
            'draft_cart' => [],
        ]);

        $service = app(OmnichannelAiService::class);

        // 1. Customer asks for "Camarão ao 4 Queijos" (out of stock) while "Camarão" IS active -> must match out-of-stock, NOT fall back to Camarão
        $res1 = $service->processIncomingMessage($conversation, 'Quero 1 pizza grande de Camarão ao 4 Queijos');
        $conversation->refresh();

        $this->assertEmpty($conversation->draft_cart['items'] ?? []);
        $this->assertStringContainsStringIgnoringCase('em falta', $res1['bot_message']->content);
        $this->assertStringContainsString('Camarão ao 4 Queijos', $res1['bot_message']->content);
        $this->assertNull($res1['order_created']);

        // 2. Customer asks for flavors -> lists available AND explicitly mentions out-of-stock flavors
        $res2 = $service->processIncomingMessage($conversation, 'Quais sabores vocês têm?');
        $this->assertStringContainsString('Calabresa', $res2['bot_message']->content);
        $this->assertStringContainsString('em falta', mb_strtolower($res2['bot_message']->content));
        $this->assertStringContainsString('Camarão ao 4 Queijos', $res2['bot_message']->content);

        // 3. Customer orders active "Camarão", completes delivery/payment, then Camarão goes out of stock before "SIM"
        $service->processIncomingMessage($conversation, 'Quero 1 pizza grande de Camarão');
        $service->processIncomingMessage($conversation, 'Retirada no balcão');
        $service->processIncomingMessage($conversation, 'Dinheiro');

        $conversation->refresh();
        $this->assertCount(1, $conversation->draft_cart['items'] ?? []);

        // Flavor goes out of stock right before confirmation
        $this->camarao->update([
            'is_active' => false,
            'is_active_delivery' => false,
            'is_active_pos' => false,
        ]);

        $resConfirm = $service->processIncomingMessage($conversation, 'SIM');
        $conversation->refresh();

        $this->assertNull($resConfirm['order_created']);
        $this->assertSame(0, Order::count());
        $this->assertEmpty($conversation->draft_cart['items'] ?? []);
        $this->assertStringContainsStringIgnoringCase('em falta', $resConfirm['bot_message']->content);
        $this->assertStringContainsString('Camarão', $resConfirm['bot_message']->content);
    }

    public function test_waiter_floor_and_pos_show_unavailable_flavors_and_reject_them_on_submission(): void
    {
        $table = Table::create([
            'name' => 'Mesa 10',
            'capacity' => 4,
            'status' => 'free',
        ]);

        CashRegister::create([
            'user_id' => $this->admin->id,
            'opening_balance' => 100.00,
            'status' => 'open',
            'opened_at' => now(),
        ]);

        // Waiter page includes out-of-stock flavor with is_out_of_stock = true
        $waiterProps = $this->actingAs($this->waiter)
            ->get('/waiter')
            ->assertOk()
            ->viewData('page')['props'];

        $waiterFlavors = collect($waiterProps['pizzaFlavors']);
        $disabledInWaiter = $waiterFlavors->firstWhere('id', $this->camarao4Queijos->id);
        $this->assertNotNull($disabledInWaiter);
        $this->assertTrue($disabledInWaiter['is_out_of_stock']);
        $this->assertFalse($disabledInWaiter['is_available']);

        // Floor addItems rejects out-of-stock flavor
        $this->actingAs($this->waiter)
            ->post("/floor/{$table->id}/add-items", [
                'items' => [[
                    'type' => 'pizza_custom',
                    'quantity' => 1,
                    'price' => 135.00,
                    'size_id' => $this->grande->id,
                    'flavor_ids' => [$this->calabresa->id, $this->camarao4Queijos->id],
                ]],
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(0, Order::count());

        // Waiter counter order rejects out-of-stock flavor
        $this->actingAs($this->waiter)
            ->post('/waiter/counter/order', [
                'customer_name' => 'Cliente Balcão',
                'pay_now' => false,
                'items' => [[
                    'type' => 'pizza_custom',
                    'quantity' => 1,
                    'price' => 135.00,
                    'size_id' => $this->grande->id,
                    'flavor_ids' => [$this->camarao4Queijos->id],
                ]],
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(0, Order::count());

        // Floor and POS pages also include out-of-stock flavors marked as is_out_of_stock = true
        $floorProps = $this->actingAs($this->admin)
            ->get('/floor')
            ->assertOk()
            ->viewData('page')['props'];
        $disabledInFloor = collect($floorProps['pizzaFlavors'])->firstWhere('id', $this->camarao4Queijos->id);
        $this->assertNotNull($disabledInFloor);
        $this->assertTrue($disabledInFloor['is_out_of_stock']);

        $posProps = $this->actingAs($this->admin)
            ->get('/pos')
            ->assertOk()
            ->viewData('page')['props'];
        $disabledInPos = collect($posProps['pizzaFlavors'])->firstWhere('id', $this->camarao4Queijos->id);
        $this->assertNotNull($disabledInPos);
        $this->assertTrue($disabledInPos['is_out_of_stock']);
    }
}
