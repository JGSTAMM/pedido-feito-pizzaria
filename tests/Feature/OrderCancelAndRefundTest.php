<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Payment;
use App\Models\PrintJob;
use App\Models\StoreSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OrderCancelAndRefundTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'pin_hash' => Hash::make('1234'),
        ]);

        StoreSetting::create([
            'store_name' => 'Pizzaria Lucchese',
            'is_open' => true,
            'mercadopago_access_token' => 'APP_USR-test-tenant-token',
            'whatsapp_order_updates_enabled' => false,
        ]);
    }

    private function createPaidOnlineOrder(): Order
    {
        $order = new Order;
        $order->forceFill([
            'status' => Order::STATUS_PENDING,
            'type' => 'delivery',
            'customer_name' => 'Maria PIX',
            'customer_phone' => '51999997777',
            'total_amount' => 75.00,
            'short_code' => 'MP777',
            'payment_method_online' => 'pix',
            'payment_gateway_id' => '987654321',
            'online_payment_status' => Order::ONLINE_PAYMENT_APPROVED,
            'paid_at' => now(),
        ]);
        $order->save();

        Payment::create([
            'order_id' => $order->id,
            'method' => 'pix',
            'amount' => 75.00,
            'gateway_id' => '987654321',
            'gateway_status' => 'approved',
            'paid_at' => now(),
        ]);

        PrintJob::create([
            'order_id' => $order->id,
            'type' => 'kitchen',
            'target' => 'kitchen',
            'status' => 'pending',
            'payload' => ['short_code' => 'MP777'],
        ]);

        return $order;
    }

    public function test_cancel_and_refund_calls_mercadopago_and_marks_order_cancelled_and_refunded(): void
    {
        Http::fake([
            'https://api.mercadopago.com/v1/payments/987654321/refunds' => Http::response([
                'id' => 5550001,
                'payment_id' => 987654321,
                'status' => 'approved',
            ], 201),
        ]);

        $order = $this->createPaidOnlineOrder();

        $res = $this->actingAs($this->admin)->postJson("/orders/{$order->id}/cancel-refund", [
            'pin' => '1234',
            'reason' => 'Acabou a massa',
        ]);

        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('refunded', true)
            ->assertJsonPath('refund_id', 5550001);

        $fresh = $order->fresh();
        $this->assertSame(Order::STATUS_CANCELLED, $fresh->status);
        $this->assertSame(Order::ONLINE_PAYMENT_REFUNDED, $fresh->online_payment_status);
        $this->assertStringContainsString('Acabou a massa', (string) $fresh->notes);
        $this->assertSame('refunded', Payment::where('order_id', $order->id)->value('gateway_status'));
        $this->assertSame('cancelled', PrintJob::where('order_id', $order->id)->value('status'));

        Http::assertSent(fn ($request) => $request->url() === 'https://api.mercadopago.com/v1/payments/987654321/refunds'
            && $request->hasHeader('X-Idempotency-Key'));
    }

    public function test_invalid_pin_blocks_cancel_and_refund(): void
    {
        Http::fake();
        $order = $this->createPaidOnlineOrder();

        $this->actingAs($this->admin)->postJson("/orders/{$order->id}/cancel-refund", [
            'pin' => '9999',
            'reason' => 'Acabou a massa',
        ])->assertStatus(422)->assertJsonPath('success', false);

        $this->assertSame(Order::STATUS_PENDING, $order->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_mercadopago_error_prevents_silent_cancellation(): void
    {
        Http::fake([
            'https://api.mercadopago.com/v1/payments/987654321/refunds' => Http::response([
                'message' => 'Insufficient funds in account',
            ], 400),
        ]);

        $order = $this->createPaidOnlineOrder();

        $this->actingAs($this->admin)->postJson("/orders/{$order->id}/cancel-refund", [
            'pin' => '1234',
            'reason' => 'Acabou a massa',
        ])->assertStatus(422)->assertJsonPath('success', false);

        $fresh = $order->fresh();
        $this->assertSame(Order::STATUS_PENDING, $fresh->status);
        $this->assertSame(Order::ONLINE_PAYMENT_APPROVED, $fresh->online_payment_status);
    }

    public function test_quick_reject_blocks_paid_online_orders_requiring_explicit_refund(): void
    {
        $order = $this->createPaidOnlineOrder();

        $this->actingAs($this->admin)->postJson("/orders/{$order->id}/status", [
            'status' => 'rejected',
        ])->assertStatus(422)->assertJsonPath('success', false);

        $this->assertSame(Order::STATUS_PENDING, $order->fresh()->status);
    }
}
