<?php

namespace Tests\Feature;

use App\Events\OrderStatusUpdated;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PizzaFlavor;
use App\Models\PizzaSize;
use App\Models\PrintJob;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Models\Table;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

class TableTransferTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        StoreSetting::create([
            'store_name' => 'Pedido Feito',
            'is_open' => true,
        ]);
    }

    public function test_waiter_can_transfer_full_table_with_all_consumptions_to_free_table(): void
    {
        Event::fake([OrderStatusUpdated::class]);

        $waiter = User::factory()->create(['role' => 'waiter', 'name' => 'Carlos Garçom']);
        $source = Table::create(['name' => 'Mesa 02', 'status' => 'occupied']);
        $target = Table::create(['name' => 'Mesa 07', 'status' => 'available']);

        $product = Product::factory()->create(['name' => 'Coca-Cola 2L', 'price' => 14.00, 'category' => 'Bebidas']);

        $order = Order::create([
            'table_id' => $source->id,
            'user_id' => $waiter->id,
            'type' => 'dine_in',
            'source_channel' => 'salon',
            'status' => 'preparing',
            'customer_name' => 'Mesa 02',
            'total_amount' => 28.00,
        ]);

        $item = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'type' => 'product',
            'quantity' => 2,
            'unit_price' => 14.00,
            'subtotal' => 28.00,
            'description' => 'Coca-Cola 2L',
        ]);

        $response = $this->actingAs($waiter)->postJson("/floor/{$source->id}/transfer", [
            'target_table_id' => $target->id,
            'transfer_items' => true,
            'item_ids' => [$item->id],
            'notify_kitchen' => false,
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('mode', 'full')
            ->assertJsonPath('moved_items_count', 1)
            ->assertJsonPath('remaining_items_count', 0)
            ->assertJsonPath('kitchen_notice_queued', false);

        $order->refresh();
        $source->refresh();
        $target->refresh();

        $this->assertEquals($target->id, $order->table_id);
        $this->assertEquals('Mesa 07', $order->customer_name);
        $this->assertStringContainsString('Transferido de Mesa 02 para Mesa 07', (string) $order->notes);
        $this->assertEquals('available', $source->status);
        $this->assertEquals('occupied', $target->status);
        $this->assertEquals(0, PrintJob::count());

        Event::assertDispatched(OrderStatusUpdated::class);
    }

    public function test_cashier_can_transfer_partial_items_preserving_pizza_flavors_and_recalculating_totals(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier', 'name' => 'Ana Caixa']);
        $source = Table::create(['name' => 'Mesa 03', 'status' => 'occupied']);
        $target = Table::create(['name' => 'Mesa 08', 'status' => 'available']);

        $size = PizzaSize::create(['name' => 'Grande', 'slices' => 8, 'max_flavors' => 2, 'base_price' => 70.00]);
        $flavor = PizzaFlavor::create(['name' => 'Calabresa', 'base_price' => 70.00, 'category' => 'Tradicional']);
        $drink = Product::factory()->create(['name' => 'Heineken 600ml', 'price' => 18.50, 'category' => 'Bebidas']);

        $order = Order::create([
            'table_id' => $source->id,
            'user_id' => $cashier->id,
            'type' => 'dine_in',
            'source_channel' => 'salon',
            'status' => 'preparing',
            'customer_name' => 'Mesa 03',
            'total_amount' => 88.50,
        ]);

        $pizzaItem = OrderItem::create([
            'order_id' => $order->id,
            'pizza_size_id' => $size->id,
            'type' => 'pizza_custom',
            'quantity' => 1,
            'unit_price' => 70.00,
            'subtotal' => 70.00,
            'description' => 'Pizza Grande',
            'notes' => 'Borda Catupiry',
        ]);
        $pizzaItem->flavors()->attach($flavor->id, [
            'id' => Str::uuid()->toString(),
            'fraction' => '1/1',
        ]);

        $drinkItem = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $drink->id,
            'type' => 'product',
            'quantity' => 1,
            'unit_price' => 18.50,
            'subtotal' => 18.50,
            'description' => 'Heineken 600ml',
        ]);

        // Transfer ONLY the pizza item + notify kitchen
        $response = $this->actingAs($cashier)->postJson("/floor/{$source->id}/transfer", [
            'target_table_id' => $target->id,
            'transfer_items' => true,
            'item_ids' => [$pizzaItem->id],
            'notify_kitchen' => true,
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('mode', 'partial')
            ->assertJsonPath('moved_items_count', 1)
            ->assertJsonPath('remaining_items_count', 1)
            ->assertJsonPath('kitchen_notice_queued', true);

        $order->refresh();
        $source->refresh();
        $target->refresh();
        $pizzaItem->refresh();
        $drinkItem->refresh();

        // Source keeps the drink with exact recalculated total
        $this->assertEquals('occupied', $source->status);
        $this->assertEquals(18.50, (float) $order->total_amount);
        $this->assertEquals($order->id, $drinkItem->order_id);

        // Target has a new order with the pizza + flavors preserved
        $this->assertEquals('occupied', $target->status);
        $targetOrder = $target->activeOrders()->with('items.flavors')->first();
        $this->assertNotNull($targetOrder);
        $this->assertEquals(70.00, (float) $targetOrder->total_amount);
        $this->assertEquals('preparing', $targetOrder->status);
        $this->assertEquals($targetOrder->id, $pizzaItem->order_id);
        $this->assertEquals(['Calabresa'], $pizzaItem->flavors()->pluck('name')->all());

        // Kitchen thermal notice enqueued
        $job = PrintJob::where('target', 'kitchen')->first();
        $this->assertNotNull($job);
        $this->assertEquals('TROCA DE MESA', $job->payload['fulfillment_label']);
        $this->assertStringContainsString('MESA 03', $job->payload['order_notes']);
        $this->assertStringContainsString('MESA 08', $job->payload['order_notes']);
    }

    public function test_transfer_without_consumptions_keeps_origin_items_and_opens_target_table_empty_and_releasable(): void
    {
        $waiter = User::factory()->create(['role' => 'waiter']);
        $source = Table::create(['name' => 'Mesa 04', 'status' => 'occupied']);
        $target = Table::create(['name' => 'Mesa 09', 'status' => 'available']);
        $product = Product::factory()->create(['name' => 'Água Mineral', 'price' => 6.00, 'category' => 'Bebidas']);

        $order = Order::create([
            'table_id' => $source->id,
            'user_id' => $waiter->id,
            'type' => 'dine_in',
            'source_channel' => 'salon',
            'status' => 'delivered',
            'customer_name' => 'Mesa 04',
            'total_amount' => 6.00,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'type' => 'product',
            'quantity' => 1,
            'unit_price' => 6.00,
            'subtotal' => 6.00,
            'description' => 'Água Mineral',
        ]);

        $this->actingAs($waiter)->postJson("/floor/{$source->id}/transfer", [
            'target_table_id' => $target->id,
            'transfer_items' => false,
            'item_ids' => [],
            'notify_kitchen' => false,
        ])->assertOk()
            ->assertJsonPath('mode', 'empty_open')
            ->assertJsonPath('moved_items_count', 0);

        $source->refresh();
        $target->refresh();
        $order->refresh();

        $this->assertEquals($source->id, $order->table_id);
        $this->assertEquals('occupied', $source->status);
        $this->assertEquals('occupied', $target->status);
        $this->assertEquals(0, $target->activeOrders()->count());

        // Cannot release source table because it still has active orders
        $this->actingAs($waiter)->postJson("/floor/{$source->id}/release")
            ->assertStatus(422);

        // Can release empty occupied target table without PIN
        $this->actingAs($waiter)->postJson("/floor/{$target->id}/release")
            ->assertOk()
            ->assertJsonPath('success', true);

        $target->refresh();
        $this->assertEquals('available', $target->status);
    }

    public function test_transfer_to_occupied_table_is_rejected_with_422(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $source = Table::create(['name' => 'Mesa 01', 'status' => 'occupied']);
        $occupiedTarget = Table::create(['name' => 'Mesa 05', 'status' => 'occupied']);

        $this->actingAs($cashier)->postJson("/floor/{$source->id}/transfer", [
            'target_table_id' => $occupiedTarget->id,
            'transfer_items' => true,
        ])->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_transfer_rejects_foreign_item_ids_from_another_table(): void
    {
        $waiter = User::factory()->create(['role' => 'waiter']);
        $source = Table::create(['name' => 'Mesa 01', 'status' => 'occupied']);
        $other = Table::create(['name' => 'Mesa 02', 'status' => 'occupied']);
        $target = Table::create(['name' => 'Mesa 06', 'status' => 'available']);
        $product = Product::factory()->create(['name' => 'Suco', 'price' => 10.00, 'category' => 'Bebidas']);

        $otherOrder = Order::create([
            'table_id' => $other->id,
            'user_id' => $waiter->id,
            'type' => 'dine_in',
            'source_channel' => 'salon',
            'status' => 'delivered',
            'customer_name' => 'Mesa 02',
            'total_amount' => 10.00,
        ]);

        $foreignItem = OrderItem::create([
            'order_id' => $otherOrder->id,
            'product_id' => $product->id,
            'type' => 'product',
            'quantity' => 1,
            'unit_price' => 10.00,
            'subtotal' => 10.00,
            'description' => 'Suco',
        ]);

        $this->actingAs($waiter)->postJson("/floor/{$source->id}/transfer", [
            'target_table_id' => $target->id,
            'transfer_items' => true,
            'item_ids' => [$foreignItem->id],
        ])->assertStatus(422)
            ->assertJsonPath('success', false);
    }
}
