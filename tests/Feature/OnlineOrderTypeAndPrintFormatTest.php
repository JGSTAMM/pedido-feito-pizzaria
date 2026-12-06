<?php

namespace Tests\Feature;

use App\Application\Printing\PrintQueueService;
use App\Models\CashRegister;
use App\Models\Neighborhood;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PizzaFlavor;
use App\Models\PizzaSize;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Models\Table;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OnlineOrderTypeAndPrintFormatTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private CashRegister $register;

    private PizzaSize $size;

    private PizzaFlavor $flavor;

    private Product $soda;

    private Neighborhood $neighborhood;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        StoreSetting::create([
            'store_name' => 'Sr & Sra Lucchese Pizzaria',
            'is_open' => true,
        ]);

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->register = CashRegister::create([
            'user_id' => $this->admin->id,
            'opening_balance' => 100.00,
            'opened_at' => now(),
            'status' => 'open',
        ]);

        $this->size = PizzaSize::create([
            'name' => 'Grande',
            'slices' => 8,
            'max_flavors' => 2,
        ]);

        $this->flavor = PizzaFlavor::create([
            'name' => 'Calabresa',
            'base_price' => 95.00,
            'is_active' => true,
        ]);

        $this->soda = Product::factory()->create([
            'name' => 'Coca-Cola 2L',
            'category' => 'Bebidas',
            'price' => 20.00,
        ]);

        $this->neighborhood = Neighborhood::create([
            'name' => 'Centro',
            'delivery_fee' => 12.00,
        ]);
    }

    private function attachPizzaAndSoda(Order $order): void
    {
        $pizzaItem = OrderItem::create([
            'order_id' => $order->id,
            'type' => 'pizza',
            'pizza_size_id' => $this->size->id,
            'quantity' => 2,
            'unit_price' => 95.00,
            'subtotal' => 190.00,
            'description' => 'Pizza Grande',
        ]);
        $pizzaItem->flavors()->attach($this->flavor->id, ['id' => (string) Str::uuid(), 'fraction' => '1/1']);

        OrderItem::create([
            'order_id' => $order->id,
            'type' => 'product',
            'product_id' => $this->soda->id,
            'quantity' => 1,
            'unit_price' => 20.00,
            'subtotal' => 20.00,
        ]);
    }

    public function test_online_delivery_order_prints_as_tele_with_beverages_values_payment_and_no_double_fee(): void
    {
        $order = Order::create([
            'status' => Order::STATUS_PENDING,
            'type' => 'delivery',
            'source_channel' => 'digital_menu',
            'short_code' => 'C0T0D',
            'customer_name' => 'Raquel',
            'customer_phone' => '51982415462',
            'delivery_address' => 'Av Itapeva, 316',
            'delivery_complement' => 'Apto 401',
            'neighborhood_id' => $this->neighborhood->id,
            'delivery_fee' => 12.00,
            'total_amount' => 222.00, // 190 (pizzas) + 20 (soda) + 12 (delivery_fee)
            'payment_method_online' => 'pix',
            'online_payment_status' => Order::ONLINE_PAYMENT_APPROVED,
            'paid_at' => now(),
            'cash_register_id' => $this->register->id,
        ]);
        $this->attachPizzaAndSoda($order);

        $printService = app(PrintQueueService::class);
        $kitchenJob = $printService->enqueueKitchenTicket($order, force: true);
        $this->assertNotNull($kitchenJob);

        $payload = $kitchenJob->payload;
        $this->assertSame('TELE', $payload['table_name']);
        $this->assertSame('TELE', $payload['fulfillment_label']);
        $this->assertSame('delivery', $payload['order_type']);
        $this->assertTrue($payload['is_online']);
        $this->assertSame('51982415462', $payload['customer_phone']);
        $this->assertTrue($payload['is_paid']);
        $this->assertStringContainsString('PAGO', $payload['payment_status_label']);
        $this->assertStringContainsString('PIX', $payload['payment_status_label']);

        // Kitchen items include prices AND online beverages sub-block is populated
        $this->assertCount(1, $payload['items']);
        $this->assertEquals(190.0, (float) $payload['items'][0]['subtotal']);
        $this->assertCount(1, $payload['beverages']);
        $this->assertSame('Coca-Cola 2L', $payload['beverages'][0]['name']);
        $this->assertEquals(20.0, (float) $payload['beverages'][0]['subtotal']);

        // Totals must NOT double-count delivery fee (210 + 12 = 222, never 234)
        $this->assertEquals(210.0, (float) $payload['subtotal']);
        $this->assertEquals(12.0, (float) $payload['delivery_fee']);
        $this->assertEquals(222.0, (float) $payload['total']);

        // Delivery stub payload complete
        $this->assertSame('Av Itapeva, 316', $payload['delivery']['address']);
        $this->assertSame('Apto 401', $payload['delivery']['complement']);
        $this->assertSame('Centro', $payload['delivery']['neighborhood']);

        // Order bill also preserves exact total without double-counting delivery fee
        $billJob = $printService->enqueueOrderBill($order);
        $this->assertSame('TELE', $billJob->payload['table_name']);
        $this->assertEquals(210.0, (float) $billJob->payload['subtotal']);
        $this->assertEquals(12.0, (float) $billJob->payload['delivery_fee']);
        $this->assertEquals(222.0, (float) $billJob->payload['total']);

        // Orders screen serializes Tele + exact total
        $this->actingAs($this->admin)
            ->get('/orders')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Orders/Index')
                ->where('orders.data.0.fulfillment_label', 'TELE')
                ->where('orders.data.0.ui_type_label', 'Tele')
                ->where('orders.data.0.total_amount', 222)
            );
    }

    public function test_unpaid_online_delivery_order_marks_collect_on_delivery_and_change(): void
    {
        $order = Order::create([
            'status' => Order::STATUS_PENDING,
            'type' => 'delivery',
            'source_channel' => 'digital_menu',
            'short_code' => 'CASH1',
            'customer_name' => 'Carlos',
            'customer_phone' => '51999112233',
            'delivery_address' => 'Rua das Flores, 50',
            'neighborhood_id' => $this->neighborhood->id,
            'delivery_fee' => 12.00,
            'change_amount' => 250.00,
            'total_amount' => 222.00,
            'cash_register_id' => $this->register->id,
        ]);
        $this->attachPizzaAndSoda($order);

        $kitchenJob = app(PrintQueueService::class)->enqueueKitchenTicket($order, force: true);
        $this->assertNotNull($kitchenJob);

        $this->assertFalse($kitchenJob->payload['is_paid']);
        $this->assertStringContainsString('NÃO PAGO', $kitchenJob->payload['payment_status_label']);
        $this->assertStringContainsString('COBRAR NA ENTREGA', $kitchenJob->payload['payment_status_label']);
        $this->assertEquals(250.0, (float) $kitchenJob->payload['change_amount']);
    }

    public function test_online_pickup_order_prints_as_retirada_never_balcao(): void
    {
        $order = Order::create([
            'status' => Order::STATUS_PENDING,
            'type' => 'pickup',
            'source_channel' => 'digital_menu',
            'short_code' => 'MLVWM',
            'customer_name' => 'Fabio Bernardt',
            'customer_phone' => '51995908359',
            'total_amount' => 210.00,
            'cash_register_id' => $this->register->id,
        ]);
        $this->attachPizzaAndSoda($order);

        $kitchenJob = app(PrintQueueService::class)->enqueueKitchenTicket($order, force: true);
        $this->assertNotNull($kitchenJob);

        $this->assertSame('RETIRADA', $kitchenJob->payload['table_name']);
        $this->assertSame('RETIRADA', $kitchenJob->payload['fulfillment_label']);
        $this->assertSame('pickup', $kitchenJob->payload['order_type']);
        $this->assertNull($kitchenJob->payload['delivery']);
        $this->assertCount(1, $kitchenJob->payload['beverages']);
        $this->assertEquals(210.0, (float) $kitchenJob->payload['total']);
    }

    public function test_pos_counter_and_salon_table_orders_keep_distinct_labels_and_include_prices(): void
    {
        $counterOrder = Order::create([
            'status' => Order::STATUS_PENDING,
            'type' => 'pickup',
            'source_channel' => 'pos',
            'short_code' => 'POS01',
            'customer_name' => 'Cliente Balcão',
            'total_amount' => 210.00,
            'paid_at' => now(),
            'cash_register_id' => $this->register->id,
            'user_id' => $this->admin->id,
        ]);
        $this->attachPizzaAndSoda($counterOrder);

        $counterJob = app(PrintQueueService::class)->enqueueKitchenTicket($counterOrder, force: true);
        $this->assertNotNull($counterJob);
        $this->assertSame('BALCÃO', $counterJob->payload['table_name']);
        $this->assertSame('counter', $counterJob->payload['order_type']);
        $this->assertEmpty($counterJob->payload['beverages']);
        $this->assertEquals(210.0, (float) $counterJob->payload['total']);

        $table = Table::create([
            'name' => 'Mesa 4',
            'status' => 'occupied',
        ]);
        $tableOrder = Order::create([
            'status' => Order::STATUS_PREPARING,
            'type' => 'salon',
            'source_channel' => 'salon',
            'table_id' => $table->id,
            'short_code' => 'MESA4',
            'customer_name' => 'Mesa 4',
            'total_amount' => 210.00,
            'cash_register_id' => $this->register->id,
            'user_id' => $this->admin->id,
        ]);
        $this->attachPizzaAndSoda($tableOrder);

        $tableJob = app(PrintQueueService::class)->enqueueKitchenTicket($tableOrder, force: true);
        $this->assertNotNull($tableJob);
        $this->assertSame('MESA 4', $tableJob->payload['table_name']);
        $this->assertSame('salon', $tableJob->payload['order_type']);
        $this->assertEmpty($tableJob->payload['beverages']);
        $this->assertEquals(190.0, (float) $tableJob->payload['items'][0]['subtotal']);
        $this->assertEquals(210.0, (float) $tableJob->payload['total']);
    }

    public function test_online_checkout_supports_multiple_beverage_variations_with_custom_prices_and_observations(): void
    {
        $sodaCan = Product::factory()->create([
            'name' => 'Refrigerante Lata',
            'category' => 'Bebidas',
            'price' => 6.00,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
            'variations' => [
                ['name' => 'Coca cola', 'price' => 6.00],
                ['name' => 'Sprite', 'price' => 7.50],
            ],
        ]);

        $response = $this->postJson('/api/online-orders', [
            'customer_name' => 'Maria',
            'customer_phone' => '51999887766',
            'type' => 'pickup',
            'payment_method' => 'cash',
            'items' => [
                [
                    'type' => 'product',
                    'product_id' => $sodaCan->id,
                    'quantity' => 2,
                    'notes' => 'Coca cola | Obs: Com gelo e limão',
                    'description' => 'Refrigerante Lata (Coca cola)',
                ],
                [
                    'type' => 'product',
                    'product_id' => $sodaCan->id,
                    'quantity' => 1,
                    'notes' => 'Sprite | Obs: Com gelo e limão',
                    'description' => 'Refrigerante Lata (Sprite)',
                ],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true);

        $order = Order::with('items')->findOrFail($response->json('order_id'));
        $this->assertCount(2, $order->items);
        $this->assertEquals(19.50, (float) $order->total_amount); // 2*6.00 + 1*7.50
        $this->assertEquals(12.00, (float) $order->items[0]->subtotal);
        $this->assertEquals(7.50, (float) $order->items[1]->subtotal);
    }
}
