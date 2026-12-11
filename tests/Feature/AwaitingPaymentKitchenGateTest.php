<?php

namespace Tests\Feature;

use App\Application\Printing\PrintQueueService;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PrintJob;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\PaymentGatewayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AwaitingPaymentKitchenGateTest extends TestCase
{
    use RefreshDatabase;

    private function createAwaitingPaymentOmnichannelOrder(string $channel = 'whatsapp_ai'): Order
    {
        StoreSetting::firstOrCreate([], [
            'store_name' => 'Pizzaria Teste',
            'is_open' => true,
        ]);

        $product = Product::create([
            'name' => 'Pizza Calabresa Grande',
            'price' => 65.00,
            'category' => 'Pizzas',
            'is_active_delivery' => true,
            'is_active_pos' => true,
            'show_on_digital_menu' => true,
        ]);

        $order = new Order;
        $order->forceFill([
            'status' => Order::STATUS_AWAITING_PAYMENT,
            'type' => 'delivery',
            'customer_name' => 'Cliente WhatsApp',
            'customer_phone' => '51999990000',
            'delivery_address' => 'Rua das Flores, 100',
            'total_amount' => 65.00,
            'short_code' => 'WA999',
            'source_channel' => $channel,
            'payment_method_online' => 'pix',
            'online_payment_status' => 'pending',
        ]);
        $order->save();

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 65.00,
            'subtotal' => 65.00,
            'type' => 'product',
            'description' => $product->name,
        ]);

        return $order->fresh(['items.product']);
    }

    public function test_awaiting_payment_order_cannot_be_printed_or_sent_to_kitchen_before_payment(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $order = $this->createAwaitingPaymentOmnichannelOrder('whatsapp_ai');

        // Defense-in-depth on PrintQueueService even with force=true
        $forcedJob = app(PrintQueueService::class)->enqueueKitchenTicket($order, force: true);
        $this->assertNull($forcedJob);
        $this->assertSame(0, PrintJob::count());

        // OrderController::updateStatus blocks advancing to preparing
        $this->actingAs($admin)
            ->postJson("/orders/{$order->id}/status", ['status' => 'preparing'])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->assertSame(Order::STATUS_AWAITING_PAYMENT, $order->fresh()->status);

        // OrderController::printOrder blocks printing
        $this->actingAs($admin)
            ->postJson("/orders/{$order->id}/print", ['target' => 'both'])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->assertSame(0, PrintJob::count());

        // OrderController::printBill blocks printing
        $this->actingAs($admin)
            ->postJson("/orders/{$order->id}/print-bill")
            ->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->assertSame(0, PrintJob::count());

        // KdsController::reprint blocks printing
        $this->actingAs($admin)
            ->postJson("/kds/{$order->id}/print")
            ->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->assertSame(0, PrintJob::count());

        // KdsController::updateStatus blocks moving into preparing
        $this->actingAs($admin)
            ->post("/kds/{$order->id}/status/preparing")
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertSame(Order::STATUS_AWAITING_PAYMENT, $order->fresh()->status);
    }

    public function test_awaiting_payment_order_enters_kitchen_and_prints_automatically_after_payment_confirmation(): void
    {
        $order = $this->createAwaitingPaymentOmnichannelOrder('instagram_ai');
        $this->assertSame(0, PrintJob::count());

        app(PaymentGatewayService::class)->markOrderAsPaidOnline($order, 'mp-pay-777');

        $fresh = $order->fresh();
        $this->assertSame(Order::STATUS_PENDING, $fresh->status);
        $this->assertSame(Order::ONLINE_PAYMENT_APPROVED, $fresh->online_payment_status);
        $this->assertNotNull($fresh->paid_at);

        $this->assertSame(1, PrintJob::where('order_id', $order->id)->where('type', 'kitchen')->count());
    }

    public function test_awaiting_payment_order_can_still_be_rejected_or_cancelled(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $order = $this->createAwaitingPaymentOmnichannelOrder('facebook_ai');

        $this->actingAs($admin)
            ->postJson("/orders/{$order->id}/status", ['status' => 'rejected'])
            ->assertOk()
            ->assertJsonPath('status', 'rejected');

        $this->assertSame('rejected', $order->fresh()->status);
    }
}
