<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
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
use Illuminate\Support\Str;
use Tests\TestCase;

class TransferCounterOrderToTableTest extends TestCase
{
    use RefreshDatabase;

    private SaasTenant $tenant;

    private User $admin;

    private CashRegister $register;

    private Table $mesa6;

    private PizzaSize $grande;

    private PizzaFlavor $calabresa;

    private Product $coca2l;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $plan = SaasPlan::create([
            'name' => 'Plano Único',
            'slug' => 'plano-transfer-table-'.uniqid(),
            'monthly_price' => 120,
            'is_active' => true,
        ]);

        $this->tenant = SaasTenant::create([
            'saas_plan_id' => $plan->id,
            'restaurant_name' => 'Pizzaria Teste Transfer Balcao',
            'slug' => 'pizzaria-transfer-balcao',
            'owner_name' => 'Admin',
            'owner_email' => 'admin@transfer.test',
            'subscription_status' => 'active',
            'monthly_fee' => 120,
        ]);

        app(TenantContext::class)->set($this->tenant);

        StoreSetting::create([
            'saas_tenant_id' => $this->tenant->id,
            'store_name' => 'Pizzaria Teste Transfer Balcao',
            'is_open' => true,
        ]);

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'saas_tenant_id' => $this->tenant->id,
        ]);

        $this->register = CashRegister::create([
            'saas_tenant_id' => $this->tenant->id,
            'user_id' => $this->admin->id,
            'opening_balance' => 100.00,
            'opened_at' => now()->subHour(),
            'status' => 'open',
        ]);

        $this->mesa6 = Table::create([
            'saas_tenant_id' => $this->tenant->id,
            'name' => 'Mesa 6',
            'status' => 'available',
        ]);

        $this->grande = PizzaSize::create([
            'name' => 'Grande',
            'slices' => 12,
            'max_flavors' => 3,
        ]);

        $this->calabresa = PizzaFlavor::create([
            'name' => 'Calabresa',
            'base_price' => 95.00,
            'is_active' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);

        $this->coca2l = Product::create([
            'name' => 'Coca-Cola 2L',
            'category' => 'Bebidas',
            'price' => 20.00,
            'is_active_pos' => true,
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);
    }

    public function test_paid_counter_pizza_transfers_to_table_and_charges_only_new_drinks_at_checkout(): void
    {
        // 1. Customer ordered & PAID R$ 95.00 pizza at counter ("para levar")
        $counterOrder = new Order;
        $counterOrder->forceFill([
            'status' => Order::STATUS_COMPLETED,
            'type' => 'pickup',
            'source_channel' => 'pos',
            'cash_register_id' => $this->register->id,
            'customer_name' => 'Carlos Balcão',
            'total_amount' => 95.00,
            'paid_at' => now(),
            'short_code' => 'BLC01',
        ])->save();

        $pizzaItem = OrderItem::create([
            'order_id' => $counterOrder->id,
            'pizza_size_id' => $this->grande->id,
            'quantity' => 1,
            'unit_price' => 95.00,
            'subtotal' => 95.00,
            'type' => 'pizza_custom',
            'description' => 'Pizza Grande',
        ]);
        $pizzaItem->flavors()->attach($this->calabresa->id, [
            'id' => Str::uuid()->toString(),
            'fraction' => '1/1',
        ]);

        Payment::create([
            'order_id' => $counterOrder->id,
            'method' => 'pix_balcao',
            'amount' => 95.00,
            'paid_at' => now(),
        ]);

        // 2. Table opens up -> staff transfers counter order to Mesa 6
        $transferRes = $this->actingAs($this->admin)
            ->postJson("/orders/{$counterOrder->id}/transfer-to-table", [
                'target_table_id' => $this->mesa6->id,
            ]);

        $transferRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('table_id', $this->mesa6->id);

        $counterOrder->refresh();
        $this->assertSame($this->mesa6->id, $counterOrder->table_id);
        $this->assertSame('dine_in', $counterOrder->type);
        $this->assertSame(Order::STATUS_READY, $counterOrder->status);
        $this->assertNotNull($counterOrder->paid_at);
        $this->assertSame('occupied', $this->mesa6->fresh()->status);
        $this->assertStringContainsString('Transferido de Balcão/Retirada para Mesa 6', (string) $counterOrder->notes);

        // 3. Floor (/floor) shows Mesa 6 with pizza order marked is_paid=true, paid_amount=95, remaining=0
        $floorRes = $this->actingAs($this->admin)->get('/floor');
        $floorRes->assertOk()->assertInertia(fn ($page) => $page
            ->component('Floor/Index')
            ->where('tables.0.status', 'occupied')
            ->where('tables.0.active_orders.0.is_paid', true)
            ->where('tables.0.active_orders.0.paid_amount', 95)
            ->where('tables.0.active_orders.0.remaining_amount', 0)
            ->where('tables.0.active_order.already_paid', 95)
            ->where('tables.0.active_order.remaining_total', 0)
        );

        // 4. Customer orders R$ 20.00 Coca-Cola 2L at Mesa 6
        $drinksOrder = new Order;
        $drinksOrder->forceFill([
            'status' => Order::STATUS_PENDING,
            'type' => 'dine_in',
            'table_id' => $this->mesa6->id,
            'source_channel' => 'salon',
            'cash_register_id' => $this->register->id,
            'customer_name' => 'Mesa 6',
            'total_amount' => 20.00,
            'short_code' => 'DRK01',
        ])->save();

        OrderItem::create([
            'order_id' => $drinksOrder->id,
            'product_id' => $this->coca2l->id,
            'quantity' => 1,
            'unit_price' => 20.00,
            'subtotal' => 20.00,
            'type' => 'product',
            'description' => 'Coca-Cola 2L',
        ]);

        // 5. Trying to settle with only R$ 10.00 when R$ 20.00 is still owed MUST fail
        $shortRes = $this->actingAs($this->admin)->post("/floor/{$this->mesa6->id}/pay", [
            'payments' => [['method' => 'dinheiro', 'amount' => 1000]],
            'service_fee_cents' => 0,
            'discount_cents' => 0,
        ]);
        $shortRes->assertSessionHas('error');
        $this->assertSame('occupied', $this->mesa6->fresh()->status);

        // 6. Settling with ONLY R$ 20.00 (for the drinks!) MUST succeed without double-charging the R$ 95.00 pizza!
        $payRes = $this->actingAs($this->admin)->post("/floor/{$this->mesa6->id}/pay", [
            'payments' => [['method' => 'dinheiro', 'amount' => 2000]],
            'service_fee_cents' => 0,
            'discount_cents' => 0,
        ]);
        $payRes->assertSessionHas('success');
        $this->assertSame('available', $this->mesa6->fresh()->status);

        // Merged order has total R$ 115.00 and Payment rows totaling EXACTLY R$ 115.00 (95 + 20)
        $mergedOrder = Order::with(['items', 'payments'])->findOrFail($counterOrder->id);
        $this->assertSame(Order::STATUS_COMPLETED, $mergedOrder->status);
        $this->assertEquals(115.00, (float) $mergedOrder->total_amount);
        $this->assertCount(2, $mergedOrder->items);
        $this->assertCount(2, $mergedOrder->payments);
        $this->assertEquals(115.00, (float) $mergedOrder->payments->sum('amount'));
    }

    public function test_already_paid_transferred_table_can_close_with_zero_extra_payment_when_nothing_else_was_ordered(): void
    {
        $counterOrder = new Order;
        $counterOrder->forceFill([
            'status' => Order::STATUS_READY,
            'type' => 'pickup',
            'source_channel' => 'pos',
            'cash_register_id' => $this->register->id,
            'customer_name' => 'Ana Balcão',
            'total_amount' => 95.00,
            'paid_at' => now(),
            'short_code' => 'BLC02',
        ])->save();

        Payment::create([
            'order_id' => $counterOrder->id,
            'method' => 'credito',
            'amount' => 95.00,
            'paid_at' => now(),
        ]);

        $this->actingAs($this->admin)
            ->postJson("/orders/{$counterOrder->id}/transfer-to-table", [
                'target_table_id' => $this->mesa6->id,
            ])
            ->assertOk();

        // Close Mesa 6 with ZERO extra payment (already 100% paid at counter)
        $closeRes = $this->actingAs($this->admin)->post("/floor/{$this->mesa6->id}/pay", [
            'payments' => [],
            'service_fee_cents' => 0,
            'discount_cents' => 0,
        ]);

        $closeRes->assertSessionHas('success');
        $this->assertSame('available', $this->mesa6->fresh()->status);

        $closed = Order::with('payments')->findOrFail($counterOrder->id);
        $this->assertSame(Order::STATUS_COMPLETED, $closed->status);
        $this->assertCount(1, $closed->payments);
        $this->assertEquals(95.00, (float) $closed->payments->sum('amount'));
    }

    public function test_rejects_transferring_cancelled_or_already_seated_orders(): void
    {
        $cancelled = new Order;
        $cancelled->forceFill([
            'status' => Order::STATUS_CANCELLED,
            'type' => 'pickup',
            'total_amount' => 95.00,
            'short_code' => 'CNCL1',
        ])->save();

        $this->actingAs($this->admin)
            ->postJson("/orders/{$cancelled->id}/transfer-to-table", [
                'target_table_id' => $this->mesa6->id,
            ])
            ->assertStatus(422);

        $seated = new Order;
        $seated->forceFill([
            'status' => Order::STATUS_PREPARING,
            'type' => 'dine_in',
            'table_id' => $this->mesa6->id,
            'total_amount' => 95.00,
            'short_code' => 'SEAT1',
        ])->save();

        $this->actingAs($this->admin)
            ->postJson("/orders/{$seated->id}/transfer-to-table", [
                'target_table_id' => $this->mesa6->id,
            ])
            ->assertStatus(422);
    }
}
