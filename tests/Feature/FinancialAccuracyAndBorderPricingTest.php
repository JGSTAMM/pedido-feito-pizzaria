<?php

namespace Tests\Feature;

use App\Application\CashRegister\BuildCashRegisterSummaryAction;
use App\Models\CashRegister;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PizzaFlavor;
use App\Models\PizzaSize;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FinancialAccuracyAndBorderPricingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        StoreSetting::create([
            'store_name' => 'Sr. & Sra. Lucchese Pizzaria',
            'is_open' => true,
        ]);

        $this->admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $this->register = CashRegister::create([
            'user_id' => $this->admin->id,
            'opening_balance' => 100.00,
            'opened_at' => now(),
            'status' => 'open',
        ]);
    }

    public function test_online_checkout_charges_stuffed_crust_border_on_grande_and_ignores_on_broto(): void
    {
        $grande = PizzaSize::create([
            'name' => 'Grande',
            'slices' => 8,
            'max_flavors' => 3,
            'is_special_broto_rule' => false,
        ]);

        $broto = PizzaSize::create([
            'name' => 'Broto',
            'slices' => 4,
            'max_flavors' => 2,
            'is_special_broto_rule' => true,
        ]);

        $flavor = PizzaFlavor::create([
            'name' => 'Calabresa',
            'base_price' => 75.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        $border = Product::factory()->create([
            'name' => 'Borda Recheada - Catupiry',
            'category' => 'Extras',
            'price' => 20.00,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        $response = $this->postJson('/api/online-orders', [
            'customer_name' => 'Silvia Teste',
            'customer_phone' => '51981218812',
            'type' => 'pickup',
            'payment_method' => 'cash',
            'items' => [
                [
                    'type' => 'pizza',
                    'pizza_size_id' => $grande->id,
                    'flavor_ids' => [$flavor->id],
                    'border_id' => $border->id,
                    'quantity' => 1,
                ],
                [
                    'type' => 'pizza',
                    'pizza_size_id' => $broto->id,
                    'flavor_ids' => [$flavor->id],
                    'border_id' => $border->id,
                    'quantity' => 1,
                ],
            ],
        ]);

        $response->assertStatus(201);

        $order = Order::with('items')->latest()->first();
        $this->assertNotNull($order);

        // Grande: 75.00 + 20.00 (border) = 95.00
        // Broto (is_special_broto_rule): (75.00 / 2) + 5.00 = 42.50 (border ignored)
        // Total = 137.50
        $this->assertEquals(137.50, (float) $order->total_amount);

        $grandeItem = $order->items->firstWhere('pizza_size_id', $grande->id);
        $brotoItem = $order->items->firstWhere('pizza_size_id', $broto->id);

        $this->assertEquals(95.00, (float) $grandeItem->unit_price);
        $this->assertStringContainsString('Borda: Borda Recheada - Catupiry', (string) $grandeItem->notes);
        $this->assertEquals(42.50, (float) $brotoItem->unit_price);
    }

    public function test_cash_register_summary_separates_manual_pix_from_gateway_pix(): void
    {
        $manualOrder = Order::create([
            'status' => Order::STATUS_COMPLETED,
            'type' => 'dine_in',
            'short_code' => 'MAN01',
            'total_amount' => 100.00,
            'paid_at' => now(),
            'cash_register_id' => $this->register->id,
            'user_id' => $this->admin->id,
        ]);

        Payment::create([
            'order_id' => $manualOrder->id,
            'method' => 'pix_balcao',
            'amount' => 100.00,
            'gateway_id' => null,
            'paid_at' => now(),
        ]);

        $gatewayOrder = Order::create([
            'status' => Order::STATUS_COMPLETED,
            'type' => 'pickup',
            'short_code' => 'ONL01',
            'total_amount' => 137.50,
            'payment_gateway_id' => '192234383578',
            'online_payment_status' => Order::ONLINE_PAYMENT_APPROVED,
            'paid_at' => now(),
            'cash_register_id' => $this->register->id,
            'user_id' => $this->admin->id,
        ]);

        Payment::create([
            'order_id' => $gatewayOrder->id,
            'method' => 'pix',
            'amount' => 137.50,
            'gateway_id' => '192234383578',
            'paid_at' => now(),
        ]);

        $summary = app(BuildCashRegisterSummaryAction::class)->execute($this->register);

        $this->assertEquals(100.00, (float) ($summary['methods']['pix_balcao'] ?? 0));
        $this->assertEquals(137.50, (float) ($summary['methods']['pix'] ?? 0));
    }

    public function test_orders_index_revenue_today_includes_service_fee_and_subtracts_discount(): void
    {
        Order::create([
            'status' => Order::STATUS_COMPLETED,
            'type' => 'dine_in',
            'short_code' => 'NET01',
            'total_amount' => 100.00,
            'service_fee_amount' => 1000, // + R$ 10,00
            'discount_amount' => 500,     // - R$ 5,00
            'paid_at' => now(),
            'cash_register_id' => $this->register->id,
            'user_id' => $this->admin->id,
        ]);

        Order::create([
            'status' => 'cancelled',
            'type' => 'pickup',
            'short_code' => 'CAN01',
            'total_amount' => 50.00,
            'paid_at' => now(),
            'cash_register_id' => $this->register->id,
            'user_id' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)
            ->get('/orders')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Orders/Index')
                ->where('stats.revenue_today', 105)
                ->where('stats.completed_today', 1)
            );
    }

    public function test_orders_index_excludes_drink_only_orders_from_counts_while_keeping_full_revenue(): void
    {
        $pizzaSize = PizzaSize::create(['name' => 'Grande', 'slices' => 8, 'max_flavors' => 2]);
        $soda = Product::factory()->create([
            'name' => 'Refrigerante 2L',
            'category' => 'Bebidas',
            'price' => 15.00,
        ]);

        $mealOrder = Order::create([
            'status' => Order::STATUS_COMPLETED,
            'type' => 'dine_in',
            'short_code' => 'MEAL1',
            'total_amount' => 80.00,
            'paid_at' => now(),
            'cash_register_id' => $this->register->id,
            'user_id' => $this->admin->id,
        ]);
        \App\Models\OrderItem::create([
            'order_id' => $mealOrder->id,
            'type' => 'pizza',
            'pizza_size_id' => $pizzaSize->id,
            'quantity' => 1,
            'unit_price' => 80.00,
            'subtotal' => 80.00,
        ]);

        $drinkOrder = Order::create([
            'status' => Order::STATUS_COMPLETED,
            'type' => 'dine_in',
            'short_code' => 'DRK01',
            'total_amount' => 15.00,
            'paid_at' => now(),
            'cash_register_id' => $this->register->id,
            'user_id' => $this->admin->id,
        ]);
        \App\Models\OrderItem::create([
            'order_id' => $drinkOrder->id,
            'type' => 'product',
            'product_id' => $soda->id,
            'quantity' => 1,
            'unit_price' => 15.00,
            'subtotal' => 15.00,
        ]);

        $this->actingAs($this->admin)
            ->get('/orders')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Orders/Index')
                ->where('stats.total_today', 1)
                ->where('stats.completed_today', 1)
                ->where('stats.revenue_today', 95)
            );
    }
}
